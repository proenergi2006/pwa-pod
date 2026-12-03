<?php

namespace Tests\Feature;

use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** GET /api/tms/trip-metrics — bahan Penilaian Driver di TMS. */
class TripMetricsTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
        config(['services.tms.api_key' => 'test-tms-key']);
    }

    private function fetch(string $query = '')
    {
        return $this->withHeader('X-TMS-Api-Key', 'test-tms-key')->getJson('/api/tms/trip-metrics'.$query);
    }

    public function test_requires_api_key(): void
    {
        $this->getJson('/api/tms/trip-metrics')->assertUnauthorized();
    }

    public function test_only_completed_trips_with_events_km_and_sop(): void
    {
        $driver = $this->createDriver();
        $done = $this->createShipment($driver, ['no_spj' => 'SPJ-1', 'kendaraan_plat' => 'B 1 XX']);
        $running = $this->createShipment($driver, ['no_spj' => 'SPJ-2']);

        $this->markTracking($done, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(6)]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(1)]);
        $this->markTracking($running, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(2)]);

        // Dua titik ngebut berurutan (satu episode, puncak 100) + rem mendadak (selisih 60 dalam 5 dtk).
        $base = now()->subHours(5);
        foreach ([[0, 60], [5, 120], [10, 95], [15, 100], [40, 50]] as [$sec, $speed]) {
            $done->locationPings()->create(['latitude' => -6.2 + $sec / 10000, 'longitude' => 106.8, 'speed_kmh' => $speed, 'recorded_at' => $base->copy()->addSeconds($sec)]);
        }
        $done->pretripChecklist()->create(['dokumen_lengkap' => true, 'segel_sesuai' => true, 'kendaraan_siap' => true, 'recorded_at' => now(), 'detail' => ['items' => [['s' => 'ok'], ['s' => 'x'], ['s' => 'o'], ['s' => 'na']]]]);

        $response = $this->fetch()->assertOk();

        $rows = collect($response->json('data'));
        $this->assertCount(1, $rows);
        $trip = $rows->first();
        $this->assertSame('SPJ-1', $trip['no_spj']);
        $this->assertGreaterThan(0, $trip['km']);

        $speeding = collect($trip['events'])->where('type', 'speeding');
        $this->assertCount(1, $speeding);
        $this->assertEquals(120, $speeding->first()['speed_kmh']);
        $this->assertTrue(collect($trip['events'])->contains('type', 'harsh_braking'));

        $this->assertTrue($trip['sop']['p2h_berangkat']);
        $this->assertFalse($trip['sop']['p2h_pulang']);
        $this->assertSame(2, $trip['sop']['p2h_masalah_berangkat']);
        $this->assertFalse($trip['sop']['tanda_tangan']);
    }

    public function test_period_filter_excludes_trips_started_outside(): void
    {
        $driver = $this->createDriver();
        $old = $this->createShipment($driver);
        $this->markTracking($old, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subMonths(3)]);
        $this->markTracking($old, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subMonths(3)->addHours(4)]);

        $this->assertCount(0, $this->fetch()->json('data'));
        $this->assertCount(1, $this->fetch('?date_from='.now()->subMonths(4)->toDateString().'&date_to='.now()->subMonths(2)->toDateString())->json('data'));
    }
}
