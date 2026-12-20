<?php

namespace Tests\Browser;

use App\Models\Payment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WaterBill;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

/**
 * Tujuh TC inti Jira PBI-22, satu metode untuk setiap TC-01 sampai TC-07.
 * Partisi: tagihan menunggak, lunas, soft delete, filter cocok/tidak cocok,
 * pembayaran pending/verified, tamu, role salah, dan Bendahara tanpa izin.
 * Batas tanggal menggunakan T = hari pengujian Asia/Jakarta: T-1 masuk,
 * T dan T+1 tidak masuk, untuk status unpaid maupun overdue.
 * Fixture dibuat ulang di DB Dusk per TC; operasi Read dilakukan lewat UI.
 * Transisi pembayaran TC-06 disiapkan di fixture, bukan menguji PBI pembayaran.
 */
#[Group('PBI-22')]
class TunggakanPelangganTest extends TeamDuskTestCase
{
    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = CarbonImmutable::today('Asia/Jakarta');
    }

    private function bill(User $customer, array $attributes = []): WaterBill
    {
        return WaterBill::create(array_replace([
            'user_id' => $customer->id, 'billing_period' => '2026-10',
            'previous_reading' => '100.00', 'current_reading' => '120.00', 'usage_m3' => '20.00',
            'rate_per_m3' => '5000.00', 'admin_fee' => '0.00', 'total_amount' => '100000.00',
            'due_date' => $this->today->subDay()->toDateString(), 'year' => 2026, 'status' => 'unpaid',
        ], $attributes));
    }

    /** Data contoh Jira; tanggal jatuh tempo disesuaikan terhadap T agar stabil. */
    private function exampleBills(): array
    {
        $september = $this->bill($this->budi, [
            'billing_period' => '2026-09', 'due_date' => $this->today->subDays(60)->toDateString(),
        ]);
        $october = $this->bill($this->budi, [
            'status' => 'overdue', 'total_amount' => '125000.00', 'due_date' => $this->today->subDays(30)->toDateString(),
        ]);
        $paid = $this->bill($this->budi, ['billing_period' => '2026-08', 'status' => 'paid', 'total_amount' => '90000.00']);
        $deleted = $this->bill($this->budi, ['billing_period' => '2026-07', 'total_amount' => '50000.00']);
        $deleted->delete();
        $this->bill($this->rina, ['billing_period' => '2026-11', 'total_amount' => '75000.00', 'due_date' => $this->today->toDateString()]);
        $this->bill($this->rina, ['billing_period' => '2026-12', 'total_amount' => '80000.00', 'due_date' => $this->today->addDay()->toDateString()]);

        return compact('september', 'october', 'paid', 'deleted');
    }

    private function indexUrl(): string
    {
        return '/bendahara/rekap/tunggakan';
    }

    private function detailUrl(): string
    {
        return $this->indexUrl().'/'.$this->budi->id;
    }

    private function budiRow(): string
    {
        return '[dusk="arrears-customers"] tbody tr:has([dusk="arrears-detail-'.$this->budi->id.'"])';
    }

    private function assertSummary(Browser $browser, int $customers, int $bills, string $amount): void
    {
        $browser->assertSeeIn('@arrears-customer-count', (string) $customers)
            ->assertSeeIn('@arrears-bill-count', (string) $bills)->assertSeeIn('@arrears-total', $amount);
    }

    private function databaseSnapshot(): array
    {
        return [
            DB::table('water_bills')->orderBy('id')->get()->toJson(),
            DB::table('payments')->orderBy('id')->get()->toJson(),
        ];
    }

    public function test_tc01_daftar_pelanggan_dikelompokkan_dan_total_tunggakan_benar(): void
    {
        $bills = $this->exampleBills();
        $before = $this->databaseSnapshot();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->clickLink('Rekap')->clickLink('Tunggakan')
                ->waitForLocation($this->indexUrl())->waitForText('Daftar Tunggakan Pelanggan')
                ->assertElementsCount('[dusk="arrears-customers"] tbody tr', 1)
                ->assertSeeIn($this->budiRow(), 'Budi Santoso')->assertSeeIn($this->budiRow(), 'CUST-00002')
                ->assertSeeIn($this->budiRow().' td:nth-child(2)', '2')
                ->assertSeeIn($this->budiRow().' td:nth-child(3)', $this->today->subDays(60)->format('d/m/Y'))
                ->assertSeeIn($this->budiRow(), 'Rp 225.000,00')->assertDontSeeIn('@arrears-customers', 'Rina Marlina');
            $this->assertSummary($browser, 1, 2, 'Rp 225.000,00');
            $this->evidence($browser, 'PBI-22-TC01-daftar');
        });
        $this->assertDatabaseHas('water_bills', ['id' => $bills['paid']->id, 'status' => 'paid']);
        $this->assertSoftDeleted('water_bills', ['id' => $bills['deleted']->id]);
        $this->assertSame($before, $this->databaseSnapshot(), 'Membaca daftar tidak boleh mengubah tagihan atau pembayaran.');
    }

    public function test_tc02_batas_jatuh_tempo_kemarin_hari_ini_dan_besok(): void
    {
        $this->bill($this->budi);
        foreach (['unpaid', 'overdue'] as $status) {
            $this->bill($this->rina, ['status' => $status, 'due_date' => $this->today->toDateString()]);
            $this->bill($this->rina, ['status' => $status, 'due_date' => $this->today->addDay()->toDateString()]);
        }
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())->waitForText('Daftar Tunggakan Pelanggan')
                ->assertSee($this->today->locale('id')->translatedFormat('d F Y'))
                ->assertElementsCount('[dusk="arrears-customers"] tbody tr', 1)
                ->assertSeeIn('@arrears-customers', 'Budi Santoso')->assertDontSeeIn('@arrears-customers', 'Rina Marlina');
            $this->assertSummary($browser, 1, 1, 'Rp 100.000,00');
            $browser->click('@arrears-detail-'.$this->budi->id)->waitForText('Rincian Tunggakan Pelanggan')
                ->assertElementsCount('[dusk="arrears-bills"] tbody tr', 1)
                ->assertSeeIn('@arrears-bills', $this->today->subDay()->format('d/m/Y'));
            $this->evidence($browser, 'PBI-22-TC02-batas-tanggal');
        });
    }

    public function test_tc03_pencarian_nama_id_filter_periode_dan_reset(): void
    {
        $this->exampleBills();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())
                ->type('search', 'Budi')->press('Filter')->waitForLocation($this->indexUrl())
                ->assertInputValue('search', 'Budi')->assertSeeIn('@arrears-customers', 'Budi Santoso');
            $this->assertSummary($browser, 1, 2, 'Rp 225.000,00');
            $browser->type('search', 'CUST-00002')->type('period', '2026-10')->press('Filter')
                ->waitForLocation($this->indexUrl())->assertInputValue('search', 'CUST-00002')->assertInputValue('period', '2026-10')
                ->assertElementsCount('[dusk="arrears-customers"] tbody tr', 1)
                ->assertSeeIn($this->budiRow().' td:nth-child(2)', '1')->assertSeeIn($this->budiRow(), 'Rp 125.000,00')
                ->assertSeeIn($this->budiRow().' td:nth-child(3)', $this->today->subDays(30)->format('d/m/Y'));
            $this->assertSummary($browser, 1, 1, 'Rp 125.000,00');
            $this->evidence($browser, 'PBI-22-TC03-filter');
            $browser->click('@arrears-reset')->waitForLocation($this->indexUrl())
                ->assertInputValue('search', '')->assertInputValue('period', '')
                ->assertQueryStringMissing('search')->assertQueryStringMissing('period');
            $this->assertSummary($browser, 1, 2, 'Rp 225.000,00');
            $this->evidence($browser, 'PBI-22-TC03-reset');
            $browser->type('search', '4548677')->press('Filter')
                ->assertSeeIn('@arrears-search-error', 'Pencarian tidak boleh hanya angka.')
                ->assertQueryStringMissing('search');
            $this->evidence($browser, 'PBI-22-TC03-angka-ditolak');
            $browser->type('search', str_repeat('x', 121))->press('Filter')
                ->assertSeeIn('@arrears-search-error', 'Pencarian maksimal 120 karakter.')
                ->assertQueryStringMissing('search');
            $this->evidence($browser, 'PBI-22-TC03-121-karakter');
            $browser->type('search', str_repeat('x', 120))->press('Filter')
                ->waitForText('Tidak ada tunggakan yang sesuai dengan pencarian.')
                ->assertQueryStringHas('search', str_repeat('x', 120))
                ->assertMissing('@arrears-search-error');
            // Akses URL langsung melewati JavaScript; server wajib tetap menolak.
            foreach (['4548677' => 'Pencarian tidak boleh hanya angka.', str_repeat('x', 121) => 'Pencarian maksimal 120 karakter.'] as $search => $message) {
                $browser->visit($this->indexUrl().'?search='.rawurlencode((string) $search))
                    ->waitForLocation($this->indexUrl())->assertQueryStringMissing('search')
                    ->assertSeeIn('@arrears-search-error', $message)->assertInputValue('search', (string) $search);
                $this->assertHttpStatus($browser, 200);
            }
            $browser->type('search', 'CUST-00002')->press('Filter')->waitForText('Budi Santoso')
                ->assertMissing('@arrears-search-error');
        });
    }

    public function test_tc04_rincian_hanya_pelanggan_terpilih_dan_filter_tetap_saat_kembali(): void
    {
        $this->exampleBills();
        $this->bill($this->rina, ['billing_period' => '2026-06', 'total_amount' => '75000.00']);
        $before = $this->databaseSnapshot();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())->click('@arrears-detail-'.$this->budi->id)
                ->waitForLocation($this->detailUrl())->waitForText('Rincian Tunggakan Pelanggan')
                ->assertSee('Budi Santoso')->assertSee('CUST-00002')->assertDontSee('Rina Marlina')
                ->assertElementsCount('[dusk="arrears-bills"] tbody tr', 2)
                ->assertSeeIn('@arrears-bills', '2026-09')->assertSeeIn('@arrears-bills', '2026-10')
                ->assertDontSeeIn('@arrears-bills', '2026-08')->assertDontSeeIn('@arrears-bills', '2026-07')
                ->assertDontSeeIn('@arrears-bills', '2026-06')
                ->assertSeeIn('@arrears-bill-count', '2')->assertSeeIn('@arrears-total', 'Rp 225.000,00');
            $this->evidence($browser, 'PBI-22-TC04-rincian');
            $browser->click('@arrears-back')->waitForLocation($this->indexUrl())
                ->type('search', 'CUST-00002')->type('period', '2026-10')->press('Filter')
                ->waitForLocation($this->indexUrl())->click('@arrears-detail-'.$this->budi->id)
                ->waitForLocation($this->detailUrl())->assertElementsCount('[dusk="arrears-bills"] tbody tr', 1)
                ->assertSeeIn('@arrears-bills', '2026-10')->assertDontSeeIn('@arrears-bills', '2026-09')
                ->assertSeeIn('@arrears-bill-count', '1')->assertSeeIn('@arrears-total', 'Rp 125.000,00')
                ->click('@arrears-back')->waitForLocation($this->indexUrl())
                ->assertInputValue('search', 'CUST-00002')->assertInputValue('period', '2026-10')
                ->assertQueryStringHas('search', 'CUST-00002')->assertQueryStringHas('period', '2026-10');
            $this->assertSummary($browser, 1, 1, 'Rp 125.000,00');
            $this->evidence($browser, 'PBI-22-TC04-kembali');
        });
        $this->assertSame($before, $this->databaseSnapshot(), 'Membaca rincian tidak boleh mengubah tagihan atau pembayaran.');
    }

    public function test_tc05_tanpa_tunggakan_dan_pencarian_tidak_ditemukan(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())
                ->waitForText('Tidak ada pelanggan yang memiliki tunggakan.');
            $this->assertSummary($browser, 0, 0, 'Rp 0,00');
            $this->assertHttpStatus($browser, 200);
            $this->assertDatabaseCount('water_bills', 0);
            $this->evidence($browser, 'PBI-22-TC05-tanpa-tunggakan');

            $this->exampleBills();
            $browser->refresh()->waitForText('Budi Santoso')->type('search', 'Pelanggan Tidak Ada')->press('Filter')
                ->waitForText('Tidak ada tunggakan yang sesuai dengan pencarian.')->assertDontSeeIn('@arrears-customers', 'Budi Santoso');
            $this->assertSummary($browser, 0, 0, 'Rp 0,00');
            $this->assertHttpStatus($browser, 200);
            $this->evidence($browser, 'PBI-22-TC05-pencarian-kosong');
        });
    }

    public function test_tc06_pending_tetap_menunggak_dan_lunas_mengurangi_total(): void
    {
        $bills = $this->exampleBills();
        $payment = Payment::create(['water_bill_id' => $bills['october']->id, 'user_id' => $this->budi->id,
            'amount' => '125000.00', 'payment_method' => 'bank_transfer', 'status' => 'pending', 'paid_at' => now()]);
        $this->browse(function (Browser $browser) use ($bills, $payment) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())->waitForText('Daftar Tunggakan Pelanggan');
            $this->assertSummary($browser, 1, 2, 'Rp 225.000,00');
            $browser->click('@arrears-detail-'.$this->budi->id)->waitForText('Menunggu verifikasi')
                ->assertSeeIn('@arrears-bill-count', '2')->assertSeeIn('@arrears-total', 'Rp 225.000,00');
            $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending']);
            $this->assertDatabaseHas('water_bills', ['id' => $bills['october']->id, 'status' => 'overdue']);
            $this->evidence($browser, 'PBI-22-TC06-pending');

            // Transisi fixture sesuai Jira; alur verifikasi milik PBI pembayaran.
            DB::transaction(function () use ($bills, $payment) {
                $payment->update(['status' => 'verified', 'verified_by' => $this->bendahara->id, 'verified_at' => now()]);
                $bills['october']->update(['status' => 'paid']);
            });
            $browser->refresh()->waitForText('Rp 100.000,00')
                ->assertElementsCount('[dusk="arrears-bills"] tbody tr', 1)
                ->assertSeeIn('@arrears-bills', '2026-09')->assertDontSeeIn('@arrears-bills', '2026-10')
                ->assertSeeIn('@arrears-bill-count', '1')->assertSeeIn('@arrears-total', 'Rp 100.000,00')
                ->click('@arrears-back')->waitForLocation($this->indexUrl());
            $this->assertSummary($browser, 1, 1, 'Rp 100.000,00');
            $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'verified']);
            $this->assertDatabaseHas('water_bills', ['id' => $bills['october']->id, 'status' => 'paid']);
            $this->assertDatabaseHas('water_bills', ['id' => $bills['september']->id, 'status' => 'unpaid']);
            $this->evidence($browser, 'PBI-22-TC06-setelah-lunas');
        });
    }

    public function test_tc07_hak_akses_daftar_dan_rincian_diperiksa_server(): void
    {
        $this->exampleBills();
        $urls = [$this->indexUrl(), $this->detailUrl()];
        $this->browse(function (Browser $browser) use ($urls) {
            $browser->visit('/login')->deleteAllCookies();
            foreach ($urls as $index => $url) {
                $browser->visit($url)->waitForLocation('/login')->assertPathIs('/login');
                $this->evidence($browser, 'PBI-22-TC07-tamu-'.$index);
            }
            $this->login($browser, $this->bendahara);
            foreach ($urls as $index => $url) {
                $browser->visit($url)->waitForText($index === 0 ? 'Daftar Tunggakan Pelanggan' : 'Rincian Tunggakan Pelanggan');
                $this->assertHttpStatus($browser, 200);
            }
            foreach (['petugas' => $this->petugas, 'masyarakat' => $this->budi] as $role => $user) {
                $this->login($browser, $user);
                foreach ($urls as $index => $url) {
                    $browser->visit($url)->assertSee('403')->assertDontSee('Rincian Tunggakan Pelanggan');
                    $this->assertHttpStatus($browser, 403);
                    $this->evidence($browser, 'PBI-22-TC07-'.$role.'-'.$index);
                }
            }
            $this->login($browser, $this->bendahara);
            $finance = Permission::where('name', 'finance.manage')->firstOrFail();
            $role = Role::where('name', 'bendahara')->firstOrFail();
            $role->permissions()->detach($finance->id);
            $this->assertDatabaseMissing('permission_role', ['role_id' => $role->id, 'permission_id' => $finance->id]);
            foreach ($urls as $index => $url) {
                $browser->visit($url)->assertSee('403')->assertDontSee('Budi Santoso');
                $this->assertHttpStatus($browser, 403);
                $this->evidence($browser, 'PBI-22-TC07-tanpa-izin-'.$index);
            }
        });
    }
}
