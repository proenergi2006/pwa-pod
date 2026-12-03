<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * GET /api/drivers/me/license-status — proxy ke TMS (repo terpisah, lihat
 * App\Services\TmsDriverLicenseClient) untuk masa berlaku SIM driver sendiri.
 */
class DriverLicenseStatusTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tms.base_url' => 'http://tms.test/api/v1',
            'services.tms.ospod_consumer_api_key' => 'fake-key',
        ]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/drivers/me/license-status')->assertUnauthorized();
    }

    public function test_returns_license_status_from_tms(): void
    {
        $driver = $this->createDriver(['syop_driver_id' => 691]);
        Sanctum::actingAs($driver);

        Http::fake([
            '*/ospod/driver-license-status*' => Http::response([
                'driver_found' => true,
                'license_number' => 'SIM-691',
                'license_expiry' => now()->addDays(10)->toDateString(),
                'is_expired' => false,
                'is_expiring_soon' => true,
            ], 200),
        ]);

        $response = $this->getJson('/api/drivers/me/license-status');

        $response->assertOk()->assertJson([
            'tms_reachable' => true,
            'driver_found' => true,
            'license_number' => 'SIM-691',
            'is_expired' => false,
            'is_expiring_soon' => true,
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/ospod/driver-license-status')
            && str_contains($request->url(), 'syop_driver_id=691')
            && $request->header('X-OSPOD-Api-Key') === ['fake-key']);
    }

    public function test_returns_driver_found_false_when_not_synced_to_tms(): void
    {
        $driver = $this->createDriver(['syop_driver_id' => 999999]);
        Sanctum::actingAs($driver);

        Http::fake([
            '*/ospod/driver-license-status*' => Http::response([
                'driver_found' => false,
                'license_number' => null,
                'license_expiry' => null,
                'is_expired' => false,
                'is_expiring_soon' => false,
            ], 200),
        ]);

        $response = $this->getJson('/api/drivers/me/license-status');

        $response->assertOk()->assertJson([
            'tms_reachable' => true,
            'driver_found' => false,
            'license_number' => null,
        ]);
    }

    public function test_reports_tms_unreachable_gracefully(): void
    {
        $driver = $this->createDriver(['syop_driver_id' => 691]);
        Sanctum::actingAs($driver);

        Http::fake([
            '*/ospod/driver-license-status*' => Http::response([], 500),
        ]);

        $response = $this->getJson('/api/drivers/me/license-status');

        $response->assertOk()->assertJson([
            'tms_reachable' => false,
            'driver_found' => false,
            'license_number' => null,
        ]);
    }
}
