<?php

namespace Tests\Feature\Pbi03;

use App\Models\Payment;
use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC04FailedPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_failed_payment_shows_error_and_keeps_bill_unpaid(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $bill = WaterBill::query()->where('user_id', $customer->id)->where('billing_period', '2026-09')->firstOrFail();
        $payment = Payment::query()->create([
            'water_bill_id' => $bill->id,
            'user_id' => $customer->id,
            'amount' => $bill->total_amount,
            'payment_method' => 'qris',
            'status' => 'rejected',
        ]);

        $this->actingAs($customer)
            ->post(route('masyarakat.payments.simulate-success', $payment->id))
            ->assertRedirect(route('masyarakat.bills.show', $bill->id))
            ->assertSessionHas('error', 'Pembayaran ini sudah diproses.');

        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->paid_at);
        $this->assertSame('unpaid', $bill->fresh()->status);
    }
}
