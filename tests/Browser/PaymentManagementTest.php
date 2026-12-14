<?php

namespace Tests\Browser;

use App\Models\{Payment, WaterBill, WaterMeter};
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

#[Group('PBI-13')]
class PaymentManagementTest extends TeamDuskTestCase
{
    private function bill($user, WaterMeter $meter, string $period, string $status = 'unpaid'): WaterBill
    {
        return WaterBill::create([
            'user_id' => $user->id,
            'water_meter_id' => $meter->id,
            'billing_period' => $period,
            'previous_reading' => 10,
            'current_reading' => 20,
            'usage_m3' => 10,
            'rate_per_m3' => 5000,
            'admin_fee' => 2500,
            'total_amount' => 52500,
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => $status,
            'year' => (int) substr($period, 0, 4),
        ]);
    }

    public function test_warga_baru_tanpa_meter_tetap_muncul_tanpa_nominal_tagihan(): void
    {
        $newResident = $this->account('Warga Baru', 'masyarakat', 'baru@example.test', 'CUST-00003');

        $this->browse(function (Browser $browser) use ($newResident) {
            $this->login($browser, $this->bendahara)
                ->visit('/bendahara/pembayaran')
                ->assertSee($newResident->name)
                ->assertSee('Belum ada meter/tagihan')
                ->assertSee('Belum terpasang');
            $this->evidence($browser, 'PBI-13-warga-tanpa-tagihan');
        });
    }

    public function test_konfirmasi_hanya_melunasi_pembayaran_pada_baris_yang_dipilih(): void
    {
        $rinaMeter = $this->meter(false, $this->rina);
        $budiMeter = $this->meter(false, $this->budi);
        $rinaBill = $this->bill($this->rina, $rinaMeter, now()->format('Y-m'));
        $budiBill = $this->bill($this->budi, $budiMeter, now()->format('Y-m'));
        $rinaPayment = Payment::create([
            'water_bill_id' => $rinaBill->id, 'user_id' => $this->rina->id,
            'amount' => $rinaBill->total_amount, 'payment_method' => 'qris',
            'status' => 'pending', 'paid_at' => now(),
        ]);
        $budiPayment = Payment::create([
            'water_bill_id' => $budiBill->id, 'user_id' => $this->budi->id,
            'amount' => $budiBill->total_amount, 'payment_method' => 'bank_transfer',
            'status' => 'pending', 'paid_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($rinaPayment, $rinaBill, $budiPayment, $budiBill) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran')
                ->click('form:has(input[name="payment_id"][value="'.$rinaPayment->id.'"]) button')
                ->waitForText('Pembayaran warga berhasil dikonfirmasi.');
            $this->assertDatabaseHas('payments', ['id' => $rinaPayment->id, 'status' => 'verified']);
            $this->assertDatabaseHas('water_bills', ['id' => $rinaBill->id, 'status' => 'paid']);
            $this->assertDatabaseHas('payments', ['id' => $budiPayment->id, 'status' => 'pending']);
            $this->assertDatabaseHas('water_bills', ['id' => $budiBill->id, 'status' => 'unpaid']);
            $this->evidence($browser, 'PBI-13-konfirmasi-per-warga');
        });
    }

    public function test_bendahara_dapat_menolak_transfer_dan_menyimpan_alasan(): void
    {
        $meter = $this->meter(false, $this->rina);
        $bill = $this->bill($this->rina, $meter, now()->format('Y-m'));
        $payment = Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'bank_transfer',
            'status' => 'pending', 'paid_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($payment, $bill) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran')
                ->click('summary')->type('textarea[name="rejection_reason"]', 'Nominal transfer tidak sesuai')
                ->press('Simpan Penolakan')->waitForText('Pembayaran ditolak dan alasan penolakan tersimpan.');
            $this->assertDatabaseHas('payments', [
                'id' => $payment->id, 'status' => 'rejected', 'notes' => 'Nominal transfer tidak sesuai',
            ]);
            $this->assertDatabaseHas('water_bills', ['id' => $bill->id, 'status' => 'unpaid']);
            $this->evidence($browser, 'PBI-13-transfer-ditolak');
        });
    }

    public function test_bendahara_dapat_mencatat_pembayaran_tunai(): void
    {
        $meter = $this->meter(false, $this->rina);
        $bill = $this->bill($this->rina, $meter, now()->format('Y-m'));

        $this->browse(function (Browser $browser) use ($bill) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran');
            $browser->script("document.querySelector('form:has(input[name=\"action\"][value=\"cash\"])').removeAttribute('onsubmit')");
            $browser->press('Catat Tunai')->waitForText('Pembayaran tunai berhasil dicatat dan tagihan ditandai lunas.');
            $this->assertDatabaseHas('payments', [
                'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
                'payment_method' => 'cash', 'status' => 'verified',
            ]);
            $this->assertDatabaseHas('water_bills', ['id' => $bill->id, 'status' => 'paid']);
            $this->evidence($browser, 'PBI-13-pembayaran-tunai');
        });
    }

    public function test_petugas_tidak_dapat_membuka_pengelolaan_pembayaran_bendahara(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->petugas)->visit('/bendahara/pembayaran')->assertSee('403');
            $this->assertHttpStatus($browser, 403);
            $this->evidence($browser, 'PBI-13-akses-petugas-ditolak');
        });
    }

    public function test_tagihan_lunas_tidak_menampilkan_tombol_pembayaran_ulang(): void
    {
        $meter = $this->meter(false, $this->rina);
        $bill = $this->bill($this->rina, $meter, now()->format('Y-m'), 'paid');
        Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'cash', 'status' => 'verified',
            'paid_at' => now(), 'verified_by' => $this->bendahara->id, 'verified_at' => now(),
        ]);

        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran')
                ->assertSee('Sudah lunas')->assertDontSee('Catat Tunai')->assertDontSee('Konfirmasi');
            $this->evidence($browser, 'PBI-13-tagihan-lunas-tanpa-aksi');
        });
    }

    public function test_pembayaran_online_yang_belum_dikirim_tidak_dapat_dikonfirmasi(): void
    {
        $meter = $this->meter(false, $this->rina);
        $bill = $this->bill($this->rina, $meter, now()->format('Y-m'));
        Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'qris', 'status' => 'pending',
        ]);

        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran')
                ->assertSee('Menunggu Pembayaran')->assertDontSee('Konfirmasi');
            $this->evidence($browser, 'PBI-13-menunggu-pembayaran-belum-dikonfirmasi');
        });
    }

    public function test_pembayaran_online_menunggu_konfirmasi_tidak_dapat_dicatat_tunai(): void
    {
        $meter = $this->meter(false, $this->rina);
        $bill = $this->bill($this->rina, $meter, now()->format('Y-m'));
        Payment::create([
            'water_bill_id' => $bill->id, 'user_id' => $this->rina->id,
            'amount' => $bill->total_amount, 'payment_method' => 'qris',
            'status' => 'pending', 'paid_at' => now(),
        ]);

        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pembayaran')
                ->assertSee('Menunggu Konfirmasi')->assertSee('Konfirmasi')->assertDontSee('Catat Tunai');
            $this->evidence($browser, 'PBI-13-menunggu-konfirmasi');
        });
    }
}
