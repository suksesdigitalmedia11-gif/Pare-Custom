<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Menjalankan `shift:auto-close` paling banyak sekali per hari.
 *
 * Kenapa perlu: `routes/console.php` sudah menjadwalkan `shift:auto-close`
 * setiap 00:01, tetapi Laravel scheduler hanya berjalan bila ada cron
 * `php artisan schedule:run` di server. Di shared hosting cron itu tidak
 * terpasang (tabel shift_auto_closes kosong, shift lintas hari tidak pernah
 * terdeteksi), sehingga blokir akun admin/kepala_toko tidak pernah aktif.
 *
 * Kelas ini menjadikannya mandiri: pada request pertama setiap hari, pengecekan
 * dijalankan sekali. Aman dipanggil berulang karena ditandai lewat cache dan
 * perintahnya sendiri hanya menutup shift yang dimulai sebelum hari ini.
 */
class ShiftAutoCloseService
{
    private const CACHE_KEY = 'shift-auto-close:last-run';

    public function runIfDue(): void
    {
        $today = now()->toDateString();

        if (Cache::get(self::CACHE_KEY) === $today) {
            return;
        }

        // Tandai lebih dulu agar dua request bersamaan tidak menjalankan dua kali.
        Cache::put(self::CACHE_KEY, $today, now()->addDay());

        Artisan::call('shift:auto-close');
    }
}
