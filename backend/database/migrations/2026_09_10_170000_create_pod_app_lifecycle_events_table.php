<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event buka/tutup app (Flutter WidgetsBindingObserver: resumed/paused)
 * selama shipment berjalan — dipakai untuk membedakan "truk benar-benar
 * berhenti" vs "driver menutup app" pada deteksi EXCESSIVE_STOP_MINUTES di
 * TmsController::detectExcessiveStops (sebelumnya kedua kasus itu tidak
 * bisa dibedakan sama sekali, lihat catatan lama di EXCESSIVE_STOP_MINUTES).
 * TIDAK menghapus batasan foreground-only tracking, hanya memberi sinyal
 * tambahan KENAPA jejak GPS berhenti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_app_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->constrained('pod_shipments')->cascadeOnDelete();
            $table->string('event', 20); // 'foreground' | 'background'
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pod_shipment_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_app_lifecycle_events');
    }
};
