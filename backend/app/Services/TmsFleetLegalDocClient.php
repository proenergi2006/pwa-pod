<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menjembatani ke TMS (repo terpisah) untuk masa berlaku dokumen legal
 * kendaraan (STNK/KIR/PAJAK/IZIN dsb) — data ini murni milik TMS (dientri
 * manual tim TMS), tidak pernah disinkron ke proenergi, jadi OSPOD tidak
 * punya salinan lokalnya sama sekali. Ini panggilan HTTP keluar PERTAMA di
 * OSPOD (arah KEBALIKAN dari integrasi tms.apikey yang sudah ada, di mana
 * TMS yang memanggil OSPOD) — API key server-to-server disimpan di
 * config('services.tms.ospod_consumer_api_key'), TIDAK PERNAH dikirim ke
 * mobile app (app memanggil endpoint OSPOD ini, bukan TMS langsung).
 */
class TmsFleetLegalDocClient
{
    /**
     * null kalau TMS tidak bisa dihubungi/error — dibedakan dari
     * fleet_found:false (yang berarti "TMS terhubung, plat memang belum
     * terdaftar di sana") supaya driver app bisa tampilkan pesan yang tepat.
     *
     * @return array{fleet_found: bool, docs: array<int, array<string, mixed>>}|null
     */
    public function fetchForPlate(string $plateNumber): ?array
    {
        $baseUrl = config('services.tms.base_url');
        $apiKey = config('services.tms.ospod_consumer_api_key');

        if (empty($baseUrl) || empty($apiKey)) {
            Log::warning('TmsFleetLegalDocClient: TMS_API_BASE_URL/TMS_OSPOD_CONSUMER_API_KEY belum dikonfigurasi.');

            return null;
        }

        try {
            $response = Http::withHeaders(['X-OSPOD-Api-Key' => $apiKey])
                ->timeout(5)
                ->get(rtrim($baseUrl, '/').'/ospod/fleet-legal-docs', ['plate_number' => $plateNumber]);

            if (! $response->successful()) {
                Log::warning('TmsFleetLegalDocClient: TMS merespons non-2xx.', ['status' => $response->status()]);

                return null;
            }

            return [
                'fleet_found' => (bool) $response->json('fleet_found'),
                'docs' => $response->json('docs') ?? [],
            ];
        } catch (Throwable $e) {
            Log::error('TmsFleetLegalDocClient: gagal menghubungi TMS.', ['exception' => $e->getMessage()]);

            return null;
        }
    }
}
