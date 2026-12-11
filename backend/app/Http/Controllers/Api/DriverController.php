<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDriverPhotoRequest;
use App\Http\Resources\DriverResource;
use App\Models\PodShipment;
use App\Models\PodTracking;
use App\Services\SyopShipmentSyncService;
use App\Services\TmsDriverLicenseClient;
use App\Services\TmsFleetLegalDocClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DriverController extends Controller
{
    public function __construct(
        private readonly SyopShipmentSyncService $syncService,
        private readonly TmsFleetLegalDocClient $tmsFleetLegalDocClient,
        private readonly TmsDriverLicenseClient $tmsDriverLicenseClient,
    ) {}

    /** FR-13.1. GET /api/drivers/me */
    public function me(Request $request)
    {
        return new DriverResource($request->user());
    }

    /**
     * GET /api/drivers/me/vehicle-legal-status — masa berlaku dokumen legal
     * (STNK/KIR/PAJAK/IZIN) kendaraan yang SEDANG dipakai driver, diambil
     * live dari TMS (lihat TmsFleetLegalDocClient — data ini murni milik
     * TMS, tidak pernah disinkron ke proenergi/OSPOD, jadi tidak ada tabel
     * lokal untuk di-cache/paginasi di sini).
     *
     * "Kendaraan yang sedang dipakai" = kendaraan_plat dari shipment aktif
     * driver ini, definisi "aktif" SAMA PERSIS dengan filter status=open di
     * ShipmentController::index() (lihat komentar di sana) — supaya kendaraan
     * yang ditampilkan konsisten dengan shipment yang sedang dikerjakan.
     */
    public function vehicleLegalStatus(Request $request)
    {
        $driver = $request->user();
        $this->syncService->syncForDriver($driver);

        $plateNumber = PodShipment::query()
            ->where('pod_driver_id', $driver->id)
            ->whereNotNull('kendaraan_plat')
            ->whereDoesntHave('tracking', fn ($q) => $q->where('status', PodTracking::STATUS_SELESAI))
            ->where(function ($q) {
                $q->whereHas('tracking')
                    ->orWhere(function ($q2) {
                        $q2->where('is_loaded', false)
                            ->where('is_delivered', false)
                            ->where('is_cancel', false)
                            ->when(config('pod.tasks_since'), fn ($q3, $since) => $q3->whereDate('tanggal_loading', '>=', $since));
                    });
            })
            ->orderByDesc('tanggal_loading')
            ->value('kendaraan_plat');

        if ($plateNumber === null) {
            return response()->json([
                'plate_number' => null,
                'tms_reachable' => true,
                'fleet_found' => false,
                'docs' => [],
            ]);
        }

        $result = $this->tmsFleetLegalDocClient->fetchForPlate($plateNumber);

        return response()->json([
            'plate_number' => $plateNumber,
            'tms_reachable' => $result !== null,
            'fleet_found' => $result['fleet_found'] ?? false,
            'docs' => $result['docs'] ?? [],
        ]);
    }

    /**
     * GET /api/drivers/me/license-status — masa berlaku SIM driver sendiri,
     * diambil live dari TMS (lihat TmsDriverLicenseClient — data ini murni
     * milik TMS, App\Modules\MasterData\Models\Driver, tidak pernah
     * disinkron ke proenergi/OSPOD). syop_driver_id dipakai sebagai kunci
     * pencocokan (bukan nama, yang bisa ambigu).
     */
    public function licenseStatus(Request $request)
    {
        $driver = $request->user();
        $result = $this->tmsDriverLicenseClient->fetchForDriver($driver->syop_driver_id);

        return response()->json([
            'tms_reachable' => $result !== null,
            'driver_found' => $result['driver_found'] ?? false,
            'license_number' => $result['license_number'] ?? null,
            'license_expiry' => $result['license_expiry'] ?? null,
            'is_expired' => $result['is_expired'] ?? false,
            'is_expiring_soon' => $result['is_expiring_soon'] ?? false,
        ]);
    }

    /**
     * POST /api/drivers/me/photo — driver mengganti foto profil sendiri
     * (lihat DriverResource, migration add_foto_path_to_pod_drivers_table).
     * Foto lama (kalau ada) dihapus supaya storage tidak menumpuk file
     * yatim — driver cuma butuh SATU foto profil aktif, beda dari foto
     * bukti shipment yang memang perlu riwayat lengkap.
     */
    public function updatePhoto(StoreDriverPhotoRequest $request)
    {
        $driver = $request->user();

        $path = $request->file('photo')->store("driver_photos/{$driver->id}", 'public');

        if ($driver->foto_path) {
            Storage::disk('public')->delete($driver->foto_path);
        }

        $driver->update(['foto_path' => $path]);

        return new DriverResource($driver);
    }
}
