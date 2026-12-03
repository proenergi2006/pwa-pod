<?php

namespace Tests\Feature;

use App\Models\PodPretripChecklist;
use App\Models\PodTracking;
use App\Services\SyopWriteBackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** Integrasi PWA ↔ SYOP/TMS: saran tipe P2H dari master kendaraan, write-back tahap bongkar, detail P2H di TMS. */
class SyopTmsIntegrationTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tms.api_key' => 'test-tms-key']);
    }

    public function test_kapasitas_menentukan_opsi_tipe_p2h(): void
    {
        $this->assertSame(['fl'], PodPretripChecklist::tipeUntukKapasitas(16));
        $this->assertSame(['dutro'], PodPretripChecklist::tipeUntukKapasitas(8));
        $this->assertSame(['dutro'], PodPretripChecklist::tipeUntukKapasitas(5));
        $this->assertSame(['fl', 'ud'], PodPretripChecklist::tipeUntukKapasitas(10));
        $this->assertSame([], PodPretripChecklist::tipeUntukKapasitas(24));
        $this->assertSame([], PodPretripChecklist::tipeUntukKapasitas(null));
    }

    public function test_shipment_resource_membawa_kapasitas_dan_opsi_tipe(): void
    {
        $driver = $this->createDriver();
        $s = $this->createShipment($driver, ['syop_id_dsd' => 777001, 'kapasitas_kl' => 8]);
        $none = $this->createShipment($driver, ['syop_id_dsd' => 777002]);
        Sanctum::actingAs($driver);

        $this->getJson('/api/shipments/777001')->assertOk()
            ->assertJsonPath('kapasitas_kl', 8)->assertJsonPath('tipe_p2h_opsi', ['dutro']);
        $this->getJson('/api/shipments/777002')->assertOk()
            ->assertJsonPath('kapasitas_kl', null)->assertJsonPath('tipe_p2h_opsi', []);
    }

    public function test_mulai_bongkar_tidak_menulis_ke_syop(): void
    {
        $calls = $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 777003]);
        $this->markTracking($shipment, PodTracking::STATUS_TIBA_CUSTOMER);
        Sanctum::actingAs($driver);

        $this->postJson('/api/shipments/777003/tracking', ['status' => PodTracking::STATUS_MULAI_BONGKAR, 'latitude' => -6.2, 'longitude' => 106.8])->assertCreated();
        $this->assertCount(0, $calls);
    }

    public function test_tahap_baru_lain_tidak_menulis_ke_syop(): void
    {
        $calls = $this->fakeWriteBackService();
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 777004]);
        Sanctum::actingAs($driver);

        $this->postJson('/api/shipments/777004/tracking', ['status' => PodTracking::STATUS_MULAI, 'latitude' => -6.2, 'longitude' => 106.8])->assertCreated();
        $this->assertCount(0, $calls);
    }

    /** SQL write-back tidak menimpa nilai SYOP yang sudah ada (COALESCE), diperiksa tanpa mengeksekusi ke proenergi (pretend). */
    public function test_sql_write_back_tidak_menimpa_nilai_yang_ada(): void
    {
        $shipment = $this->createShipment($this->createDriver(), ['syop_id_dsd' => 777005]);
        $at = now()->setDate(2026, 11, 2)->setTime(10, 30, 0);

        $log = DB::connection('operational')->pretend(function () use ($shipment, $at) {
            $svc = new SyopWriteBackService();
            $svc->markLoaded($shipment, $at);
            $svc->markDelivered($shipment, $at);
        });

        $sql = collect($log)->pluck('query')->implode(' | ');
        $this->assertStringContainsString('COALESCE(drop_point_end', $sql);
        $this->assertStringContainsString('jam_loaded', $sql);
        $this->assertStringContainsString("'2026-11-02 10:30:00'", $sql);
    }

    public function test_tms_melihat_detail_p2h_di_detail_shipment(): void
    {
        $driver = $this->createDriver();
        $shipment = $this->createShipment($driver, ['syop_id_dsd' => 777006, 'kapasitas_kl' => 16]);
        PodPretripChecklist::create([
            'pod_shipment_id' => $shipment->id, 'jenis' => 'berangkat', 'dokumen_lengkap' => true, 'segel_sesuai' => true,
            'kendaraan_siap' => false, 'tipe_template' => 'fl', 'odometer' => 120500, 'recorded_at' => now(),
            'detail' => ['items' => ['b1.1' => ['s' => 'x', 'c' => 'ban kempes']], 'identifikasi' => [true, true, true], 'catatan' => null],
        ]);

        $r = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')->getJson('/api/tms/shipments/777006')->assertOk();
        $r->assertJsonPath('pretrip_checklist.tipe_template', 'fl')->assertJsonPath('pretrip_checklist.odometer', 120500)
            ->assertJsonPath('pretrip_checklist.kendaraan_siap', false)->assertJsonPath('kapasitas_kl', 16);
        $this->assertSame('x', $r->json('pretrip_checklist.detail.items')['b1.1']['s']);
    }

    public function test_tms_bisa_memfilter_shipment_per_tahap_terakhir(): void
    {
        $driver = $this->createDriver();
        $a = $this->createShipment($driver, ['syop_id_dsd' => 777101]);
        $b = $this->createShipment($driver, ['syop_id_dsd' => 777102]);
        $c = $this->createShipment($driver, ['syop_id_dsd' => 777103]);
        foreach ([PodTracking::STATUS_MULAI, PodTracking::STATUS_TIBA_TERMINAL, PodTracking::STATUS_MULAI_LOADING] as $i => $st) {
            $this->markTracking($a, $st, ['recorded_at' => now()->addSeconds($i)]);
        }
        $this->markTracking($b, PodTracking::STATUS_MULAI);
        $this->markTracking($c, PodTracking::STATUS_SAMPAI_POOL);

        $get = fn (string $s) => collect($this->withHeader('X-TMS-Api-Key', 'test-tms-key')->getJson("/api/tms/shipments?status={$s}")->assertOk()->json('data'))->pluck('id_dsd')->all();

        $this->assertSame([777101], $get('mulai_loading'));
        $this->assertSame([777102], $get('mulai'));
        $this->assertSame([777103], $get('sampai_pool'));
        $this->assertSame([], $get('mulai_bongkar'));
    }

    public function test_fleet_positions_menampilkan_perjalanan_pulang_sampai_pool(): void
    {
        $driver = $this->createDriver();
        $pulang = $this->createShipment($driver, ['syop_id_dsd' => 777201]);
        $basi = $this->createShipment($driver, ['syop_id_dsd' => 777202]);
        $pool = $this->createShipment($driver, ['syop_id_dsd' => 777203]);
        foreach ([$pulang, $basi, $pool] as $s) {
            $this->markTracking($s, PodTracking::STATUS_MULAI, ['recorded_at' => now()->subHours(3)]);
            $this->markTracking($s, PodTracking::STATUS_SELESAI, ['recorded_at' => now()->subHour()]);
        }
        $this->markTracking($pool, PodTracking::STATUS_SAMPAI_POOL, ['recorded_at' => now()->subMinute()]);
        $ping = fn ($s, $minutesAgo) => \App\Models\PodLocationPing::insert([['pod_shipment_id' => $s->id, 'latitude' => -6.2, 'longitude' => 106.8, 'recorded_at' => now()->subMinutes($minutesAgo)]]);
        $ping($pulang, 2);   // aplikasi masih melapor
        $ping($basi, 120);   // ping lama → dianggap sudah selesai
        $ping($pool, 1);

        $rows = collect($this->withHeader('X-TMS-Api-Key', 'test-tms-key')->getJson('/api/tms/fleet-positions')->assertOk()->json('data'))->keyBy('id_dsd');

        $this->assertTrue($rows->has(777201));
        $this->assertSame('perjalanan_pulang', $rows[777201]['status']);
        $this->assertFalse($rows->has(777202));
        $this->assertFalse($rows->has(777203));
    }
}
