<?php

namespace Tests\Feature;

use App\Models\PodPhoto;
use App\Models\PodSosAlert;
use App\Models\PodTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * GET /api/tms/fleet-positions — endpoint untuk TMS (repo terpisah) memantau
 * posisi driver, diamankan API key server-to-server (bukan token driver).
 */
class TmsControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeSyncService();
        config(['services.tms.api_key' => 'test-tms-key']);
    }

    public function test_rejects_request_without_api_key(): void
    {
        $this->getJson('/api/tms/fleet-positions')->assertUnauthorized();
    }

    public function test_rejects_request_with_wrong_api_key(): void
    {
        $this->withHeader('X-TMS-Api-Key', 'salah')
            ->getJson('/api/tms/fleet-positions')
            ->assertUnauthorized();
    }

    /**
     * Rotasi tanpa downtime (lihat App\Http\Middleware\TmsApiKey) — selama
     * TMS_API_KEY_PREVIOUS masih diisi, key lama TETAP valid berdampingan
     * dengan key baru.
     */
    public function test_accepts_previous_api_key_during_rotation(): void
    {
        config(['services.tms.previous_api_key' => 'old-tms-key']);

        $this->withHeader('X-TMS-Api-Key', 'old-tms-key')
            ->getJson('/api/tms/fleet-positions')
            ->assertOk();
    }

    public function test_rejects_previous_api_key_when_rotation_not_configured(): void
    {
        config(['services.tms.previous_api_key' => null]);

        $this->withHeader('X-TMS-Api-Key', 'old-tms-key')
            ->getJson('/api/tms/fleet-positions')
            ->assertUnauthorized();
    }

    /**
     * TMS_ALLOWED_IPS kosong (default) berarti TIDAK ada pembatasan jaringan
     * — cuma API key yang mengamankan endpoint ini. Test lain semuanya jalan
     * dari test client (127.0.0.1) tanpa allowlist dikonfigurasi, jadi
     * perilaku default ini sudah tercakup implisit; test ini menegaskannya.
     */
    public function test_allows_any_ip_when_allowlist_not_configured(): void
    {
        config(['services.tms.allowed_ips' => null]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions')
            ->assertOk();
    }

    public function test_rejects_ip_not_in_allowlist(): void
    {
        config(['services.tms.allowed_ips' => '10.0.0.5, 10.0.0.6']);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions')
            ->assertForbidden();
    }

    public function test_accepts_ip_in_allowlist(): void
    {
        config(['services.tms.allowed_ips' => '10.0.0.5, 127.0.0.1']);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions')
            ->assertOk();
    }

    /**
     * Fail-closed: kalau TMS_API_KEY belum diisi di config, endpoint harus
     * menolak SEMUA request — termasuk yang kebetulan mengirim header kosong
     * juga, supaya lupa mengisi config saat deploy tidak diam-diam membuka
     * endpoint ini tanpa proteksi.
     */
    public function test_rejects_all_requests_when_api_key_not_configured(): void
    {
        config(['services.tms.api_key' => null]);

        $this->withHeader('X-TMS-Api-Key', '')
            ->getJson('/api/tms/fleet-positions')
            ->assertUnauthorized();
    }

    public function test_returns_latest_location_ping_as_live_source(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'kendaraan_plat' => 'B 9123 PE']);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create([
            'latitude' => -6.1234567,
            'longitude' => 106.1234567,
            'recorded_at' => now(),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', 15301);
        $response->assertJsonPath('data.0.source', 'live');
        $response->assertJsonPath('data.0.kendaraan_plat', 'B 9123 PE');
        $response->assertJsonPath('data.0.driver.nama', $driver->nama);
        // syop_driver_id dipakai TMS cross-reference ke tabel driver lokal
        // mereka (lihat App\Modules\FleetMonitoring di repo TMS terpisah).
        $response->assertJsonPath('data.0.driver.syop_driver_id', $driver->syop_driver_id);
    }

    /**
     * 'trail' dipakai TMS gambar polyline rute yang sudah dilalui (lihat
     * TmsController::fleetPositions) — bukan cuma posisi terkini.
     */
    public function test_includes_recent_trail_of_location_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.10, 'longitude' => 106.10, 'recorded_at' => now()->subMinutes(2)]);
        $shipment->locationPings()->create(['latitude' => -6.11, 'longitude' => 106.11, 'recorded_at' => now()->subMinute()]);
        $shipment->locationPings()->create(['latitude' => -6.12, 'longitude' => 106.12, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(3, 'data.0.trail');
        $response->assertJsonPath('data.0.trail.0.latitude', '-6.1000000');
        $response->assertJsonPath('data.0.trail.2.latitude', '-6.1200000');
    }

    public function test_trail_empty_when_only_milestone_position_available(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data.0.trail');
    }

    public function test_falls_back_to_milestone_position_without_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.source', 'milestone');
    }

    /**
     * Shipment yang belum "Mulai" tidak dianggap "sedang berjalan" — tapi
     * driver-nya sendiri BISA tetap muncul sebagai "standby" kalau dia
     * sedang login (lihat test_includes_standby_driver_with_active_token).
     * Di sini driver-nya sengaja TIDAK login (tidak ada token) supaya test
     * ini murni menguji exclude shipment yang belum jalan.
     */
    public function test_excludes_shipments_not_yet_started(): void
    {
        $driver = $this->createDriver();
        $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    /**
     * Driver yang sedang login (punya token Sanctum aktif) tapi belum bawa
     * shipment apa pun harus tetap muncul, ditandai "standby" tanpa
     * koordinat — supaya dispatcher di TMS bisa lihat siapa yang available,
     * bukan cuma yang lagi jalan.
     */
    public function test_includes_standby_driver_with_active_token(): void
    {
        $driver = $this->createDriver();
        $driver->createToken('mobile');

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', 'standby');
        $response->assertJsonPath('data.0.latitude', null);
        $response->assertJsonPath('data.0.driver.nama', $driver->nama);
    }

    /**
     * Token yang sudah lama tidak dipakai (mis. driver login lalu ditinggal
     * berhari-hari tanpa logout) TIDAK boleh membuatnya tampak "standby"
     * selamanya — lihat TmsController::STANDBY_ACTIVITY_TIMEOUT_HOURS.
     */
    public function test_excludes_standby_driver_with_stale_token(): void
    {
        $driver = $this->createDriver();
        $token = $driver->createToken('mobile')->accessToken;
        $token->forceFill(['last_used_at' => now()->subHours(5)])->save();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_includes_standby_driver_with_recently_used_token(): void
    {
        $driver = $this->createDriver();
        $token = $driver->createToken('mobile')->accessToken;
        $token->forceFill(['created_at' => now()->subHours(10), 'last_used_at' => now()->subMinutes(5)])->save();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', 'standby');
    }

    public function test_excludes_driver_without_active_token_from_standby(): void
    {
        $this->createDriver();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_excludes_inactive_driver_from_standby(): void
    {
        $driver = $this->createDriver(['is_active' => false]);
        $driver->createToken('mobile');

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    /**
     * Driver dengan shipment aktif harus muncul SEKALI (sebagai posisi
     * in-transit) — bukan dobel gara-gara dia juga punya token aktif.
     */
    public function test_driver_on_active_shipment_not_duplicated_as_standby(): void
    {
        $driver = $this->createDriver();
        $driver->createToken('mobile');
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.status', PodTracking::STATUS_MULAI);
    }

    public function test_excludes_completed_shipments(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $this->markTracking($shipment, PodTracking::STATUS_SELESAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_includes_shipments_across_multiple_drivers(): void
    {
        $driverA = $this->createDriver();
        $shipmentA = $this->createShipment($driverA, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipmentA, PodTracking::STATUS_MULAI);

        $driverB = $this->createDriver();
        $shipmentB = $this->createShipment($driverB, ['syop_id_dsd' => 15302]);
        $this->markTracking($shipmentB, PodTracking::STATUS_TIBA_TERMINAL);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
    }

    // -- Kecepatan --

    public function test_reports_current_speed_and_flags_speeding(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 95.5, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.current_speed_kmh', '95.50');
        $response->assertJsonPath('data.0.is_speeding', true);
        $response->assertJsonPath('data.0.trail.0.speed_kmh', '95.50');
        $response->assertJsonPath('data.0.trail.0.is_speeding', true);
    }

    public function test_does_not_flag_speeding_under_limit(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 60, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_speeding', false);
    }

    public function test_current_speed_null_when_only_milestone_position_available(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.current_speed_kmh', null);
        $response->assertJsonPath('data.0.is_speeding', false);
    }

    // -- Durasi mengemudi --

    public function test_flags_excessive_driving_duration(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(5)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_excessive_driving', true);
        $this->assertGreaterThanOrEqual(300, $response->json('data.0.driving_minutes'));
    }

    public function test_does_not_flag_driving_duration_under_limit(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(1)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_excessive_driving', false);
    }

    // -- Akumulasi jam mengemudi hari ini (lintas shipment) --

    /**
     * Driver bisa mengerjakan beberapa shipment @beberapa jam (masing-masing
     * di bawah ambang KONTINU) tapi totalnya sudah lama hari itu — TIDAK
     * pernah ketahuan tanpa akumulasi lintas shipment ini (beda dari
     * driving_minutes yang cuma menghitung shipment yang sedang berjalan).
     */
    public function test_reports_cumulative_driving_minutes_today_across_completed_and_active_shipments(): void
    {
        $driver = $this->createDriver();

        $done = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($done, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(5)]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(3)]);

        $active = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($active, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHour()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        // shipment $done selesai (dilewati whereDoesntHave 'selesai' saat
        // membangun $inTransitShipments) tidak muncul sebagai posisi
        // sendiri, tapi TETAP ikut terhitung ke driving_minutes_today milik
        // shipment $active (driver yang sama): ~120 menit (done) + ~60 menit
        // (active) = ~180 menit.
        $response->assertJsonCount(1, 'data');
        $this->assertGreaterThanOrEqual(175, $response->json('data.0.driving_minutes_today'));
        $this->assertLessThanOrEqual(185, $response->json('data.0.driving_minutes_today'));
    }

    public function test_flags_excessive_driving_today_over_daily_threshold(): void
    {
        // Waktu dipatok siang hari (bukan wall-clock jam test dijalankan) —
        // subHours(9) kalau test kebetulan jalan dini hari (mis. 08:09 WIB)
        // bisa mundur ke TANGGAL KEMARIN, membuat whereDate('recorded_at',
        // today()) di cumulativeDrivingMinutesToday() tidak menemukan baris
        // ini sama sekali (flaky, bukan gagal sungguhan).
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(9)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_excessive_driving_today', true);
    }

    public function test_does_not_flag_excessive_driving_today_under_daily_threshold(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(2)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_excessive_driving_today', false);
    }

    /** Shipment yang 'mulai'-nya KEMARIN tidak ikut terhitung ke akumulasi hari ini. */
    public function test_driving_minutes_today_excludes_shipments_started_yesterday(): void
    {
        $driver = $this->createDriver();

        $yesterday = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($yesterday, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDay()]);
        $this->markTracking($yesterday, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subDay()->addHours(2)]);

        $today = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($today, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subMinutes(30)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $this->assertLessThanOrEqual(35, $response->json('data.0.driving_minutes_today'));
    }

    /**
     * Driver standby (belum bawa shipment SAAT INI) tetap dihitung
     * driving_minutes_today-nya — skenario paling relevan buat deteksi
     * kelelahan lintas hari (sudah lama mengemudi shipment sebelumnya,
     * kelihatan "available" padahal sebenarnya sudah lelah).
     */
    public function test_standby_driver_reports_cumulative_driving_minutes_today(): void
    {
        $driver = $this->createDriver();
        $driver->createToken('mobile');

        $done = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($done, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(3)]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(1)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.status', 'standby');
        $this->assertGreaterThanOrEqual(115, $response->json('data.0.driving_minutes_today'));
    }

    // -- Deteksi berhenti berlebihan --

    public function test_detects_excessive_stop_between_nearby_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        // Dua titik ~0m jarak (koordinat sama persis), jeda 45 menit -> henti berlebihan.
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(45)]);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data.0.stops');
        $response->assertJsonPath('data.0.stops.0.duration_minutes', 45);
    }

    public function test_stop_flagged_likely_app_backgrounded_when_background_event_in_window(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(45)]);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);
        $shipment->appLifecycleEvents()->create(['event' => 'background', 'recorded_at' => now()->subMinutes(40)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.stops.0.likely_app_backgrounded', true);
    }

    public function test_stop_not_flagged_likely_app_backgrounded_without_matching_event(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(45)]);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.stops.0.likely_app_backgrounded', false);
    }

    public function test_does_not_flag_stop_when_gap_under_threshold(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(10)]);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data.0.stops');
    }

    /**
     * Truk yang benar-benar jalan (titik-titiknya jauh berjauhan) TIDAK
     * boleh ke-flag walau jedanya lama — itu bukan "berhenti", cuma jarang
     * kirim ping (movement-based distanceFilter di mobile).
     */
    public function test_does_not_flag_stop_when_points_are_far_apart(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(45)]);
        $shipment->locationPings()->create(['latitude' => -6.5, 'longitude' => 106.5, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data.0.stops');
    }

    public function test_standby_driver_has_empty_behavior_fields(): void
    {
        $driver = $this->createDriver();
        $driver->createToken('mobile');

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.current_speed_kmh', null);
        $response->assertJsonPath('data.0.is_speeding', false);
        $response->assertJsonPath('data.0.driving_minutes', null);
        $response->assertJsonPath('data.0.is_excessive_driving', false);
        $response->assertJsonCount(0, 'data.0.stops');
    }

    // -- Rem/gas mendadak (harsh_driving_events) --

    public function test_detects_harsh_braking_between_close_consecutive_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 80, 'recorded_at' => now()->subSeconds(5)]);
        $shipment->locationPings()->create(['latitude' => -6.1001, 'longitude' => 106.1001, 'speed_kmh' => 40, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(1, 'data.0.harsh_driving_events');
        $response->assertJsonPath('data.0.harsh_driving_events.0.type', 'pengereman');
        // JSON tidak membedakan 40 vs 40.0 (float bulat di-encode tanpa desimal).
        $response->assertJsonPath('data.0.harsh_driving_events.0.delta_speed_kmh', 40);
    }

    public function test_detects_harsh_acceleration_between_close_consecutive_pings(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 10, 'recorded_at' => now()->subSeconds(5)]);
        $shipment->locationPings()->create(['latitude' => -6.1001, 'longitude' => 106.1001, 'speed_kmh' => 55, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.harsh_driving_events.0.type', 'akselerasi');
    }

    public function test_does_not_flag_harsh_event_when_speed_delta_under_threshold(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 60, 'recorded_at' => now()->subSeconds(5)]);
        $shipment->locationPings()->create(['latitude' => -6.1001, 'longitude' => 106.1001, 'speed_kmh' => 50, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data.0.harsh_driving_events');
    }

    /** Jeda antar titik terlalu panjang — TIDAK bisa disimpulkan, dilewati (bukan false positive). */
    public function test_does_not_flag_harsh_event_when_ping_gap_too_large(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 80, 'recorded_at' => now()->subMinutes(2)]);
        $shipment->locationPings()->create(['latitude' => -6.11, 'longitude' => 106.11, 'speed_kmh' => 20, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonCount(0, 'data.0.harsh_driving_events');
    }

    // -- Mengemudi malam hari (is_night_driving) --

    public function test_flags_night_driving_when_latest_position_between_midnight_and_4am(): void
    {
        $this->travelTo(now()->setTime(2, 30));

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_night_driving', true);
    }

    public function test_does_not_flag_night_driving_during_daytime(): void
    {
        $this->travelTo(now()->setTime(14, 0));

        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);
        $shipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.is_night_driving', false);
    }

    // -- Kepatuhan istirahat antar shift (rest_hours_before_shift/is_insufficient_rest) --

    public function test_flags_insufficient_rest_when_previous_shift_ended_recently(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();

        $previous = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($previous, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(6)]);
        $this->markTracking($previous, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(3)]);

        $current = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($current, PodTracking::STATUS_MULAI, ['recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $position = collect($response->json('data'))->firstWhere('id_dsd', $current->syop_id_dsd);
        $this->assertEqualsWithDelta(3.0, $position['rest_hours_before_shift'], 0.1);
        $this->assertTrue($position['is_insufficient_rest']);
    }

    public function test_does_not_flag_insufficient_rest_when_gap_is_long_enough(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();

        $previous = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($previous, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(20)]);
        $this->markTracking($previous, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(15)]);

        $current = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($current, PodTracking::STATUS_MULAI, ['recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $position = collect($response->json('data'))->firstWhere('id_dsd', $current->syop_id_dsd);
        $this->assertFalse($position['is_insufficient_rest']);
    }

    public function test_rest_hours_before_shift_is_null_without_prior_completed_shipment(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.rest_hours_before_shift', null);
        $response->assertJsonPath('data.0.is_insufficient_rest', false);
    }

    public function test_standby_driver_reports_rest_hours_since_last_shift(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();
        $driver->createToken('mobile');

        $done = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($done, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(4)]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHours(2)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/fleet-positions');

        $response->assertOk();
        $response->assertJsonPath('data.0.status', 'standby');
        $this->assertEqualsWithDelta(2.0, $response->json('data.0.rest_hours_before_shift'), 0.1);
        $response->assertJsonPath('data.0.is_insufficient_rest', true);
    }

    // -- GET /tms/drivers/{id}/behavior-summary --

    public function test_behavior_summary_requires_api_key(): void
    {
        $driver = $this->createDriver();

        $this->getJson("/api/tms/drivers/{$driver->id}/behavior-summary")->assertUnauthorized();
    }

    public function test_behavior_summary_aggregates_across_shipments_in_period(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();

        $shipmentA = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipmentA, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDays(2)]);
        $this->markTracking($shipmentA, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subDays(2)->addHours(3)]);
        $shipmentA->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'speed_kmh' => 100, 'recorded_at' => now()->subDays(2)->addMinutes(30)]);

        $shipmentB = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($shipmentB, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDay()]);
        $this->markTracking($shipmentB, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subDay()->addHours(2)]);
        $shipmentB->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subDay()->addMinutes(10)]);
        $shipmentB->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subDay()->addMinutes(50)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/drivers/{$driver->id}/behavior-summary?date_from=".now()->subDays(3)->toDateString().'&date_to='.now()->toDateString());

        $response->assertOk();
        $response->assertJsonPath('total_shipments', 2);
        $response->assertJsonPath('speeding_episode_count', 1);
        $response->assertJsonPath('excessive_stop_count', 1);
    }

    public function test_behavior_summary_excludes_shipments_outside_date_range(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subMonths(2)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/drivers/'.$driver->id.'/behavior-summary');

        $response->assertOk();
        $response->assertJsonPath('total_shipments', 0);
    }

    public function test_behavior_summary_returns_404_for_unknown_driver(): void
    {
        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/drivers/999999/behavior-summary');

        $response->assertNotFound();
    }

    public function test_behavior_summary_includes_previous_period_for_trend(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $driver = $this->createDriver();

        // Periode berjalan: 1 shipment. Periode sebelumnya (panjang sama,
        // langsung mendahului): 2 shipment.
        $current = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($current, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDays(2)]);

        $prevA = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($prevA, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDays(9)]);
        $prevB = $this->createShipment($driver, ['syop_id_dsd' => 15303]);
        $this->markTracking($prevB, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDays(8)]);

        $dateFrom = now()->subDays(4)->toDateString();
        $dateTo = now()->toDateString();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/drivers/{$driver->id}/behavior-summary?date_from={$dateFrom}&date_to={$dateTo}");

        $response->assertOk();
        $response->assertJsonPath('total_shipments', 1);
        $response->assertJsonPath('previous_period.total_shipments', 2);
        // Periode sebelumnya panjangnya sama (5 hari) & langsung mendahului
        // (tanpa jeda/tumpang tindih dengan periode berjalan).
        $this->assertSame(
            now()->subDays(4)->subDay()->toDateString(),
            $response->json('previous_period.period.to'),
        );
    }

    // -- GET /tms/behavior-summary (lintas driver) --

    public function test_fleet_behavior_summary_requires_api_key(): void
    {
        $this->getJson('/api/tms/behavior-summary')->assertUnauthorized();
    }

    public function test_fleet_behavior_summary_sorts_by_incident_count_descending(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $quiet = $this->createDriver(['nama' => 'DRIVER TENANG']);
        $quietShipment = $this->createShipment($quiet, ['syop_id_dsd' => 15301]);
        $this->markTracking($quietShipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDay()]);

        $problematic = $this->createDriver(['nama' => 'DRIVER BERMASALAH']);
        $problemShipment = $this->createShipment($problematic, ['syop_id_dsd' => 15302]);
        $this->markTracking($problemShipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subDay()]);
        $problemShipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()->subMinutes(45)]);
        $problemShipment->locationPings()->create(['latitude' => -6.1, 'longitude' => 106.1, 'recorded_at' => now()]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/behavior-summary');

        $response->assertOk();
        $response->assertJsonPath('data.0.nama', 'DRIVER BERMASALAH');
        $response->assertJsonPath('data.0.incident_count', 1);
        $names = collect($response->json('data'))->pluck('nama');
        $this->assertTrue($names->search('DRIVER TENANG') > $names->search('DRIVER BERMASALAH'));
    }

    public function test_fleet_behavior_summary_excludes_drivers_without_shipments_in_period(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subMonths(3)]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/behavior-summary');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    // -- GET /tms/shipments & /tms/shipments/{id} (modul "Pengiriman" TMS) --

    public function test_shipments_requires_api_key(): void
    {
        $this->getJson('/api/tms/shipments')->assertUnauthorized();
    }

    public function test_shipments_lists_across_drivers_regardless_of_status(): void
    {
        $driverA = $this->createDriver();
        $this->createShipment($driverA, ['syop_id_dsd' => 15301]);

        $driverB = $this->createDriver();
        $shipmentB = $this->createShipment($driverB, ['syop_id_dsd' => 15302]);
        $this->markTracking($shipmentB, PodTracking::STATUS_SELESAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments');

        $response->assertOk();
        // Beda dari ShipmentController::index driver — TMS TIDAK filter
        // status secara default, lihat SEMUA shipment lintas driver.
        $response->assertJsonCount(2, 'data');
    }

    public function test_shipments_filters_by_status_open(): void
    {
        $driver = $this->createDriver();
        $open = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $done = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments?status=open');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $open->syop_id_dsd);
    }

    public function test_shipments_filters_by_status_selesai(): void
    {
        $driver = $this->createDriver();
        $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $done = $this->createShipment($driver, ['syop_id_dsd' => 15302]);
        $this->markTracking($done, PodTracking::STATUS_SELESAI);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments?status=selesai');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $done->syop_id_dsd);
    }

    /**
     * Pencarian No. DO/SPJ/customer — SQL LIKE di server, bukan filter yang
     * cuma menyaring satu halaman yang sudah termuat di klien.
     */
    public function test_shipments_search_matches_nomor_do(): void
    {
        $driver = $this->createDriver();
        $match = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'nomor_do' => 'DN/JKT/024789']);
        $this->createShipment($driver, ['syop_id_dsd' => 15302, 'nomor_do' => 'DN/JKT/099999']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments?search=024789');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $match->syop_id_dsd);
    }

    public function test_shipments_search_matches_customer(): void
    {
        $driver = $this->createDriver();
        $match = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'customer' => 'PT Sumber Jaya']);
        $this->createShipment($driver, ['syop_id_dsd' => 15302, 'customer' => 'PT Lain']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments?search=sumber');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $match->syop_id_dsd);
    }

    public function test_shipments_filters_by_date_range(): void
    {
        $driver = $this->createDriver();
        $inRange = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'tanggal_loading' => '2026-06-15']);
        $this->createShipment($driver, ['syop_id_dsd' => 15302, 'tanggal_loading' => '2026-01-01']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments?date_from=2026-06-01&date_to=2026-06-30');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id_dsd', $inRange->syop_id_dsd);
    }

    public function test_shipment_detail_requires_api_key(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $this->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}")->assertUnauthorized();
    }

    public function test_shipment_detail_looks_up_by_syop_id_dsd_not_primary_key(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->assertNotSame($shipment->id, $shipment->syop_id_dsd);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonPath('id_dsd', $shipment->syop_id_dsd);
    }

    public function test_shipment_detail_not_scoped_to_any_single_driver(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        // Beda dari ShipmentController::show (driver) yang 404 utk shipment
        // driver lain — TMS TIDAK punya konsep "driver yang sedang login",
        // jadi harus bisa lihat shipment SIAPA PUN.
        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
    }

    public function test_shipment_detail_includes_photos_and_signature(): void
    {
        Storage::fake('public');
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);

        $photoPath = UploadedFile::fake()->image('bongkar.jpg')->store('pod_photos/'.$shipment->id, 'public');
        PodPhoto::create([
            'pod_shipment_id' => $shipment->id,
            'jenis_foto' => PodPhoto::JENIS_BONGKARAN,
            'file_path' => $photoPath,
            'taken_at' => now(),
        ]);
        $shipment->signature()->create([
            'nama_penerima' => 'Andi',
            'jabatan_penerima' => 'Gudang',
            'file_path' => 'pod_signatures/'.$shipment->id.'/tanda-tangan.png',
            'signed_at' => now(),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}");

        $response->assertOk();
        $response->assertJsonCount(1, 'foto');
        $response->assertJsonPath('foto.0.jenis_foto', PodPhoto::JENIS_BONGKARAN);
        $response->assertJsonPath('tanda_tangan.nama_penerima', 'Andi');
    }

    public function test_shipment_detail_returns_404_for_unknown_id_dsd(): void
    {
        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments/999999')
            ->assertNotFound();
    }

    // -- GET /tms/shipments/{id}/audit-log --

    public function test_shipment_audit_log_requires_api_key(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $this->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}/audit-log")->assertUnauthorized();
    }

    public function test_shipment_audit_log_lists_field_changes(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301, 'catatan' => 'lama']);
        Sanctum::actingAs($driver);
        $this->postJson("/api/shipments/{$shipment->syop_id_dsd}/notes", ['catatan' => 'baru'])->assertOk();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}/audit-log");

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.field', 'catatan');
        $response->assertJsonPath('data.0.old_value', 'lama');
        $response->assertJsonPath('data.0.new_value', 'baru');
    }

    public function test_shipment_audit_log_empty_when_nothing_changed(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/shipments/{$shipment->syop_id_dsd}/audit-log");

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_shipment_audit_log_returns_404_for_unknown_id_dsd(): void
    {
        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/shipments/999999/audit-log')
            ->assertNotFound();
    }

    public function test_flagged_photos_requires_api_key(): void
    {
        $this->getJson('/api/tms/photos/flagged')->assertUnauthorized();
    }

    public function test_flagged_photos_lists_recent_flagged_photos_with_driver_and_shipment_context(): void
    {
        $driver = $this->createDriver(['nama' => 'BAMBANG', 'no_telepon' => '081234567890']);
        $shipment = $this->createShipment($driver, [
            'syop_id_dsd' => 15301,
            'no_spj' => 'JKT-000123',
            'customer' => 'PT Contoh',
        ]);
        $shipment->photos()->create([
            'jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA,
            'file_path' => 'pod_photos/1/dummy.jpg',
            'jarak_dari_tujuan_meter' => 111639.1,
            'lokasi_valid' => false,
            'taken_at' => now()->subHours(2),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/photos/flagged');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.jenis_foto', PodPhoto::JENIS_KENDARAAN_TIBA);
        $response->assertJsonPath('data.0.jarak_dari_tujuan_meter', 111639.1);
        $response->assertJsonPath('data.0.shipment.id_dsd', 15301);
        $response->assertJsonPath('data.0.shipment.no_spj', 'JKT-000123');
        $response->assertJsonPath('data.0.driver.syop_driver_id', $driver->syop_driver_id);
        $response->assertJsonPath('data.0.driver.nama', 'BAMBANG');
    }

    public function test_flagged_photos_excludes_valid_and_unknown_location_photos(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $shipment->photos()->create([
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
            'file_path' => 'pod_photos/1/valid.jpg',
            'lokasi_valid' => true,
            'taken_at' => now(),
        ]);
        $shipment->photos()->create([
            'jenis_foto' => PodPhoto::JENIS_SURAT_JALAN,
            'file_path' => 'pod_photos/1/unknown.jpg',
            'lokasi_valid' => null,
            'taken_at' => now(),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/photos/flagged');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_flagged_photos_excludes_photos_outside_default_window(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 15301]);
        $shipment->photos()->create([
            'jenis_foto' => PodPhoto::JENIS_KENDARAAN_TIBA,
            'file_path' => 'pod_photos/1/old.jpg',
            'lokasi_valid' => false,
            'taken_at' => now()->subDays(2),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/photos/flagged');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    // -- GET /tms/sos-alerts --

    public function test_sos_alerts_requires_api_key(): void
    {
        $this->getJson('/api/tms/sos-alerts')->assertUnauthorized();
    }

    public function test_sos_alerts_lists_recent_alerts_with_driver_and_shipment_context(): void
    {
        $driver = $this->createDriver(['nama' => 'BAMBANG', 'no_telepon' => '081234567890']);
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 77001]);
        PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'syop_id_dsd' => $shipment->syop_id_dsd,
            'jenis' => PodSosAlert::JENIS_KECELAKAAN,
            'note' => 'Ban pecah di tol.',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/sos-alerts');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.jenis', PodSosAlert::JENIS_KECELAKAAN);
        $response->assertJsonPath('data.0.note', 'Ban pecah di tol.');
        $response->assertJsonPath('data.0.shipment.id_dsd', 77001);
        $response->assertJsonPath('data.0.driver.syop_driver_id', $driver->syop_driver_id);
        $response->assertJsonPath('data.0.driver.nama', 'BAMBANG');
    }

    public function test_sos_alerts_omits_shipment_when_not_attached_to_one(): void
    {
        $driver = $this->createDriver();
        PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'jenis' => PodSosAlert::JENIS_KESEHATAN,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/sos-alerts');

        $response->assertOk();
        $response->assertJsonPath('data.0.shipment', null);
    }

    public function test_sos_alerts_excludes_alerts_outside_default_window(): void
    {
        $driver = $this->createDriver();
        $alert = PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'jenis' => PodSosAlert::JENIS_LAINNYA,
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);
        $alert->created_at = now()->subMinutes(30);
        $alert->save();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/sos-alerts');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }
}
