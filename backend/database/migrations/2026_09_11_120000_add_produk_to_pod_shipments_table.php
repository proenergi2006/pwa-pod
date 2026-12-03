<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cache dari proenergi.pro_master_produk (via pro_po_detail.id_prd) —
 * sebelumnya TIDAK disinkron sama sekali, driver/dispatcher tidak bisa
 * lihat jenis BBM yang dibawa lewat OSPOD (harus buka sistem lain). Sama
 * pola dengan terminal_nama dkk: di-refresh SETIAP sync (bukan sekali-isi
 * seperti catatan/realisasi_volume), lihat SyopShipmentSyncService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->string('jenis_produk', 100)->nullable()->after('volume_muatan_liter');
            $table->string('merk_produk', 100)->nullable()->after('jenis_produk');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['jenis_produk', 'merk_produk']);
        });
    }
};
