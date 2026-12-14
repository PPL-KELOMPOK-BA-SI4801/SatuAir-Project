<?php

namespace Tests\Browser;

use App\Models\WaterBill;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

#[Group('PBI-14')]
class ResidentBillDetailsTest extends TeamDuskTestCase
{
    private function bill($user, string $period, string $status): WaterBill
    {
        return WaterBill::create([
            'user_id' => $user->id,
            'billing_period' => $period,
            'previous_reading' => 100,
            'current_reading' => 125,
            'usage_m3' => 25,
            'rate_per_m3' => 5000,
            'admin_fee' => 2500,
            'total_amount' => 127500,
            'due_date' => now()->subDays(3)->toDateString(),
            'status' => $status,
            'year' => (int) substr($period, 0, 4),
        ]);
    }

    public function test_tagihan_lunas_muncul_di_daftar_dan_rincian(): void
    {
        $bill = $this->bill($this->rina, '2025-01', 'paid');
        $this->bill($this->budi, '2025-02', 'paid');

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills')
                ->assertSee('2025-01')->assertDontSee('2025-02')
                ->visit('/masyarakat/bills/'.$bill->id)
                ->assertSee('LUNAS')->assertSee('127.500')
                ->assertDontSee('Bayar Sekarang Secara Online');
            $this->evidence($browser, 'PBI-14-tagihan-lunas-rincian');
        });
    }

    public function test_masyarakat_tidak_bisa_membuka_tagihan_milik_warga_lain(): void
    {
        $otherBill = $this->bill($this->budi, '2025-02', 'unpaid');

        $this->browse(function (Browser $browser) use ($otherBill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills/'.$otherBill->id)
                ->assertSee('404');
            $this->assertHttpStatus($browser, 404);
            $this->evidence($browser, 'PBI-14-tagihan-warga-lain-ditolak');
        });
    }

    public function test_rincian_tagihan_belum_lunas_menampilkan_meter_tarif_dan_tombol_bayar(): void
    {
        $bill = $this->bill($this->rina, now()->format('Y-m'), 'unpaid');

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills')
                ->assertSee($bill->billing_period)
                ->visit('/masyarakat/bills/'.$bill->id)
                ->assertSee('RINCIAN ANGKA METERAN')->assertSee('100.00')
                ->assertSee('125.00')->assertSee('25.00')
                ->assertSee('Total Kewajiban Pembayaran')->assertSee('Bayar Sekarang Secara Online');
            $this->evidence($browser, 'PBI-14-rincian-tagihan-belum-lunas');
        });
    }

    public function test_daftar_tagihan_menampilkan_pesan_ketika_belum_ada_tagihan(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills')
                ->assertSee('Tidak ada data tagihan')
                ->assertSee('Tagihan air Anda akan muncul di sini');
            $this->evidence($browser, 'PBI-14-tanpa-tagihan');
        });
    }

    public function test_tagihan_yang_tidak_ditemukan_menghasilkan_404(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills/999999')->assertSee('404');
            $this->assertHttpStatus($browser, 404);
            $this->evidence($browser, 'PBI-14-tagihan-tidak-ditemukan');
        });
    }

    public function test_pembayaran_yang_belum_dikirim_menampilkan_lanjutkan_pembayaran(): void
    {
        $bill = $this->bill($this->rina, now()->format('Y-m'), 'unpaid');
        \App\Models\Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'qris', 'status' => 'pending',
        ]);

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills/'.$bill->id)
                ->assertSee('MENUNGGU PEMBAYARAN')->assertSee('Lanjutkan Pembayaran')
                ->assertDontSee('Bayar Sekarang Secara Online');
            $this->evidence($browser, 'PBI-14-pembayaran-belum-dikirim');
        });
    }

    public function test_pembayaran_yang_menunggu_konfirmasi_tidak_menawarkan_bayar_ulang(): void
    {
        $bill = $this->bill($this->rina, now()->format('Y-m'), 'unpaid');
        \App\Models\Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'qris',
            'status' => 'pending', 'paid_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills/'.$bill->id)
                ->assertSee('MENUNGGU KONFIRMASI')->assertSee('Menunggu Konfirmasi Bendahara')
                ->assertDontSee('Bayar Sekarang Secara Online');
            $this->evidence($browser, 'PBI-14-menunggu-konfirmasi');
        });
    }

    public function test_tagihan_ditolak_menampilkan_alasan_dan_statusnya(): void
    {
        $bill = $this->bill($this->rina, now()->format('Y-m'), 'unpaid');
        \App\Models\Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'bank_transfer',
            'status' => 'rejected', 'paid_at' => now(), 'notes' => 'Bukti transfer tidak terbaca',
        ]);

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->rina)->visit('/masyarakat/bills/'.$bill->id)
                ->assertSee('PEMBAYARAN DITOLAK')->assertSee('Bukti transfer tidak terbaca')
                ->assertSee('Bayar Sekarang Secara Online');
            $this->evidence($browser, 'PBI-14-pembayaran-ditolak');
        });
    }
}
