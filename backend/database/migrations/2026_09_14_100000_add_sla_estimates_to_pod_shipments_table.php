<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cache SLA dari proenergi — sebelumnya keterlambatan pengiriman sama sekali
 * tidak terdeteksi, TMS/tim logistik cuma bisa tahu status shipment (di
 * jalan/selesai), bukan apakah itu SESUAI JADWAL. Estimasinya sendiri sudah
 * ADA di proenergi (bukan fitur baru yang perlu diinput manual):
 *
 * - estimasi_loading_at  <- pro_po_detail.tgl_etl_po + jam_etl_po (ETL —
 *   Estimasi Tanggal Loading)
 * - estimasi_tiba_at     <- pro_po_detail.tgl_eta_po + jam_eta_po (ETA —
 *   Estimasi Tanggal Arrival/tiba)
 * - aktual_loading_at    <- pro_po_ds_detail.tanggal_loaded + jam_loaded
 * - aktual_delivered_at  <- pro_po_ds_detail.tanggal_delivered (sudah
 *   datetime utuh di sumbernya, tidak perlu digabung dengan kolom jam)
 *
 * Di-refresh SETIAP sync (sama seperti is_loaded/is_delivered) — SEMUA
 * nullable: banyak baris proenergi tidak punya estimasi terisi sama sekali
 * (audit manual: jam_etl_po/jam_eta_po kosong atau tanggal '0000-00-00' di
 * sebagian shipment, terutama yang lebih lama), shipment begitu ditampilkan
 * sebagai "tidak ada estimasi" (BUKAN otomatis "tepat waktu") — lihat
 * ShipmentResource::sla().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->timestamp('estimasi_loading_at')->nullable()->after('is_delivered');
            $table->timestamp('estimasi_tiba_at')->nullable()->after('estimasi_loading_at');
            $table->timestamp('aktual_loading_at')->nullable()->after('estimasi_tiba_at');
            $table->timestamp('aktual_delivered_at')->nullable()->after('aktual_loading_at');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['estimasi_loading_at', 'estimasi_tiba_at', 'aktual_loading_at', 'aktual_delivered_at']);
        });
    }
};
