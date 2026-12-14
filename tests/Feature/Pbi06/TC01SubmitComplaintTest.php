<?php

namespace Tests\Feature\Pbi04;

use App\Models\Area;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TC01SubmitComplaintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_can_submit_complaint_with_valid_attachment_and_get_ticket(): void
    {
        Storage::fake('public');
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $category = ComplaintCategory::query()->firstOrFail();
        $area = Area::query()->firstOrFail();

        $response = $this->actingAs($customer)
            ->post(route('masyarakat.complaints.store'), [
                'category_id' => $category->id,
                'area_id' => $area->id,
                'location' => 'Jalan Mawar nomor 10',
                'description' => 'Terjadi kebocoran pada sambungan pipa.',
                'occurred_at' => now()->toDateString(),
                'photo' => UploadedFile::fake()->createWithContent(
                    'kebocoran.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lssAAAAASUVORK5CYII=')
                ),
            ]);

        $complaint = Complaint::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
        $response->assertRedirect(route('masyarakat.complaints.index'))
            ->assertSessionHas('success', "Pengaduan berhasil dikirim dengan nomor tiket: {$complaint->ticket_number}");

        $this->assertNotEmpty($complaint->ticket_number);
        $this->assertSame('pending', $complaint->status);
        $this->assertSame($category->id, $complaint->category_id);
        $this->assertNotNull($complaint->photo);
        Storage::disk('public')->assertExists($complaint->photo);
    }
}
