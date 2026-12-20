<?php

namespace Tests\Browser;

use App\Models\BillingNotice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\WaterBill;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\TeamDuskTestCase;

/** Tujuh TC Jira PBI-23 (fitur PBI 22), dijalankan lewat php artisan dusk. */
#[Group('PBI-23')]
class SuratTagihanTunggakanTest extends TeamDuskTestCase
{
    private WaterBill $september;

    private WaterBill $october;

    private WaterBill $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        // T = tanggal Jakarta saat tes; tidak bergantung contoh tanggal Jira yang akan lewat.
        $this->september = $this->bill(['billing_period' => '2026-09', 'due_date' => today('Asia/Jakarta')->subDays(60)->toDateString()]);
        $this->october = $this->bill(['total_amount' => '125000.00', 'status' => 'overdue']);
        $this->foreign = $this->bill(['user_id' => $this->rina->id, 'total_amount' => '75000.00']);
        $this->bill(['status' => 'paid', 'billing_period' => '2026-08']);
        $this->bill(['due_date' => today('Asia/Jakarta')->toDateString(), 'billing_period' => '2026-12']);
    }

    private function bill(array $attributes = []): WaterBill
    {
        return WaterBill::create(array_replace(['user_id' => $this->budi->id, 'billing_period' => '2026-10',
            'previous_reading' => '0.00', 'current_reading' => '20.00', 'usage_m3' => '20.00',
            'rate_per_m3' => '5000.00', 'admin_fee' => '0.00', 'total_amount' => '100000.00',
            'due_date' => today('Asia/Jakarta')->subDays(30)->toDateString(), 'year' => 2026, 'status' => 'unpaid'], $attributes));
    }

    private function url(string $action, mixed $parameter = []): string
    {
        return route('bendahara.rekap.surat.'.$action, $parameter, false);
    }

    private function draft(Browser $b): BillingNotice
    {
        $b->visit(route('bendahara.rekap.tunggakan.show', $this->budi, false))->click('@notice-create')
            ->waitForText('Buat Surat Tagihan')->assertMissing('@notice-bill-'.$this->foreign->id)
            ->check('@notice-bill-'.$this->september->id)->check('@notice-bill-'.$this->october->id)
            ->assertSeeIn('@notice-total', 'Rp 225.000,00')
            ->type('letter_date', today('Asia/Jakarta')->toDateString())->type('notes', 'Mohon melakukan pembayaran.')
            ->press('Simpan Draf')->waitForText('Rincian Surat Tagihan');
        $notice = BillingNotice::latest('id')->firstOrFail();
        $b->waitForLocation($this->url('show', $notice))->assertSeeIn('@notice-status', 'Draf');

        return $notice;
    }

    /** Kirim permintaan form nyata dengan CSRF; untuk menguji penolakan manipulasi klien. */
    private function submit(Browser $b, string $url, string $method, array $values): void
    {
        $payload = json_encode(compact('url', 'method', 'values'), JSON_THROW_ON_ERROR);
        $b->script(<<<JS
            (() => {
                const p = $payload, f = document.createElement('form'); f.method = 'POST'; f.action = p.url;
                const add = (name, value) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = name; i.value = value; f.append(i); };
                add('_token', document.querySelector('meta[name="csrf-token"]').content); add('_method', p.method);
                Object.entries(p.values).forEach(([k, v]) => Array.isArray(v) ? v.forEach(x => add(k + '[]', x)) : add(k, v));
                document.body.append(f); f.submit();
            })();
            JS);
        $b->waitFor('@notice-errors');
    }

    public function test_tc01_membuat_draf_dan_menyimpan_rincian_sesuai_database(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $b->assertSeeIn('@notice-document', 'Budi Santoso')->assertSeeIn('@notice-document', 'CUST-00002')
                ->assertSeeIn('@notice-document-total', 'Rp 225.000,00')->assertElementsCount('[dusk="notice-items"] tbody tr', 2);
            $this->assertDatabaseCount('billing_notices', 1);
            $this->assertDatabaseCount('billing_notice_items', 2);
            $this->assertSame('225000.00', $notice->total_amount);
            $this->assertSame($this->bendahara->id, $notice->created_by);
            $this->assertSame('Mohon melakukan pembayaran.', $notice->notes);
            $this->assertNull($notice->letter_number);
            $this->assertDatabaseHas('water_bills', ['id' => $this->october->id, 'status' => 'overdue']);
            $this->evidence($b, 'PBI-23-TC01-draf');
        });
    }

    public function test_tc02_terbitkan_dan_cetak_ulang_arsip_tanpa_duplikasi(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $b->press('Terbitkan dan Cetak')->waitForLocation($this->url('print', $notice))
                ->assertPresent('@notice-print')->assertSeeIn('@notice-document-total', 'Rp 225.000,00');
            $notice->refresh();
            $this->assertSame('issued', $notice->status);
            $this->assertNotNull($notice->issued_at);
            $this->assertSame($this->bendahara->id, $notice->issued_by);
            $b->assertSeeIn('@notice-number', $notice->letter_number);
            $this->evidence($b, 'PBI-23-TC02-cetak');
            $document = $b->text('@notice-document');
            $this->budi->update(['name' => 'Nama pelanggan diubah']);
            $this->october->update(['status' => 'paid']);
            $b->clickLink('Kembali ke rincian surat')->waitForLocation($this->url('show', $notice))
                ->assertMissing('@notice-edit')->assertMissing('@notice-cancel')->click('@notice-reprint')
                ->waitForLocation($this->url('print', $notice));
            $this->assertSame($document, $b->text('@notice-document'));
            $this->assertDatabaseCount('billing_notices', 1);
            $this->assertDatabaseCount('billing_notice_items', 2);
            $this->evidence($b, 'PBI-23-TC02-cetak-ulang');
        });
    }

    public function test_tc03_edit_draf_dan_tolak_perubahan_surat_terbit(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $b->click('@notice-edit')->waitForText('Edit Draf Surat Tagihan')
                ->uncheck('@notice-bill-'.$this->september->id)->type('notes', 'Mohon melunasi tagihan Oktober.')
                ->press('Simpan Perubahan')->waitForLocation($this->url('show', $notice))
                ->assertSeeIn('@notice-document-total', 'Rp 125.000,00')->assertSee('Mohon melunasi tagihan Oktober.');
            $this->assertSame(2, $notice->fresh()->version);
            $this->assertDatabaseCount('billing_notice_items', 1);
            $this->evidence($b, 'PBI-23-TC03-edit');
            $b->press('Terbitkan dan Cetak')->waitForLocation($this->url('print', $notice))
                ->clickLink('Kembali ke rincian surat')->waitForLocation($this->url('show', $notice));
            $this->submit($b, $this->url('update', $notice), 'PATCH', ['version' => 3, 'letter_date' => today('Asia/Jakarta')->toDateString(),
                'bill_ids' => [$this->october->id], 'notes' => 'Perubahan tidak sah']);
            $b->assertSeeIn('@notice-errors', 'Surat sudah diterbitkan')->assertDontSee('Perubahan tidak sah');
            $this->assertSame('Mohon melunasi tagihan Oktober.', $notice->fresh()->notes);
            $this->evidence($b, 'PBI-23-TC03-terkunci');
        });
    }

    public function test_tc04_batalkan_draf_tanpa_menghapus_tagihan(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $b->press('Batalkan Draf')->acceptDialog()->waitForLocation($this->url('index'))
                ->assertSee('Draf surat berhasil dibatalkan')->assertMissing('@notice-detail-'.$notice->id);
            $this->assertDatabaseMissing('billing_notices', ['id' => $notice->id]);
            $this->assertDatabaseMissing('billing_notice_items', ['billing_notice_id' => $notice->id]);
            $this->assertDatabaseHas('water_bills', ['id' => $this->september->id, 'deleted_at' => null, 'status' => 'unpaid']);
            $this->assertDatabaseHas('water_bills', ['id' => $this->october->id, 'deleted_at' => null, 'status' => 'overdue']);
            $this->evidence($b, 'PBI-23-TC04-batalkan');
        });
    }

    public function test_tc05_validasi_tanggal_pilihan_dan_tagihan_pelanggan_lain(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            foreach ([['letter_date' => '', 'bill_ids' => [$this->september->id]],
                ['letter_date' => today('Asia/Jakarta')->toDateString(), 'bill_ids' => []],
                ['letter_date' => today('Asia/Jakarta')->toDateString(), 'bill_ids' => [$this->foreign->id]]] as $i => $input) {
                $b->visit($this->url('create', $this->budi));
                $this->submit($b, $this->url('store', $this->budi), 'POST', $input);
                $this->assertDatabaseCount('billing_notices', 0);
                $this->assertDatabaseCount('billing_notice_items', 0);
                $this->evidence($b, 'PBI-23-TC05-validasi-'.$i);
            }
            // Nominal/status kiriman browser tidak boleh menjadi sumber data surat.
            $b->visit($this->url('create', $this->budi));
            $b->script("const f=document.getElementById('notice-form'); for(const [k,v] of Object.entries({total_amount:'1',status:'issued'})){const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;f.append(i)}");
            $b->check('@notice-bill-'.$this->september->id)->press('Simpan Draf')->waitForText('Rincian Surat Tagihan');
            $this->assertDatabaseHas('billing_notices', ['status' => 'draft', 'total_amount' => '100000.00', 'letter_number' => null]);
            $this->evidence($b, 'PBI-23-TC05-nominal-server');
        });
    }

    public function test_tc06_tolak_penerbitan_jika_tagihan_lunas_atau_nominal_berubah(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $this->october->update(['status' => 'paid']);
            $b->press('Terbitkan dan Cetak')->waitFor('@notice-errors')->assertSeeIn('@notice-errors', 'sudah lunas');
            $this->assertSame('draft', $notice->fresh()->status);
            $this->assertNull($notice->fresh()->letter_number);
            $this->evidence($b, 'PBI-23-TC06-lunas');
            $this->october->update(['status' => 'overdue', 'total_amount' => '130000.00']);
            $b->refresh()->press('Terbitkan dan Cetak')->waitFor('@notice-errors')->assertSeeIn('@notice-errors', 'Data surat atau tagihan berubah');
            $this->assertSame('draft', $notice->fresh()->status);
            $this->assertNull($notice->fresh()->issued_at);
            $this->evidence($b, 'PBI-23-TC06-berubah');
            $b->click('@notice-edit')->press('Simpan Perubahan')->waitForLocation($this->url('show', $notice))
                ->assertSeeIn('@notice-document-total', 'Rp 230.000,00')->press('Terbitkan dan Cetak')
                ->waitForLocation($this->url('print', $notice));
            $this->assertSame('issued', $notice->fresh()->status);
            $this->evidence($b, 'PBI-23-TC06-diperbarui');
        });
    }

    public function test_tc07_akses_bendahara_tamu_role_lain_dan_tanpa_permission(): void
    {
        $this->browse(function (Browser $b) {
            $this->login($b, $this->bendahara);
            $notice = $this->draft($b);
            $urls = [$this->url('index'), $this->url('create', $this->budi), $this->url('show', $notice), $this->url('edit', $notice)];
            foreach ($urls as $url) {
                $b->visit($url);
                $this->assertHttpStatus($b, 200);
            }
            $b->deleteAllCookies();
            foreach ($urls as $url) {
                $b->visit($url)->waitForLocation('/login');
            }
            foreach ([$this->petugas, $this->rina] as $user) {
                $this->login($b, $user);
                foreach ($urls as $url) {
                    $b->visit($url)->assertSee('403');
                    $this->assertHttpStatus($b, 403);
                }
                $this->evidence($b, 'PBI-23-TC07-'.$user->role);
            }
            $this->login($b, $this->bendahara);
            Role::where('name', 'bendahara')->firstOrFail()->permissions()->detach(Permission::where('name', 'finance.manage')->firstOrFail()->id);
            foreach ($urls as $url) {
                $b->visit($url)->assertSee('403');
                $this->assertHttpStatus($b, 403);
            }
            $this->assertSame('draft', $notice->fresh()->status);
            $this->evidence($b, 'PBI-23-TC07-tanpa-izin');
        });
    }
}
