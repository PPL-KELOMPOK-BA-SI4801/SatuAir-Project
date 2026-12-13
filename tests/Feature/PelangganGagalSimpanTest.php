<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PDOException;
use Tests\TestCase;

class PelangganGagalSimpanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_database_update_failure_shows_error_and_keeps_customer_data_unchanged(): void
    {
        $bendahara = User::query()->where('email', 'bendahara@gmail.com')->firstOrFail();
        $customer = User::query()->where('email', 'budi@gmail.com')->firstOrFail();
        $original = $customer->only(['name', 'email', 'phone', 'address', 'status']);
        $editPath = route('bendahara.pengguna.profile.edit', $customer, false);
        $updatePath = route('bendahara.pengguna.profile.update', $customer, false);
        $eventName = 'eloquent.updating: '.User::class;
        $connection = DB::connection();

        $connection->beginTransaction();
        Event::listen($eventName, function (User $updating) use ($customer): void {
            if ($updating->is($customer) && $updating->isDirty('address')) {
                throw new QueryException(
                    $updating->getConnection()->getName(),
                    'update users set address = ? where id = ?',
                    [$updating->address, $updating->getKey()],
                    new PDOException('Simulated database write failure.')
                );
            }
        });

        try {
            $response = $this->from($editPath)
                ->actingAs($bendahara)
                ->put($updatePath, [
                    'name' => $original['name'],
                    'email' => $original['email'],
                    'phone' => $original['phone'],
                    'address' => $original['address'].' gagal-simpan-uji',
                ]);

            $displayResponse = $response->isRedirect() ? $this->get($editPath) : $response;
            $displayText = mb_strtolower(strip_tags($displayResponse->getContent()));
            $returnedToEdit = $response->isRedirect()
                && parse_url($response->headers->get('Location'), PHP_URL_PATH) === $editPath;

            $this->assertSame(
                $original,
                $customer->fresh()->only(array_keys($original)),
                'Data pelanggan harus tetap sama setelah update database gagal.'
            );
            $this->assertTrue(
                $returnedToEdit && str_contains($displayText, 'gagal menyimpan'),
                'Aplikasi harus kembali ke form dan menampilkan pesan gagal menyimpan. HTTP '.$response->status().'; isi halaman: '.mb_substr($displayText, 0, 500)
            );
        } finally {
            Event::forget($eventName);
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
    }
}
