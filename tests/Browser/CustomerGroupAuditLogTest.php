<?php

namespace Tests\Browser;

use App\Models\CustomerGroupHistory;
use App\Models\CustomerGroupTariff;
use App\Models\TariffCategory;
use Laravel\Dusk\Browser;
use Tests\Browser\Support\TeamDuskTestCase;

class CustomerGroupAuditLogTest extends TeamDuskTestCase
{
    private TariffCategory $groupC;

    private TariffCategory $groupS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groupC = $this->makeGroup('C', 15000);
        $this->groupS = $this->makeGroup('S', 25000);
        $this->rina->update(['tariff_category_id' => $this->groupC->id]);
        CustomerGroupHistory::create(['user_id' => $this->rina->id, 'old_group_id' => null, 'new_group_id' => $this->groupC->id, 'effective_period' => now()->startOfYear()->toDateString(), 'notes' => 'Pendaftaran awal', 'changed_by' => $this->bendahara->id]);
    }

    private function makeGroup(string $code, int $abonemen): TariffCategory
    {
        $group = TariffCategory::create(['code' => $code, 'name' => 'Golongan '.$code, 'rate_per_m3' => 2500, 'admin_fee' => 2500, 'abonemen' => $abonemen, 'is_active' => true]);
        foreach ([[0, 10, 2500], [11, 20, 3500], [21, null, 4500]] as [$min,$max,$price]) {
            CustomerGroupTariff::create(['customer_group_id' => $group->id, 'min_usage' => $min, 'max_usage' => $max, 'price_per_m3' => $price]);
        }

        return $group;
    }

    public function test_tc01_perubahan_terkonfirmasi_masuk_audit_dan_riwayat(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)
                ->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan fungsi bangunan berdasarkan hasil verifikasi lapangan.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')
                ->waitFor('@toast-sukses')->assertSee('Golongan berhasil diperbarui dan tercatat di riwayat.')
                ->assertSee('Golongan C → Golongan S');
            $this->assertDatabaseHas('customer_group_audit_logs', ['user_id' => $this->rina->id, 'new_group_id' => $this->groupS->id]);
            $this->evidence($browser, 'PBI-17-AT01');
        });
    }

    public function test_tc02_audit_log_filter_and_detail_show_persisted_values(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan usaha sesuai hasil verifikasi.')
                ->click('@btn-simpan')->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->visit('/bendahara/pengguna/audit-log-golongan')->assertSee('Rina Marlina')->assertSee('C → S')
                ->clickLink('Lihat Detail')->assertSee('Berhasil dicatat')->assertSee('Pak Hendra');
            $this->evidence($browser, 'PBI-17-AT02');
        });
    }

    public function test_tc03_two_changes_create_two_audit_rows(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan pertama dengan alasan yang sah.')->click('@btn-simpan')
                ->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupC->id)->type('effective_period', now()->addMonth()->format('Y-m'))
                ->type('change_reason', 'Perubahan kedua dengan alasan yang sah.')->click('@btn-simpan')
                ->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->visit('/bendahara/pengguna/audit-log-golongan')
                ->assertSee('C → S')->assertSee('S → C');
            $this->assertDatabaseCount('customer_group_audit_logs', 2);
            $this->evidence($browser, 'PBI-17-AT03');
        });
    }

    public function test_tc04_audit_detail_displays_before_after_and_reason(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')
                ->select('#new_group_id', (string) $this->groupS->id)->type('effective_period', now()->format('Y-m'))
                ->type('change_reason', 'Perubahan untuk detail audit.')->click('@btn-simpan')
                ->waitFor('dialog[open]')->click('@btn-konfirmasi')->waitFor('@toast-sukses')
                ->visit('/bendahara/pengguna/audit-log-golongan')->clickLink('Lihat Detail')
                ->assertSee('Sebelum')->assertSee('Sesudah')->assertSee('Golongan C')->assertSee('Golongan S')
                ->assertSee('Perubahan untuk detail audit.')->assertSee('Berhasil dicatat');
            $this->evidence($browser, 'PBI-17-AT04');
        });
    }

    public function test_tc05_empty_fields_show_validation_errors_without_creating_audit(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah');
            $browser->script("document.querySelectorAll('#group-form [required]').forEach(field => field.removeAttribute('required'))");
            $browser->press('Simpan Perubahan')->assertSee('Golongan baru wajib dipilih.')
                ->assertSee('Periode mulai berlaku wajib diisi.')->assertSee('Alasan perubahan wajib diisi.');
            $this->assertDatabaseCount('customer_group_audit_logs', 0);
            $this->evidence($browser, 'PBI-17-AT05');
        });
    }

    public function test_tc06_audit_has_no_edit_or_delete_actions(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->bendahara)->visit('/bendahara/pengguna/audit-log-golongan')
                ->assertSee('Belum ada catatan perubahan golongan.')
                ->assertDontSee('Ubah Audit')->assertDontSee('Hapus Audit');
            $this->evidence($browser, 'PBI-17-AT06');
        });
    }

    public function test_tc07_guest_is_redirected_to_login_from_group_edit(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')->deleteAllCookies()
                ->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')->assertPathIs('/login');
            $this->evidence($browser, 'PBI-17-AT07');
        });
    }

    public function test_tc08_masyarakat_and_petugas_are_forbidden_from_group_edit(): void
    {
        foreach (['masyarakat' => $this->rina, 'petugas' => $this->petugas] as $user) {
            $this->browse(function (Browser $browser) use ($user) {
                $this->login($browser, $user)
                    ->visit('/bendahara/pengguna/'.$this->rina->id.'/golongan/ubah')->assertSee('AKSES DITOLAK.');
                $this->evidence($browser, 'PBI-17-AT08');
            });
        }
    }
}
