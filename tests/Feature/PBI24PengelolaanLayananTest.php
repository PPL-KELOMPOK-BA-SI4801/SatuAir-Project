<?php

namespace Tests\Feature;

use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\WaterMeter;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PBI-24 Pengelolaan Pemutusan dan Penyambungan Kembali Layanan.
 * ID pengujian mengikuti dokumen PBI (TC, NT, ET).
 */
class PBI24PengelolaanLayananTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function bendahara(): User
    {
        return User::where('role', 'bendahara')->firstOrFail();
    }

    private function meterRina(): WaterMeter
    {
        return WaterMeter::where('meter_number', 'MTR-CBD-001')->firstOrFail();
    }

    // TC-01 / NT-01: daftar pelanggan dan status layanan tampil
    public function test_tc01_melihat_daftar_pelanggan_dan_status_layanan(): void
    {
        $this->actingAs($this->bendahara())->get(route('bendahara.layanan.index'))
            ->assertOk()
            ->assertSee('Pengelolaan Layanan Pelanggan')
            ->assertSee('MTR-CBD-001')
            ->assertSee('MTR-CBD-002')
            ->assertSee('Putuskan Layanan');
    }

    // TC-02 / NT-02: pemutusan layanan pelanggan aktif
    public function test_tc02_pemutusan_layanan_pelanggan_aktif(): void
    {
        $meter = $this->meterRina();

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), [
                'action' => 'disconnect',
                'note' => 'Menunggak 3 bulan',
            ])
            ->assertRedirect(route('bendahara.layanan.index'))
            ->assertSessionHas('success');

        $meter->refresh();
        $this->assertSame('disconnected', $meter->service_status);
        $this->assertNotNull($meter->service_status_changed_at);
        $this->assertSame('Menunggak 3 bulan', $meter->service_status_note);
        $this->assertDatabaseHas('service_status_logs', [
            'water_meter_id' => $meter->id,
            'action' => 'disconnect',
            'from_status' => 'active',
            'to_status' => 'disconnected',
        ]);
    }

    // TC-03 / NT-03 / NT-05: penyambungan kembali dan status terbaru tampil
    public function test_tc03_penyambungan_kembali_pelanggan_terputus(): void
    {
        $meter = $this->meterRina();
        $meter->update(['service_status' => 'disconnected']);

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'reconnect'])
            ->assertSessionHas('success');

        $this->assertSame('active', $meter->fresh()->service_status);

        $this->actingAs($this->bendahara())->get(route('bendahara.layanan.index'))
            ->assertSeeInOrder(['total-aktif', '2'], false)
            ->assertSeeInOrder(['total-terputus', '0'], false);
    }

    // TC-04 / NT-04: batal konfirmasi tidak mengirim request, status tetap
    public function test_tc04_batal_konfirmasi_tidak_mengubah_status(): void
    {
        // Tombol Batal hanya menutup dialog di sisi browser (tidak ada request ke server).
        $response = $this->actingAs($this->bendahara())->get(route('bendahara.layanan.index'));
        $response->assertSee('Batal')->assertSee('x-on:click="tutup()"', false);

        $this->assertSame('active', $this->meterRina()->fresh()->service_status);
        $this->assertSame(0, ServiceStatusLog::count());
    }

    // TC-05 / ET-01: memutus pelanggan yang sudah terputus ditolak
    public function test_tc05_pemutusan_pelanggan_sudah_terputus_ditolak(): void
    {
        $meter = $this->meterRina();
        $meter->update(['service_status' => 'disconnected']);

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'disconnect'])
            ->assertSessionHas('warning', 'Layanan pelanggan Rina Marlina sudah dalam status terputus.');

        $this->assertSame(0, ServiceStatusLog::count());
    }

    // TC-06 / ET-02: menyambung pelanggan yang masih aktif ditolak
    public function test_tc06_penyambungan_pelanggan_aktif_ditolak(): void
    {
        $meter = $this->meterRina();

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'reconnect'])
            ->assertSessionHas('warning');

        $this->assertSame('active', $meter->fresh()->service_status);
        $this->assertSame(0, ServiceStatusLog::count());
    }

    // TC-07 / ET-04 / ET-05: akses tanpa login dan role tidak sesuai
    public function test_tc07_akses_tanpa_hak_ditolak(): void
    {
        $meter = $this->meterRina();

        $this->get(route('bendahara.layanan.index'))->assertRedirect(route('login'));

        $petugas = User::where('role', 'petugas')->firstOrFail();
        $this->actingAs($petugas)->get(route('bendahara.layanan.index'))->assertForbidden();
        $this->actingAs($petugas)->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'disconnect'])->assertForbidden();

        $warga = User::where('role', 'masyarakat')->firstOrFail();
        $this->actingAs($warga)->get(route('bendahara.layanan.index'))->assertForbidden();

        $this->assertSame('active', $meter->fresh()->service_status);
    }

    // TC-08 / ET-03: pelanggan tidak ditemukan (pencarian & id tidak ada)
    public function test_tc08_data_pelanggan_tidak_ditemukan(): void
    {
        $this->actingAs($this->bendahara())->get(route('bendahara.layanan.index', ['search' => 'Tidak Ada Orangnya']))
            ->assertOk()
            ->assertSee('Data pelanggan tidak ditemukan');

        $this->actingAs($this->bendahara())
            ->patch(route('bendahara.layanan.update', 99999), ['action' => 'disconnect'])
            ->assertRedirect(route('bendahara.layanan.index'))
            ->assertSessionHas('error', 'Data pelanggan tidak ditemukan.');
    }

    // TC-09 / ET-06: gagal simpan -> rollback, status tetap
    public function test_tc09_gagal_memperbarui_status_tidak_mengubah_data(): void
    {
        $meter = $this->meterRina();
        // Simulasi kegagalan database: tabel log hilang sehingga transaksi gagal
        Schema::drop('service_status_logs');

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'disconnect'])
            ->assertRedirect(route('bendahara.layanan.index'))
            ->assertSessionHas('error', 'Perubahan status layanan belum berhasil dilakukan. Silakan coba lagi.');

        $this->assertSame('active', $meter->fresh()->service_status);
        $this->assertNull($meter->fresh()->service_status_changed_at);
    }

    // Validasi input tindakan yang tidak dikenal
    public function test_tindakan_tidak_valid_ditolak(): void
    {
        $meter = $this->meterRina();

        $this->actingAs($this->bendahara())
            ->from(route('bendahara.layanan.index'))
            ->patch(route('bendahara.layanan.update', $meter->id), ['action' => 'hapus'])
            ->assertSessionHasErrors('action');

        $this->assertSame('active', $meter->fresh()->service_status);
    }

    // Filter status layanan
    public function test_filter_status_layanan(): void
    {
        $this->meterRina()->update(['service_status' => 'disconnected']);

        $this->actingAs($this->bendahara())->get(route('bendahara.layanan.index', ['status' => 'disconnected']))
            ->assertOk()
            ->assertSee('MTR-CBD-001')
            ->assertDontSee('MTR-CBD-002')
            ->assertSee('Sambungkan Kembali');
    }
}
