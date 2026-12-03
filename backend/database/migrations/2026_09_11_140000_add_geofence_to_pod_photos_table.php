<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Validasi kasar "foto diambil di lokasi yang benar" — jarak garis lurus
 * (Geo::haversineMeters) dari titik GPS foto ke lokasi tujuan yang relevan
 * (muat/bongkar tergantung jenis_foto), dihitung SEKALI saat upload
 * (ShipmentController::storePhoto), BUKAN geofence real-time/enforced (foto
 * tetap diterima berapa pun jaraknya — cuma DITANDAI, tidak pernah ditolak,
 * supaya driver tidak terjebak kalau GPS device meleset/lokasi survei
 * salah). lokasi_valid null = tidak bisa dihitung (koordinat tujuan atau
 * GPS foto tidak diketahui), BUKAN "valid secara default".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_photos', function (Blueprint $table) {
            $table->decimal('jarak_dari_tujuan_meter', 10, 1)->nullable()->after('longitude');
            $table->boolean('lokasi_valid')->nullable()->after('jarak_dari_tujuan_meter');
        });
    }

    public function down(): void
    {
        Schema::table('pod_photos', function (Blueprint $table) {
            $table->dropColumn(['jarak_dari_tujuan_meter', 'lokasi_valid']);
        });
    }
};
