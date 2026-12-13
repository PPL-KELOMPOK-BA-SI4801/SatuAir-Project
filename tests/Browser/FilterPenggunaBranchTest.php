<?php

namespace Tests\Browser;

use App\Models\User;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class FilterPenggunaBranchTest extends DuskTestCase
{
    private array $testUsers = [];

    private int $usersBeforeTest = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanStaleTestData();
        $this->usersBeforeTest = User::query()->count();

        $fixtures = [
            'bendahara' => [['email' => 'bendahara@gmail.com', 'role' => 'bendahara']],
            'masyarakat' => [
                ['email' => 'budi@gmail.com', 'role' => 'masyarakat'],
                ['email' => 'rina@gmail.com', 'role' => 'masyarakat'],
            ],
            'petugas' => [['email' => 'petugas@gmail.com', 'role' => 'petugas']],
        ];

        foreach ($fixtures as $role => $accounts) {
            foreach ($accounts as $account) {
                $user = User::query()->where('email', $account['email'])->firstOrFail();
                $this->testUsers[$role][] = $user;

                $this->assertDatabaseHas('users', [
                    'id' => $user->id,
                    'email' => $account['email'],
                    'role' => $account['role'],
                ]);
            }
        }
    }

    protected function tearDown(): void
    {
        $this->cleanStaleTestData();
        $this->assertSame(0, User::query()->where('email', 'like', '%.uji.%@gmail.com')->count(), 'Tidak boleh ada akun uji yang tertinggal.');

        $this->assertSame($this->usersBeforeTest, User::query()->count(), 'Jumlah akun harus kembali seperti sebelum test.');

        parent::tearDown();
    }

    private function cleanStaleTestData(): void
    {
        DB::table('pelanggan')->where('kode', 'like', 'UJI-%')->delete();
        DB::table('users')->where('email', 'like', '%.uji.%@gmail.com')->delete();
    }

    private function loginAsBendahara(Browser $browser): void
    {
        $this->loginAsRole($browser, 'bendahara@gmail.com', '@login-role-bendahara');
    }

    private function loginAsMasyarakat(Browser $browser): void
    {
        $this->loginAsRole($browser, 'rina@gmail.com', '@login-role-masyarakat');
    }

    private function loginAsRole(Browser $browser, string $email, string $roleSelector): void
    {
        $browser->driver->manage()->deleteAllCookies();
        $browser->visit('/login')
            ->waitFor('form', 15)
            ->click($roleSelector)
            ->type('email', $email)
            ->type('password', 'password123')
            ->press('Masuk ke Akun');

        try {
            $browser->waitForLocation(str_contains($roleSelector, 'masyarakat') ? '/masyarakat/dashboard' : '/bendahara/dashboard', 20);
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

        $this->assertTrue($denied, 'Akun Masyarakat dapat membuka halaman Bendahara tanpa penolakan.');
        $browser->screenshot($screenshot);
    }

    private function testName(string $role, int $index = 0): string
    {
        return $this->testUsers[$role][$index]->name;
    }

    private function testEmail(string $role, int $index = 0): string
    {
        return $this->testUsers[$role][$index]->email;
    }

    private function clickFilter(Browser $browser): void
    {
        $browser->script("document.querySelector('[dusk=btn-filter]').scrollIntoView({block: 'center'});");
        $browser->waitForReload(fn (Browser $page) => $page->click('@btn-filter'), 15)
            ->waitFor('@filter-role');
    }

    /** AT-01 Bendahara membuka Manajemen Pengguna dan melihat semua pengguna. */
    public function test_at01_bendahara_melihat_semua_pengguna(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna')
                ->waitFor('@filter-role')
                ->waitFor('@tabel-pengguna')
                ->assertPathIs('/bendahara/pengguna')
                ->assertSee('Manajemen Pengguna')
                ->assertSee($this->testName('bendahara'))
                ->assertSee($this->testEmail('bendahara'))
                ->assertSee($this->testName('masyarakat', 0))
                ->assertSee($this->testEmail('masyarakat', 0))
                ->assertSee($this->testName('masyarakat', 1))
                ->assertSee($this->testEmail('masyarakat', 1))
                ->assertSee($this->testName('petugas'))
                ->assertSee($this->testEmail('petugas'))
                ->pause(800)
                ->screenshot('pbi05-at01-semua-pengguna');
        });
    }

    /** AT-02 Memilih Masyarakat hanya menampilkan akun Masyarakat. */
    public function test_at02_filter_peran_masyarakat_hanya_menampilkan_masyarakat(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna')
                ->waitFor('@filter-role')
                ->waitFor('@tabel-pengguna')
                ->select('@filter-role', 'masyarakat');
            $this->clickFilter($browser);
            $browser->waitFor('@filter-role')->waitFor('@tabel-pengguna');
            $browser->assertPathIs('/bendahara/pengguna')
                ->assertQueryStringHas('role', 'masyarakat')
                ->assertSee($this->testName('masyarakat', 0))
                ->assertSee($this->testEmail('masyarakat', 0))
                ->assertSee($this->testName('masyarakat', 1))
                ->assertSee($this->testEmail('masyarakat', 1))
                ->assertDontSee($this->testEmail('bendahara'))
                ->assertDontSee($this->testEmail('petugas'))
                ->pause(800)
                ->screenshot('pbi05-at02-filter-masyarakat');
        });
    }

    /** AT-03 Memilih Petugas hanya menampilkan akun Petugas. */
    public function test_at03_filter_peran_petugas_hanya_menampilkan_petugas(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna')
                ->waitFor('@filter-role')
                ->waitFor('@tabel-pengguna')
                ->select('@filter-role', 'petugas');
            $this->clickFilter($browser);
            $browser->waitFor('@filter-role')->waitFor('@tabel-pengguna');
            $browser->assertPathIs('/bendahara/pengguna')
                ->assertQueryStringHas('role', 'petugas')
                ->assertSee($this->testName('petugas'))
                ->assertSee($this->testEmail('petugas'))
                ->assertDontSee($this->testEmail('bendahara'))
                ->assertDontSee($this->testEmail('masyarakat', 0))
                ->assertDontSee($this->testEmail('masyarakat', 1))
                ->pause(800)
                ->screenshot('pbi05-at03-filter-petugas');
        });
    }

    /** AT-04 Memilih Admin/Bendahara hanya menampilkan akun Bendahara. */
    public function test_at04_filter_peran_admin_bendahara_hanya_menampilkan_bendahara(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna')
                ->waitFor('@filter-role')
                ->waitFor('@tabel-pengguna')
                ->select('@filter-role', 'bendahara')
                ->assertSelected('@filter-role', 'bendahara');
            $this->clickFilter($browser);
            $browser->waitFor('@filter-role')->waitFor('@tabel-pengguna');
            $browser->assertPathIs('/bendahara/pengguna')
                ->assertQueryStringHas('role', 'bendahara')
                ->assertSee($this->testName('bendahara'))
                ->assertSee($this->testEmail('bendahara'))
                ->assertDontSee($this->testEmail('petugas'))
                ->assertDontSee($this->testEmail('masyarakat', 0))
                ->assertDontSee($this->testEmail('masyarakat', 1))
                ->pause(800)
                ->screenshot('pbi05-at04-filter-admin');
        });
    }

    /** AT-05 Memilih Semua Peran menampilkan seluruh pengguna kembali. */
    public function test_at05_filter_semua_peran_menampilkan_semua_pengguna(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna?role=petugas')
                ->waitFor('@filter-role')
                ->waitFor('@tabel-pengguna')
                ->select('@filter-role', '');
            $this->clickFilter($browser);
            $browser->waitFor('@filter-role')->waitFor('@tabel-pengguna');
            $browser->assertPathIs('/bendahara/pengguna')
                ->assertQueryStringHas('role', '')
                ->assertSee($this->testName('bendahara'))
                ->assertSee($this->testEmail('bendahara'))
                ->assertSee($this->testName('petugas'))
                ->assertSee($this->testEmail('petugas'))
                ->assertSee($this->testName('masyarakat', 0))
                ->assertSee($this->testEmail('masyarakat', 0))
                ->assertSee($this->testName('masyarakat', 1))
                ->assertSee($this->testEmail('masyarakat', 1))
                ->pause(800)
                ->screenshot('pbi05-at05-semua-peran');
        });
    }

    /** AT-06 / TS-06 Filter peran tanpa pengguna menampilkan keadaan kosong. */
    public function test_at06_filter_peran_tanpa_pengguna_menampilkan_pesan_kosong(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsBendahara($browser);
            $browser->visit('/bendahara/pengguna?role=xyz')
                ->waitForText('Tidak ada pengguna')
                ->assertPathIs('/bendahara/pengguna')
                ->assertSee('Tidak ada pengguna')
                ->assertSee('Tidak ditemukan pengguna dengan peran Xyz.')
                ->assertDontSee($this->testEmail('bendahara'))
                ->assertDontSee($this->testEmail('petugas'))
                ->assertDontSee($this->testEmail('masyarakat', 0))
                ->assertDontSee($this->testEmail('masyarakat', 1))
                ->assertMissing('@tabel-pengguna')
                ->pause(800)
                ->screenshot('pbi05-at06-filter-tanpa-hasil');
        });
    }

    /** AT-07 Masyarakat tidak dapat membuka Manajemen Pengguna Bendahara. */
    public function test_at07_masyarakat_ditolak_mengakses_manajemen_pengguna(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsMasyarakat($browser);
            $browser->visit('/bendahara/pengguna');
            $this->assertAccessDenied($browser, '/bendahara/pengguna', 'pbi05-at07-akses-ditolak');
        });
    }
}
