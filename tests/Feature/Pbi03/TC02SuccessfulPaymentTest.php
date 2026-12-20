<?php

namespace Tests\Feature\Pbi03;

use App\Models\Payment;
use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC02SuccessfulPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_valid_payment_is_saved_and_bill_becomes_paid_after_verification(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $bill = WaterBill::query()->where('user_id', $customer->id)->where('billing_period', '2026-09')->firstOrFail();

        $response = $this->actingAs($customer)->post(route('masyarakat.payments.store'), [
            'water_bill_id' => $bill->id,
            'payment_method' => 'qris',
        ]);
        $payment = Payment::query()->where('water_bill_id', $bill->id)->sole();

        $response->assertRedirect(route('masyarakat.payments.instruction', $payment->id));
        $this->assertSame('pending', $payment->status);
        $this->assertSame((float) $bill->total_amount, (float) $payment->amount);

        $this->actingAs($customer)
            ->post(route('masyarakat.payments.simulate-success', $payment->id))
            ->assertRedirect(route('masyarakat.bills.show', $bill->id));
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertSame('unpaid', $bill->fresh()->status);

        $bendahara = User::query()->where('role', 'bendahara')->firstOrFail();
        $this->actingAs($bendahara)->post(route('bendahara.pembayaran.store'), [
            'tahun' => 2026,
            'bulan' => 9,
            'action' => 'confirm',
            'payment_id' => $payment->id,
        ])->assertRedirect();

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame('paid', $bill->fresh()->status);
    }
}
