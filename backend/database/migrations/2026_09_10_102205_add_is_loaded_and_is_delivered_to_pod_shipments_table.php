<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cache dari proenergi.pro_po_ds_detail.is_loaded/is_delivered (di-refresh
 * SETIAP sync, beda dari catatan/realisasi_volume yang cuma diisi sekali —
 * lihat SyopShipmentSyncService::syncForDriver) — dipakai bareng is_cancel
 * (kolom lama) untuk menentukan "Tugas aktif": is_loaded=0 AND is_delivered=0
 * AND is_cancel=0, bukan lagi cuma "belum ada pod_tracking status selesai
 * lokal" (yang salah menghitung shipment lama yang sudah selesai lewat cara
 * lain sebelum OSPOD ada, lihat ShipmentController::index).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->boolean('is_loaded')->default(false)->after('is_cancel');
            $table->boolean('is_delivered')->default(false)->after('is_loaded');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['is_loaded', 'is_delivered']);
        });
    }
};
