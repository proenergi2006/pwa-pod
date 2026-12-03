<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * GET /api/drivers/me/vehicle-legal-status — proxy ke TMS (repo terpisah,
 * lihat App\Services\TmsFleetLegalDocClient) untuk masa berlaku dokumen
 * legal kendaraan yang sedang dipakai driver.
 */
class DriverVehicleLegalStatusTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSyncService();

        config([
            'services.tms.base_url' => 'http://tms.test/api/v1',
            'services.tms.ospod_consumer_api_key' => 'fake-key',
        ]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/drivers/me/vehicle-legal-status')->assertUnauthorized();
    }

    public function test_returns_no_vehicle_when_driver_has_no_active_shipment(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/vehicle-legal-status');

        $response->assertOk()->assertJson([
            'plate_number' => null,
            'tms_reachable' => true,
            'fleet_found' => false,
            'docs' => [],
        ]);
    }

    public function test_returns_legal_docs_for_active_shipment_vehicle(): void
    {
        $driver = $this->createDriver();
        $this->createShipment($driver, ['kendaraan_plat' => 'B 9123 PE']);
        Sanctum::actingAs($driver);

        Http::fake([
            '*/ospod/fleet-legal-docs*' => Http::response([
                'plate_number' => 'B 9123 PE',
                'fleet_found' => true,
                'docs' => [
                    ['doc_type' => 'STNK', 'expiry_date' => now()->addDays(10)->toDateString(), 'is_expired' => false, 'is_expiring_soon' => true],
                ],
            ], 200),
        ]);

        $response = $this->getJson('/api/drivers/me/vehicle-legal-status');

        $response->assertOk()->assertJson([
            'plate_number' => 'B 9123 PE',
            'tms_reachable' => true,
            'fleet_found' => true,
        ]);
        $response->assertJsonCount(1, 'docs');
        $response->assertJsonPath('docs.0.doc_type', 'STNK');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/ospod/fleet-legal-docs')
            && str_contains($request->url(), 'plate_number=B')
            && $request->header('X-OSPOD-Api-Key') === ['fake-key']);
    }

    public function test_ignores_completed_shipment_vehicle(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['kendaraan_plat' => 'B 1111 AA']);
        $this->markTracking($shipment, 'selesai');
        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/vehicle-legal-status');

        $response->assertOk()->assertJson([
            'plate_number' => null,
            'fleet_found' => false,
        ]);
    }

    public function test_reports_tms_unreachable_gracefully(): void
    {
        $driver = $this->createDriver();
        $this->createShipment($driver, ['kendaraan_plat' => 'B 9123 PE']);
        Sanctum::actingAs($driver);

        Http::fake([
            '*/ospod/fleet-legal-docs*' => Http::response([], 500),
        ]);

        $response = $this->getJson('/api/drivers/me/vehicle-legal-status');

        $response->assertOk()->assertJson([
            'plate_number' => 'B 9123 PE',
            'tms_reachable' => false,
            'fleet_found' => false,
            'docs' => [],
        ]);
    }
}
