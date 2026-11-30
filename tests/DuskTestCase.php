<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Laravel\Dusk\TestCase as BaseTestCase;
use Symfony\Component\Process\Process;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\AfterClass;

abstract class DuskTestCase extends BaseTestCase
{
    private static ?Process $laravelServer = null;

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::startChromeDriver(['--port=9515']);
        }

        $appUrl = $_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://127.0.0.1:8000';
        $host = parse_url($appUrl, PHP_URL_HOST) ?: '127.0.0.1';
        $port = (int) (parse_url($appUrl, PHP_URL_PORT) ?: 8000);

        if (! static::serverIsReachable($host, $port)) {
            static::$laravelServer = new Process(
                [PHP_BINARY, 'artisan', 'serve', '--host='.$host, '--port='.$port],
                dirname(__DIR__)
            );
            static::$laravelServer->start();

            $deadline = microtime(true) + 15;
            while (! static::serverIsReachable($host, $port) && microtime(true) < $deadline) {
                usleep(250_000);
            }

            if (! static::serverIsReachable($host, $port)) {
                static::$laravelServer->stop(1);
                throw new \RuntimeException('Laravel server failed to start for Dusk at '.$host.':'.$port);
            }
        }
    }

    #[AfterClass]
    public static function stopLaravelServer(): void
    {
        static::$laravelServer?->stop(1);
        static::$laravelServer = null;
    }

    private static function serverIsReachable(string $host, int $port): bool
    {
        $connection = @fsockopen($host, $port, $errorCode, $errorMessage, 0.25);
        if (! $connection) return false;

        fclose($connection);
        return true;
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--start-maximized',
            '--disable-gpu',
            '--disable-extensions',
            '--no-first-run',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ]);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }

    /**
     * Browser log collection is best-effort: ChromeDriver may close the session
     * before Dusk's finally block asks for its console log.
     */
    protected function storeConsoleLogsFor($browsers)
    {
        $browsers->each(function ($browser, $key): void {
            try {
                $browser->storeConsoleLog($this->getCallerName().'-'.$key);
            } catch (\Throwable) {
                // A failed log read must not invalidate the browser scenario.
            }
        });
    }
}
