<?php

namespace Tests\Feature\Concerns;

use App\Models\PodDriver;
use App\Models\PodShipment;
use App\Models\PodTracking;
use App\Services\SyopShipmentSyncService;
use App\Services\SyopWriteBackService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Helper bersama untuk Feature test yang butuh data pod_drivers/pod_shipments.
 * SyopShipmentSyncService (baca dari `proenergi`, koneksi 'operational')
 * SENGAJA di-fake sebagai no-op — test controller ini tidak boleh bergantung
 * pada database operasional eksternal, dan mem-fake ini yang membuat test
 * hermetic + cepat.
 */
trait InteractsWithPodData
{
    protected function fakeSyncService(): void
    {
        $this->app->bind(SyopShipmentSyncService::class, fn () => new class extends SyopShipmentSyncService
        {
            public function syncForDriver(PodDriver $podDriver): int
            {
                return 0;
            }
        });
    }

    /**
     * SyopWriteBackService::write() juga menulis ke koneksi 'operational' —
     * di-fake dengan alasan sama seperti fakeSyncService(), TAPI tetap
     * mencatat pemanggilan (bukan no-op murni) supaya test bisa memverifikasi
     * storeTracking() benar memicu markLoaded/markDelivered pada status yang
     * tepat tanpa pernah menyentuh `proenergi` sungguhan.
     *
     * Mengembalikan ArrayObject (bukan array biasa) SENGAJA — array PHP
     * di-copy by value saat direturn, jadi mutasi di dalam closure binding
     * (dieksekusi belakangan, saat request jalan) tidak akan pernah terlihat
     * oleh pemanggil. ArrayObject punya identitas objek, jadi baca SETELAH
     * act (bukan sebelum) tetap melihat isi yang sama.
     */
    protected function fakeWriteBackService(): \ArrayObject
    {
        $calls = new \ArrayObject();
        $this->app->bind(SyopWriteBackService::class, function () use ($calls) {
            return new class($calls) extends SyopWriteBackService
            {
                public function __construct(private \ArrayObject $calls) {}

                public function markLoaded(PodShipment $shipment, Carbon $recordedAt): void
                {
                    $this->calls[] = ['markLoaded', $shipment->id, $recordedAt];
                }

                public function markDelivered(PodShipment $shipment, Carbon $recordedAt): void
                {
                    $this->calls[] = ['markDelivered', $shipment->id, $recordedAt];
                }
            };
        });

        return $calls;
    }

    protected function createDriver(array $attributes = []): PodDriver
    {
        return PodDriver::create(array_merge([
            'syop_driver_id' => fake()->unique()->numberBetween(1, 999999),
            'nama' => 'BAMBANG',
            'no_telepon' => fake()->unique()->numerify('08##########'),
            'pin_hash' => Hash::make('123456'),
            'is_active' => true,
        ], $attributes));
    }

    /**
     * syop_id_dsd BUKAN primary key ('id') — regresi bug yang diperbaiki di
     * ShipmentController (findOrFail($id) dulu salah cocokkan ke primary key,
     * padahal route {id} selalu berisi syop_id_dsd, lihat kontrak JSON
     * ShipmentResource::id_dsd). Default di sini sengaja beda jauh dari
     * auto-increment id supaya test gagal lagi kalau bug itu kambuh.
     */
    protected function createShipment(PodDriver $driver, array $attributes = []): PodShipment
    {
        return PodShipment::create(array_merge([
            'syop_id_dsd' => fake()->unique()->numberBetween(50000, 99999),
            'syop_id_pod' => fake()->unique()->numberBetween(1000, 49999),
            'pod_driver_id' => $driver->id,
            'no_spj' => 'JKT-'.fake()->unique()->numerify('######'),
            'nomor_do' => 'DN/JKT/'.fake()->unique()->numerify('######'),
            'customer' => 'PT Contoh Customer',
            'tanggal_loading' => now()->toDateString(),
            'volume_muatan_liter' => 8000,
            'terminal_nama' => 'Terminal Vopak',
            'terminal_alamat' => 'Jl. Contoh No.1',
        ], $attributes));
    }

    protected function markTracking(PodShipment $shipment, string $status, array $attributes = []): PodTracking
    {
        return PodTracking::create(array_merge([
            'pod_shipment_id' => $shipment->id,
            'status' => $status,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'recorded_at' => now(),
            'created_by' => 'test',
        ], $attributes));
    }
}
