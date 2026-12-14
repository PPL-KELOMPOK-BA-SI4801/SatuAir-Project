<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use Tests\TestCase;

class Pbi06CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_tc01_bendahara_sees_customer_details_from_the_database(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();

        $this->actingAs($bendahara)
            ->get(route('bendahara.pengguna.show', $customer))
            ->assertOk()
            ->assertSee($customer->name)
            ->assertSee($customer->email)
            ->assertSee($customer->phone)
            ->assertSee($customer->address)
            ->assertSee($customer->customer_id)
            ->assertSee('Edit Data Pelanggan');
    }

    public function test_tc02_valid_update_saves_shows_success_and_redirects_to_detail(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();

        $this->actingAs($bendahara)
            ->put(route('bendahara.pengguna.profile.update', $customer), [
                'name' => 'Rina Update',
                'email' => 'rina-update@example.test',
                'phone' => '081234567899',
                'address' => 'Alamat terbaru',
            ])
            ->assertRedirect(route('bendahara.pengguna.show', $customer))
            ->assertSessionHas('success', 'Data pelanggan berhasil diperbarui.');

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'name' => 'Rina Update',
            'email' => 'rina-update@example.test',
            'phone' => '081234567899',
            'address' => 'Alamat terbaru',
        ]);
    }

    public function test_tc03_required_fields_are_rejected_with_field_validation_errors(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();

        $this->actingAs($bendahara)
            ->from(route('bendahara.pengguna.profile.edit', $customer))
            ->put(route('bendahara.pengguna.profile.update', $customer), [
                'name' => '',
                'email' => '',
                'phone' => '',
                'address' => '',
            ])
            ->assertRedirect(route('bendahara.pengguna.profile.edit', $customer))
            ->assertSessionHasErrors(['name', 'email']);

        $this->get(route('bendahara.pengguna.profile.edit', $customer))
            ->assertOk()
            ->assertSee('dusk="error-name"', false)
            ->assertSee('dusk="error-email"', false);
    }

    public function test_tc04_invalid_formats_are_rejected_and_errors_appear_under_each_field(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();

        $this->actingAs($bendahara)
            ->from(route('bendahara.pengguna.profile.edit', $customer))
            ->put(route('bendahara.pengguna.profile.update', $customer), [
                'name' => str_repeat('N', 256),
                'email' => 'bukan-email',
                'phone' => 'nomor-tidak-valid',
                'address' => str_repeat('A', 1001),
            ])
            ->assertRedirect(route('bendahara.pengguna.profile.edit', $customer))
            ->assertSessionHasErrors(['name', 'email', 'phone', 'address']);

        $this->get(route('bendahara.pengguna.profile.edit', $customer))
            ->assertOk()
            ->assertSee('dusk="error-name"', false)
            ->assertSee('dusk="error-email"', false)
            ->assertSee('dusk="error-phone"', false)
            ->assertSee('dusk="error-address"', false);
    }

    public function test_tc05_missing_or_non_customer_ids_show_customer_not_found_on_detail_edit_and_update(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $petugas = User::where('role', 'petugas')->firstOrFail();
        $unknownId = 99999999;

        foreach ([$unknownId, $petugas->id, $bendahara->id] as $id) {
            $this->actingAs($bendahara)
                ->get(route('bendahara.pengguna.show', $id))
                ->assertNotFound()
                ->assertSee('Data pelanggan tidak ditemukan');

            $this->actingAs($bendahara)
                ->get(route('bendahara.pengguna.profile.edit', $id))
                ->assertNotFound()
                ->assertSee('Data pelanggan tidak ditemukan');

            $this->actingAs($bendahara)
                ->put(route('bendahara.pengguna.profile.update', $id), [
                    'name' => 'Nama', 'email' => 'nama@example.test',
                ])
                ->assertNotFound()
                ->assertSee('Data pelanggan tidak ditemukan');
        }
    }

    public function test_tc06_database_exception_during_save_shows_failure_and_never_success(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();
        $originalName = $customer->name;

        User::updating(function (User $updating): void {
            if ($updating->role === 'masyarakat') {
                throw new QueryException(
                    'sqlite',
                    'update users set name = ? where id = ?',
                    [$updating->name, $updating->id],
                    new PDOException('Simulated database failure')
                );
            }
        });

        $this->actingAs($bendahara)
            ->put(route('bendahara.pengguna.profile.update', $customer), [
                'name' => 'Nama tidak tersimpan',
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
            ])
            ->assertRedirect(route('bendahara.pengguna.profile.edit', $customer))
            ->assertSessionHasErrors(['save' => 'Gagal menyimpan data pelanggan. Silakan coba lagi.'])
            ->assertSessionMissing('success');

        $this->assertSame($originalName, $customer->fresh()->name);
    }

    public function test_tc07_non_bendahara_cannot_access_customer_detail_edit_or_update(): void
    {
        $resident = User::where('role', 'masyarakat')->firstOrFail();
        $target = User::where('role', 'masyarakat')->whereKeyNot($resident->id)->firstOrFail();

        $this->actingAs($resident)
            ->get(route('bendahara.pengguna.show', $target))
            ->assertForbidden();
        $this->actingAs($resident)
            ->get(route('bendahara.pengguna.profile.edit', $target))
            ->assertForbidden();
        $this->actingAs($resident)
            ->put(route('bendahara.pengguna.profile.update', $target), [
                'name' => 'Tidak boleh', 'email' => $target->email,
            ])
            ->assertForbidden();
    }

    public function test_tc08_reopening_detail_after_update_shows_the_latest_values(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();

        $this->actingAs($bendahara)
            ->put(route('bendahara.pengguna.profile.update', $customer), [
                'name' => 'Nama terbaru',
                'email' => $customer->email,
                'phone' => '081234567800',
                'address' => 'Alamat terbaru setelah simpan',
            ])
            ->assertRedirect(route('bendahara.pengguna.show', $customer));

        $this->get(route('bendahara.pengguna.show', $customer))
            ->assertOk()
            ->assertSee('Nama terbaru')
            ->assertSee('081234567800')
            ->assertSee('Alamat terbaru setelah simpan');
    }

    public function test_tariff_and_connection_identity_cannot_be_changed_by_form_or_direct_request(): void
    {
        $bendahara = User::where('role', 'bendahara')->firstOrFail();
        $customer = User::where('role', 'masyarakat')->firstOrFail();
        $originalCustomerId = $customer->customer_id;
        $originalTariffCategoryId = $customer->tariff_category_id;
        $originalStatus = $customer->status;

        $this->actingAs($bendahara)
            ->get(route('bendahara.pengguna.profile.edit', $customer))
            ->assertOk()
            ->assertDontSee('name="tariff_category_id"', false)
            ->assertDontSee('name="meter_number"', false);

        $this->put(route('bendahara.pengguna.profile.update', $customer), [
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'tariff_category_id' => 999999,
            'meter_number' => 'METER-CHANGED',
            'customer_id' => 'CUST-CHANGED',
            'status' => 'inactive',
        ])->assertRedirect(route('bendahara.pengguna.show', $customer));

        $customer->refresh();
        $this->assertSame($originalTariffCategoryId, $customer->tariff_category_id);
        $this->assertSame($originalCustomerId, $customer->customer_id);
        $this->assertSame($originalStatus, $customer->status);
        $this->assertDatabaseMissing('users', ['customer_id' => 'CUST-CHANGED']);
    }
}
