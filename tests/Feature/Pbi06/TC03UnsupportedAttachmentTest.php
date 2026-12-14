<?php

namespace Tests\Feature\Pbi04;

use App\Models\Area;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TC03UnsupportedAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unsupported_attachment_format_is_rejected(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $initialCount = Complaint::query()->where('user_id', $customer->id)->count();

        $this->actingAs($customer)
            ->from(route('masyarakat.complaints.create'))
            ->post(route('masyarakat.complaints.store'), [
                'category_id' => ComplaintCategory::query()->value('id'),
                'area_id' => Area::query()->value('id'),
                'location' => 'Dekat rumah',
                'description' => 'Lampiran memiliki format yang tidak didukung.',
                'photo' => UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('masyarakat.complaints.create'))
            ->assertSessionHasErrors('photo');

        $this->assertSame($initialCount, Complaint::query()->where('user_id', $customer->id)->count());
    }
}
