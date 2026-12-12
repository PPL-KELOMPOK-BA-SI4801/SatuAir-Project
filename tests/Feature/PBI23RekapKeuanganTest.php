<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PBI-23 Rekap Pendapatan dan Pengeluaran Berdasarkan Periode.
 * ID pengujian mengikuti dokumen PBI (TC, NT, ET).
 */
class PBI23RekapKeuanganTest extends TestCase
{
    use RefreshDatabase;

    private function bendahara(): User
    {
        return User::where('role', 'bendahara')->firstOrFail();
    }

    // TC-01 / NT-01: rekap tampil dengan data transaksi
    public function test_tc01_bendahara_melihat_rekap_dengan_data_transaksi(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->actingAs($this->bendahara())->get(route('bendahara.rekap.index'));

        $response->assertOk()
            ->assertSee('Total Pendapatan')
            ->assertSee('Total Pengeluaran')
            ->assertSee('Selisih')
            ->assertSee('Daftar Transaksi')
            ->assertSee('Semua periode')
            ->assertSee('Pembelian kaporit untuk bak penampung');
    }

    // NT-02, NT-03, NT-04: total pendapatan, pengeluaran, dan selisih dihitung benar
    public function test_nt02_nt04_perhitungan_total_dan_selisih_benar(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Agustus 2026: pendapatan Rina 102.500 + Budi 107.500 = 210.000, pengeluaran 500.000
        $response = $this->actingAs($this->bendahara())
            ->get(route('bendahara.rekap.index', ['bulan' => 8, 'tahun' => 2026]));

        $response->assertOk()
            ->assertSee('Agustus 2026')
            ->assertSeeInOrder(['total-pendapatan', 'Rp 210.000'], false)
            ->assertSeeInOrder(['total-pengeluaran', 'Rp 500.000'], false)
            ->assertSeeInOrder(['selisih', '-Rp 290.000'], false);
    }

    // TC-02 / ET-01: belum ada transaksi sama sekali
    public function test_tc02_rekap_tanpa_data_transaksi(): void
    {
        $this->seed(AccessControlSeeder::class);
        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index'))
            ->assertOk()
            ->assertSee('Data transaksi belum tersedia')
            ->assertSeeInOrder(['total-pendapatan', 'Rp 0'], false);
    }

    // TC-03 / NT-05: filter berdasarkan tanggal, bulan, dan tahun
    public function test_tc03_filter_rekap_berdasarkan_periode(): void
    {
        $this->seed(DatabaseSeeder::class);
        $bendahara = $this->bendahara();

        // Filter tanggal: hanya pengeluaran 2026-06-11
        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['tanggal' => '2026-06-11']))
            ->assertOk()
            ->assertSee('11 Juni 2026')
            ->assertSee('Penggantian filter pasir Dusun I')
            ->assertDontSee('Honor petugas pencatat meter');

        // Filter tahun 2025: transaksi 2026 tidak ikut
        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['tahun' => 2025]))
            ->assertOk()
            ->assertSee('Tahun 2025')
            ->assertSee('Perbaikan pompa air sumur dalam')
            ->assertDontSee('Honor petugas pencatat meter');
    }

    // TC-04 / ET-02: periode tanpa transaksi
    public function test_tc04_filter_periode_tidak_ditemukan(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->actingAs($this->bendahara())->get(route('bendahara.rekap.index', ['tahun' => 2030]))
            ->assertOk()
            ->assertSee('Transaksi pada periode yang dipilih tidak ditemukan');
    }

    // TC-05 / NT-06: reset kembali ke kondisi awal
    public function test_tc05_reset_filter(): void
    {
        $this->seed(DatabaseSeeder::class);
        $bendahara = $this->bendahara();

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['tahun' => 2025]))
            ->assertSee('href="' . route('bendahara.rekap.index') . '"', false);

        // Tombol Reset mengarah ke halaman tanpa parameter: semua transaksi kembali tampil
        // (28 pembayaran terverifikasi + 10 pengeluaran dari seeder)
        $this->actingAs($bendahara)->get(route('bendahara.rekap.index'))
            ->assertOk()
            ->assertSee('Semua periode')
            ->assertSee('38 transaksi pada periode ini');
    }

    // TC-06 / ET-03 / ET-04: akses tanpa login dan role tidak sesuai
    public function test_tc06_akses_tanpa_hak_ditolak(): void
    {
        $this->seed(AccessControlSeeder::class);

        $this->get(route('bendahara.rekap.index'))->assertRedirect(route('login'));

        $petugas = User::factory()->create(['role' => 'petugas']);
        $this->actingAs($petugas)->get(route('bendahara.rekap.index'))->assertForbidden();

        $warga = User::factory()->create(['role' => 'masyarakat']);
        $this->actingAs($warga)->get(route('bendahara.rekap.index'))->assertForbidden();
    }

    // TC-07 / ET-05: filter tidak valid
    public function test_tc07_filter_tidak_valid(): void
    {
        $this->seed(DatabaseSeeder::class);
        $bendahara = $this->bendahara();

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['bulan' => 13, 'tahun' => 2026]))
            ->assertRedirect(route('bendahara.rekap.index'))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['tanggal' => '2026-13-45']))
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['bulan' => 5]))
            ->assertSessionHasErrors('tahun');

        $this->actingAs($bendahara)->get(route('bendahara.rekap.index', ['tanggal' => '2026-05-20', 'tahun' => 2026]))
            ->assertSessionHasErrors('tanggal');

        // Pesan validasi tampil di halaman setelah redirect
        $this->actingAs($bendahara)
            ->followingRedirects()
            ->get(route('bendahara.rekap.index', ['bulan' => 13, 'tahun' => 2026]))
            ->assertSee('Bulan harus antara 1 sampai 12.');
    }

    // NFT-07 / E-05: gagal mengambil data tidak menyebabkan halaman error
    public function test_e05_kesalahan_database_menampilkan_pesan(): void
    {
        $this->seed(DatabaseSeeder::class);
        Schema::drop('expenses');

        $this->actingAs($this->bendahara())->get(route('bendahara.rekap.index'))
            ->assertOk()
            ->assertSee('Rekap keuangan belum dapat ditampilkan');
    }

    // Proses rekap hanya membaca data, tidak mengubah transaksi
    public function test_rekap_tidak_mengubah_data_transaksi(): void
    {
        $this->seed(DatabaseSeeder::class);
        $before = Expense::count();

        $this->actingAs($this->bendahara())->get(route('bendahara.rekap.index', ['tahun' => 2026]))->assertOk();

        $this->assertSame($before, Expense::count());
    }
}
