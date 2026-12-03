<?php

namespace Tests\Feature;

use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * GET /api/drivers/me/behavior-summary — driver melihat statistik
 * perilakunya SENDIRI (lihat DriverBehaviorController). Angka yang
 * dihasilkan harus identik dengan yang TMS lihat lewat
 * TmsController::behaviorSummary untuk driver+periode yang sama (satu
 * sumber kebenaran, DriverBehaviorService).
 */
class DriverBehaviorControllerTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithPodData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/drivers/me/behavior-summary')->assertUnauthorized();
    }

    public function test_me_returns_own_behavior_stats(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->travelTo(now()->setTime(12, 0));
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(2)]);
        $this->markTracking($shipment, PodTracking::STATUS_SELESAI, ['recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/behavior-summary');

        $response->assertOk();
        $response->assertJsonPath('total_shipments', 1);
        $response->assertJsonPath('total_driving_minutes', 120);
    }

    public function test_me_does_not_include_other_drivers_shipments(): void
    {
        $driver = $this->createDriver();
        $otherDriver = $this->createDriver();
        $this->travelTo(now()->setTime(12, 0));
        $otherShipment = $this->createShipment($otherDriver, ['syop_id_dsd' => 20000]);
        $this->markTracking($otherShipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/behavior-summary');

        $response->assertOk();
        $response->assertJsonPath('total_shipments', 0);
    }

    public function test_me_includes_previous_period_trend(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/behavior-summary');

        $response->assertOk();
        $response->assertJsonStructure(['period', 'previous_period' => ['period', 'total_shipments']]);
    }

    public function test_me_respects_date_range_query_params(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => '2026-01-15 08:00:00']);

        Sanctum::actingAs($driver);

        $inRange = $this->getJson('/api/drivers/me/behavior-summary?date_from=2026-01-01&date_to=2026-01-31');
        $inRange->assertJsonPath('total_shipments', 1);

        $outOfRange = $this->getJson('/api/drivers/me/behavior-summary?date_from=2026-02-01&date_to=2026-02-28');
        $outOfRange->assertJsonPath('total_shipments', 0);
    }
}
