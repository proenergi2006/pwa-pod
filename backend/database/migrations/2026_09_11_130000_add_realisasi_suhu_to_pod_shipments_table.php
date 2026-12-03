<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suhu BBM (Celsius) saat realisasi bongkar — INPUT MENTAH driver, BUKAN
 * hasil koreksi/konversi. proenergi sudah punya alur rekonsiliasi
 * losses/tera lengkap di sisi kantor (pro_po_ds_detail.tera_depo/tera_site/
 * losses/batas_toleransi + approval BM/OM/Finance) — OSPOD SENGAJA tidak
 * mencoba menghitung koreksi suhu sendiri (butuh tabel konversi ASTM yang
 * tidak diverifikasi di sini, risiko angka menyimpang dari rekonsiliasi
 * kantor). Kolom ini cuma menangkap titik data mentah supaya kantor tidak
 * perlu menanyakan ulang ke driver secara terpisah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->decimal('realisasi_suhu_celsius', 5, 1)->nullable()->after('realisasi_volume');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn('realisasi_suhu_celsius');
        });
    }
};
