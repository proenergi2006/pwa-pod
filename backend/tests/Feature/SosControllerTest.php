<?php

namespace Tests\Feature;

use App\Models\PodSosAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * POST /api/sos & GET /api/drivers/me/sos-alerts — tombol darurat driver,
 * lihat SosController & migration create_pod_sos_alerts_table.
 */
class SosControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'jenis' => PodSosAlert::JENIS_KECELAKAAN,
            'note' => 'Ban pecah di tol.',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'accuracy_m' => 12.5,
        ], $overrides);
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/sos', $this->validPayload())->assertUnauthorized();
    }

    public function test_stores_alert_and_returns_201(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $response = $this->postJson('/api/sos', $this->validPayload());

        $response->assertCreated();
        $this->assertDatabaseHas('pod_sos_alerts', [
            'pod_driver_id' => $driver->id,
            'jenis' => PodSosAlert::JENIS_KECELAKAAN,
            'note' => 'Ban pecah di tol.',
        ]);
    }

    public function test_rejects_missing_location(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $payload = $this->validPayload();
        unset($payload['latitude']);

        $this->postJson('/api/sos', $payload)->assertStatus(422);
    }

    public function test_rejects_unknown_jenis(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $this->postJson('/api/sos', $this->validPayload(['jenis' => 'tidak_valid']))
            ->assertStatus(422);
    }

    public function test_note_is_optional(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $payload = $this->validPayload();
        unset($payload['note']);

        $this->postJson('/api/sos', $payload)->assertCreated();
    }

    public function test_attaches_shipment_context_when_id_dsd_belongs_to_driver(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 77001]);
        Sanctum::actingAs($driver);

        $this->postJson('/api/sos', $this->validPayload(['id_dsd' => 77001]))->assertCreated();

        $this->assertDatabaseHas('pod_sos_alerts', [
            'pod_driver_id' => $driver->id,
            'syop_id_dsd' => $shipment->syop_id_dsd,
        ]);
    }

    /** SOS TETAP berhasil tersimpan meski id_dsd bukan milik driver ini — konteksnya cuma diabaikan. */
    public function test_ignores_id_dsd_belonging_to_another_driver_without_failing(): void
    {
        $otherDriver = $this->createDriver();
        $this->createShipment($otherDriver, ['syop_id_dsd' => 88002]);

        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $response = $this->postJson('/api/sos', $this->validPayload(['id_dsd' => 88002]));

        $response->assertCreated();
        $this->assertDatabaseHas('pod_sos_alerts', [
            'pod_driver_id' => $driver->id,
            'syop_id_dsd' => null,
        ]);
    }

    public function test_index_lists_only_own_alerts_newest_first(): void
    {
        $driver = $this->createDriver();
        $other = $this->createDriver();
        PodSosAlert::create([
            'pod_driver_id' => $other->id,
            'jenis' => PodSosAlert::JENIS_LAINNYA,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);
        $mine1 = PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'jenis' => PodSosAlert::JENIS_MOGOK,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);
        $mine1->created_at = now()->subMinutes(10);
        $mine1->save();
        $mine2 = PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'jenis' => PodSosAlert::JENIS_KESEHATAN,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        Sanctum::actingAs($driver);
        $response = $this->getJson('/api/drivers/me/sos-alerts');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.id', $mine2->id);
        $response->assertJsonPath('data.1.id', $mine1->id);
    }
}
