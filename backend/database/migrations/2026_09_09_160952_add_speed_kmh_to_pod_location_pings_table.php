<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kecepatan sesaat dari GPS device (Geolocator Position.speed, m/s -> di
 * mobile dikonversi ke km/h sebelum dikirim) — data ini SUDAH tersedia di
 * setiap update posisi selama ini, cuma belum pernah disimpan. Dipakai untuk
 * deteksi pelanggaran batas kecepatan (lihat TmsController::SPEED_LIMIT_KMH).
 * Nullable karena device lama/GPS lemah kadang tidak melaporkan speed sama
 * sekali (Geolocator mengembalikan 0 atau null tergantung platform).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_location_pings', function (Blueprint $table) {
            $table->decimal('speed_kmh', 6, 2)->nullable()->after('accuracy_m');
        });
    }

    public function down(): void
    {
        Schema::table('pod_location_pings', function (Blueprint $table) {
            $table->dropColumn('speed_kmh');
        });
    }
};
