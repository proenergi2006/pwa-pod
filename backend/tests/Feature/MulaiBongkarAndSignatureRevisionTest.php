<?php

namespace Tests\Feature;

use App\Models\PodPhoto;
use App\Models\PodShipmentAuditLog;
use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** Tahap baru mulai_bongkar (aman untuk klien lama) + revisi tanda tangan. */
class MulaiBongkarAndSignatureRevisionTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    private function setUpShipment(): array
    {
        Storage::fake('public');
        $this->fakeSyncService();
        $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        Sanctum::actingAs($driver);

        return [$driver, $shipment];
    }

    private function track(int $id, string $status)
    {
        return $this->postJson("/api/shipments/{$id}/tracking", ['status' => $status, 'latitude' => -6.2, 'longitude' => 106.8]);
    }

    private function sign(int $id, string $nama = 'Budi')
    {
        return $this->postJson("/api/shipments/{$id}/signature", ['signature' => UploadedFile::fake()->image('ttd.png'), 'nama_penerima' => $nama]);
    }

    public function test_mulai_bongkar_is_accepted_as_a_tracking_status(): void
    {
        [, $shipment] = $this->setUpShipment();

        $this->track($shipment->syop_id_dsd, 'tiba_customer')->assertCreated();
        $this->track($shipment->syop_id_dsd, 'mulai_bongkar')->assertCreated();
        $this->assertDatabaseHas('pod_tracking', ['pod_shipment_id' => $shipment->id, 'status' => 'mulai_bongkar']);
    }

    public function test_legacy_status_and_progress_do_not_change_but_new_fields_expose_mulai_bongkar(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->track($id, 'tiba_customer')->assertCreated();
        $this->track($id, 'mulai_bongkar')->assertCreated();

        $r = $this->getJson("/api/shipments/{$id}")->assertOk();

        // Klien lama (Flutter): tetap melihat 5 tahap dan status tiba_customer — layar tidak boleh salah.
        $r->assertJsonPath('status', 'tiba_customer');
        $this->assertCount(5, $r->json('progress'));
        $this->assertNotContains('mulai_bongkar', collect($r->json('progress'))->pluck('status')->all());

        // Klien baru (PWA): delapan tahap + status sebenarnya.
        $r->assertJsonPath('status_detail', 'mulai_bongkar');
        $this->assertSame(
            ['mulai', 'tiba_terminal', 'mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar', 'selesai', 'sampai_pool'],
            collect($r->json('progress_lengkap'))->pluck('status')->all()
        );
        $this->assertTrue(collect($r->json('progress_lengkap'))->firstWhere('status', 'mulai_bongkar')['tercapai']);
    }

    public function test_flow_without_mulai_bongkar_still_works_for_legacy_clients(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->track($id, 'tiba_customer')->assertCreated();
        $this->track($id, 'selesai')->assertCreated();

        $this->getJson("/api/shipments/{$id}")->assertOk()->assertJsonPath('status', 'selesai')->assertJsonPath('status_detail', 'selesai');
    }

    public function test_signature_and_realization_are_allowed_after_mulai_bongkar(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->markTracking($shipment, PodTracking::STATUS_MULAI_BONGKAR);

        $this->sign($id)->assertCreated();
        $this->postJson("/api/shipments/{$id}/realization", ['realisasi_volume' => 7990])->assertOk();
    }

    public function test_signature_can_be_revised_and_old_file_is_removed(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        $first = $this->sign($id, 'Budi')->assertCreated()->json('signature.file_path');
        Storage::disk('public')->assertExists($first);

        $second = $this->sign($id, 'Budi Santoso')->assertCreated()->json('signature.file_path');

        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);   // berkas lama dibuang
        Storage::disk('public')->assertExists($second);
        $this->assertDatabaseCount('pod_signatures', 1);  // tetap satu tanda tangan (yang terbaru)
        $this->assertDatabaseHas('pod_signatures', ['pod_shipment_id' => $shipment->id, 'nama_penerima' => 'Budi Santoso', 'file_path' => $second]);
    }

    public function test_signature_revision_is_recorded_in_audit_log_but_first_signing_is_not(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        $this->sign($id, 'Budi')->assertCreated();
        $this->assertSame(0, PodShipmentAuditLog::where('pod_shipment_id', $shipment->id)->where('field', 'tanda_tangan')->count());

        $this->sign($id, 'Budi Santoso')->assertCreated();
        $log = PodShipmentAuditLog::where('pod_shipment_id', $shipment->id)->where('field', 'tanda_tangan')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Budi @', $log->old_value);
        $this->assertStringContainsString('Budi Santoso @', $log->new_value);
        $this->assertStringContainsString('direvisi', $log->new_value);
    }

    public function test_selesai_requires_bongkaran_signature_and_realization_when_enforced(): void
    {
        config(['pod.enforce_evidence' => true]);
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $this->markTracking($shipment, PodTracking::STATUS_MULAI_BONGKAR);
        $selesai = fn () => $this->track($id, 'selesai');

        $selesai()->assertUnprocessable();

        $this->postJson("/api/shipments/{$id}/photos", ['photo' => UploadedFile::fake()->image('b.jpg'), 'jenis_foto' => PodPhoto::JENIS_BONGKARAN])->assertCreated();
        $selesai()->assertUnprocessable()->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'tanda tangan'));

        $this->sign($id)->assertCreated();
        $selesai()->assertUnprocessable()->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'realisasi'));

        $this->postJson("/api/shipments/{$id}/realization", ['realisasi_volume' => 7990])->assertOk();
        $selesai()->assertCreated();
    }

    public function test_mulai_loading_and_sampai_pool_are_accepted_and_legacy_status_maps_to_old_steps(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;

        $this->track($id, 'tiba_terminal')->assertCreated();
        $this->track($id, 'mulai_loading')->assertCreated();
        $r = $this->getJson("/api/shipments/{$id}")->assertOk();
        $r->assertJsonPath('status', 'tiba_terminal')->assertJsonPath('status_detail', 'mulai_loading');

        $this->track($id, 'selesai')->assertCreated();
        $this->track($id, 'sampai_pool')->assertCreated();
        $r = $this->getJson("/api/shipments/{$id}")->assertOk();
        $r->assertJsonPath('status', 'selesai')->assertJsonPath('status_detail', 'sampai_pool');
    }

    public function test_progress_lengkap_has_eight_steps_while_legacy_progress_stays_five(): void
    {
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        foreach (['mulai', 'tiba_terminal', 'mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar', 'selesai', 'sampai_pool'] as $st) {
            $this->track($id, $st)->assertCreated();
        }

        $r = $this->getJson("/api/shipments/{$id}")->assertOk();

        $this->assertCount(5, $r->json('progress'));
        $this->assertSame(
            ['mulai', 'tiba_terminal', 'mulai_loading', 'selesai_muat', 'tiba_customer', 'mulai_bongkar', 'selesai', 'sampai_pool'],
            collect($r->json('progress_lengkap'))->pluck('status')->all()
        );
        $this->assertTrue(collect($r->json('progress_lengkap'))->every(fn ($p) => $p['tercapai']));
        $this->assertNotNull($r->json('durasi_menit.loading_aktual'));
        $this->assertNotNull($r->json('durasi_menit.perjalanan_pulang'));
    }

    public function test_sampai_pool_requires_p2h_pulang_and_selfie_when_enforced(): void
    {
        config(['pod.enforce_evidence' => true]);
        [, $shipment] = $this->setUpShipment();
        $id = $shipment->syop_id_dsd;
        $pool = fn () => $this->track($id, 'sampai_pool');

        $pool()->assertUnprocessable();

        $this->postJson("/api/shipments/{$id}/pretrip-checklist", ['jenis' => 'pulang', 'dokumen_lengkap' => true, 'segel_sesuai' => true, 'kendaraan_siap' => true])->assertCreated();
        $pool()->assertUnprocessable()->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'selfie'));

        $this->postJson("/api/shipments/{$id}/photos", ['photo' => UploadedFile::fake()->image('s.jpg'), 'jenis_foto' => PodPhoto::JENIS_SELFIE_PULANG])->assertCreated();
        $pool()->assertCreated();
    }
}
