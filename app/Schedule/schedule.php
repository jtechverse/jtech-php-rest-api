<?php

declare(strict_types=1);

use App\Models\ApiToken;
use Carbon\Carbon;
use Jtech\Database\Connection;
use Jtech\Schedule\Scheduler;

/**
 * Definisi jadwal aplikasi.
 *
 * File ini di-load oleh `php jtech schedule:run` (script console dari
 * core engine jauhar/jtech) yang dipanggil cron/Task Scheduler tiap menit;
 * event yang due pada menit berjalan akan dieksekusi di sana.
 *
 * Daftar event: php jtech schedule:list
 */
return function (Scheduler $scheduler): void {
    // Bersihkan Bearer token yang sudah kedaluwarsa setiap hari pukul 03:00.
    $scheduler->call(function (): string {
        $deleted = ApiToken::query()
            ->where('expires_at', '<', Carbon::now()->toDateTimeString())
            ->delete();

        return "expired api tokens deleted: {$deleted}";
    }, '0 3 * * *')
        ->name('tokens:prune-expired')
        ->description('Hapus Bearer token yang sudah kedaluwarsa dari api_tokens');

    // Bersihkan jendela rate-limit yang sudah lewat setiap jam menit ke-15.
    $scheduler->call(function (): string {
        $deleted = Connection::get('main')
            ->query('DELETE FROM rate_limits WHERE reset_at <= ?', [time()])
            ->rowCount();

        return "expired rate_limits deleted: {$deleted}";
    })
        ->hourlyAt(15)
        ->name('rate-limits:prune')
        ->description('Hapus baris rate_limits yang jendelanya sudah berakhir');

    // Bersihkan cache rate-limit yang kedaluwarsa lewat CLI project, 04:00.
    // Event command dijalankan sebagai `php jtech cache:clear`.
    $scheduler->command('cache:clear')
        ->dailyAt('04:00')
        ->name('cache:clear-expired')
        ->description('Bersihkan cache rate limit yang kedaluwarsa (php jtech cache:clear)');
};
