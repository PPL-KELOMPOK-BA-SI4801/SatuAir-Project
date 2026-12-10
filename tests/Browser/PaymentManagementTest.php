<?php

namespace Tests\Browser;

use App\Models\{Payment, WaterBill};
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

#[Group('PBI-13')]
class PaymentManagementTest extends TeamDuskTestCase
{
    private function bill($user, string $period, string $status = 'unpaid'): WaterBill
    {
        return WaterBill::create([
            'user_id' => $user->id,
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
        $rinaBill = $this->bill($this->rina, now()->format('Y-m'));
        $budiBill = $this->bill($this->budi, now()->format('Y-m'));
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
}
