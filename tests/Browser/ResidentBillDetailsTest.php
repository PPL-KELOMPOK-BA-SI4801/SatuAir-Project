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
}
