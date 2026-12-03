<?php

namespace Tests\Feature;

use App\Models\PodPhoto;
use App\Models\PodPretripChecklist;
use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** Revisi alur: P2H berangkat/pulang + selfie, foto segel/sampel, dan penegakan bukti wajib (opsional). */
class P2hAndEvidenceTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    private function setUpShipment(): array
    {
        Storage::fake('public');
        $this->fakeSyncService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        Sanctum::actingAs($driver);

        return [$driver, $shipment];
    }

    private function p2h(PodPretripChecklist|null $unused = null, array $over = []): array
    {
        return array_merge(['dokumen_lengkap' => true, 'segel_sesuai' => true, 'kendaraan_siap' => true], $over);
    }

    public function test_store_photo_accepts_selfie_segel_and_sampel_types(): void
    {
        [, $shipment] = $this->setUpShipment();

        foreach ([PodPhoto::JENIS_SELFIE_BERANGKAT, PodPhoto::JENIS_SELFIE_PULANG, PodPhoto::JENIS_SEGEL, PodPhoto::JENIS_SAMPEL] as $jenis) {
            $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
                'photo' => UploadedFile::fake()->image("{$jenis}.jpg"),
                'jenis_foto' => $jenis,
            ])->assertCreated();
            $this->assertDatabaseHas('pod_photos', ['jenis_foto' => $jenis]);
        }
    }

    public function test_pretrip_without_jenis_is_berangkat_for_backward_compatibility(): void
    {
        [, $shipment] = $this->setUpShipment();

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", $this->p2h())->assertCreated();

        $this->assertDatabaseHas('pod_pretrip_checklists', ['pod_shipment_id' => $shipment->id, 'jenis' => 'berangkat']);
    }

    public function test_p2h_berangkat_and_pulang_are_stored_separately_and_idempotent(): void
    {
        [, $shipment] = $this->setUpShipment();
        $url = "/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist";

        $this->postJson($url, $this->p2h())->assertCreated();
        $this->postJson($url, $this->p2h(null, ['jenis' => 'pulang', 'kendaraan_siap' => false]))->assertCreated();
        $this->postJson($url, $this->p2h(null, ['jenis' => 'pulang', 'kendaraan_siap' => true]))->assertCreated(); // ulang = update

        $this->assertDatabaseCount('pod_pretrip_checklists', 2);
        $this->assertDatabaseHas('pod_pretrip_checklists', ['pod_shipment_id' => $shipment->id, 'jenis' => 'berangkat', 'kendaraan_siap' => true]);
        $this->assertDatabaseHas('pod_pretrip_checklists', ['pod_shipment_id' => $shipment->id, 'jenis' => 'pulang', 'kendaraan_siap' => true]);
    }

    public function test_pretrip_rejects_unknown_jenis(): void
    {
        [, $shipment] = $this->setUpShipment();

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", $this->p2h(null, ['jenis' => 'lainnya']))->assertUnprocessable();
    }

    public function test_show_returns_p2h_for_both_directions(): void
    {
        [, $shipment] = $this->setUpShipment();
        $url = "/api/shipments/{$shipment->syop_id_dsd}";

        $this->getJson($url)->assertOk()->assertJsonPath('pretrip_checklist', null)->assertJsonPath('p2h_pulang', null);

        $this->postJson("{$url}/pretrip-checklist", $this->p2h())->assertCreated();
        $this->postJson("{$url}/pretrip-checklist", $this->p2h(null, ['jenis' => 'pulang', 'segel_sesuai' => false]))->assertCreated();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('pretrip_checklist.segel_sesuai', true)
            ->assertJsonPath('p2h_pulang.segel_sesuai', false);
    }

    public function test_evidence_is_not_enforced_by_default(): void
    {
        [, $shipment] = $this->setUpShipment();

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", ['status' => 'mulai', 'latitude' => -6.2, 'longitude' => 106.8])->assertCreated();
        $this->assertDatabaseHas('pod_tracking', ['status' => PodTracking::STATUS_MULAI]);
    }

    public function test_mulai_requires_complete_p2h_and_selfie_when_enforced(): void
    {
        config(['pod.enforce_evidence' => true]);
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $tracking = fn () => $this->postJson("/api/shipments/{$id}/tracking", ['status' => 'mulai', 'latitude' => -6.2, 'longitude' => 106.8]);

        $tracking()->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->postJson("/api/shipments/{$id}/pretrip-checklist", $this->p2h(null, ['segel_sesuai' => false]))->assertCreated();
        $this->postJson("/api/shipments/{$id}/photos", ['photo' => UploadedFile::fake()->image('s.jpg'), 'jenis_foto' => 'selfie_berangkat'])->assertCreated();
        $tracking()->assertUnprocessable(); // segel belum dicentang

        $this->postJson("/api/shipments/{$id}/pretrip-checklist", $this->p2h())->assertCreated();
        $tracking()->assertCreated();
    }

    public function test_mulai_without_selfie_is_rejected_when_enforced(): void
    {
        config(['pod.enforce_evidence' => true]);
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;

        $this->postJson("/api/shipments/{$id}/pretrip-checklist", $this->p2h())->assertCreated();

        $this->postJson("/api/shipments/{$id}/tracking", ['status' => 'mulai', 'latitude' => -6.2, 'longitude' => 106.8])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'selfie'));
    }

    public function test_selesai_muat_requires_dokumen_segel_and_sampel_when_enforced(): void
    {
        config(['pod.enforce_evidence' => true]);
        $this->fakeWriteBackService();
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $selesaiMuat = fn () => $this->postJson("/api/shipments/{$id}/tracking", ['status' => 'selesai_muat', 'latitude' => -6.2, 'longitude' => 106.8]);

        foreach (['surat_jalan', 'segel'] as $jenis) {
            $selesaiMuat()->assertUnprocessable();
            $this->postJson("/api/shipments/{$id}/photos", ['photo' => UploadedFile::fake()->image("{$jenis}.jpg"), 'jenis_foto' => $jenis])->assertCreated();
        }

        $selesaiMuat()->assertUnprocessable()->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'sampel'));

        $this->postJson("/api/shipments/{$id}/photos", ['photo' => UploadedFile::fake()->image('sampel.jpg'), 'jenis_foto' => 'sampel'])->assertCreated();
        $selesaiMuat()->assertCreated();
    }
}
