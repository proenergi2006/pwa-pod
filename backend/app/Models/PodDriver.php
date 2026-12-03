<?php

namespace App\Models;

use App\Models\Operational\Driver as OperationalDriver;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Kredensial login driver milik OSPOD sendiri (database `ospod`) — menggantikan
 * `Operational\Driver` sebagai model auth Sanctum. Lihat migration
 * create_pod_drivers_table untuk alasan pemisahan ini (data proenergi kosong
 * untuk 2083 dari 2084 driver produksi).
 */
class PodDriver extends Authenticatable
{
    use HasApiTokens;

    protected $connection = 'mysql';

    protected $table = 'pod_drivers';

    // failed_pin_attempts/locked_until/last_login_at HARUS ada di sini —
    // AuthController::login() meng-update ketiganya lewat mass assignment
    // (Model::update()); tanpa masuk $fillable, Eloquent diam-diam
    // membuangnya (tidak melempar exception), sehingga lockout brute-force
    // PIN tidak pernah benar-benar tersimpan. Ditemukan lewat
    // AuthControllerTest::test_account_locks_after_five_failed_attempts.
    protected $fillable = [
        'syop_driver_id', 'nama', 'no_telepon', 'foto_path', 'pin_hash', 'is_active',
        'failed_pin_attempts', 'locked_until', 'last_login_at',
        'face_template', 'face_enrolled_at', 'failed_face_attempts',
    ];

    protected $hidden = ['pin_hash', 'face_template'];

    protected $casts = [
        'is_active' => 'boolean',
        'locked_until' => 'datetime',
        'last_login_at' => 'datetime',
        'face_enrolled_at' => 'datetime',
    ];

    public function getAuthPassword(): string
    {
        return $this->pin_hash;
    }

    public function shipments()
    {
        return $this->hasMany(PodShipment::class);
    }

    /** Query langsung (bukan relasi) — dipakai sinkronisasi untuk refresh cache nama/foto. */
    public function operationalDriver(): ?OperationalDriver
    {
        return OperationalDriver::query()->find($this->syop_driver_id);
    }
}
