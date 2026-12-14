<?php

namespace Tests\Feature\Pbi04;

use App\Models\Complaint;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC05ComplaintStatusHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_sees_own_complaint_history_and_current_statuses(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $ownComplaints = Complaint::query()->where('user_id', $customer->id)->get();

        $response = $this->actingAs($customer)->get(route('masyarakat.complaints.index'));

        $response->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->getCollection()->every(
                fn (Complaint $complaint) => $complaint->user_id === $customer->id
            ));

        foreach ($ownComplaints as $complaint) {
            $response->assertSee($complaint->ticket_number);
        }
        $response->assertSee('Sedang Ditangani')->assertSee('Selesai');
    }
}
