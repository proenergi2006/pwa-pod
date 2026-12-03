<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Koordinat presisi lokasi bongkar (customer), diisi dari survei marketing
 * (proenergi.pro_customer_lcr.latitude_lokasi/longitude_lokasi) saat sync —
 * lihat SyopShipmentSyncService. Sebelumnya lokasi_bongkar HANYA bisa
 * diketahui dari GPS driver saat tiba (pod_tracking), jadi koordinat baru
 * tersedia SETELAH driver sampai — tidak berguna untuk fitur Directions
 * sebelum keberangkatan (PRD FR-INT.3).
 *
 * Nullable dengan sengaja: hanya diisi kalau pro_customer_lcr punya TEPAT
 * SATU baris survei untuk customer itu. ~21% customer (350 dari 1659) punya
 * lebih dari satu baris survei (kemungkinan cabang/gudang berbeda) — memilih
 * salah satu otomatis berisiko mengarahkan driver ke lokasi yang salah, jadi
 * untuk kasus itu kolom ini dibiarkan null dan aplikasi tetap fallback ke
 * GPS driver saat tiba (perilaku lama, lihat ShipmentResource::lokasi_bongkar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->decimal('customer_lat', 10, 7)->nullable()->after('terminal_lng');
            $table->decimal('customer_lng', 10, 7)->nullable()->after('customer_lat');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['customer_lat', 'customer_lng']);
        });
    }
};
