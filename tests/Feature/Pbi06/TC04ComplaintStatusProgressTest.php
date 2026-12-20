<?php

namespace Tests\Feature\Pbi04;

use App\Models\Area;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\ComplaintUpdate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TC04ComplaintStatusProgressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_staff_status_updates_are_saved_and_visible_in_customer_timeline(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $staff = User::query()->where('role', 'petugas')->firstOrFail();
        $complaint = Complaint::query()->create([
            'user_id' => $customer->id,
            'category_id' => ComplaintCategory::query()->value('id'),
            'area_id' => Area::query()->value('id'),
            'location' => 'Jalan Melati nomor 5',
            'description' => 'Air tidak mengalir sejak pagi.',
            'status' => 'pending',
        ]);

        $this->actingAs($staff)->put(route('petugas.complaints.update', $complaint->id), [
            'status' => 'in_progress',
            'notes' => 'Petugas sedang memeriksa jaringan pipa.',
        ])->assertRedirect(route('petugas.complaints.show', $complaint->id));
        $this->assertSame('in_progress', $complaint->fresh()->status);

        $this->put(route('petugas.complaints.update', $complaint->id), [
            'status' => 'resolved',
            'notes' => 'Pipa telah diperbaiki dan aliran kembali normal.',
        ])->assertRedirect(route('petugas.complaints.show', $complaint->id));

        $this->assertSame('resolved', $complaint->fresh()->status);
        $this->assertNotNull($complaint->fresh()->resolved_at);
        $this->assertSame(2, ComplaintUpdate::query()->where('complaint_id', $complaint->id)->count());

        $this->actingAs($customer)
            ->get(route('masyarakat.complaints.show', $complaint->id))
            ->assertOk()
            ->assertSee('SELESAI DITANGANI')
            ->assertSee('Petugas sedang memeriksa jaringan pipa.')
            ->assertSee('Pipa telah diperbaiki dan aliran kembali normal.');
    }
}
