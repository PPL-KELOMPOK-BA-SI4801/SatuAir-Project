<?php

namespace Tests\Feature;

use App\Models\BillingNotice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WaterBill;
use Carbon\Carbon;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private User $budi;

    private User $rina;

    private WaterBill $september;

    private WaterBill $october;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Asia/Jakarta'));
        $this->bendahara = User::factory()->create(['role' => 'bendahara', 'status' => 'active']);
        $this->budi = User::factory()->create(['name' => 'Budi Santoso', 'customer_id' => 'CUST-00002', 'role' => 'masyarakat', 'address' => 'Sukamaju']);
        $this->rina = User::factory()->create(['role' => 'masyarakat']);
        $this->september = $this->bill(['billing_period' => '2026-09', 'due_date' => '2026-10-10']);
        $this->october = $this->bill(['total_amount' => '125000.00', 'status' => 'overdue']);
    }

    private function bill(array $input = []): WaterBill
    {
        return WaterBill::create(array_replace(['user_id' => $this->budi->id, 'billing_period' => '2026-10',
            'previous_reading' => '0.00', 'current_reading' => '20.00', 'usage_m3' => '20.00',
            'rate_per_m3' => '5000.00', 'admin_fee' => '0.00', 'total_amount' => '100000.00',
            'due_date' => '2026-11-10', 'year' => 2026, 'status' => 'unpaid'], $input));
    }

    private function url(string $action, mixed $parameter = []): string
    {
        return route('bendahara.rekap.surat.'.$action, $parameter);
    }

    private function input(array $overrides = []): array
    {
        return array_replace(['bill_ids' => [$this->september->id, $this->october->id],
            'letter_date' => '2026-11-24', 'notes' => 'Mohon melakukan pembayaran.'], $overrides);
    }

    private function draft(): BillingNotice
    {
        $this->actingAs($this->bendahara)->post($this->url('store', $this->budi), $this->input())->assertRedirect()->assertSessionHasNoErrors();

        return BillingNotice::latest('id')->firstOrFail();
    }

    public function test_create_draft_uses_server_values_and_preserves_bills(): void
    {
        $this->actingAs($this->bendahara)->get(route('bendahara.rekap.tunggakan.show', $this->budi))->assertSee('Buat Surat Tagihan');
        $this->get($this->url('create', $this->budi))->assertOk()->assertSee('Budi Santoso');
        $this->post($this->url('store', $this->budi), $this->input(['total_amount' => '1', 'status' => 'issued',
            'letter_number' => 'PALSU', 'issued_by' => $this->rina->id, 'user_id' => $this->rina->id]))->assertSessionHasNoErrors();
        $notice = BillingNotice::firstOrFail();
        $this->assertSame('draft', $notice->status);
        $this->assertSame('225000.00', $notice->total_amount);
        $this->assertNull($notice->letter_number);
        $this->assertNull($notice->issued_by);
        $this->assertSame($this->budi->id, $notice->user_id);
        $this->assertSame('Budi Santoso', $notice->customer_snapshot['name']);
        $this->assertDatabaseCount('billing_notice_items', 2);
        $this->assertDatabaseHas('water_bills', ['id' => $this->october->id, 'status' => 'overdue']);
        $this->get($this->url('show', $notice))->assertOk()->assertSee('Rp 225.000,00');
    }

    public function test_update_replaces_items_and_recalculates_total_with_cents(): void
    {
        $notice = $this->draft();
        $this->october->update(['total_amount' => '125000.25']);
        $this->patch($this->url('update', $notice), $this->input(['version' => 1, 'bill_ids' => [$this->october->id], 'notes' => 'Diperbarui.']))->assertSessionHasNoErrors();
        $notice->refresh();
        $this->assertSame('125000.25', $notice->total_amount);
        $this->assertSame(2, $notice->version);
        $this->assertSame('Diperbarui.', $notice->notes);
        $this->assertDatabaseCount('billing_notice_items', 1);
        $this->assertSame($this->october->id, $notice->items->first()->water_bill_id);
    }

    public function test_cancel_permanently_deletes_draft_and_items_but_preserves_bills(): void
    {
        $notice = $this->draft();
        $this->delete($this->url('destroy', $notice), ['version' => 1])->assertRedirect($this->url('index'));
        $this->assertDatabaseMissing('billing_notices', ['id' => $notice->id]);
        $this->assertDatabaseCount('billing_notice_items', 0);
        $this->assertDatabaseCount('water_bills', 2);
        $this->get($this->url('index'))->assertOk()->assertDontSee('Budi Santoso');
        $this->get($this->url('show', $notice))->assertNotFound();
        $this->post($this->url('issue', $notice), ['version' => 2])->assertNotFound();
    }

    public function test_issue_locks_document_and_reprint_remains_identical_after_source_changes(): void
    {
        $notice = $this->draft();
        $this->get($this->url('print', $notice))->assertStatus(409);
        $this->post($this->url('issue', $notice), ['version' => 1])->assertRedirect($this->url('print', $notice));
        $notice->refresh();
        $this->assertSame('issued', $notice->status);
        $this->assertNotNull($notice->letter_number);
        $this->assertNotNull($notice->issued_at);
        $this->assertSame($this->bendahara->id, $notice->issued_by);
        $before = $this->get($this->url('print', $notice))->assertOk()->getContent();
        $this->budi->update(['name' => 'Nama baru', 'address' => 'Alamat baru']);
        $this->bendahara->update(['name' => 'Bendahara baru']);
        $this->october->update(['status' => 'paid', 'total_amount' => '999.00']);
        config(['billing_notices.organization.name' => 'Kop baru']);
        $this->assertSame($before, $this->get($this->url('print', $notice))->assertOk()->getContent());
        $this->get($this->url('edit', $notice))->assertStatus(409);
        $this->patch($this->url('update', $notice), $this->input(['version' => 2]))->assertSessionHasErrors('notice');
        $this->delete($this->url('destroy', $notice), ['version' => 2])->assertSessionHasErrors('notice');
        $this->post($this->url('issue', $notice), ['version' => 1])->assertSessionHasErrors('notice');
        $this->assertDatabaseCount('billing_notices', 1);
        $this->assertDatabaseCount('billing_notice_items', 2);
        $this->assertSame('225000.00', $notice->fresh()->total_amount);
        $this->assertNull($notice->fresh()->deleted_at);
    }

    public function test_two_notices_have_different_numbers_and_history_can_filter(): void
    {
        $first = $this->draft();
        $second = $this->draft();
        foreach ([$first, $second] as $notice) {
            $this->post($this->url('issue', $notice), ['version' => 1])->assertSessionHasNoErrors();
        }
        $this->assertNotSame($first->fresh()->letter_number, $second->fresh()->letter_number);
        $this->get($this->url('index', ['status' => 'issued']))->assertOk()->assertViewHas('notices', fn ($rows) => $rows->total() === 2);
        $this->get($this->url('index', ['status' => 'draft']))->assertOk()->assertViewHas('notices', fn ($rows) => $rows->total() === 0);
    }

    public static function invalidInputs(): array
    {
        return [['letter_date', '', 'letter_date'], ['letter_date', '2026-02-30', 'letter_date'],
            ['bill_ids', [], 'bill_ids'], ['bill_ids', [999999], 'notice'], ['bill_ids', [1, 1], 'bill_ids.0'],
            ['notes', str_repeat('x', 1001), 'notes']];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_never_creates_partial_document(string $field, mixed $value, string $error): void
    {
        $this->actingAs($this->bendahara)->post($this->url('store', $this->budi), $this->input([$field => $value]))->assertSessionHasErrors($error);
        $this->assertDatabaseCount('billing_notices', 0);
        $this->assertDatabaseCount('billing_notice_items', 0);
    }

    public function test_foreign_paid_deleted_and_not_yet_due_bills_cannot_be_selected(): void
    {
        $bad = [$this->bill(['user_id' => $this->rina->id]), $this->bill(['status' => 'paid']),
            $this->bill(['due_date' => '2026-11-24']), $this->bill(['due_date' => '2026-11-25', 'status' => 'overdue']), $this->bill()];
        end($bad)->delete();
        $this->actingAs($this->bendahara);
        foreach ($bad as $bill) {
            $this->post($this->url('store', $this->budi), $this->input(['bill_ids' => [$this->september->id, $bill->id]]))->assertSessionHasErrors('notice');
        }
        $this->assertDatabaseCount('billing_notices', 0);
    }

    public static function sourceChanges(): array
    {
        return [['paid'], ['deleted'], ['amount'], ['period'], ['due'], ['owner'], ['customer'], ['organization']];
    }

    #[DataProvider('sourceChanges')]
    public function test_issue_rechecks_source_and_preserves_draft_on_failure(string $change): void
    {
        $notice = $this->draft();
        match ($change) {
            'paid' => $this->october->update(['status' => 'paid']),
            'deleted' => $this->october->delete(),
            'amount' => $this->october->update(['total_amount' => '130000.00']),
            'period' => $this->october->update(['billing_period' => '2026-08']),
            'due' => $this->october->update(['due_date' => '2026-11-11']),
            'owner' => $this->october->update(['user_id' => $this->rina->id]),
            'customer' => $this->budi->update(['address' => 'Alamat terbaru']),
            'organization' => config(['billing_notices.organization.name' => 'Kop terbaru']),
        };
        $this->post($this->url('issue', $notice), ['version' => 1])->assertSessionHasErrors('notice');
        $notice->refresh();
        $this->assertSame('draft', $notice->status);
        $this->assertNull($notice->letter_number);
        $this->assertNull($notice->issued_at);
        $this->assertSame('225000.00', $notice->total_amount);
        $this->assertDatabaseCount('billing_notice_items', 2);
    }

    public function test_refresh_draft_allows_issue_and_stale_tab_cannot_overwrite(): void
    {
        $notice = $this->draft();
        $this->october->update(['total_amount' => '140000.75']);
        $this->patch($this->url('update', $notice), $this->input(['version' => 1]))->assertSessionHasNoErrors();
        $this->patch($this->url('update', $notice), $this->input(['version' => 1, 'notes' => 'Stale']))->assertSessionHasErrors('notice');
        $this->delete($this->url('destroy', $notice), ['version' => 1])->assertSessionHasErrors('notice');
        $this->post($this->url('issue', $notice), ['version' => 1])->assertSessionHasErrors('notice');
        $this->post($this->url('issue', $notice), ['version' => 2])->assertSessionHasNoErrors();
        $this->assertSame('240000.75', $notice->fresh()->total_amount);
    }

    public function test_notes_are_escaped_in_preview_and_print(): void
    {
        $this->actingAs($this->bendahara)->post($this->url('store', $this->budi), $this->input(['notes' => '<script>alert(1)</script>']))->assertSessionHasNoErrors();
        $notice = BillingNotice::firstOrFail();
        $this->get($this->url('show', $notice))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->post($this->url('issue', $notice), ['version' => 1])->assertSessionHasNoErrors();
        $this->get($this->url('print', $notice))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_permissions_apply_to_every_read_and_write_route(): void
    {
        $notice = $this->draft();
        $routes = [['get', 'index', [], []], ['get', 'create', $this->budi, []], ['get', 'show', $notice, []],
            ['get', 'edit', $notice, []], ['get', 'print', $notice, []], ['post', 'store', $this->budi, $this->input()],
            ['patch', 'update', $notice, $this->input(['version' => 1])], ['delete', 'destroy', $notice, ['version' => 1]],
            ['post', 'issue', $notice, ['version' => 1]]];
        $this->app['auth']->forgetGuards();
        foreach ($routes as [$verb, $action, $param, $data]) {
            $this->{$verb}($this->url($action, $param), $data)->assertRedirect(route('login'));
        }
        foreach (['petugas', 'masyarakat'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach ($routes as [$verb, $action, $param, $data]) {
                $this->{$verb}($this->url($action, $param), $data)->assertForbidden();
            }
        }
        $finance = Permission::where('name', 'finance.manage')->firstOrFail();
        Role::where('name', 'bendahara')->firstOrFail()->permissions()->detach($finance->id);
        $this->actingAs($this->bendahara);
        foreach ($routes as [$verb, $action, $param, $data]) {
            $this->{$verb}($this->url($action, $param), $data)->assertForbidden();
        }
        $this->assertSame('draft', $notice->fresh()->status);
        $this->assertDatabaseCount('billing_notices', 1);
    }
}
