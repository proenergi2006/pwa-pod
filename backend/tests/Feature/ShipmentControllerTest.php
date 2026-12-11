<?php

namespace Tests\Feature;

use App\Models\PodException;
use App\Models\PodPhoto;
use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

class ShipmentControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
    }

    /**
     * Regresi bug utama: sebelum diperbaiki, show()/storeTracking()/dkk. me-
     * lookup shipment lewat findOrFail($id) yang mencocokkan ke primary key
     * ('id') pod_shipments, padahal Flutter selalu mengirim syop_id_dsd (field
     * "id_dsd" di kontrak JSON — lihat ShipmentResource). Karena id auto-
     * increment (mis. 1) hampir tidak pernah sama dengan syop_id_dsd asli dari
     * proenergi (mis. 15301), SETIAP detail shipment 404 di aplikasi nyata.
     * Primary key & syop_id_dsd dibuat beda jauh di factory supaya test ini
     * gagal lagi kalau bug itu kambuh.
     */
    public function test_show_looks_up_shipment_by_syop_id_dsd_not_primary_key(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $this->assertNotSame($shipment->id, $shipment->syop_id_dsd);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('id_dsd', $shipment->syop_id_dsd);

        // Memakai primary key asli (bukan syop_id_dsd) harus 404 — memastikan
        // fix-nya benar menyasar kolom yang tepat, bukan sekadar melonggarkan
        // pencarian.
        $this->getJson("/api/shipments/{$shipment->id}")->assertNotFound();
    }

    public function test_open_list_hides_untouched_shipments_before_tasks_since(): void
    {
        config(['pod.tasks_since' => '2026-01-01']);
        $driver = $this->createDriver();
        $this->createShipment($driver, ['syop_id_dsd' => 20001, 'tanggal_loading' => '2021-12-30']);
        $this->createShipment($driver, ['syop_id_dsd' => 20002, 'tanggal_loading' => '2026-01-01']);
        // Sudah dimulai lewat OSPOD: tetap tampil walau tanggalnya lama.
        $started = $this->createShipment($driver, ['syop_id_dsd' => 20003, 'tanggal_loading' => '2021-05-10']);
        $this->markTracking($started, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $ids = collect($this->getJson('/api/shipments?status=open')->assertOk()->json('data'))
            ->pluck('id_dsd')->sort()->values()->all();

        $this->assertSame([20002, 20003], $ids);
    }

    /**
     * latitude/longitude per titik progress dipakai mobile untuk gambar rute
     * perjalanan di peta (flutter_map) — sebelumnya data ini sudah tersimpan
     * di pod_tracking tapi tidak pernah diekspos di JSON.
     */
    public function test_show_includes_coordinates_per_progress_point(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $mulai = collect($response->json('progress'))->firstWhere('status', PodTracking::STATUS_MULAI);
        $this->assertNotNull($mulai['latitude']);
        $this->assertNotNull($mulai['longitude']);

        $belumTercapai = collect($response->json('progress'))->firstWhere('status', PodTracking::STATUS_SELESAI);
        $this->assertNull($belumTercapai['latitude']);
    }

    /**
     * customer_pic (nama+telepon) dicache dari proenergi.pro_customer_lcr
     * saat sync (lihat SyopShipmentSyncService::customerContacts) — dites di
     * sini via kolom pod_shipments langsung (bukan lewat sync sungguhan)
     * karena sync service itu sendiri sudah diuji unit terpisah.
     */
    public function test_show_includes_customer_pic_when_present(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'customer_pic_nama' => 'Rudi',
            'customer_pic_telepon' => '081222537517',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('customer_pic.nama', 'Rudi');
        $response->assertJsonPath('customer_pic.telepon', '081222537517');
    }

    public function test_show_customer_pic_is_null_when_absent(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('customer_pic', null);
    }

    /**
     * lokasi_bongkar.alamat (customer_alamat, dari proenergi.pro_customer_lcr
     * .alamat_survey) — sebelumnya lokasi_bongkar cuma punya nama+koordinat.
     */
    public function test_show_includes_durasi_muat_bongkar_and_total_when_complete(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => '2026-09-10 08:00:00']);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_TERMINAL, ['recorded_at' => '2026-09-10 08:30:00']);
        $this->markTracking($shipment, PodTracking::STATUS_SELESAI_MUAT, ['recorded_at' => '2026-09-10 09:15:00']);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER, ['recorded_at' => '2026-09-10 11:00:00']);
        $this->markTracking($shipment, PodTracking::STATUS_SELESAI, ['recorded_at' => '2026-09-10 11:40:00']);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('durasi_menit.muat', 45);
        $response->assertJsonPath('durasi_menit.bongkar', 40);
        $response->assertJsonPath('durasi_menit.total', 220);
    }

    public function test_show_durasi_menit_null_when_milestones_not_yet_reached(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('durasi_menit.muat', null);
        $response->assertJsonPath('durasi_menit.bongkar', null);
        $response->assertJsonPath('durasi_menit.total', null);
    }

    /**
     * jarak_tempuh_km — jumlah segmen antar titik jejak GPS berturutan,
     * BUKAN jarak garis lurus titik pertama ke titik terakhir.
     */
    public function test_show_includes_jarak_tempuh_km_from_location_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        // ~0.111 km per 0.001 derajat lintang di ekuator — tiga titik segaris,
        // total jarak = jumlah dua segmen (bukan cuma titik awal-akhir).
        $shipment->locationPings()->create(['latitude' => 0.000, 'longitude' => 106.0, 'recorded_at' => now()->subMinutes(2)]);
        $shipment->locationPings()->create(['latitude' => 0.001, 'longitude' => 106.0, 'recorded_at' => now()->subMinute()]);
        $shipment->locationPings()->create(['latitude' => 0.002, 'longitude' => 106.0, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        // totalTrackKm() membulatkan ke 1 desimal — 0.222 km jadi 0.2.
        $this->assertEqualsWithDelta(0.2, $response->json('jarak_tempuh_km'), 0.01);
    }

    public function test_show_jarak_tempuh_km_is_zero_with_no_location_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        // JSON tidak membedakan 0 vs 0.0 (float bulat di-encode tanpa desimal).
        $response->assertJsonPath('jarak_tempuh_km', 0);
    }

    /**
     * 'perilaku' — insiden perilaku UNTUK SHIPMENT INI SENDIRI (lihat
     * ShipmentResource::behaviorForThisShipment) — dipakai ULANG dari
     * DriverBehaviorService, SATU sumber kebenaran yang sama dengan TMS
     * behaviorSummary/fleetPositions, bukan logika duplikat.
     */
    public function test_show_includes_perilaku_harsh_driving_events(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => 0.0, 'longitude' => 106.0, 'speed_kmh' => 20, 'recorded_at' => now()->subSeconds(5)]);
        $shipment->locationPings()->create(['latitude' => 0.0, 'longitude' => 106.0, 'speed_kmh' => 80, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonCount(1, 'perilaku.harsh_driving_events');
        $response->assertJsonPath('perilaku.harsh_driving_events.0.type', 'akselerasi');
    }

    public function test_show_perilaku_speeding_episode_count(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $shipment->locationPings()->create(['latitude' => 0.0, 'longitude' => 106.0, 'speed_kmh' => 90, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('perilaku.speeding_episode_count', 1);
    }

    public function test_show_perilaku_is_insufficient_rest_when_previous_shift_ended_recently(): void
    {
        $driver = $this->createDriver();
        $this->travelTo(now()->setTime(12, 0));
        $previous = $this->createShipment($driver, ['syop_id_dsd' => 20001]);
        $this->markTracking($previous, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(3)]);

        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('perilaku.is_insufficient_rest', true);
        // JSON tidak membedakan 3 vs 3.0 (float bulat di-encode tanpa desimal).
        $response->assertJsonPath('perilaku.rest_hours_before_shift', 3);
    }

    public function test_show_perilaku_rest_hours_null_without_prior_completed_shipment(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('perilaku.rest_hours_before_shift', null);
        $response->assertJsonPath('perilaku.is_insufficient_rest', false);
    }

    public function test_show_perilaku_is_night_driving_true_between_midnight_and_4am(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->travelTo(now()->setTime(2, 0));
        $shipment->locationPings()->create(['latitude' => 0.0, 'longitude' => 106.0, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('perilaku.is_night_driving', true);
    }

    /**
     * 'sla' — estimasi (pro_po_detail.tgl_etl_po/tgl_eta_po) diadu dengan
     * aktual (pro_po_ds_detail.tanggal_loaded/tanggal_delivered), lihat
     * ShipmentResource::slaSelisihMenit & migration
     * add_sla_estimates_to_pod_shipments_table.
     */
    public function test_show_sla_flags_late_loading_when_actual_after_estimate(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'estimasi_loading_at' => '2026-01-07 04:00:00',
            'aktual_loading_at' => '2026-01-07 04:45:00',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('sla.selisih_loading_menit', 45);
        $response->assertJsonPath('sla.terlambat_loading', true);
    }

    public function test_show_sla_does_not_flag_loading_within_estimate(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'estimasi_loading_at' => '2026-01-07 04:00:00',
            'aktual_loading_at' => '2026-01-07 03:50:00',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('sla.selisih_loading_menit', -10);
        $response->assertJsonPath('sla.terlambat_loading', false);
    }

    public function test_show_sla_flags_late_delivery(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'estimasi_tiba_at' => '2026-01-07 07:00:00',
            'aktual_delivered_at' => '2026-01-07 09:30:00',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('sla.selisih_tiba_menit', 150);
        $response->assertJsonPath('sla.terlambat_tiba', true);
    }

    public function test_show_sla_fields_null_when_no_estimate_available(): void
    {
        $driver = $this->createDriver();
        // Banyak baris proenergi memang tidak punya estimasi terisi — null di
        // sini HARUS berarti "tidak ada data", BUKAN otomatis "tepat waktu".
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'estimasi_loading_at' => null,
            'aktual_loading_at' => '2026-01-07 04:45:00',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('sla.selisih_loading_menit', null);
        $response->assertJsonPath('sla.terlambat_loading', null);
    }

    public function test_show_includes_rute_deviasi_maks_km_when_muat_and_bongkar_coordinates_known(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'terminal_lat' => -6.20,
            'terminal_lng' => 106.80,
            'customer_lat' => -6.20,
            'customer_lng' => 106.90,
        ]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        // Satu titik jauh menyimpang ke utara dari garis lurus muat->bongkar.
        $shipment->locationPings()->create(['latitude' => -6.10, 'longitude' => 106.85, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $this->assertEqualsWithDelta(11.06, $response->json('rute_deviasi_maks_km'), 0.5);
    }

    public function test_show_rute_deviasi_maks_km_is_null_when_bongkar_coordinates_unknown(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'terminal_lat' => -6.20,
            'terminal_lng' => 106.80,
            'customer_lat' => null,
            'customer_lng' => null,
        ]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.10, 'longitude' => 106.85, 'recorded_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('rute_deviasi_maks_km', null);
    }

    public function test_show_includes_lokasi_bongkar_alamat_when_present(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'customer_alamat' => 'Jl. Industri Raya No. 12, Cikarang',
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('lokasi_bongkar.alamat', 'Jl. Industri Raya No. 12, Cikarang');
    }

    public function test_show_lokasi_bongkar_alamat_is_null_when_absent(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('lokasi_bongkar.alamat', null);
    }

    /** driver.syop_driver_id — dipakai konsumen TMS utk cross-reference branch. */
    public function test_show_includes_driver_syop_driver_id(): void
    {
        $driver = $this->createDriver(['syop_driver_id' => 691]);
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('driver.syop_driver_id', 691);
    }

    public function test_show_returns_404_for_shipment_belonging_to_another_driver(): void
    {
        $driver = $this->createDriver();
        $otherDriver = $this->createDriver();
        $othersShipment = $this->createShipment($otherDriver, ['syop_id_dsd' => 20000]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$othersShipment->syop_id_dsd}")->assertNotFound();
    }

    public function test_index_filters_open_shipments_by_last_tracking_status(): void
    {
        $driver = $this->createDriver();
        $open = $this->createShipment($driver, ['syop_id_dsd' => 10001]);
        $done = $this->createShipment($driver, ['syop_id_dsd' => 10002]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?status=open');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $open->syop_id_dsd);
    }

    public function test_index_open_hides_cancelled_shipments_even_when_already_started(): void
    {
        $driver = $this->createDriver();
        $open = $this->createShipment($driver, ['syop_id_dsd' => 13001]);
        $this->createShipment($driver, ['syop_id_dsd' => 13002, 'is_cancel' => true]);
        $startedThenCancelled = $this->createShipment($driver, ['syop_id_dsd' => 13003, 'is_cancel' => true]);
        $this->markTracking($startedThenCancelled, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?status=open');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $open->syop_id_dsd);
    }

    /**
     * Regresi: shipment lama (mis. sinkron dari 2023) yang sudah selesai
     * lewat cara lain SEBELUM OSPOD ada tidak pernah dapat baris pod_tracking
     * 'selesai' LOKAL, jadi whereDoesntHave saja salah menghitungnya sebagai
     * "open" selamanya (gejala nyata: 407 "Tugas aktif" utk satu driver).
     * is_loaded/is_delivered dari proenergi (di-cache tiap sync) menutup
     * celah ini — tapi HANYA utk shipment yang belum pernah disentuh driver
     * lewat OSPOD (belum ada tracking sama sekali).
     */
    public function test_index_open_excludes_shipments_already_completed_upstream_with_no_local_tracking(): void
    {
        $driver = $this->createDriver();
        $genuinelyOpen = $this->createShipment($driver, ['syop_id_dsd' => 11001]);
        $alreadyLoadedUpstream = $this->createShipment($driver, [
            'syop_id_dsd' => 11002,
            'is_loaded' => true,
        ]);
        $alreadyDeliveredUpstream = $this->createShipment($driver, [
            'syop_id_dsd' => 11003,
            'is_delivered' => true,
        ]);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?status=open');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $genuinelyOpen->syop_id_dsd);
    }

    /**
     * Regresi sebaliknya: shipment yang SUDAH DIMULAI driver lewat OSPOD
     * (ada minimal 1 baris pod_tracking) HARUS tetap dianggap aktif walau
     * is_loaded ikut jadi true di tengah jalan (ditulis balik sendiri oleh
     * OSPOD saat selesai_muat, lihat SyopWriteBackService) — tanpa
     * pengecualian ini, shipment yang lagi dalam perjalanan ke customer akan
     * hilang dari satu-satunya daftar yang dipakai driver utk melanjutkan.
     */
    public function test_index_open_keeps_shipment_visible_after_selesai_muat_marks_it_loaded(): void
    {
        $driver = $this->createDriver();
        $inTransitToCustomer = $this->createShipment($driver, [
            'syop_id_dsd' => 12001,
            'is_loaded' => true,
        ]);
        $this->markTracking($inTransitToCustomer, PodTracking::STATUS_MULAI);
        $this->markTracking($inTransitToCustomer, PodTracking::STATUS_TIBA_TERMINAL);
        $this->markTracking($inTransitToCustomer, PodTracking::STATUS_SELESAI_MUAT);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?status=open');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $inTransitToCustomer->syop_id_dsd);
    }

    public function test_store_tracking_selesai_muat_triggers_mark_loaded_write_back(): void
    {
        $calls = $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", [
            'status' => PodTracking::STATUS_SELESAI_MUAT,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertCreated();

        $this->assertCount(1, $calls);
        $this->assertSame('markLoaded', $calls[0][0]);
        $this->assertSame($shipment->id, $calls[0][1]);
    }

    public function test_store_tracking_selesai_triggers_mark_delivered_write_back(): void
    {
        $calls = $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'realisasi_volume' => 7950,
            'tgl_realisasi' => now(),
        ]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", [
            'status' => PodTracking::STATUS_SELESAI,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertCreated();

        $this->assertCount(1, $calls);
        $this->assertSame('markDelivered', $calls[0][0]);
        $this->assertSame($shipment->id, $calls[0][1]);
    }

    public function test_store_tracking_other_statuses_do_not_trigger_write_back(): void
    {
        $calls = $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", [
            'status' => PodTracking::STATUS_MULAI,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertCreated();

        $this->assertCount(0, $calls);
    }

    /**
     * Regresi: index()/history() dulu ->get() SELURUH shipment driver lalu
     * filter di memori PHP — untuk driver dengan ratusan shipment ini satu
     * response JSON raksasa tiap buka Home. Sekarang dipaginasi & dibatasi
     * per_page maksimum 50 supaya client tidak bisa memaksa satu query
     * mengembalikan ribuan baris.
     */
    public function test_index_is_paginated_and_reports_more_pages(): void
    {
        $driver = $this->createDriver();
        for ($i = 0; $i < 3; $i++) {
            $this->createShipment($driver, ['syop_id_dsd' => 30000 + $i]);
        }

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?status=open&per_page=2');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('meta.current_page', 1);
        $response->assertJsonPath('meta.last_page', 2);
    }

    public function test_index_per_page_is_capped(): void
    {
        $driver = $this->createDriver();
        $this->createShipment($driver, ['syop_id_dsd' => 40000]);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/shipments?per_page=999');

        $response->assertOk();
        $response->assertJsonPath('meta.per_page', 50);
    }

    public function test_store_tracking_creates_milestone_by_syop_id_dsd(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", [
            'status' => PodTracking::STATUS_MULAI,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('pod_tracking', [
            'pod_shipment_id' => $shipment->id,
            'status' => PodTracking::STATUS_MULAI,
        ]);
    }

    public function test_store_tracking_rejects_invalid_status(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/tracking", [
            'status' => 'bukan_status_valid',
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])->assertUnprocessable();
    }

    /**
     * Jejak GPS berkelanjutan (BUKAN milestone) — dikirim sebagai batch dari
     * mobile (dikumpulkan lokal, di-flush berkala) supaya bukan satu request
     * per titik. Lihat PodLocationPing & catatan foreground-only di sana.
     */
    public function test_store_location_pings_persists_batch(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/location-pings", [
            'points' => [
                ['latitude' => -6.10, 'longitude' => 106.90, 'recorded_at' => now()->subMinutes(2)->toIso8601String()],
                ['latitude' => -6.11, 'longitude' => 106.91, 'accuracy_m' => 12.5, 'recorded_at' => now()->toIso8601String()],
            ],
        ]);

        $response->assertCreated();
        $response->assertJson(['stored' => 2]);
        $this->assertDatabaseCount('pod_location_pings', 2);
        $this->assertDatabaseHas('pod_location_pings', [
            'pod_shipment_id' => $shipment->id,
            'accuracy_m' => 12.5,
        ]);
    }

    public function test_store_lifecycle_events_persists_batch(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/lifecycle-events", [
            'events' => [
                ['event' => 'background', 'recorded_at' => now()->subMinutes(5)->toIso8601String()],
                ['event' => 'foreground', 'recorded_at' => now()->toIso8601String()],
            ],
        ]);

        $response->assertCreated();
        $response->assertJson(['stored' => 2]);
        $this->assertDatabaseCount('pod_app_lifecycle_events', 2);
        $this->assertDatabaseHas('pod_app_lifecycle_events', [
            'pod_shipment_id' => $shipment->id,
            'event' => 'background',
        ]);
    }

    public function test_store_lifecycle_events_rejects_unknown_event_name(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/lifecycle-events", [
            'events' => [
                ['event' => 'minimized', 'recorded_at' => now()->toIso8601String()],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('pod_app_lifecycle_events', 0);
    }

    public function test_store_location_pings_rejects_more_than_200_points(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $points = collect(range(1, 201))->map(fn () => [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'recorded_at' => now()->toIso8601String(),
        ])->all();

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/location-pings", ['points' => $points])
            ->assertUnprocessable();
    }

    public function test_show_includes_location_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/location-pings", [
            'points' => [
                ['latitude' => -6.10, 'longitude' => 106.90, 'recorded_at' => now()->toIso8601String()],
            ],
        ])->assertCreated();

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonCount(1, 'jejak_lokasi');
    }

    public function test_store_note_updates_catatan(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/notes", ['catatan' => 'tes catatan'])
            ->assertOk()
            ->assertJson(['catatan' => 'tes catatan']);

        $this->assertSame('tes catatan', $shipment->fresh()->catatan);
    }

    public function test_store_note_logs_audit_trail_when_catatan_changes(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'catatan' => 'catatan lama']);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/notes", ['catatan' => 'catatan baru'])
            ->assertOk();

        $this->assertDatabaseHas('pod_shipment_audit_logs', [
            'pod_shipment_id' => $shipment->id,
            'field' => 'catatan',
            'old_value' => 'catatan lama',
            'new_value' => 'catatan baru',
        ]);
    }

    public function test_store_note_does_not_log_when_value_unchanged(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'catatan' => 'sama saja']);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/notes", ['catatan' => 'sama saja'])
            ->assertOk();

        $this->assertDatabaseCount('pod_shipment_audit_logs', 0);
    }

    // -- POST /shipments/{id}/perilaku-catatan — konteks driver atas insiden perilaku --

    public function test_store_perilaku_catatan_updates_field_and_sets_timestamp(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/perilaku-catatan", [
            'catatan' => 'Rem mendadak karena motor motong jalan tiba-tiba.',
        ]);

        $response->assertOk();
        $response->assertJsonPath('perilaku_catatan', 'Rem mendadak karena motor motong jalan tiba-tiba.');
        $this->assertNotNull($response->json('perilaku_catatan_at'));

        $fresh = $shipment->fresh();
        $this->assertSame('Rem mendadak karena motor motong jalan tiba-tiba.', $fresh->perilaku_catatan);
        $this->assertNotNull($fresh->perilaku_catatan_at);
    }

    /** Driver harus bisa MENGHAPUS catatannya sendiri (kirim null), bukan cuma menambah. */
    public function test_store_perilaku_catatan_clears_field_and_timestamp_when_null(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'perilaku_catatan' => 'catatan lama',
            'perilaku_catatan_at' => now(),
        ]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/perilaku-catatan", ['catatan' => null]);

        $response->assertOk();
        $response->assertJsonPath('perilaku_catatan', null);
        $response->assertJsonPath('perilaku_catatan_at', null);
    }

    public function test_store_perilaku_catatan_logs_audit_trail(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/perilaku-catatan", ['catatan' => 'konteksnya begini'])
            ->assertOk();

        $this->assertDatabaseHas('pod_shipment_audit_logs', [
            'pod_shipment_id' => $shipment->id,
            'field' => 'perilaku_catatan',
            'old_value' => null,
            'new_value' => 'konteksnya begini',
        ]);
    }

    public function test_show_includes_catatan_driver_in_perilaku(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'perilaku_catatan' => 'sudah dikonfirmasi aman',
            'perilaku_catatan_at' => now(),
        ]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $response = $this->getJson("/api/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('perilaku.catatan_driver', 'sudah dikonfirmasi aman');
    }

    public function test_store_photo_uploads_file_and_persists_record(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('surat_jalan.jpg'),
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
        ]);

        $response->assertCreated();
        $this->assertDatabaseCount('pod_photos', 1);
        Storage::disk('public')->assertExists($shipment->photos()->first()->file_path);
    }

    /**
     * Redesign layar "Tiba di Lokasi"/"Bukti Penerimaan" butuh 2 jenis foto
     * baru yang sebelumnya tidak dibedakan dari surat_jalan/bongkaran.
     */
    public function test_store_photo_accepts_meter_akhir_and_kendaraan_tiba(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        foreach ([PodPhoto::JENIS_METER_AKHIR, PodPhoto::JENIS_KENDARAAN_TIBA] as $jenis) {
            $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
                'photo' => UploadedFile::fake()->image("{$jenis}.jpg"),
                'jenis_foto' => $jenis,
            ])->assertCreated();
        }

        $this->assertDatabaseCount('pod_photos', 2);
        $this->assertDatabaseHas('pod_photos', ['jenis_foto' => PodPhoto::JENIS_METER_AKHIR]);
        $this->assertDatabaseHas('pod_photos', ['jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA]);
    }

    /**
     * Validasi lokasi KASAR (lihat ShipmentController::computeGeofence): foto
     * 'surat_jalan' dibandingkan ke lokasi MUAT (terminal), jenis lain ke
     * lokasi BONGKAR (customer) — sesuai konvensi mobile
     * shipment_arrival_screen.dart (`isMuatLeg ? 'surat_jalan' : 'kendaraan_tiba'`).
     */
    public function test_store_photo_flags_location_valid_when_within_geofence_of_muat(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'terminal_lat' => -6.1046069,
            'terminal_lng' => 106.9006248,
        ]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('surat_jalan.jpg'),
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
            // Titik yang sama persis dengan terminal — jarak 0.
            'latitude' => -6.1046069,
            'longitude' => 106.9006248,
        ])->assertCreated();

        $this->assertDatabaseHas('pod_photos', [
            'pod_shipment_id' => $shipment->id,
            'lokasi_valid' => true,
        ]);
    }

    public function test_store_photo_flags_location_invalid_when_far_from_bongkar(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'customer_lat' => -6.1719781,
            'customer_lng' => 106.9422242,
        ]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('kendaraan_tiba.jpg'),
            'jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA,
            // Bandung, puluhan km dari lokasi bongkar di Jakarta — jauh di luar radius.
            'latitude' => -6.9175,
            'longitude' => 107.6191,
        ])->assertCreated();

        $photo = $shipment->photos()->first();
        $this->assertFalse($photo->lokasi_valid);
        $this->assertGreaterThan(500, $photo->jarak_dari_tujuan_meter);
    }

    public function test_store_photo_location_valid_is_null_when_destination_coordinates_unknown(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        // customer_lat/lng tidak diisi & belum ada tracking tiba_customer.
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('kendaraan_tiba.jpg'),
            'jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA,
            'latitude' => -6.9175,
            'longitude' => 107.6191,
        ])->assertCreated();

        $photo = $shipment->photos()->first();
        $this->assertNull($photo->lokasi_valid);
        $this->assertNull($photo->jarak_dari_tujuan_meter);
    }

    public function test_store_photo_location_valid_is_null_without_gps_coordinates(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'terminal_lat' => -6.1046069,
            'terminal_lng' => 106.9006248,
        ]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('surat_jalan.jpg'),
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
        ])->assertCreated();

        $photo = $shipment->photos()->first();
        $this->assertNull($photo->lokasi_valid);
        $this->assertNull($photo->jarak_dari_tujuan_meter);
    }

    public function test_store_photo_bongkar_falls_back_to_tiba_customer_tracking_coordinates(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        // customer_lat/lng (survei presisi) tidak diisi — harus fallback ke
        // koordinat GPS driver saat tiba, sama seperti ShipmentResource::lokasi_bongkar.
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER, [
            'latitude' => -6.1719781,
            'longitude' => 106.9422242,
        ]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/photos", [
            'photo' => UploadedFile::fake()->image('kendaraan_tiba.jpg'),
            'jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA,
            'latitude' => -6.1719781,
            'longitude' => 106.9422242,
        ])->assertCreated();

        $this->assertDatabaseHas('pod_photos', [
            'pod_shipment_id' => $shipment->id,
            'lokasi_valid' => true,
        ]);
    }

    public function test_destroy_photo_removes_file_and_record(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $photo = $shipment->photos()->create([
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
            'file_path' => 'pod_photos/1/dummy.jpg',
            'taken_at' => now(),
        ]);
        Storage::disk('public')->put($photo->file_path, 'dummy');

        Sanctum::actingAs($driver);

        $this->deleteJson("/api/shipments/{$shipment->syop_id_dsd}/photos/{$photo->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('pod_photos', ['id' => $photo->id]);
        Storage::disk('public')->assertMissing($photo->file_path);
    }

    /**
     * FR-7.7 (revisi): tanda tangan hanya boleh diisi setelah driver tiba di
     * lokasi bongkar (tiba_customer), bukan di fase muat — ditegakkan di
     * backend, bukan cuma disembunyikan di UI.
     */
    public function test_store_signature_rejected_before_reaching_bongkar(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/signature", [
            'signature' => UploadedFile::fake()->image('ttd.jpg'),
            'nama_penerima' => 'Budi',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('pod_signatures', 0);
    }

    public function test_store_signature_succeeds_after_reaching_bongkar(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/signature", [
            'signature' => UploadedFile::fake()->image('ttd.jpg'),
            'nama_penerima' => 'Budi',
        ])->assertCreated();

        $this->assertDatabaseHas('pod_signatures', [
            'pod_shipment_id' => $shipment->id,
            'nama_penerima' => 'Budi',
        ]);
    }

    /** Redesign layar 07/TANDA TANGAN menambahkan jabatan penerima (opsional). */
    public function test_store_signature_persists_optional_jabatan_penerima(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/signature", [
            'signature' => UploadedFile::fake()->image('ttd.jpg'),
            'nama_penerima' => 'Andi Pratama',
            'jabatan_penerima' => 'Petugas Gudang',
        ])->assertCreated();

        $this->assertDatabaseHas('pod_signatures', [
            'pod_shipment_id' => $shipment->id,
            'nama_penerima' => 'Andi Pratama',
            'jabatan_penerima' => 'Petugas Gudang',
        ]);
    }

    public function test_store_realization_rejected_before_reaching_bongkar(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", [
            'realisasi_volume' => 7950,
        ])->assertUnprocessable();
    }

    public function test_store_realization_succeeds_after_reaching_bongkar(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", [
            'realisasi_volume' => 7950,
        ])->assertOk()->assertJson(['realisasi_volume_liter' => 7950]);
    }

    public function test_store_realization_logs_audit_trail_on_first_submission(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", ['realisasi_volume' => 7950])
            ->assertOk();

        $this->assertDatabaseHas('pod_shipment_audit_logs', [
            'pod_shipment_id' => $shipment->id,
            'field' => 'realisasi_volume',
            'old_value' => null,
            'new_value' => '7950',
        ]);
    }

    public function test_store_realization_logs_audit_trail_on_correction(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", ['realisasi_volume' => 7950])->assertOk();
        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", ['realisasi_volume' => 7800])->assertOk();

        $this->assertDatabaseCount('pod_shipment_audit_logs', 2);
        $this->assertDatabaseHas('pod_shipment_audit_logs', [
            'pod_shipment_id' => $shipment->id,
            'old_value' => '7950',
            'new_value' => '7800',
        ]);
    }

    /**
     * suhu_celsius MENTAH, opsional (lihat migration
     * add_realisasi_suhu_to_pod_shipments_table) — tidak wajib supaya
     * realisasi_volume tetap bisa disubmit sendirian seperti sebelumnya.
     */
    public function test_store_realization_saves_optional_suhu_celsius(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", [
            'realisasi_volume' => 7950,
            'suhu_celsius' => 28.5,
        ])->assertOk()->assertJson(['realisasi_suhu_celsius' => 28.5]);

        $this->assertDatabaseHas('pod_shipments', [
            'id' => $shipment->id,
            'realisasi_suhu_celsius' => 28.5,
        ]);
    }

    public function test_store_realization_without_suhu_celsius_leaves_it_null(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", ['realisasi_volume' => 7950])
            ->assertOk()->assertJson(['realisasi_suhu_celsius' => null]);
    }

    public function test_store_realization_logs_audit_trail_for_suhu_celsius(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", [
            'realisasi_volume' => 7950,
            'suhu_celsius' => 28.5,
        ])->assertOk();

        $this->assertDatabaseHas('pod_shipment_audit_logs', [
            'pod_shipment_id' => $shipment->id,
            'field' => 'realisasi_suhu_celsius',
            'old_value' => null,
            'new_value' => '28.5',
        ]);
    }

    public function test_store_realization_rejects_suhu_celsius_out_of_sane_range(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/realization", [
            'realisasi_volume' => 7950,
            'suhu_celsius' => 250,
        ])->assertUnprocessable();
    }

    public function test_show_includes_produk_when_synced(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'jenis_produk' => 'HSD',
            'merk_produk' => 'ProDiesel',
        ]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['produk' => ['jenis' => 'HSD', 'merk' => 'ProDiesel']]);
    }

    public function test_show_produk_is_null_when_not_synced(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['produk' => null]);
    }

    public function test_show_segel_formats_numbered_range(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'jumlah_segel' => 4,
            'pre_segel' => 'E',
            'nomor_segel_awal' => 29,
            'nomor_segel_akhir' => 32,
        ]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['segel' => ['jumlah' => 4, 'nomor' => 'E-29 s/d E-32']]);
    }

    public function test_show_segel_formats_single_seal_without_range(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'jumlah_segel' => 1,
            'pre_segel' => 'P',
            'nomor_segel_awal' => 5363,
            'nomor_segel_akhir' => 0,
        ]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['segel' => ['jumlah' => 1, 'nomor' => 'P-5363']]);
    }

    public function test_show_segel_prefers_manual_segel_when_present(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'jumlah_segel' => 0,
            'pre_segel' => 'SLW',
            'manual_segel' => 'SLW-0801&SLW-0802',
        ]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['segel' => ['jumlah' => null, 'nomor' => 'SLW-0801&SLW-0802']]);
    }

    public function test_show_segel_is_null_when_not_recorded(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJson(['segel' => null]);
    }

    public function test_store_exception_creates_record(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/exception", [
            'jenis' => PodException::JENIS_PARTIAL,
            'catatan' => 'Sebagian ditolak customer',
            'volume_realisasi' => 5000,
        ])->assertCreated();

        $this->assertDatabaseHas('pod_exceptions', [
            'pod_shipment_id' => $shipment->id,
            'jenis' => PodException::JENIS_PARTIAL,
        ]);
    }

    public function test_store_pretrip_checklist_creates_record(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", [
            'dokumen_lengkap' => true,
            'segel_sesuai' => true,
            'kendaraan_siap' => false,
        ])->assertCreated();

        $this->assertDatabaseHas('pod_pretrip_checklists', [
            'pod_shipment_id' => $shipment->id,
            'dokumen_lengkap' => true,
            'segel_sesuai' => true,
            'kendaraan_siap' => false,
        ]);
    }

    /** Retry jaringan dari mobile tidak boleh membuat baris duplikat. */
    public function test_store_pretrip_checklist_updates_existing_record_instead_of_duplicating(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", [
            'dokumen_lengkap' => false,
            'segel_sesuai' => false,
            'kendaraan_siap' => false,
        ])->assertCreated();

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", [
            'dokumen_lengkap' => true,
            'segel_sesuai' => true,
            'kendaraan_siap' => true,
        ])->assertCreated();

        $this->assertDatabaseCount('pod_pretrip_checklists', 1);
        $this->assertDatabaseHas('pod_pretrip_checklists', [
            'pod_shipment_id' => $shipment->id,
            'dokumen_lengkap' => true,
            'segel_sesuai' => true,
            'kendaraan_siap' => true,
        ]);
    }

    public function test_store_pretrip_checklist_requires_all_three_fields(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", [
            'dokumen_lengkap' => true,
        ])->assertStatus(422);

        $this->assertDatabaseCount('pod_pretrip_checklists', 0);
    }

    public function test_show_includes_pretrip_checklist_when_recorded(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/pretrip-checklist", [
            'dokumen_lengkap' => true,
            'segel_sesuai' => false,
            'kendaraan_siap' => true,
        ])->assertCreated();

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJsonPath('pretrip_checklist.dokumen_lengkap', true)
            ->assertJsonPath('pretrip_checklist.segel_sesuai', false)
            ->assertJsonPath('pretrip_checklist.kendaraan_siap', true);
    }

    public function test_show_pretrip_checklist_is_null_when_not_recorded(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")
            ->assertOk()
            ->assertJsonPath('pretrip_checklist', null);
    }

    public function test_pod_document_blocked_until_shipment_selesai(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        Sanctum::actingAs($driver);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}/pod")
            ->assertStatus(422);
    }

    /**
     * Berbeda dari pod() (test_pod_document_blocked_until_shipment_selesai
     * di atas) — surat jalan HARUS tersedia SEBELUM shipment dimulai (layar
     * 03/DETAIL PENGIRIMAN), jadi tidak digating status apa pun.
     */
    public function test_surat_jalan_available_before_shipment_starts(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        Sanctum::actingAs($driver);

        $response = $this->get("/api/shipments/{$shipment->syop_id_dsd}/surat-jalan");

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_shipment_routes_require_authentication(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $this->getJson("/api/shipments/{$shipment->syop_id_dsd}")->assertUnauthorized();
    }
}
