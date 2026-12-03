<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\DriverResource;
use App\Models\PodDriver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * FR-1.1–1.5. Login sekarang memvalidasi terhadap kredensial OSPOD sendiri
 * (pod_drivers), bukan lagi proenergi.pro_master_transportir_sopir — lihat
 * migration create_pod_drivers_table & ProvisionPodDriver untuk alasannya.
 * Field request tetap bernama `no_telepon` (biasanya memang diisi nomor
 * telepon driver saat provisioning) supaya aplikasi Flutter tidak perlu
 * berubah sama sekali.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;


    /** Jarak Euclidean maksimum agar dua embedding dianggap orang yang sama (face-api: <0.6 umum; 0.5 lebih ketat). */
    private const FACE_THRESHOLD = 0.5;

    private const MAX_FACE_ATTEMPTS = 5;

    private function validDescriptor(Request $request): array
    {
        $d = $request->validate([
            'descriptor' => ['required', 'array', 'size:128'],
            'descriptor.*' => ['required', 'numeric', 'between:-5,5'],
        ])['descriptor'];

        return array_map('floatval', $d);
    }

    /** Daftarkan/ganti wajah (harus sudah login dengan PIN). Hanya vektor yang disimpan, bukan foto. */
    public function enrollFace(Request $request)
    {
        $d = $this->validDescriptor($request);
        $request->user()->update([
            'face_template' => json_encode($d),
            'face_enrolled_at' => now(),
            'failed_face_attempts' => 0,
        ]);

        return response()->json(['face_enrolled' => true]);
    }

    public function removeFace(Request $request)
    {
        $request->user()->update(['face_template' => null, 'face_enrolled_at' => null]);

        return response()->json(['face_enrolled' => false]);
    }

    /** Ambang lebih ketat untuk pencarian 1:N (tanpa nomor), plus selisih minimal dari kandidat kedua. */
    private const FACE_THRESHOLD_1N = 0.45;

    private const FACE_MARGIN_1N = 0.05;

    private function faceDistance(array $ref, array $probe): float
    {
        $sum = 0.0;
        foreach ($ref as $i => $v) {
            $sum += ($v - $probe[$i]) ** 2;
        }

        return sqrt($sum);
    }

    /**
     * Login wajah. Dengan `no_telepon`: verifikasi 1:1 (kunci akun setelah 5 gagal). Tanpa nomor: identifikasi 1:N
     * terhadap semua driver aktif yang terdaftar wajahnya (ambang lebih ketat + harus unggul jelas dari kandidat kedua).
     * PIN tetap jalur cadangan.
     */
    public function faceLogin(Request $request)
    {
        $request->validate(['no_telepon' => ['nullable', 'string', 'max:30']]);
        $probe = $this->validDescriptor($request);
        $fail = ValidationException::withMessages(['no_telepon' => ['Wajah tidak dikenali. Coba lagi atau masuk dengan PIN.']]);
        $phone = trim((string) $request->input('no_telepon', ''));

        if ($phone === '') {
            $best = null;
            $bestD = INF;
            $second = INF;
            PodDriver::where('is_active', true)->whereNotNull('face_template')
                ->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', now()))
                ->get(['id', 'face_template'])
                ->each(function ($c) use ($probe, &$best, &$bestD, &$second) {
                    $d = $this->faceDistance(json_decode($c->face_template, true), $probe);
                    if ($d < $bestD) { $second = $bestD; $bestD = $d; $best = $c->id; } elseif ($d < $second) { $second = $d; }
                });
            if (! $best || $bestD > self::FACE_THRESHOLD_1N || ($second - $bestD) < self::FACE_MARGIN_1N) {
                throw $fail;
            }
            $driver = PodDriver::findOrFail($best);
        } else {
            $driver = PodDriver::where('no_telepon', $phone)->where('is_active', true)->first();
            // Pesan sama untuk akun tidak ada / belum daftar wajah agar nomor tidak bisa ditebak.
            if (! $driver || ! $driver->face_template) {
                throw $fail;
            }
            if ($driver->locked_until && $driver->locked_until->isFuture()) {
                throw ValidationException::withMessages([
                    'no_telepon' => ['Akun terkunci sementara karena terlalu banyak percobaan gagal. Hubungi Admin untuk reset PIN.'],
                ])->status(423);
            }
            if ($this->faceDistance(json_decode($driver->face_template, true), $probe) > self::FACE_THRESHOLD) {
                $n = $driver->failed_face_attempts + 1;
                $driver->update([
                    'failed_face_attempts' => $n,
                    'locked_until' => $n >= self::MAX_FACE_ATTEMPTS ? now()->addMinutes(self::LOCK_MINUTES) : $driver->locked_until,
                ]);
                throw $fail;
            }
        }

        $driver->update(['failed_face_attempts' => 0, 'failed_pin_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()]);

        return response()->json([
            'driver' => new DriverResource($driver),
            'token' => $driver->createToken('mobile-face')->plainTextToken,
        ]);
    }

    public function login(LoginRequest $request)
    {
        $driver = PodDriver::where('no_telepon', $request->string('no_telepon'))
            ->where('is_active', true)
            ->first();

        if ($driver && $driver->locked_until && $driver->locked_until->isFuture()) {
            throw ValidationException::withMessages([
                'no_telepon' => ['Akun terkunci sementara karena terlalu banyak percobaan gagal. Hubungi Admin untuk reset PIN.'],
            ])->status(423);
        }

        if (! $driver || ! Hash::check($request->string('pin'), $driver->pin_hash)) {
            if ($driver) {
                $attempts = $driver->failed_pin_attempts + 1;
                $driver->update([
                    'failed_pin_attempts' => $attempts,
                    'locked_until' => $attempts >= self::MAX_ATTEMPTS
                        ? now()->addMinutes(self::LOCK_MINUTES)
                        : null,
                ]);
            }

            throw ValidationException::withMessages([
                'no_telepon' => ['Nomor telepon atau PIN salah.'],
            ]);
        }

        $driver->update([
            'failed_pin_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ]);

        $token = $driver->createToken('mobile')->plainTextToken;

        return response()->json([
            'driver' => new DriverResource($driver),
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
