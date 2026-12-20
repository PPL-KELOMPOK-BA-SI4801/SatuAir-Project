<?php

namespace Tests\Feature\Pbi03;

use App\Models\User;
use App\Models\WaterBill;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\TestCase;

class TC05BillOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_cannot_open_another_customers_bill(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $anotherCustomer = User::query()->where('email', 'budi@gmail.com')->firstOrFail();
        $otherBill = WaterBill::query()->where('user_id', $anotherCustomer->id)->where('billing_period', '2026-09')->firstOrFail();

        $this->withoutExceptionHandling();
        $this->expectException(ModelNotFoundException::class);

        $this->actingAs($customer)->get(route('masyarakat.bills.show', $otherBill->id));
    }
}
