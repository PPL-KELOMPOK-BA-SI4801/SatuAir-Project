<?php

namespace Tests\Feature\Pbi03;

use App\Models\Payment;
use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TC06PaymentPersistenceFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_database_failure_does_not_create_payment_or_mark_bill_paid(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $bill = WaterBill::query()->where('user_id', $customer->id)->where('billing_period', '2026-09')->firstOrFail();
        Payment::creating(fn () => throw new RuntimeException('Simulated payment persistence failure.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($customer)->post(route('masyarakat.payments.store'), [
                'water_bill_id' => $bill->id,
                'payment_method' => 'qris',
            ]);
            $this->fail('Penyimpanan pembayaran seharusnya gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated payment persistence failure.', $exception->getMessage());
        }

        $this->assertSame(0, Payment::query()->where('water_bill_id', $bill->id)->count());
        $this->assertSame('unpaid', $bill->fresh()->status);
    }
}
