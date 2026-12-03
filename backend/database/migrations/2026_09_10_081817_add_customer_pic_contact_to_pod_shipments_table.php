<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kontak PIC customer (nama + telepon), dicache dari proenergi.pro_customer_lcr
 * saat sync (lihat SyopShipmentSyncService::customerContacts) supaya layar
 * Detail Pengiriman bisa tampilkan tombol Telepon/WhatsApp asli, bukan
 * mengarang kontak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->string('customer_pic_nama')->nullable()->after('customer_lng');
            $table->string('customer_pic_telepon')->nullable()->after('customer_pic_nama');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['customer_pic_nama', 'customer_pic_telepon']);
        });
    }
};
