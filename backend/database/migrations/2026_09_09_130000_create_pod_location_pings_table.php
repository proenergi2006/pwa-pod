<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak GPS berkelanjutan selama shipment berjalan — TERPISAH dari
 * pod_tracking (yang cuma mencatat 5 titik milestone: mulai, tiba_terminal,
 * selesai_muat, tiba_customer, selesai). Diisi dari mobile lewat
 * POST /shipments/{id}/location-pings, dikirim sebagai batch (bukan satu
 * request per titik) supaya tidak membanjiri server.
 *
 * BATASAN PENTING: mobile HANYA merekam saat app dibuka/aktif di layar
 * shipment (foreground) — bukan background service. Kalau app diminimize
 * atau HP dikunci, rekaman berhenti. Jejak yang tersimpan di sini karena
 * itu punya jeda kalau driver menutup app di tengah perjalanan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->constrained('pod_shipments')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pod_shipment_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_location_pings');
    }
};
