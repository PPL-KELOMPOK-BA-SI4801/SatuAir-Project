<?php

namespace Tests\Browser;

use App\Models\CustomerGroupHistory;
use App\Models\CustomerGroupTariff;
use App\Models\TariffCategory;
use App\Models\WaterBill;
use Laravel\Dusk\Browser;
use Tests\Browser\Support\TeamDuskTestCase;

class CustomerGroupHistoryTest extends TeamDuskTestCase
{
    private TariffCategory $groupC;

    private TariffCategory $groupS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groupC = $this->makeGroup('C');
        $this->groupS = $this->makeGroup('S');
        $this->rina->update(['tariff_category_id' => $this->groupC->id]);
        CustomerGroupHistory::create(['user_id' => $this->rina->id, 'old_group_id' => null, 'new_group_id' => $this->groupC->id, 'effective_period' => now()->startOfYear()->toDateString(), 'notes' => 'Pendaftaran awal', 'changed_by' => $this->bendahara->id]);
    }

    private function makeGroup(string $code): TariffCategory
    {
        $group = TariffCategory::create(['code' => $code, 'name' => 'Golongan '.$code, 'rate_per_m3' => 2500, 'admin_fee' => 2500, 'abonemen' => 15000, 'is_active' => true]);
        foreach ([[0, 10, 2500], [11, 20, 3500], [21, null, 4500]] as [$min,$max,$price]) {
            CustomerGroupTariff::create(['customer_group_id' => $group->id, 'min_usage' => $min, 'max_usage' => $max, 'price_per_m3' => $price]);
        }

        return $group;
    }

    public function test_tc01_confirmed_group_change_shows_toast_and_new_group_in_history(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan golongan sesuai hasil verifikasi.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')
                ->waitFor('@toast-sukses')->assertSee('Golongan berhasil diperbarui dan tercatat di riwayat.')
                ->assertSee('Golongan C → Golongan S');
            $this->evidence($browser, 'PBI-18-AT01');
        });
    }

    public function test_tc02_history_panel_shows_old_new_group_and_effective_month(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan golongan sesuai hasil verifikasi.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->assertSee('Golongan C → Golongan S')
                ->assertSee('Berlaku mulai: '.now()->locale('id')->translatedFormat('F Y'));
            $this->evidence($browser, 'PBI-18-AT02');
        });
    }

    public function test_tc03_history_detail_shows_old_and_new_effective_periods(): void
    {
        $oldStart = now()->startOfMonth()->subMonths(2);
        $newStart = now()->startOfMonth();
        $oldHistory = CustomerGroupHistory::where('user_id', $this->rina->id)->firstOrFail();
        $oldHistory->update(['effective_period' => $oldStart->toDateString()]);
        $this->browse(function (Browser $browser) use ($oldStart, $oldHistory, $newStart) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan golongan untuk memeriksa periode riwayat.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses');

            $oldEndLabel = now()->startOfMonth()->subMonth()->locale('id')->translatedFormat('F Y');
            $oldStartLabel = $oldStart->locale('id')->translatedFormat('F Y');
            $browser->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/riwayat/'.$oldHistory->id)
                ->assertSee('Periode berlaku: '.$oldStartLabel.' – '.$oldEndLabel);

            $newHistory = CustomerGroupHistory::where('user_id', $this->rina->id)->where('new_group_id', $this->groupS->id)->firstOrFail();
            $newStartLabel = $newStart->locale('id')->translatedFormat('F Y');
            $browser->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/riwayat/'.$newHistory->id)
                ->assertSee('Golongan C → Golongan S')
                ->assertSee('Periode berlaku: '.$newStartLabel.' – sekarang');
            $this->evidence($browser, 'PBI-18-AT03');
        });
    }

    public function test_tc04_history_detail_shows_bills_without_recalculating_them(): void
    {
        $bill = WaterBill::create([
            'user_id' => $this->rina->id, 'billing_period' => now()->subMonth()->format('Y-m'),
            'previous_reading' => 100, 'current_reading' => 112, 'usage_m3' => 12,
            'rate_per_m3' => 3500, 'admin_fee' => 2500, 'total_amount' => 62500,
            'due_date' => now()->addDays(20)->toDateString(), 'year' => now()->year,
            'status' => 'unpaid', 'customer_group_id' => $this->groupC->id,
        ]);
        $before = $bill->only(['total_amount', 'status', 'customer_group_id']);
        $history = CustomerGroupHistory::firstOrFail();
        $this->browse(function (Browser $browser) use ($history) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/riwayat/'.$history->id)
                ->assertSee('Tagihan per Periode')->assertSee('Tagihan yang sudah terbit tidak dihitung ulang saat golongan berubah.')
                ->assertSee('Belum dibayar');
            $this->evidence($browser, 'PBI-18-AT04');
        });
        $this->assertSame($before, $bill->fresh()->only(['total_amount', 'status', 'customer_group_id']));
    }

    public function test_tc05_empty_fields_show_validation_messages(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah');
            $browser->script("document.querySelectorAll('#group-form [required]').forEach(field => field.removeAttribute('required'))");
            $browser->press('Simpan Perubahan')->assertSee('Golongan baru wajib dipilih.')
                ->assertSee('Periode mulai berlaku wajib diisi.')->assertSee('Alasan perubahan wajib diisi.');
            $this->evidence($browser, 'PBI-18-AT05');
        });
    }

    public function test_tc06_conflicting_period_is_rejected_without_new_history(): void
    {
        $existingCount = CustomerGroupHistory::where('user_id', $this->rina->id)->count();
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->subMonth()->format('Y-m'))
                ->type('change_reason', 'Periode yang bertentangan.')->click('@btn-simpan')
                ->waitFor('dialog[open]')->click('@btn-konfirmasi')
                ->assertSee('Periode mulai berlaku harus setelah periode golongan terakhir dan periode tagihan yang sudah terbit.');
            $this->evidence($browser, 'PBI-18-AT06');
        });
        $this->assertSame($existingCount, CustomerGroupHistory::where('user_id', $this->rina->id)->count());
        $this->assertDatabaseCount('customer_group_audit_logs', 0);
    }

    public function test_tc07_guest_is_redirected_to_login_from_group_edit(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')->deleteAllCookies()
                ->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')->assertPathIs('/login');
            $this->evidence($browser, 'PBI-18-AT07');
        });
    }

    public function test_tc08_masyarakat_and_petugas_are_forbidden_from_group_edit(): void
    {
        foreach ([$this->rina, $this->petugas] as $user) {
            $this->browse(function (Browser $browser) use ($user) {
                $this->login($browser, $user)
                    ->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                    ->assertSee('AKSES DITOLAK.');
                $this->evidence($browser, 'PBI-18-AT08');
            });
        }
    }

    public function test_tc09_future_group_change_can_be_cancelled_without_removing_audit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->addMonth()->format('Y-m'))
                ->type('change_reason', 'Perubahan berlaku bulan berikutnya.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->click('@btn-batalkan')->waitFor('#cancel-dialog[open]')->click('#cancel-confirm-submit')
                ->waitForText('Perubahan golongan yang belum berlaku berhasil dibatalkan.');
            $this->assertDatabaseCount('customer_group_audit_logs', 1);
            $this->assertDatabaseCount('customer_group_histories', 1);
            $this->evidence($browser, 'PBI-18-AT09');
        });
    }
}
