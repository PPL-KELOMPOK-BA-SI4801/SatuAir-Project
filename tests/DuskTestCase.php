<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;

abstract class DuskTestCase extends BaseTestCase
{
    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail() && ! getenv('DUSK_DRIVER_URL')) {
            static::startChromeDriver(['--port=9515']);

            // Process::start() tidak menunggu port siap. ChromeDriver yang baru
            // diunduh di Windows dapat terlambat membuka port untuk tes pertama.
            $deadline = microtime(true) + 10;
            do {
                $connection = @fsockopen('127.0.0.1', 9515, $errorCode, $errorMessage, 0.1);
                if ($connection) {
                    fclose($connection);
                    return;
                }
                usleep(100000);
            } while (microtime(true) < $deadline);

            throw new \RuntimeException('ChromeDriver belum siap pada port 9515. Periksa versi driver dan proses yang memakai port tersebut.');
        }
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
        ])->when(filter_var(getenv('DUSK_HEADLESS') ?: false, FILTER_VALIDATE_BOOLEAN), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        $options->setExperimentalOption('prefs', ['credentials_enable_service' => false, 'profile.password_manager_enabled' => false]);
        if ($binary = getenv('DUSK_CHROME_BINARY')) $options->setBinary($binary);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }
}
