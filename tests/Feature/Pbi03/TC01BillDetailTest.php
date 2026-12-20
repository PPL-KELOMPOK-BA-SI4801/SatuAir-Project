<?php

namespace Tests\Feature\Pbi03;

use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC01BillDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_can_see_accurate_bill_details(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $bill = WaterBill::query()->where('user_id', $customer->id)->where('billing_period', '2026-09')->firstOrFail();

        $response = $this->actingAs($customer)->get(route('masyarakat.bills.show', $bill->id));

        $response->assertOk()
            ->assertViewHas('bill', fn (WaterBill $shownBill) => $shownBill->is($bill))
            ->assertSee('Periode ' . $bill->billing_period)
            ->assertSee((string) $bill->usage_m3, false)
            ->assertSee('Rp ' . number_format((float) $bill->rate_per_m3, 0, ',', '.'))
            ->assertSee('Rp ' . number_format((float) $bill->total_amount, 0, ',', '.'));
    }
}
