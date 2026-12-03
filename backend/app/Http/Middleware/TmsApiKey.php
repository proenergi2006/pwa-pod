<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi server-to-server untuk endpoint TMS (lihat TmsController) —
 * API key statis lewat header X-TMS-Api-Key, BUKAN Sanctum, karena
 * konsumennya sistem lain (TMS, repo terpisah), bukan pengguna login.
 *
 * Fail-closed dengan sengaja: kalau TMS_API_KEY belum diisi di .env, SEMUA
 * request ditolak (bukan malah lewat tanpa proteksi) — supaya lupa mengisi
 * config saat deploy tidak diam-diam membuka endpoint ini ke siapa pun.
 *
 * Mendukung rotasi tanpa downtime lewat TMS_API_KEY_PREVIOUS (opsional):
 * saat rotasi, isi key baru ke TMS_API_KEY_PREVIOUS lalu key baru ke
 * TMS_API_KEY — kedua key valid selama masa transisi, TMS bisa update
 * konfigurasinya kapan saja tanpa ada request yang gagal. Setelah TMS
 * dipastikan pakai key baru, kosongkan TMS_API_KEY_PREVIOUS.
 *
 * TMS_ALLOWED_IPS (opsional, kosong = tidak ada pembatasan — perilaku
 * default tidak berubah) menambah lapisan pembatasan jaringan: daftar IP
 * server TMS dipisah koma. Ini pelengkap API key (bukan pengganti) — untuk
 * deployment produksi dengan IP server TMS yang tetap/dikenal.
 */
class TmsApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('services.tms.api_key');
        $previous = config('services.tms.previous_api_key');
        $provided = (string) $request->header('X-TMS-Api-Key');

        $matchesCurrent = ! empty($configured) && hash_equals((string) $configured, $provided);
        $matchesPrevious = ! empty($previous) && hash_equals((string) $previous, $provided);

        if (! $matchesCurrent && ! $matchesPrevious) {
            abort(401, 'Invalid or missing TMS API key.');
        }

        $allowedIps = array_filter(array_map('trim', explode(',', (string) config('services.tms.allowed_ips'))));

        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            abort(403, 'This IP address is not allowed to access this endpoint.');
        }

        return $next($request);
    }
}
