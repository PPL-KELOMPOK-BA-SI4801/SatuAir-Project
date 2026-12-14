<?php

namespace Tests\Browser;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WaterBill;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

/**
 * Tujuh TC inti Jira PBI-24 (fitur PBI-23 Rekap Pendapatan dan Pengeluaran
 * Berdasarkan Periode), satu metode untuk setiap TC-01 sampai TC-07.
 *
 * Fixture dibuat ulang di DB Dusk per TC:
 * - Pendapatan = pembayaran berstatus verified (tanggal = paid_at).
 *   Pembayaran pending sengaja dibuat untuk memastikan tidak ikut dihitung.
 * - Pengeluaran = data tabel expenses.
 * Total seluruh periode: pendapatan Rp 420.000, pengeluaran Rp 2.550.000,
 * selisih -Rp 2.130.000, 7 transaksi.
 * Fitur ini hanya membaca data, jadi isi tabel payments dan expenses
 * dibandingkan sebelum dan sesudah pengujian.
 */
#[Group('PBI-24')]
class RekapKeuanganTest extends TeamDuskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // PBI-23 memakai akun Bendahara sesuai data aplikasi.
        $this->bendahara->update(['email' => 'bendahara@gmail.com']);
    }

    private function indexUrl(): string
    {
        return '/bendahara/rekap';
    }

    private function bill(User $customer, string $period, string $amount): WaterBill
    {
        return WaterBill::create([
            'user_id' => $customer->id, 'billing_period' => $period,
            'previous_reading' => '100.00', 'current_reading' => '120.00', 'usage_m3' => '20.00',
            'rate_per_m3' => '5000.00', 'admin_fee' => '2500.00', 'total_amount' => $amount,
            'due_date' => $period.'-20', 'year' => (int) substr($period, 0, 4), 'status' => 'paid',
        ]);
    }

    private function payment(User $customer, string $period, string $amount, string $paidAt, string $status = 'verified'): Payment
    {
        $bill = $this->bill($customer, $period, $amount);
        if ($status !== 'verified') $bill->update(['status' => 'unpaid']);

        return Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $customer->id, 'amount' => $amount,
            'payment_method' => 'bank_transfer', 'status' => $status, 'paid_at' => $paidAt.' 10:00:00',
            'verified_by' => $status === 'verified' ? $this->bendahara->id : null,
            'verified_at' => $status === 'verified' ? $paidAt.' 15:00:00' : null,
        ]);
    }

    /** Data contoh: empat pendapatan terverifikasi, satu pending, tiga pengeluaran. */
    private function exampleTransactions(): void
    {
        $this->payment($this->budi, '2026-06', '117500.00', '2026-06-14');
        $this->payment($this->rina, '2026-06', '97500.00', '2026-06-14');
        $this->payment($this->budi, '2026-08', '107500.00', '2026-08-14');
        $this->payment($this->rina, '2025-06', '97500.00', '2025-06-14');
        // Belum diverifikasi: tidak boleh masuk rekap pendapatan.
        $this->payment($this->rina, '2026-08', '102500.00', '2026-08-15', 'pending');

        foreach ([
            ['2026-06-11', 'Penggantian filter pasir Dusun I', '800000.00'],
            ['2026-08-18', 'Honor petugas pencatat meter', '500000.00'],
            ['2025-08-12', 'Perbaikan pompa air sumur dalam', '1250000.00'],
        ] as [$date, $description, $amount]) {
            Expense::create(['expense_date' => $date, 'description' => $description,
                'amount' => $amount, 'created_by' => $this->bendahara->id]);
        }
    }

    private function assertRekap(Browser $browser, string $label, string $pendapatan, string $pengeluaran, string $selisih, int $jumlah): void
    {
        $browser->assertSeeIn('[data-testid="periode-label"]', $label)
            ->assertSeeIn('[data-testid="total-pendapatan"]', $pendapatan)
            ->assertSeeIn('[data-testid="total-pengeluaran"]', $pengeluaran)
            ->assertSeeIn('[data-testid="selisih"]', $selisih)
            ->assertSeeIn('[data-testid="jumlah-transaksi"]', $jumlah.' transaksi pada periode ini');
        if ($jumlah > 0) $browser->assertElementsCount('[data-testid="rekap-transaksi"] tbody tr', $jumlah);
    }

    /** Buka halaman bersih, isi filter yang diberikan, lalu tekan Cari. */
    private function cari(Browser $browser, ?string $tanggal = null, ?string $bulan = null, ?string $tahun = null): Browser
    {
        $browser->visit($this->indexUrl())->waitForText('Filter Periode');
        if ($tanggal !== null) $browser->type('tanggal', $tanggal);
        if ($bulan !== null) $browser->select('bulan', $bulan);
        if ($tahun !== null) $browser->select('tahun', $tahun);

        return $browser->press('Cari')->waitForText('Daftar Transaksi');
    }

    private function databaseSnapshot(): array
    {
        return [
            DB::table('payments')->orderBy('id')->get()->toJson(),
            DB::table('expenses')->orderBy('id')->get()->toJson(),
        ];
    }

    public function test_tc01_melihat_rekap_dengan_data_transaksi(): void
    {
        $this->exampleTransactions();
        $before = $this->databaseSnapshot();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->clickLink('Rekap')
                ->waitForLocation($this->indexUrl())->waitForText('Rekap Keuangan')
                ->assertSee('Total Pendapatan')->assertSee('Total Pengeluaran')->assertSee('Selisih');
            $this->assertRekap($browser, 'Semua periode', 'Rp 420.000', 'Rp 2.550.000', '-Rp 2.130.000', 7);
            $browser->assertSeeIn('[data-testid="rekap-transaksi"]', 'Penggantian filter pasir Dusun I')
                ->assertSeeIn('[data-testid="rekap-transaksi"]', 'Budi Santoso (CUST-00002)')
                ->assertSeeIn('[data-testid="rekap-transaksi"]', 'Pendapatan')
                ->assertSeeIn('[data-testid="rekap-transaksi"]', 'Pengeluaran')
                // Pembayaran pending Rp 102.500 tidak ikut dihitung.
                ->assertDontSeeIn('[data-testid="rekap-transaksi"]', 'Rp 102.500');
            $this->evidence($browser, 'PBI-24-TC01-rekap-semua-periode');
        });
        $this->assertSame($before, $this->databaseSnapshot(), 'Melihat rekap tidak boleh mengubah data transaksi.');
    }

    public function test_tc02_rekap_tanpa_data_transaksi(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit($this->indexUrl())
                ->waitForText('Data transaksi belum tersedia')
                ->assertMissing('[data-testid="rekap-transaksi"]');
            $this->assertRekap($browser, 'Semua periode', 'Rp 0', 'Rp 0', 'Rp 0', 0);
            $this->assertHttpStatus($browser, 200);
            $this->evidence($browser, 'PBI-24-TC02-tanpa-transaksi');
        });
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_tc03_filter_tanggal_bulan_tahun_dan_kombinasinya(): void
    {
        $this->exampleTransactions();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara);

            // Tanggal saja: dua pembayaran pada 14 Juni 2026.
            $this->cari($browser, tanggal: '2026-06-14')
                ->assertQueryStringHas('tanggal', '2026-06-14')->assertInputValue('tanggal', '2026-06-14');
            $this->assertRekap($browser, '14 Juni 2026', 'Rp 215.000', 'Rp 0', 'Rp 215.000', 2);
            $this->evidence($browser, 'PBI-24-TC03-tanggal-saja');

            // Bulan saja: Juni di semua tahun (2025 dan 2026).
            $this->cari($browser, bulan: '6')->assertSelected('bulan', '6');
            $this->assertRekap($browser, 'Bulan Juni (semua tahun)', 'Rp 312.500', 'Rp 800.000', '-Rp 487.500', 4);
            $browser->assertSeeIn('[data-testid="rekap-transaksi"]', '14/06/2025');
            $this->evidence($browser, 'PBI-24-TC03-bulan-saja');

            // Tahun saja.
            $this->cari($browser, tahun: '2025')->assertSelected('tahun', '2025');
            $this->assertRekap($browser, 'Tahun 2025', 'Rp 97.500', 'Rp 1.250.000', '-Rp 1.152.500', 2);
            $browser->assertDontSeeIn('[data-testid="rekap-transaksi"]', 'Honor petugas pencatat meter');
            $this->evidence($browser, 'PBI-24-TC03-tahun-saja');

            // Bulan dan tahun.
            $this->cari($browser, bulan: '6', tahun: '2026');
            $this->assertRekap($browser, 'Juni 2026', 'Rp 215.000', 'Rp 800.000', '-Rp 585.000', 3);
            $browser->assertDontSeeIn('[data-testid="rekap-transaksi"]', '14/06/2025');
            $this->evidence($browser, 'PBI-24-TC03-bulan-tahun');

            // Ketiganya: tanggal, bulan, dan tahun yang saling cocok.
            $this->cari($browser, tanggal: '2026-06-11', bulan: '6', tahun: '2026')
                ->assertDontSee('Tanggal yang dipilih tidak berada');
            $this->assertRekap($browser, '11 Juni 2026', 'Rp 0', 'Rp 800.000', '-Rp 800.000', 1);
            $browser->assertSeeIn('[data-testid="rekap-transaksi"]', 'Penggantian filter pasir Dusun I');
            $this->evidence($browser, 'PBI-24-TC03-tanggal-bulan-tahun');
        });
    }

    public function test_tc04_hasil_filter_periode_tidak_ditemukan(): void
    {
        $this->exampleTransactions();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara);
            $this->cari($browser, bulan: '12', tahun: '2025')
                ->assertSee('Transaksi pada periode yang dipilih tidak ditemukan')
                ->assertMissing('[data-testid="rekap-transaksi"]');
            $this->assertRekap($browser, 'Desember 2025', 'Rp 0', 'Rp 0', 'Rp 0', 0);
            $this->assertHttpStatus($browser, 200);
            $this->evidence($browser, 'PBI-24-TC04-tidak-ditemukan');
        });
    }

    public function test_tc05_reset_filter_kembali_ke_kondisi_awal(): void
    {
        $this->exampleTransactions();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara);
            $this->cari($browser, bulan: '6', tahun: '2026');
            $this->assertRekap($browser, 'Juni 2026', 'Rp 215.000', 'Rp 800.000', '-Rp 585.000', 3);
            $this->evidence($browser, 'PBI-24-TC05-sebelum-reset');

            $browser->clickLink('Reset')->waitForLocation($this->indexUrl())
                ->assertQueryStringMissing('bulan')->assertQueryStringMissing('tahun')->assertQueryStringMissing('tanggal')
                ->assertInputValue('tanggal', '')->assertSelected('bulan', '')->assertSelected('tahun', '');
            $this->assertRekap($browser, 'Semua periode', 'Rp 420.000', 'Rp 2.550.000', '-Rp 2.130.000', 7);
            $this->evidence($browser, 'PBI-24-TC05-setelah-reset');
        });
    }

    public function test_tc06_akses_tanpa_hak_ditolak_server(): void
    {
        $this->exampleTransactions();
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')->deleteAllCookies()
                ->visit($this->indexUrl())->waitForLocation('/login')->assertPathIs('/login');
            $this->evidence($browser, 'PBI-24-TC06-tamu');

            foreach (['petugas' => $this->petugas, 'masyarakat' => $this->budi] as $role => $user) {
                $this->login($browser, $user)->visit($this->indexUrl())
                    ->assertSee('403')->assertDontSee('Total Pendapatan');
                $this->assertHttpStatus($browser, 403);
                $this->evidence($browser, 'PBI-24-TC06-'.$role);
            }

            // Bendahara yang izin finance.manage-nya dicabut juga ditolak.
            $this->login($browser, $this->bendahara);
            $finance = Permission::where('name', 'finance.manage')->firstOrFail();
            $role = Role::where('name', 'bendahara')->firstOrFail();
            $role->permissions()->detach($finance->id);
            $this->assertDatabaseMissing('permission_role', ['role_id' => $role->id, 'permission_id' => $finance->id]);
            $browser->visit($this->indexUrl())->assertSee('403')->assertDontSee('Total Pendapatan');
            $this->assertHttpStatus($browser, 403);
            $this->evidence($browser, 'PBI-24-TC06-tanpa-izin');
        });
    }

    public function test_tc07_filter_tidak_valid_ditolak(): void
    {
        $this->exampleTransactions();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara);

            // Kombinasi bertentangan lewat form: tanggal Juni tetapi bulan Agustus.
            $this->cari($browser, tanggal: '2026-06-11', bulan: '8')
                ->assertPathIs($this->indexUrl())->assertQueryStringMissing('bulan')
                ->assertSeeIn('[data-testid="filter-error"]', 'Tanggal yang dipilih tidak berada pada bulan yang dipilih.');
            // Filter tidak diproses: rekap tetap kondisi awal, isian dikembalikan untuk diperbaiki.
            $this->assertRekap($browser, 'Semua periode', 'Rp 420.000', 'Rp 2.550.000', '-Rp 2.130.000', 7);
            $browser->assertInputValue('tanggal', '2026-06-11')->assertSelected('bulan', '8');
            $this->evidence($browser, 'PBI-24-TC07-kombinasi-bertentangan');

            // Nilai di luar pilihan lewat URL langsung.
            $browser->visit($this->indexUrl().'?bulan=13&tahun=2026')->waitForText('Filter Periode')
                ->assertSeeIn('[data-testid="filter-error"]', 'Bulan harus antara 1 sampai 12.');
            $this->assertRekap($browser, 'Semua periode', 'Rp 420.000', 'Rp 2.550.000', '-Rp 2.130.000', 7);
            $this->evidence($browser, 'PBI-24-TC07-bulan-tidak-valid');

            $browser->visit($this->indexUrl().'?tanggal=2026-13-45')->waitForText('Filter Periode')
                ->assertSeeIn('[data-testid="filter-error"]', 'Format tanggal tidak valid.');
            $this->evidence($browser, 'PBI-24-TC07-tanggal-tidak-valid');
        });
    }
}
