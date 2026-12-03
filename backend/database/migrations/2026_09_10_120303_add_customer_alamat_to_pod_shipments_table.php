<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alamat lengkap lokasi bongkar (proenergi.pro_customer_lcr.alamat_survey) —
 * sebelumnya lokasi_bongkar cuma punya nama+koordinat, tidak ada alamat
 * teks lengkap sama sekali (beda dari lokasi_muat/terminal yang sudah
 * punya). Diisi dari baris LCR yang SAMA dengan yang dipakai
 * SyopShipmentSyncService::preciseCustomerLocations() untuk koordinat —
 * jadi tunduk syarat ambiguitas yang sama (hanya terisi kalau customer
 * punya TEPAT SATU baris survei valid).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->string('customer_alamat', 500)->nullable()->after('customer_lng');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn('customer_alamat');
        });
    }
};
