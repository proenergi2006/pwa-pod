<?php

namespace Tests\Feature;

use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * `php artisan pod:prune-location-pings` — lihat App\Console\Commands\PruneLocationPings.
 */
class PruneLocationPingsTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
    }

    public function test_deletes_pings_older_than_cutoff_and_keeps_recent_ones(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $old = $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subDays(30)]);
        $recent = $shipment->locationPings()->create(['latitude' => -6.2, 'longitude' => 106.2, 'recorded_at' => now()->subDays(1)]);

        $this->artisan('pod:prune-location-pings', ['--days' => 14])->assertSuccessful();

        $this->assertDatabaseMissing('pod_location_pings', ['id' => $old->id]);
        $this->assertDatabaseHas('pod_location_pings', ['id' => $recent->id]);
    }

    public function test_days_option_is_configurable(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $ping = $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subDays(5)]);

        $this->artisan('pod:prune-location-pings', ['--days' => 30])->assertSuccessful();
        $this->assertDatabaseHas('pod_location_pings', ['id' => $ping->id]);

        $this->artisan('pod:prune-location-pings', ['--days' => 3])->assertSuccessful();
        $this->assertDatabaseMissing('pod_location_pings', ['id' => $ping->id]);
    }
}
