<?php

namespace Tests\Feature\Pbi04;

use App\Models\Area;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TC06ComplaintPersistenceFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_storage_failure_shows_error_and_saves_no_partial_complaint(): void
    {
        $customer = User::query()->where('email', 'rina@gmail.com')->firstOrFail();
        $initialCount = Complaint::query()->where('user_id', $customer->id)->count();
        Complaint::creating(fn () => throw new RuntimeException('Simulated complaint database failure.'));

        $this->actingAs($customer)
            ->from(route('masyarakat.complaints.create'))
            ->post(route('masyarakat.complaints.store'), [
                'category_id' => ComplaintCategory::query()->value('id'),
                'area_id' => Area::query()->value('id'),
                'location' => 'Dekat rumah',
                'description' => 'Uji kegagalan penyimpanan pengaduan.',
            ])
            ->assertRedirect(route('masyarakat.complaints.create'))
            ->assertSessionHas('error', 'Pengaduan gagal dikirim. Silakan coba kembali.');

        $this->assertSame($initialCount, Complaint::query()->where('user_id', $customer->id)->count());
    }
}
