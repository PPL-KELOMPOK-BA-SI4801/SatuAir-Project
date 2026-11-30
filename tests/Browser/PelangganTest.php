<?php

namespace Tests\Browser;

use App\Models\User;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PelangganTest extends DuskTestCase
{
    private User $customer;

    /** @var array{name: string, phone: string, address: string, status: string} */
    private array $originalValues;

    /** @var array{name: string, phone: string, address: string, status: string} */
    private array $baseline = [
        'name' => 'Budi Santoso',
        'phone' => '081234567893',
        'address' => 'Dusun III Sukamaju RT 04 RW 02 No. 05',
        'status' => 'active',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanStaleTestData();
        $this->customer = User::query()->where('email', 'budi@gmail.com')->firstOrFail();
        $this->originalValues = $this->customer->only(array_keys($this->baseline));
        $this->assertSame($this->baseline, $this->originalValues, 'Budi harus masih berada pada nilai baseline yang ditentukan.');
        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id,
            'email' => $this->customer->email,
            ...$this->originalValues,
        ]);
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
        } finally {
            try {
                if (isset($this->customer)) {
                    $this->restoreBudiOriginalValues();
                    $this->assertDatabaseHas('users', [
                        'id' => $this->customer->id,
                        'email' => $this->customer->email,
                        ...$this->baseline,
                    ]);
                }
                $this->cleanStaleTestData();
                $this->assertSame(0, DB::table('users')
                    ->where('email', 'like', '%.uji.%')
                    ->orWhere('customer_id', 'like', 'UJI-%')
                    ->count());
            } finally {
                parent::tearDown();
            }
        }
    }

    private function cleanStaleTestData(): void
    {
        DB::table('users')
            ->where(function ($query): void {
                $query->where('email', 'like', '%.uji.%')
                    ->orWhere('customer_id', 'like', 'UJI-%');
            })
            ->delete();
    }

    private function restoreBudiOriginalValues(): void
    {
        if (isset($this->customer)) {
            User::query()->whereKey($this->customer->id)->update($this->baseline);
        }
    }

    private function loginAsBendahara(Browser $browser): void
    {
        $this->loginAsRole($browser, 'bendahara@gmail.com', '@login-role-bendahara', '/bendahara/dashboard');
    }

    private function loginAsMasyarakat(Browser $browser): void
    {
        $this->loginAsRole($browser, 'rina@gmail.com', '@login-role-masyarakat', '/masyarakat/dashboard');
    }

    private function loginAsRole(Browser $browser, string $email, string $roleSelector, string $dashboard): void
    {
        $browser->driver->manage()->deleteAllCookies();
        $browser->visit('/login')
            ->waitFor('form', 15)
            ->click($roleSelector)
            ->type('email', $email)
            ->type('password', 'password123')
            ->press('Masuk ke Akun');

        try {
            $browser->waitForLocation($dashboard, 20);
        } catch (TimeoutException $exception) {
            $browser->screenshot('gagal-login');
            $body = $browser->driver->findElement(WebDriverBy::tagName('body'))->getText();
            $loginErrors = [
                'Email atau password yang Anda masukkan salah.',
                'Anda tidak memiliki akses untuk peran ini.',
                'Akun Anda tidak aktif. Silakan hubungi pengelola.',
                'Email wajib diisi.',
                'Password wajib diisi.',
                'Peran wajib dipilih.',
                'Format email tidak valid.',
                'Peran tidak valid.',
            ];

            foreach ($loginErrors as $message) {
                if (str_contains($body, $message)) {
                    $browser->assertSee($message);
                    throw new \RuntimeException('Login gagal: '.$message, 0, $exception);
                }
            }

            $browser->assertSee('Email atau password yang Anda masukkan salah.');
            throw new \RuntimeException('Login gagal tanpa pesan validasi yang dikenali.', 0, $exception);
        }
    }

    private function assertAccessDenied(Browser $browser, string $attemptedPath, string $screenshot): void
    {
        $browser->pause(800);
        $path = parse_url($browser->driver->getCurrentURL(), PHP_URL_PATH);
        $body = $browser->driver->findElement(WebDriverBy::tagName('body'))->getText();
        $denied = $path !== $attemptedPath
            || str_contains($body, '403')
            || str_contains($body, 'Akses ditolak.');

        $this->assertTrue($denied, 'Akun Masyarakat dapat membuka halaman profil Bendahara tanpa penolakan.');
        $browser->screenshot($screenshot);
    }

    private function detailPath(): string
    {
        return '/bendahara/pengguna/'.$this->customer->id;
    }

    private function clickAndWaitForPath(Browser $browser, string $selector, string $path): void
    {
        $browser->scrollIntoView($selector)
            ->pause(300)
            ->click($selector);

        try {
            $browser->waitForLocation($path, 3);
        } catch (TimeoutException) {
            $encodedSelector = json_encode($selector, JSON_THROW_ON_ERROR);
            $browser->script("document.querySelector({$encodedSelector}).click();");
            $browser->waitForLocation($path, 15);
        }
    }

    private function openDetail(Browser $browser): void
    {
        $detailSelector = '[dusk="btn-detail-'.$this->customer->id.'"]';
        $browser->visit('/bendahara/pengguna')
            ->waitFor($detailSelector)
            ->assertSee($this->customer->name)
            ->assertPresent($detailSelector);
        $this->clickAndWaitForPath($browser, $detailSelector, $this->detailPath());
        $browser->waitFor('@field-name', 15)
            ->assertPathIs($this->detailPath());
    }

    private function openEdit(Browser $browser): void
    {
        $this->openDetail($browser);
        $this->clickAndWaitForPath($browser, '[dusk="btn-edit"]', $this->detailPath().'/profil/edit');
        $browser->waitFor('@field-name', 15)
            ->assertPathIs($this->detailPath().'/profil/edit');
    }

    private function setFormValue(Browser $browser, string $field, string $value): void
    {
        $encodedValue = json_encode($value, JSON_THROW_ON_ERROR);
        $browser->script("const field = document.querySelector('[name=\\\"{$field}\\\"]'); field.value = {$encodedValue}; field.dispatchEvent(new Event('input', { bubbles: true })); field.dispatchEvent(new Event('change', { bubbles: true }));");
    }

    private function submitForm(Browser $browser): void
    {
        $browser->waitForReload(function () use ($browser): void {
            $browser->script("document.querySelector('form').requestSubmit();");
        }, 15);
    }

    /** AT-01 Daftar Manajemen Pengguna menampilkan Budi Santoso. */
    public function test_at01_bendahara_melihat_budi_di_daftar_pengguna(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna')
                ->waitFor('[dusk="btn-detail-'.$this->customer->id.'"]')
                ->assertPathIs('/bendahara/pengguna')
                ->assertSee($this->customer->name)
                ->assertPresent('[dusk="btn-detail-'.$this->customer->id.'"]')
                ->assertPresent('[dusk="btn-edit-'.$this->customer->id.'"]')
                ->pause(800)
                ->screenshot('pbi06-at01-daftar-budi-asli');
        });
    }

    /** AT-02 Detail Budi menampilkan nilai database untuk identitas dan kontak. */
    public function test_at02_detail_budi_sesuai_database(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $this->openDetail($browser);
            $browser->assertSee('Detail Pelanggan')
                ->assertInputValue('@field-name', $this->customer->name)
                ->assertInputValue('@field-email', $this->customer->email)
                ->assertSee($this->customer->customer_id)
                ->assertInputValue('@field-phone', $this->customer->phone)
                ->assertInputValue('@field-address', $this->customer->address)
                ->pause(800)
                ->screenshot('pbi06-at02-detail-budi-asli');
        });
    }

    /** AT-03 Form edit Budi menampilkan nilai sebelumnya tanpa disimpan. */
    public function test_at03_form_edit_budi_terisi_nilai_database(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $this->openEdit($browser);
            $browser->assertInputValue('@field-name', $this->customer->name)
                ->assertInputValue('@field-email', $this->customer->email)
                ->assertInputValue('@field-phone', $this->customer->phone)
                ->assertInputValue('@field-address', $this->customer->address)
                ->assertSee($this->customer->customer_id)
                ->assertMissing('[name="customer_id"]')
                ->pause(800)
                ->screenshot('pbi06-at03-edit-budi-asli');
        });
    }

    /** AT-04 Hanya alamat Budi yang diubah, lalu diverifikasi di database. */
    public function test_at04_bendahara_mengubah_alamat_budi_valid(): void
    {
        $updatedAddress = $this->originalValues['address'].' AT04';

        $this->browse(function (Browser $browser) use ($updatedAddress): void {
            $this->loginAsBendahara($browser);
            $this->openEdit($browser);
            $this->setFormValue($browser, 'address', $updatedAddress);
            $this->submitForm($browser);
            $browser->waitForText('Data pelanggan berhasil diperbarui.', 15)
                ->assertPathIs($this->detailPath())
                ->assertInputValue('@field-name', $this->originalValues['name'])
                ->assertInputValue('@field-address', $updatedAddress)
                ->screenshot('pbi06-at04-simpan-alamat-valid');
        });

        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id,
            'name' => $this->originalValues['name'],
            'address' => $updatedAddress,
        ]);
    }

    /** AT-05 Nama wajib dikosongkan dan database harus tetap pada nilai asli. */
    public function test_at05_nama_kosong_menampilkan_validasi_tanpa_perubahan(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $this->openEdit($browser);
            $this->setFormValue($browser, 'name', '');
            $browser->script("document.querySelector('form').noValidate = true;");
            $this->submitForm($browser);
            $browser->waitForText('The name field is required.', 15)
                ->assertPathIs($this->detailPath().'/profil/edit')
                ->pause(800)
                ->screenshot('pbi06-at05-validasi-nama-wajib');
        });

        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id,
            'name' => $this->originalValues['name'],
            'phone' => $this->originalValues['phone'],
            'address' => $this->originalValues['address'],
            'status' => $this->originalValues['status'],
        ]);
    }

    /** AT-06 Telepon berisi huruf diharapkan menghasilkan error dan tidak tersimpan. */
    public function test_at06_telepon_huruf_menampilkan_error_tanpa_perubahan(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $this->openEdit($browser);
            $this->setFormValue($browser, 'phone', 'telepon-invalid');
            $browser->script("document.querySelector('form').noValidate = true;");
            $this->submitForm($browser);
            $browser->waitFor('@error-phone', 15)
                ->assertPathIs($this->detailPath().'/profil/edit')
                ->assertSeeIn('@error-phone', 'Nomor telepon hanya boleh berisi angka.')
                ->assertDontSee('Data pelanggan berhasil diperbarui.')
                ->pause(800)
                ->screenshot('pbi06-at06-validasi-telepon-huruf');
        });

        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id,
            'name' => $this->originalValues['name'],
            'phone' => $this->originalValues['phone'],
            'address' => $this->originalValues['address'],
            'status' => $this->originalValues['status'],
        ]);
    }

    /** AT-07 Setelah menyimpan alamat, detail Budi menampilkan nilai terbaru. */
    public function test_at07_detail_budi_menampilkan_alamat_terbaru_setelah_simpan(): void
    {
        $updatedAddress = $this->originalValues['address'].' AT07';

        $this->browse(function (Browser $browser) use ($updatedAddress): void {
            $this->loginAsBendahara($browser);
            $this->openEdit($browser);
            $this->setFormValue($browser, 'address', $updatedAddress);
            $this->submitForm($browser);
            $browser->waitForText('Data pelanggan berhasil diperbarui.', 15)
                ->assertPathIs($this->detailPath())
                ->visit('/bendahara/pengguna')
                ->waitFor('[dusk="btn-detail-'.$this->customer->id.'"]')
                ->assertPresent('[dusk="btn-detail-'.$this->customer->id.'"]');
            $this->clickAndWaitForPath($browser, '[dusk="btn-detail-'.$this->customer->id.'"]', $this->detailPath());
            $browser->waitFor('@field-name', 15)
                ->assertPathIs($this->detailPath())
                ->assertInputValue('@field-name', $this->originalValues['name'])
                ->assertInputValue('@field-address', $updatedAddress)
                ->pause(800)
                ->screenshot('pbi06-at07-detail-alamat-terbaru');
        });

        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id,
            'name' => $this->originalValues['name'],
            'address' => $updatedAddress,
        ]);
    }

    /** AT-08 Masyarakat tidak dapat membuka URL edit pelanggan Bendahara. */
    public function test_at08_masyarakat_ditolak_membuka_edit_pelanggan(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsMasyarakat($browser);
            $editPath = $this->detailPath().'/profil/edit';
            $browser->visit($editPath);
            $this->assertAccessDenied($browser, $editPath, 'pbi06-at08-akses-ditolak');
        });
    }

    /** AT-09 Bendahara membuka ID pelanggan yang tidak tersedia. */
    public function test_at09_bendahara_melihat_404_untuk_pelanggan_tidak_ditemukan(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $missingPath = '/bendahara/pengguna/999999';
            $browser->visit($missingPath)
                ->waitUsing(15, 100, function () use ($browser): bool {
                    $body = $browser->driver->findElement(WebDriverBy::tagName('body'))->getText();
                    $normalized = mb_strtolower($body);

                    return str_contains($body, '404')
                        || str_contains($normalized, 'not found')
                        || str_contains($normalized, 'tidak ditemukan');
                }, 'Halaman pelanggan yang hilang tidak menampilkan pesan 404/tidak ditemukan.');

            $browser->pause(800)
                ->screenshot('pbi06-at09-pelanggan-tidak-ditemukan');
        });
    }
}
