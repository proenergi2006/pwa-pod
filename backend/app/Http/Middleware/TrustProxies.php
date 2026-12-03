<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Daftar proxy tepercaya dibaca dari config('app.trusted_proxies') (env TRUSTED_PROXIES)
 * SAAT REQUEST, bukan saat bootstrap — env() di bootstrap/app.php tidak andal bila
 * `php artisan config:cache` dipakai.
 *
 * Kenapa penting: tanpa ini, di belakang proxy (Nginx / Cloudflare Tunnel / Vite dev
 * proxy) semua request tampak berasal dari IP proxy, sehingga throttle per-IP
 * (mis. `throttle:10,1` di /auth/login) menjadi SATU kuota yang dipakai bersama
 * seluruh driver — satu orang bisa mengunci login semua orang.
 *
 * Aturan keamanan: X-Forwarded-For hanya dipercaya bila request datang LANGSUNG dari
 * proxy yang terdaftar. Default (kosong) = tidak percaya header apa pun, sehingga klien
 * tidak bisa memalsukan IP untuk menghindari throttle bila API terbuka langsung.
 *
 * Nilai TRUSTED_PROXIES: kosong | IP/CIDR dipisah koma (mis. "127.0.0.1,10.0.0.0/8") | "*".
 * Pakai "*" hanya bila API TIDAK PERNAH dapat dijangkau selain lewat proxy tepercaya.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $configured = config('app.trusted_proxies');

        if ($configured === null || trim((string) $configured) === '') {
            return parent::proxies();
        }

        $configured = trim((string) $configured);

        if ($configured === '*' || $configured === '**') {
            return $configured;
        }

        return array_values(array_filter(array_map('trim', explode(',', $configured))));
    }
}
