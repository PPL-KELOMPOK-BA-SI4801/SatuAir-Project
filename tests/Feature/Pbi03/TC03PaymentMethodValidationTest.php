<?php

namespace Tests\Feature\Pbi03;

use App\Models\Payment;
use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC03PaymentMethodValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_payment_without_method_is_rejected_with_validation_message(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $bill = WaterBill::query()->where('user_id', $customer->id)->where('billing_period', '2026-09')->firstOrFail();

        $this->actingAs($customer)
            ->from(route('masyarakat.bills.show', $bill->id))
            ->post(route('masyarakat.payments.store'), ['water_bill_id' => $bill->id])
            ->assertRedirect(route('masyarakat.bills.show', $bill->id))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Payment::query()->where('water_bill_id', $bill->id)->count());
        $this->assertSame('unpaid', $bill->fresh()->status);
    }
}
