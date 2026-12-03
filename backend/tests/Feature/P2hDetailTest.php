<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** P2H lengkap (template Excel PT Pro Energi): hasil per butir, odometer, tipe kendaraan. */
class P2hDetailTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    private function setUpShipment(): array
    {
        Storage::fake('public');
        $this->fakeSyncService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15401]);
        Sanctum::actingAs($driver);

        return [$driver, $shipment];
    }

    private function body(array $over = []): array
    {
        return array_replace_recursive([
            'dokumen_lengkap' => true, 'segel_sesuai' => true, 'kendaraan_siap' => true,
            'tipe_template' => 'fl', 'odometer' => 123456,
            'detail' => ['items' => ['b1.1' => ['s' => 'ok'], 'b1.2' => ['s' => 'o', 'c' => 'spion longgar'], 'k1.1' => ['s' => 'ok']], 'identifikasi' => [true, true, true], 'catatan' => 'aman'],
        ], $over);
    }

    public function test_detail_odometer_and_tipe_are_stored_and_returned(): void
    {
        [, $s] = $this->setUpShipment();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", $this->body())->assertCreated();
        $r = $this->getJson("/api/shipments/{$s->syop_id_dsd}")->assertOk();
        $r->assertJsonPath('pretrip_checklist.odometer', 123456)
            ->assertJsonPath('pretrip_checklist.tipe_template', 'fl')
            ;
        $this->assertSame('spion longgar', $r->json('pretrip_checklist.detail.items')['b1.2']['c']);
    }

    public function test_any_x_forces_kendaraan_tidak_siap(): void
    {
        [, $s] = $this->setUpShipment();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", $this->body(['detail' => ['items' => ['b2.1' => ['s' => 'x', 'c' => 'kaca retak']]]]))
            ->assertCreated()->assertJsonPath('pretrip_checklist.kendaraan_siap', false);
    }

    public function test_legacy_client_without_detail_still_works_and_keeps_existing_detail(): void
    {
        [, $s] = $this->setUpShipment();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", $this->body())->assertCreated();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", ['dokumen_lengkap' => true, 'segel_sesuai' => true, 'kendaraan_siap' => true])->assertCreated();
        $this->getJson("/api/shipments/{$s->syop_id_dsd}")->assertJsonPath('pretrip_checklist.odometer', 123456);
    }

    public function test_pulang_has_its_own_detail_and_odometer(): void
    {
        [, $s] = $this->setUpShipment();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", $this->body())->assertCreated();
        $this->postJson("/api/shipments/{$s->syop_id_dsd}/pretrip-checklist", $this->body(['jenis' => 'pulang', 'odometer' => 123900]))->assertCreated();
        $r = $this->getJson("/api/shipments/{$s->syop_id_dsd}");
        $r->assertJsonPath('pretrip_checklist.odometer', 123456)->assertJsonPath('p2h_pulang.odometer', 123900);
    }

    public function test_rejects_invalid_result_unknown_tipe_bad_key_and_negative_odometer(): void
    {
        [, $s] = $this->setUpShipment();
        $u = "/api/shipments/{$s->syop_id_dsd}/pretrip-checklist";
        $this->postJson($u, $this->body(['detail' => ['items' => ['b1.1' => ['s' => 'maybe']]]]))->assertUnprocessable();
        $this->postJson($u, $this->body(['tipe_template' => 'bmw']))->assertUnprocessable();
        $this->postJson($u, $this->body(['detail' => ['items' => ['../etc' => ['s' => 'ok']]]]))->assertUnprocessable();
        $this->postJson($u, $this->body(['odometer' => -5]))->assertUnprocessable();
    }
}
