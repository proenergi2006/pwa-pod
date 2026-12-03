<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cache dari proenergi.pro_po_ds_detail (jumlah_segel/pre_segel/
 * nomor_segel_awal/nomor_segel_akhir/manual_segel) — sebelumnya TIDAK
 * disinkron sama sekali, driver tidak punya acuan nomor segel saat
 * mencentang "Segel tangki sesuai" di Pemeriksaan Awal (murni self-declare
 * tanpa data pembanding). Sama pola dengan jenis_produk/merk_produk:
 * di-refresh SETIAP sync, lihat SyopShipmentSyncService.
 *
 * Dua mode pengisian di sumbernya (lihat ShipmentResource::segelInfo()):
 * bernomor urut (pre_segel+nomor_segel_awal..akhir, jumlah_segel > 0) ATAU
 * manual_segel (teks bebas, dipakai saat penomoran urut tidak berlaku).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->integer('jumlah_segel')->nullable()->after('kendaraan_plat');
            $table->string('pre_segel', 10)->nullable()->after('jumlah_segel');
            $table->integer('nomor_segel_awal')->nullable()->after('pre_segel');
            $table->integer('nomor_segel_akhir')->nullable()->after('nomor_segel_awal');
            $table->string('manual_segel', 255)->nullable()->after('nomor_segel_akhir');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['jumlah_segel', 'pre_segel', 'nomor_segel_awal', 'nomor_segel_akhir', 'manual_segel']);
        });
    }
};
