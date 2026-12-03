<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Skor & banding driver milik TMS (Penilaian Driver) — OSPOD hanya jembatan server-to-server (pola sama
 * TmsDriverLicenseClient). syop_driver_id SELALU dari driver yang login (token), tidak pernah dari input klien.
 */
class TmsDriverScoreClient
{
    /** @return array<string, mixed>|null null = TMS tidak terjangkau */
    public function fetch(int $syopDriverId): ?array
    {
        $r = $this->call(fn (string $base, string $key) => Http::withHeaders(['X-OSPOD-Api-Key' => $key])->timeout(8)->get($base.'/ospod/driver-score', ['syop_driver_id' => $syopDriverId]));

        return $r?->successful() ? $r->json('data') : null;
    }

    /** @return array{ok: bool, message?: string, status: int} */
    public function appeal(int $syopDriverId, int $eventId, string $reason): array
    {
        $r = $this->call(fn (string $base, string $key) => Http::withHeaders(['X-OSPOD-Api-Key' => $key])->timeout(8)
            ->post($base.'/ospod/driver-score/appeals', ['syop_driver_id' => $syopDriverId, 'event_id' => $eventId, 'reason' => $reason]));

        if ($r === null) {
            return ['ok' => false, 'message' => 'Server penilaian tidak dapat dihubungi. Coba lagi nanti.', 'status' => 503];
        }

        return $r->successful() ? ['ok' => true, 'status' => 201] : ['ok' => false, 'message' => $r->json('message') ?? 'Banding gagal diajukan.', 'status' => $r->status() === 422 ? 422 : 502];
    }

    /** @param callable(string, string): Response $fn */
    private function call(callable $fn): ?Response
    {
        $base = config('services.tms.base_url');
        $key = config('services.tms.ospod_consumer_api_key');
        if (empty($base) || empty($key)) {
            Log::warning('TmsDriverScoreClient: TMS_API_BASE_URL/TMS_OSPOD_CONSUMER_API_KEY belum dikonfigurasi.');

            return null;
        }

        try {
            return $fn(rtrim($base, '/'), $key);
        } catch (Throwable $e) {
            Log::error('TmsDriverScoreClient: gagal menghubungi TMS.', ['exception' => $e->getMessage()]);

            return null;
        }
    }
}
