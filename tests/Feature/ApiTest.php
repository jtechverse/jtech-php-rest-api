<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * Feature test end-to-end: menjalankan migrasi ke SQLite sementara,
 * menyalakan `php -S`, lalu memanggil API sungguhan.
 */
final class ApiTest extends TestCase
{
    private static string $root;
    private static string $dbPath;
    private static string $baseUrl;
    private static mixed $serverProcess = null;
    private static string $serverLog;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        self::$dbPath = self::$root . '/storage/testing-' . uniqid() . '.sqlite';
        self::$serverLog = self::$root . '/storage/testing-server.log';

        $port = self::freePort();
        self::$baseUrl = "http://127.0.0.1:{$port}";

        self::cleanRateLimitFiles();
        self::runMigrations();

        $env = self::processEnv();

        self::$serverProcess = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', self::$root . '/public'],
            [
                0 => ['pipe', 'r'],
                1 => ['file', self::$serverLog, 'w'],
                2 => ['file', self::$serverLog, 'a'],
            ],
            $pipes,
            self::$root,
            $env,
        );

        self::assertNotFalse(self::$serverProcess, 'Gagal menyalakan server test.');

        // Tunggu server siap (maks ~10 detik).
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            try {
                [$status] = self::http('GET', '/');
                if ($status === 200) {
                    $ready = true;
                    break;
                }
            } catch (\Throwable) {
            }
            usleep(100_000);
        }

        if (!$ready) {
            $log = is_file(self::$serverLog) ? (string) file_get_contents(self::$serverLog) : '';
            self::fail("Server test tidak siap.\nLog:\n{$log}");
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
            self::$serverProcess = null;
        }

        foreach (glob(self::$dbPath . '*') ?: [] as $file) {
            @unlink($file);
        }
        @unlink(self::$serverLog);
        self::cleanRateLimitFiles();
    }

    public function testHealthAndRouting(): void
    {
        [$status, $body] = self::http('GET', '/');
        self::assertSame(200, $status);
        self::assertTrue($body['success']);
        self::assertSame('Server up', $body['message']);

        [$status, $body] = self::http('GET', '/api/v1/health');
        self::assertSame(200, $status);
        self::assertSame('ok', $body['data']['status']);

        [$status, $body] = self::http('GET', '/route-tidak-ada');
        self::assertSame(404, $status);
        self::assertFalse($body['success']);
    }

    public function testAuthAndUsersFlow(): void
    {
        // Tanpa token: ditolak auth.
        [$status] = self::http('GET', '/api/v1/users');
        self::assertSame(401, $status);

        // Register dengan password terlalu pendek: 422.
        [$status, $body] = self::http('POST', '/api/v1/auth/register', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'short',
        ]);
        self::assertSame(422, $status, json_encode($body));

        // Register valid: 201 + Bearer token, password tidak ikut terkirim.
        [$status, $body] = self::http('POST', '/api/v1/auth/register', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);
        self::assertSame(201, $status, json_encode($body));
        self::assertArrayHasKey('access_token', $body['data']);
        self::assertArrayNotHasKey('password', $body['data']['user']);
        self::assertSame('user', $body['data']['user']['role']);
        $token = $body['data']['access_token'];
        $budiId = $body['data']['user']['id'];

        // Register duplikat: 422.
        [$status] = self::http('POST', '/api/v1/auth/register', [
            'name' => 'Budi Lagi',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);
        self::assertSame(422, $status);

        // Login password salah: 401.
        [$status] = self::http('POST', '/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'salahpassword',
        ]);
        self::assertSame(401, $status);

        // Login benar: token baru.
        [$status, $body] = self::http('POST', '/api/v1/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);
        self::assertSame(200, $status, json_encode($body));
        $token = $body['data']['access_token'];

        // Me dengan token.
        [$status, $body] = self::http('GET', '/api/v1/auth/me', null, $token);
        self::assertSame(200, $status, json_encode($body));
        self::assertSame('budi@example.com', $body['data']['email']);

        // Buat user kedua lewat CRUD.
        [$status, $body] = self::http('POST', '/api/v1/users', [
            'name' => 'Sari',
            'email' => 'sari@example.com',
            'password' => 'rahasia123',
        ], $token);
        self::assertSame(201, $status, json_encode($body));
        $sariId = $body['data']['id'];

        // Detail & daftar.
        [$status, $body] = self::http('GET', "/api/v1/users/{$sariId}", null, $token);
        self::assertSame(200, $status);
        self::assertSame('Sari', $body['data']['name']);

        [$status, $body] = self::http('GET', '/api/v1/users', null, $token);
        self::assertSame(200, $status);
        self::assertSame(2, $body['meta']['total']);

        // Detail user tidak ada: 404 dari model binding.
        [$status] = self::http('GET', '/api/v1/users/tidak-ada-id', null, $token);
        self::assertSame(404, $status);

        // Hapus sebagai non-admin: 403.
        [$status] = self::http('DELETE', "/api/v1/users/{$sariId}", null, $token);
        self::assertSame(403, $status);

        // Logout mematikan token lama.
        [$status] = self::http('POST', '/api/v1/auth/logout', null, $token);
        self::assertSame(200, $status);

        [$status] = self::http('GET', '/api/v1/auth/me', null, $token);
        self::assertSame(401, $status);

        // User pertama masih ada (cek lewat login ulang tidak perlu;
        // cukup pastikan variabel id terisi sebagai dokumentasi alur).
        self::assertNotEmpty($budiId);
    }

    public function testScheduleCommands(): void
    {
        [$exitCode, $output] = self::runCli(['schedule:list']);
        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('tokens:prune-expired', $output);
        self::assertStringContainsString('rate-limits:prune', $output);
        self::assertStringContainsString('0 3 * * *', $output);

        // --force menjalankan semua event walau bukan jam due-nya:
        // prune token, prune rate-limit, dan command `cache:clear`.
        [$exitCode, $output] = self::runCli(['schedule:run', '--force']);
        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('tokens:prune-expired', $output);
        self::assertStringContainsString('rate-limits:prune', $output);
        self::assertStringContainsString('cache:clear-expired', $output);
    }

    /**
     * @param  array<int, string>  $cliArgs
     * @return array{0: int, 1: string}
     */
    private static function runCli(array $cliArgs): array
    {
        $process = proc_open(
            array_merge([PHP_BINARY, self::$root . '/jtech'], $cliArgs),
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            self::$root,
            self::processEnv(),
        );

        self::assertNotFalse($process, 'Gagal menjalankan CLI: ' . implode(' ', $cliArgs));
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [$exitCode, $stdout . $stderr];
    }

    /**
     * @return array{0: int, 1: array|null}
     */
    private static function http(string $method, string $path, ?array $json = null, ?string $token = null): array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $json !== null ? json_encode($json) : '',
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);

        $raw = @file_get_contents(self::$baseUrl . $path, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
                $status = (int) $m[1];
            }
        }

        $decoded = $raw !== false && $raw !== '' ? json_decode($raw, true) : null;

        return [$status, is_array($decoded) ? $decoded : null];
    }

    private static function processEnv(): array
    {
        $env = getenv();
        if (!is_array($env)) {
            $env = [];
        }

        return array_merge($env, [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'true',
            'APP_KEY' => 'testing-secret-key-minimum-16-chars',
            'DB_DRIVER' => 'sqlite',
            'DB_DATABASE' => str_replace('\\', '/', self::$dbPath),
            'RATE_LIMIT_DRIVER' => 'file',
            'RATE_LIMIT_CONNECTION' => 'main',
        ]);
    }

    private static function runMigrations(): void
    {
        $process = proc_open(
            [PHP_BINARY, self::$root . '/jtech', 'migrate'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            self::$root,
            self::processEnv(),
        );

        self::assertNotFalse($process, 'Gagal menjalankan migrasi test.');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, "Migrasi gagal.\nstdout: {$stdout}\nstderr: {$stderr}");
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) $name, strrpos((string) $name, ':') + 1);
    }

    private static function cleanRateLimitFiles(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (glob($root . '/storage/cache/rate_limit/*.json') ?: [] as $file) {
            @unlink($file);
        }
    }
}
