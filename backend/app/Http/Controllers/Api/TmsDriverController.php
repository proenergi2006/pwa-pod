<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PodDriverResource;
use App\Models\PodDriver;
use App\Models\PodNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Manajemen akun login OSPOD (pod_drivers) untuk TMS — menutup gap yang
 * didokumentasikan di mobile/login_screen.dart: sebelumnya SATU-SATUNYA cara
 * membuat akun baru atau reset PIN driver adalah admin menjalankan
 * `php artisan pod:provision-driver` manual di server. Sekarang bisa lewat
 * TMS (server-to-server, sama pola dengan TmsController — lihat
 * App\Http\Middleware\TmsApiKey).
 *
 * `syop_driver_id` SENGAJA tidak divalidasi silang ke `proenergi`
 * (Operational\Driver) di sini — sama seperti PodDriver sendiri, referensi
 * itu TANPA FK lintas koneksi (lihat migration create_pod_drivers_table).
 * TMS sudah punya salinan lokal data driver (App\Modules\MasterData\Driver,
 * disinkron dari SYOP terpisah) dan bertanggung jawab mengirim
 * syop_driver_id/nama yang benar saat provisioning.
 */
class TmsDriverController extends Controller
{
    /** GET /api/tms/drivers — daftar semua akun OSPOD yang sudah diprovisioning. */
    public function index(Request $request)
    {
        $query = PodDriver::query()->orderBy('nama');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('no_telepon', 'like', "%{$search}%");
            });
        }

        return PodDriverResource::collection($query->get());
    }

    /** GET /api/tms/drivers/{id} */
    public function show(int $id)
    {
        return new PodDriverResource(PodDriver::findOrFail($id));
    }

    /**
     * POST /api/tms/drivers — provisioning baru, padanan
     * `pod:provision-driver`. updateOrCreate berdasar syop_driver_id supaya
     * aman dipanggil ulang (mis. TMS retry setelah timeout) tanpa membuat
     * duplikat — sama pola idempotensi dengan storePretripChecklist.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'syop_driver_id' => ['required', 'integer'],
            'nama' => ['required', 'string', 'max:70'],
            'no_telepon' => [
                'required', 'string', 'max:30',
                Rule::unique('pod_drivers', 'no_telepon')->ignore($request->integer('syop_driver_id'), 'syop_driver_id'),
            ],
            'pin' => ['required', 'digits_between:6,20'],
        ]);

        $driver = PodDriver::updateOrCreate(
            ['syop_driver_id' => $data['syop_driver_id']],
            [
                'nama' => $data['nama'],
                'no_telepon' => $data['no_telepon'],
                'pin_hash' => Hash::make($data['pin']),
                'is_active' => true,
                'failed_pin_attempts' => 0,
                'locked_until' => null,
            ]
        );

        return (new PodDriverResource($driver))->response()->setStatusCode(201);
    }

    /** PATCH /api/tms/drivers/{id} — ubah nama/no_telepon/status aktif, TIDAK menyentuh PIN. */
    public function update(Request $request, int $id)
    {
        $driver = PodDriver::findOrFail($id);

        $data = $request->validate([
            'nama' => ['sometimes', 'string', 'max:70'],
            'no_telepon' => [
                'sometimes', 'string', 'max:30',
                Rule::unique('pod_drivers', 'no_telepon')->ignore($driver->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // Notifikasi HANYA saat transisi aktif->nonaktif (bukan tiap PATCH
        // apa pun, mis. ubah nama saja) — driver perlu tahu spesifik kalau
        // akses login-nya baru saja dicabut.
        $wasActive = $driver->is_active;

        $driver->update($data);

        if ($wasActive && array_key_exists('is_active', $data) && ! $data['is_active']) {
            PodNotification::create([
                'pod_driver_id' => $driver->id,
                'type' => 'account_deactivated',
                'title' => 'Akun dinonaktifkan',
                'body' => 'Akun Anda dinonaktifkan oleh admin. Hubungi Tim Logistik/IT kalau ini tidak sesuai.',
            ]);
        }

        return new PodDriverResource($driver);
    }

    /**
     * POST /api/tms/drivers/{id}/reset-pin — jalur pengganti
     * `pod:provision-driver` manual. Sekaligus membuka lockout (kalau ada)
     * supaya admin tidak perlu dua langkah terpisah reset-PIN lalu unlock.
     */
    public function resetPin(Request $request, int $id)
    {
        $driver = PodDriver::findOrFail($id);

        $data = $request->validate([
            'pin' => ['required', 'digits_between:6,20'],
        ]);

        $driver->update([
            'pin_hash' => Hash::make($data['pin']),
            'failed_pin_attempts' => 0,
            'locked_until' => null,
        ]);

        // PIN itu sendiri TIDAK PERNAH masuk isi notifikasi (sama prinsip
        // dengan audit log di TMS PodAccountService::log()) — cuma fakta
        // "PIN Anda baru saja diganti admin", driver yang tahu PIN barunya
        // langsung dari admin (telepon/tatap muka), bukan dari notifikasi ini.
        PodNotification::create([
            'pod_driver_id' => $driver->id,
            'type' => 'pin_reset',
            'title' => 'PIN direset',
            'body' => 'PIN Anda telah direset oleh admin. Gunakan PIN baru yang diberikan admin untuk login berikutnya.',
        ]);

        return new PodDriverResource($driver);
    }

    /**
     * POST /api/tms/drivers/{id}/unlock — buka lockout TANPA mengganti PIN,
     * untuk kasus driver sebenarnya ingat PIN-nya tapi terkunci karena salah
     * ketik berulang (lihat AuthController::MAX_ATTEMPTS/LOCK_MINUTES).
     */
    public function unlock(int $id)
    {
        $driver = PodDriver::findOrFail($id);

        $driver->update([
            'failed_pin_attempts' => 0,
            'locked_until' => null,
        ]);

        return new PodDriverResource($driver);
    }
}
