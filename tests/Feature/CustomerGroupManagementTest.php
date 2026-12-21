<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Models\CustomerGroupAuditLog;
use App\Models\CustomerGroupHistory;
use App\Models\MeterReading;
use App\Models\TariffCategory;
use App\Models\User;
use App\Models\WaterBill;
use App\Services\BillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CustomerGroupManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    public function test_bendahara_can_change_group_and_it_writes_history_and_immutable_audit_together(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $target = TariffCategory::where('code', 'S')->firstOrFail();

        $this->actingAs($bendahara)->post(route('bendahara.customer-groups.store', $customer), [
            'new_group_id' => $target->id,
            'effective_period' => now()->format('Y-m'),
            'change_reason' => 'Perubahan fungsi bangunan berdasarkan verifikasi.',
        ])->assertRedirect(route('bendahara.customer-groups.edit', $customer))->assertSessionHas('success');

        $history = CustomerGroupHistory::where('user_id', $customer->id)->where('new_group_id', $target->id)->latest('id')->firstOrFail();
        $this->assertSame(now()->startOfMonth()->toDateString(), $history->effective_period->toDateString());
        $this->assertDatabaseHas('customer_group_audit_logs', ['user_id' => $customer->id, 'new_group_id' => $target->id, 'changed_by' => $bendahara->id]);
        $this->actingAs($bendahara)->get(route('bendahara.customer-groups.audit'))->assertOk()->assertSee($customer->name)->assertSee('C → S');
        $this->assertSame($target->id, $customer->fresh()->groupForPeriod(now())->id);
        $log = CustomerGroupAuditLog::latest('id')->firstOrFail();
        try {
            $log->update(['change_reason' => 'Alasan diubah']);
            $this->fail('Audit log seharusnya tidak dapat diubah.');
        } catch (LogicException) {
            $this->assertSame('Perubahan fungsi bangunan berdasarkan verifikasi.', $log->fresh()->change_reason);
        }
        try {
            $log->delete();
            $this->fail('Audit log seharusnya tidak dapat dihapus.');
        } catch (LogicException) {
            $this->assertDatabaseHas('customer_group_audit_logs', ['id' => $log->id]);
        }
        $this->actingAs($bendahara)->put(route('bendahara.customer-groups.audit.show', $log), [])->assertMethodNotAllowed();
        $this->delete(route('bendahara.customer-groups.audit.show', $log))->assertMethodNotAllowed();
    }

    public function test_validation_and_period_rules_do_not_write_data(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $sameGroup = $customer->tariff_category_id;
        $this->actingAs($bendahara)->from(route('bendahara.customer-groups.edit', $customer))->post(route('bendahara.customer-groups.store', $customer), [
            'new_group_id' => '', 'effective_period' => '', 'change_reason' => '',
        ])->assertRedirect(route('bendahara.customer-groups.edit', $customer))->assertSessionHasErrors(['new_group_id', 'effective_period', 'change_reason']);
        $this->from(route('bendahara.customer-groups.edit', $customer))->post(route('bendahara.customer-groups.store', $customer), [
            'new_group_id' => $sameGroup, 'effective_period' => now()->addMonth()->format('Y-m'), 'change_reason' => 'Alasan cukup.',
        ])->assertSessionHasErrors('new_group_id');
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }

    public function test_inactive_group_is_rejected_without_writing_history_or_audit(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $inactiveGroup = TariffCategory::where('code', 'S')->firstOrFail();
        $inactiveGroup->update(['is_active' => false]);
        $historyCount = CustomerGroupHistory::where('user_id', $customer->id)->count();

        $this->actingAs($bendahara)->from(route('bendahara.customer-groups.edit', $customer))
            ->post(route('bendahara.customer-groups.store', $customer), [
                'new_group_id' => $inactiveGroup->id,
                'effective_period' => now()->format('Y-m'),
                'change_reason' => 'Perubahan ke golongan nonaktif.',
            ])->assertRedirect(route('bendahara.customer-groups.edit', $customer))
            ->assertSessionHasErrors('new_group_id');

        $this->assertSame($historyCount, CustomerGroupHistory::where('user_id', $customer->id)->count());
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }

    public function test_bill_without_group_tiers_includes_group_abonemen_and_admin_fee(): void
    {
        $customer = $this->user('masyarakat');
        $petugas = $this->user('petugas');
        $group = TariffCategory::where('code', 'C')->firstOrFail();
        $group->tariffs()->delete();
        $customer->update(['tariff_category_id' => $group->id]);
        CustomerGroupHistory::where('user_id', $customer->id)->delete();
        $meter = $customer->waterMeters()->firstOrFail();
        $period = now()->format('Y-m');
        BillingPeriod::query()->update(['status' => 'closed']);
        BillingPeriod::create(['year' => now()->year, 'month' => now()->month, 'billing_period' => $period, 'status' => 'active']);
        $reading = MeterReading::create([
            'water_meter_id' => $meter->id,
            'reading_value' => '112.00',
            'previous_value' => '100.00',
            'reading_date' => now()->startOfMonth()->addDays(9)->toDateString(),
            'recorded_by' => $petugas->id,
            'requires_review' => false,
        ]);

        $bill = app(BillingService::class)->createBillFromReading($reading, $petugas->id);
        $freshGroup = $group->fresh();
        $expected = 12 * BillingService::DEFAULT_RATE_PER_M3 + (float) $freshGroup->abonemen + (float) $freshGroup->admin_fee;

        $this->assertSame(number_format($expected, 2, '.', ''), $bill?->total_amount);
        $this->assertSame((string) $freshGroup->id, (string) $bill?->customer_group_id);
        $this->assertSame((string) $freshGroup->abonemen, (string) $bill?->abonemen);
        $this->assertSame((string) $freshGroup->admin_fee, (string) $bill?->admin_fee);
    }

    public function test_period_before_latest_history_or_equal_to_latest_bill_is_rejected(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $target = TariffCategory::where('code', 'S')->firstOrFail();
        foreach ([now()->subMonth()->format('Y-m'), now()->format('Y-m')] as $period) {
            WaterBill::create([
                'user_id' => $customer->id, 'billing_period' => now()->format('Y-m'),
                'previous_reading' => 100, 'current_reading' => 110, 'usage_m3' => 10,
                'rate_per_m3' => 2500, 'admin_fee' => 2500, 'total_amount' => 27500,
                'due_date' => now()->addDays(20)->toDateString(), 'year' => now()->year,
                'status' => 'unpaid', 'customer_group_id' => $customer->tariff_category_id,
            ]);
            $this->actingAs($bendahara)->from(route('bendahara.customer-groups.edit', $customer))->post(route('bendahara.customer-groups.store', $customer), [
                'new_group_id' => $target->id, 'effective_period' => $period,
                'change_reason' => 'Perubahan dengan periode tidak valid.',
            ])->assertSessionHasErrors('effective_period');
            WaterBill::where('user_id', $customer->id)->delete();
        }
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }

    public function test_non_bendahara_cannot_open_or_submit_group_change(): void
    {
        $customer = $this->user('masyarakat');
        $group = TariffCategory::where('code', 'S')->firstOrFail();
        foreach (['petugas', 'masyarakat'] as $role) {
            $this->actingAs($this->user($role))->get(route('bendahara.customer-groups.edit', $customer))->assertForbidden();
            $this->post(route('bendahara.customer-groups.store', $customer), ['new_group_id' => $group->id, 'effective_period' => now()->format('Y-m'), 'change_reason' => 'alasan'])->assertForbidden();
        }
        auth()->logout();
        $this->get(route('bendahara.customer-groups.edit', $customer))->assertRedirect(route('login'));
    }

    public function test_bendahara_receives_customer_not_found_for_missing_or_non_customer_group_routes(): void
    {
        $bendahara = $this->user('bendahara');
        $petugas = $this->user('petugas');
        $historyCount = CustomerGroupHistory::count();
        $payload = [
            'new_group_id' => TariffCategory::where('code', 'S')->value('id'),
            'effective_period' => now()->format('Y-m'),
            'change_reason' => 'Verifikasi pelanggan.',
        ];

        foreach ([99999, $petugas->id] as $userId) {
            $this->actingAs($bendahara)
                ->get('/bendahara/pengguna/'.$userId.'/golongan/ubah')
                ->assertNotFound()->assertSee('Data pelanggan tidak ditemukan');
            $this->actingAs($bendahara)
                ->post('/bendahara/pengguna/'.$userId.'/golongan', $payload)
                ->assertNotFound()->assertSee('Data pelanggan tidak ditemukan');
        }

        $this->assertSame($historyCount, CustomerGroupHistory::count());
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }

    public function test_period_lookup_and_future_cancellation_preserve_audit(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $future = now()->startOfMonth()->addMonth();
        $target = TariffCategory::where('code', 'S')->firstOrFail();
        $history = CustomerGroupHistory::create(['user_id' => $customer->id, 'old_group_id' => $customer->tariff_category_id, 'new_group_id' => $target->id, 'effective_period' => $future->toDateString(), 'notes' => 'Rencana perubahan', 'changed_by' => $bendahara->id]);
        $log = CustomerGroupAuditLog::create(['user_id' => $customer->id, 'old_group_id' => $customer->tariff_category_id, 'new_group_id' => $target->id, 'effective_period' => $future->toDateString(), 'change_reason' => 'Rencana perubahan', 'changed_by' => $bendahara->id, 'changed_at' => now()]);
        $this->actingAs($bendahara)->delete(route('bendahara.customer-groups.cancel', [$customer, $history]))->assertRedirect();
        $this->assertDatabaseMissing('customer_group_histories', ['id' => $history->id]);
        $this->assertDatabaseHas('customer_group_audit_logs', ['id' => $log->id]);
        $activeHistory = CustomerGroupHistory::where('user_id', $customer->id)->whereDate('effective_period', '<=', now()->startOfMonth())->latest('effective_period')->firstOrFail();
        $this->delete(route('bendahara.customer-groups.cancel', [$customer, $activeHistory]))->assertForbidden();
    }

    public function test_group_for_period_uses_the_latest_effective_history(): void
    {
        $customer = $this->user('masyarakat');
        $this->assertSame('A', $customer->groupForPeriod(now()->startOfYear())->code);
        $this->assertSame('B', $customer->groupForPeriod(now()->startOfYear()->addMonths(3))->code);
        $this->assertSame('C', $customer->groupForPeriod(now()->startOfMonth())->code);
    }

    public function test_audit_creation_failure_rolls_back_history_and_customer_group(): void
    {
        $customer = $this->user('masyarakat');
        $bendahara = $this->user('bendahara');
        $beforeHistory = CustomerGroupHistory::where('user_id', $customer->id)->count();
        $oldGroupId = $customer->tariff_category_id;
        CustomerGroupAuditLog::creating(fn () => throw new \RuntimeException('Simulasi kegagalan audit'));

        $this->actingAs($bendahara)->from(route('bendahara.customer-groups.edit', $customer))->post(route('bendahara.customer-groups.store', $customer), [
            'new_group_id' => TariffCategory::where('code', 'S')->value('id'),
            'effective_period' => now()->format('Y-m'),
            'change_reason' => 'Alasan perubahan yang sah.',
        ])->assertRedirect(route('bendahara.customer-groups.edit', $customer))
            ->assertSessionHasErrors('save');

        $this->assertSame($oldGroupId, $customer->fresh()->tariff_category_id);
        $this->assertSame($beforeHistory, CustomerGroupHistory::where('user_id', $customer->id)->count());
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }
}
