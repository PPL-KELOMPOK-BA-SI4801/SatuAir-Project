<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Role;
use App\Models\User;
use App\Models\WaterBill;
use App\Models\WaterMeter;
use Carbon\Carbon;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ArrearsTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private User $budi;

    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Asia/Jakarta'));
        $this->bendahara = User::factory()->create(['role' => 'bendahara']);
        $this->budi = User::factory()->create(['name' => 'Budi Santoso', 'role' => 'masyarakat', 'customer_id' => 'CUST-00002', 'address' => 'Dusun III, Sukamaju']);
        $this->rina = User::factory()->create(['name' => 'Rina Marlina', 'role' => 'masyarakat', 'customer_id' => 'CUST-00001']);
    }

    private function bill(User $customer, array $attributes = []): WaterBill
    {
        return WaterBill::create(array_replace([
            'user_id' => $customer->id, 'billing_period' => '2026-10',
            'previous_reading' => '100.00', 'current_reading' => '120.00', 'usage_m3' => '20.00',
            'rate_per_m3' => '5000.00', 'admin_fee' => '0.00', 'total_amount' => '100000.00',
            'due_date' => '2026-11-10', 'year' => 2026, 'status' => 'unpaid',
        ], $attributes));
    }

    private function index(array $filters = []): string
    {
        return route('bendahara.rekap.tunggakan.index', $filters);
    }

    private function detail(User $customer, array $filters = []): string
    {
        return route('bendahara.rekap.tunggakan.show', ['customer' => $customer->id] + $filters);
    }

    public function test_customers_are_grouped_with_totals_from_only_qualifying_bills(): void
    {
        $this->bill($this->budi, ['billing_period' => '2026-09', 'due_date' => '2026-10-10']);
        $this->bill($this->budi, ['total_amount' => '125000.25', 'status' => 'overdue']);
        $this->bill($this->rina, ['total_amount' => '75000.50']);
        $this->bill($this->budi, ['status' => 'paid', 'total_amount' => '90000.00']);
        $this->bill($this->budi, ['total_amount' => '80000.00'])->delete();
        $this->bill($this->bendahara); // Bukan data pelanggan masyarakat.

        $response = $this->actingAs($this->bendahara)->get($this->index())->assertOk();
        $response->assertViewHas('summary', fn ($s) => (int) $s->customer_count === 2
            && (int) $s->bill_count === 3 && $s->total_amount === '300000.75');
        $customers = $response->viewData('customers');
        $this->assertSame(2, $customers->total());
        $this->assertSame($this->budi->id, $customers[0]->id);
        $this->assertSame(2, (int) $customers[0]->bill_count);
        $this->assertSame(225000.25, (float) $customers[0]->total_amount);
        $this->assertSame('2026-10-10', Carbon::parse($customers[0]->oldest_due_date)->toDateString());
        $response->assertSee('Rp 300.000,75')->assertSee('Rp 225.000,25');
    }

    public function test_due_today_and_future_are_excluded_even_when_status_says_overdue(): void
    {
        $this->bill($this->budi, ['due_date' => '2026-11-23']);
        $this->bill($this->budi, ['due_date' => '2026-11-24']);
        $this->bill($this->budi, ['due_date' => '2026-11-24', 'status' => 'overdue']);
        $this->bill($this->rina, ['due_date' => '2026-11-25', 'status' => 'overdue']);
        $this->actingAs($this->bendahara)->get($this->index())->assertOk()
            ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 1 && $s->total_amount === '100000.00');
    }

    public function test_jakarta_date_boundary_is_used_even_if_application_clock_is_utc(): void
    {
        // 24 November UTC sudah menjadi 25 November di Jakarta.
        $this->travelTo(Carbon::parse('2026-11-24 23:30:00', 'UTC'));
        $this->bill($this->budi, ['due_date' => '2026-11-24']);
        $this->bill($this->rina, ['due_date' => '2026-11-25']);
        $this->actingAs($this->bendahara)->get($this->index())->assertOk()
            ->assertViewHas('asOf', '2026-11-25')
            ->assertViewHas('summary', fn ($s) => (int) $s->customer_count === 1 && (int) $s->bill_count === 1);
    }

    public function test_search_name_customer_id_and_period_filter_rows_and_summary_together(): void
    {
        $this->bill($this->budi, ['billing_period' => '2026-09', 'total_amount' => '200000.00']);
        $this->bill($this->budi);
        $this->bill($this->rina);
        foreach (['Budi', 'CUST-00002'] as $search) {
            $filters = ['search' => $search, 'period' => '2026-10'];
            $this->actingAs($this->bendahara)->get($this->index($filters))->assertOk()
                ->assertViewHas('filters', $filters)
                ->assertViewHas('customers', fn ($rows) => $rows->total() === 1 && $rows[0]->id === $this->budi->id)
                ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 1 && $s->total_amount === '100000.00')
                ->assertSee($this->detail($this->budi, $filters + ['list_page' => 1]));
        }
        $this->get($this->index())->assertOk()->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 3);
    }

    public function test_summary_covers_all_pages_and_pagination_keeps_filters(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            $customer = User::factory()->create(['role' => 'masyarakat', 'name' => sprintf('Pelanggan Uji %02d', $i)]);
            $this->bill($customer);
        }
        $filters = ['search' => 'Pelanggan Uji', 'period' => '2026-10'];
        $first = $this->actingAs($this->bendahara)->get($this->index($filters))->assertOk();
        $first->assertViewHas('customers', fn ($rows) => $rows->count() === 15 && $rows->total() === 17)
            ->assertViewHas('summary', fn ($s) => (int) $s->customer_count === 17 && $s->total_amount === '1700000.00');
        $second = $this->get($this->index($filters + ['page' => 2]))->assertOk();
        $second->assertViewHas('customers', fn ($rows) => $rows->count() === 2 && str_contains($rows->previousPageUrl(), 'period=2026-10'))
            ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 17);
        $customer = $second->viewData('customers')->first();
        $second->assertSee($this->detail($customer, $filters + ['list_page' => 2]));
        $this->get($this->detail($customer, $filters + ['list_page' => 2]))->assertOk()->assertSee($this->index($filters + ['page' => 2]));
    }

    public function test_detail_contains_only_customer_arrears_and_respects_period(): void
    {
        $meter = WaterMeter::create(['user_id' => $this->budi->id, 'meter_number' => 'MTR-PBI21', 'status' => 'inactive']);
        $september = $this->bill($this->budi, ['water_meter_id' => $meter->id, 'billing_period' => '2026-09']);
        $october = $this->bill($this->budi, ['water_meter_id' => $meter->id, 'status' => 'overdue', 'total_amount' => '125000.00']);
        $this->bill($this->rina);
        $this->bill($this->budi, ['status' => 'paid']);
        $this->bill($this->budi)->delete();
        $this->bill($this->budi, ['due_date' => '2026-11-24']);

        $this->actingAs($this->bendahara)->get($this->detail($this->budi))->assertOk()
            ->assertViewHas('bills', fn ($rows) => $rows->total() === 2 && $rows->pluck('id')->all() === [$september->id, $october->id])
            ->assertViewHas('summary', fn ($s) => $s->total_amount === '225000.00')
            ->assertSee('Dusun III, Sukamaju')->assertSee('MTR-PBI21')->assertDontSee('Rina Marlina');
        $this->get($this->detail($this->budi, ['period' => '2026-10']))->assertOk()
            ->assertViewHas('bills', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $october->id)
            ->assertViewHas('summary', fn ($s) => $s->total_amount === '125000.00');
    }

    public function test_detail_summary_is_not_limited_to_first_page_of_bills(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->bill($this->budi, ['billing_period' => sprintf('2025-%02d', ($i - 1) % 12 + 1)]);
        }
        $this->actingAs($this->bendahara)->get($this->detail($this->budi))->assertOk()
            ->assertViewHas('bills', fn ($rows) => $rows->count() === 15 && $rows->total() === 16)
            ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 16 && $s->total_amount === '1600000.00');
    }

    public function test_pending_payment_does_not_settle_bill_and_team_confirmation_removes_arrears(): void
    {
        $bill = $this->bill($this->budi, ['billing_period' => '2026-09']);
        $payment = Payment::create(['water_bill_id' => $bill->id, 'user_id' => $this->budi->id,
            'amount' => $bill->total_amount, 'payment_method' => 'transfer', 'status' => 'pending', 'paid_at' => now()]);
        $this->actingAs($this->bendahara)->get($this->detail($this->budi))->assertOk()
            ->assertSee('Menunggu verifikasi')->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 1);

        // Memakai endpoint konfirmasi tim, bukan menambahkan proses bayar di PBI-21.
        $this->post(route('bendahara.pembayaran.store'), ['tahun' => 2026, 'bulan' => 9, 'action' => 'confirm', 'payment_id' => $payment->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('water_bills', ['id' => $bill->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'verified']);
        $this->get($this->index())->assertOk()->assertSee('Tidak ada pelanggan yang memiliki tunggakan.')
            ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 0 && $s->total_amount === '0.00');
        $this->get($this->detail($this->budi))->assertOk()->assertSee('Pelanggan ini tidak memiliki tunggakan.');
    }

    public function test_empty_results_and_customer_without_meter_are_handled(): void
    {
        $this->actingAs($this->bendahara)->get($this->index())->assertOk()->assertSee('Tidak ada pelanggan yang memiliki tunggakan.');
        $this->bill($this->budi); // FK meter nullable: tagihan tetap harus terlihat.
        $this->get($this->detail($this->budi))->assertOk()->assertSee('Tidak tersedia');
        $this->get($this->index(['search' => 'Tidak dikenal']))->assertOk()
            ->assertSee('Tidak ada tunggakan yang sesuai dengan pencarian.');
        $this->get($this->detail($this->budi, ['period' => '2025-01']))->assertOk()
            ->assertSee('Tidak ada tunggakan yang sesuai dengan pencarian.');
    }

    public function test_unsubmitted_payment_is_not_labelled_as_waiting_for_verification(): void
    {
        $bill = $this->bill($this->budi);
        Payment::create(['water_bill_id' => $bill->id, 'user_id' => $this->budi->id,
            'amount' => $bill->total_amount, 'payment_method' => 'bank_transfer', 'status' => 'pending', 'paid_at' => null]);
        $this->actingAs($this->bendahara)->get($this->detail($this->budi))->assertOk()
            ->assertSee('Menunggu pembayaran')->assertDontSee('Menunggu verifikasi')
            ->assertViewHas('summary', fn ($s) => (int) $s->bill_count === 1);
    }

    public function test_empty_list_page_parameter_defaults_to_first_page(): void
    {
        $this->actingAs($this->bendahara)->get($this->detail($this->budi, ['list_page' => '']))->assertOk()
            ->assertViewHas('listQuery', ['page' => 1]);
    }

    public static function invalidFilters(): array
    {
        return [
            'bulan 13' => [['period' => '2026-13'], 'period'],
            'format tahun' => [['period' => 'November 2026'], 'period'],
            'periode array' => [['period' => ['2026-10']], 'period'],
            'pencarian array' => [['search' => ['Budi']], 'search'],
            'pencarian panjang' => [['search' => str_repeat('x', 121)], 'search'],
            'pencarian angka saja' => [['search' => '4548677'], 'search'],
            'halaman negatif' => [['page' => -1], 'page'],
            'halaman terlalu besar' => [['page' => '9223372036854775807'], 'page'],
            'halaman daftar tidak valid' => [['list_page' => 'abc'], 'list_page'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_rejected_without_database_error(array $filters, string $field): void
    {
        $this->actingAs($this->bendahara)->from($this->index())->get($this->index($filters))
            ->assertRedirect($this->index())->assertSessionHasErrors($field);
        $this->from($this->detail($this->budi))->get($this->detail($this->budi, $filters))
            ->assertRedirect($this->detail($this->budi))->assertSessionHasErrors($field);
    }

    public function test_search_length_boundary_and_customer_code_remain_valid(): void
    {
        $this->bill($this->budi);
        $this->actingAs($this->bendahara)->get($this->index(['search' => str_repeat('x', 120)]))
            ->assertOk()->assertSessionHasNoErrors();
        $this->get($this->index(['search' => 'CUST-00002']))->assertOk()
            ->assertViewHas('customers', fn ($rows) => $rows->total() === 1);
    }

    public function test_invalid_search_redirects_to_clean_url_and_displays_error_without_loop(): void
    {
        foreach (['4548677' => 'Pencarian tidak boleh hanya angka.', str_repeat('x', 121) => 'Pencarian maksimal 120 karakter.'] as $search => $message) {
            $invalidUrl = $this->index(['search' => (string) $search]);
            $this->actingAs($this->bendahara)->from($invalidUrl)->get($invalidUrl)
                ->assertRedirect($this->index())->assertSessionHasErrors('search');
            $this->get($this->index())->assertOk()->assertSee($message)
                ->assertSee('value="'.e($search).'"', false);
        }
    }

    public function test_routes_require_login_bendahara_role_and_finance_permission(): void
    {
        $urls = [$this->index(), $this->detail($this->budi)];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        foreach (['petugas', 'masyarakat'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            foreach ($urls as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
        $role = Role::where('name', 'bendahara')->firstOrFail();
        $role->permissions()->where('name', 'finance.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission->id));
        foreach ($urls as $url) {
            $this->actingAs($this->bendahara)->get($url)->assertForbidden();
        }
    }

    public function test_unknown_or_non_customer_detail_is_not_found(): void
    {
        $this->actingAs($this->bendahara)->get($this->detail($this->bendahara))->assertNotFound();
        $this->get(route('bendahara.rekap.tunggakan.show', ['customer' => 99999]))->assertNotFound();
    }

    public function test_reading_list_and_detail_never_changes_bills_or_payments(): void
    {
        $bill = $this->bill($this->budi);
        Payment::create(['water_bill_id' => $bill->id, 'user_id' => $this->budi->id, 'amount' => $bill->total_amount,
            'payment_method' => 'transfer', 'status' => 'pending', 'paid_at' => now()]);
        $beforeBills = DB::table('water_bills')->orderBy('id')->get()->toJson();
        $beforePayments = DB::table('payments')->orderBy('id')->get()->toJson();
        $this->actingAs($this->bendahara)->get($this->index())->assertOk();
        $this->get($this->detail($this->budi))->assertOk();
        $this->assertSame($beforeBills, DB::table('water_bills')->orderBy('id')->get()->toJson());
        $this->assertSame($beforePayments, DB::table('payments')->orderBy('id')->get()->toJson());
    }

    public function test_rekap_has_entry_to_arrears_and_no_write_routes_are_added(): void
    {
        $this->actingAs($this->bendahara)->get(route('bendahara.rekap.index'))->assertOk()->assertSee($this->index());
        $this->post($this->index())->assertStatus(405);
        $this->patch($this->detail($this->budi))->assertStatus(405);
        $this->delete($this->detail($this->budi))->assertStatus(405);
    }
}
