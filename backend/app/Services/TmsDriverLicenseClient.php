<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menjembatani ke TMS (repo terpisah) untuk masa berlaku SIM driver sendiri
 * — data ini murni milik TMS (App\Modules\MasterData\Models\Driver, dientri
 * manual tim TMS via Master Data), OSPOD tidak punya salinan lokalnya sama
 * sekali. Pola sama persis dengan TmsFleetLegalDocClient (dipisah jadi kelas
 * sendiri, bukan digabung, karena dua endpoint TMS yang berbeda) — API key
 * server-to-server disimpan di config('services.tms.ospod_consumer_api_key'),
 * TIDAK PERNAH dikirim ke mobile app.
 */
class TmsDriverLicenseClient
{
    /**
     * null kalau TMS tidak bisa dihubungi/error — dibedakan dari
     * driver_found:false (yang berarti "TMS terhubung, driver memang belum
     * tersinkron ke tabel driver lokal TMS") supaya driver app bisa
     * tampilkan pesan yang tepat.
     *
     * @return array{driver_found: bool, license_number: ?string, license_expiry: ?string, is_expired: bool, is_expiring_soon: bool}|null
     */
    public function fetchForDriver(int $syopDriverId): ?array
    {
        $baseUrl = config('services.tms.base_url');
        $apiKey = config('services.tms.ospod_consumer_api_key');

        if (empty($baseUrl) || empty($apiKey)) {
            Log::warning('TmsDriverLicenseClient: TMS_API_BASE_URL/TMS_OSPOD_CONSUMER_API_KEY belum dikonfigurasi.');

            return null;
        }

        try {
            $response = Http::withHeaders(['X-OSPOD-Api-Key' => $apiKey])
                ->timeout(5)
                ->get(rtrim($baseUrl, '/').'/ospod/driver-license-status', ['syop_driver_id' => $syopDriverId]);

            if (! $response->successful()) {
                Log::warning('TmsDriverLicenseClient: TMS merespons non-2xx.', ['status' => $response->status()]);

                return null;
            }

            return [
                'driver_found' => (bool) $response->json('driver_found'),
                'license_number' => $response->json('license_number'),
                'license_expiry' => $response->json('license_expiry'),
                'is_expired' => (bool) $response->json('is_expired'),
                'is_expiring_soon' => (bool) $response->json('is_expiring_soon'),
            ];
        } catch (Throwable $e) {
            Log::error('TmsDriverLicenseClient: gagal menghubungi TMS.', ['exception' => $e->getMessage()]);

            return null;
        }
    }
}
