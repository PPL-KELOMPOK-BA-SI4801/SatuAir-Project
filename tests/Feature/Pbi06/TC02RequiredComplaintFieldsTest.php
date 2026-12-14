<?php

namespace Tests\Feature\Pbi04;

use App\Models\Complaint;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC02RequiredComplaintFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_complaint_is_rejected_when_category_and_description_are_missing(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $initialCount = Complaint::query()->where('user_id', $customer->id)->count();

        $this->actingAs($customer)
            ->from(route('masyarakat.complaints.create'))
            ->post(route('masyarakat.complaints.store'), ['location' => 'Dekat rumah'])
            ->assertRedirect(route('masyarakat.complaints.create'))
            ->assertSessionHasErrors(['category_id', 'description']);

        $this->assertSame($initialCount, Complaint::query()->where('user_id', $customer->id)->count());
    }
}
