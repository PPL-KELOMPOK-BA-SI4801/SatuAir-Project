<?php

namespace Tests\Browser\Support;

use RuntimeException;

/** Persiapan khusus tes untuk perintah asli `php artisan dusk`. */
final class NativeDuskRuntime
{
    private static $lock;
    private static $server;

    public static function start(): void
    {
        // Kompatibilitas runner lama: guard test tetap memeriksa DB dan server.
        if (getenv('DUSK_TESTING') === '1') {
            return;
        }
        foreach ($_SERVER['argv'] ?? [] as $argument) {
            if (in_array($argument, ['--list-tests', '--list-tests-xml', '--list-groups'], true)) {
                return;
            }
        }

        $root = dirname(__DIR__, 3);
        $runtime = $root.'/storage/framework/testing/dusk';
        $artifacts = $root.'/tests/Browser/artifacts';
        foreach ([$runtime, $runtime.'/sessions', $runtime.'/views', $artifacts] as $directory) {
            if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                throw new RuntimeException('Tidak dapat membuat folder runtime Dusk.');
            }
        }
        self::$lock = fopen($runtime.'/run.lock', 'c');
        if (! self::$lock || ! flock(self::$lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Tes Dusk lain sedang berjalan. Tunggu hingga selesai.');
        }
        register_shutdown_function([self::class, 'stop']);

        $port = filter_var(getenv('DUSK_PORT') ?: 8002, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        if ($port === false) {
            throw new RuntimeException('DUSK_PORT harus berupa port antara 1024 dan 65535.');
        }
        $socket = @stream_socket_server('tcp://127.0.0.1:'.$port, $errorCode, $errorMessage);
        if (! $socket) {
            throw new RuntimeException("Port Dusk {$port} sedang dipakai. Hentikan server uji sebelumnya.");
        }
        fclose($socket);

        // Selalu memakai nama DB uji tetap; tidak mengambil DB_DATABASE dari .env.
        $variables = [
            'APP_ENV' => 'dusk', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_URL' => 'http://127.0.0.1:'.$port,
            'APP_CONFIG_CACHE' => 'bootstrap/cache/config.dusk.php',
            'APP_ROUTES_CACHE' => 'bootstrap/cache/routes.dusk.php',
            'APP_EVENTS_CACHE' => 'bootstrap/cache/events.dusk.php',
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306',
            'DB_DATABASE' => 'satuair_dusk_jira', 'DB_URL' => '',
            'DB_USERNAME' => getenv('DUSK_DB_USERNAME') ?: 'root',
            'DB_PASSWORD' => getenv('DUSK_DB_PASSWORD') ?: '',
            'DUSK_TESTING' => '1',
            'DUSK_HEADLESS' => getenv('DUSK_HEADLESS_DISABLED') ? 'false' : (getenv('DUSK_HEADLESS') ?: 'false'),
            'DUSK_STEP_DELAY' => getenv('DUSK_STEP_DELAY') !== false ? getenv('DUSK_STEP_DELAY') : '1000',
            'DUSK_TYPE_DELAY' => getenv('DUSK_TYPE_DELAY') ?: '0',
            'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'satuair_dusk_jira_session',
            'CACHE_STORE' => 'array', 'BCRYPT_ROUNDS' => '4',
            'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'LOG_CHANNEL' => 'single', 'LOG_LEVEL' => 'error', 'VIEW_COMPILED_PATH' => $runtime.'/views',
        ];
        foreach ($variables as $name => $value) {
            putenv($name.'='.$value);
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        require $root.'/tests/Browser/Support/create-database.php';

        $stamp = date('Ymd-His');
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', 'public', 'tests/Browser/Support/server.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $artifacts.'/server-'.$stamp.'.out.log', 'a'], 2 => ['file', $artifacts.'/server-'.$stamp.'.err.log', 'a']],
            $pipes, $root, null, ['bypass_shell' => true, 'create_new_console' => false]
        );
        if (! is_resource(self::$server)) {
            throw new RuntimeException('Server Dusk tidak dapat dimulai.');
        }
        fclose($pipes[0]);
        // Pemuatan pertama autoload/view pada Windows dapat melebihi dua detik.
        // Tetap tunggu bukti header DB uji, bukan menganggap port terbuka sudah siap.
        $deadline = microtime(true) + 45;
        do {
            $headers = @get_headers($variables['APP_URL'].'/login', true,
                stream_context_create(['http' => ['timeout' => 15]]));
            if (($headers['X-SatuAir-Dusk-Database'] ?? null) === 'satuair_dusk_jira') {
                echo 'Dusk: '.$variables['APP_URL'].' | DB satuair_dusk_jira | jeda '.$variables['DUSK_STEP_DELAY']." ms\n";
                return;
            }
            if (! proc_get_status(self::$server)['running']) {
                break;
            }
            usleep(200000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Server Dusk belum siap. Periksa log di tests/Browser/artifacts/.');
    }

    public static function stop(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
        if (is_resource(self::$lock)) {
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;
        }
    }
}
