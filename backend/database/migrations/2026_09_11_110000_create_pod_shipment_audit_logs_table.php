<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat PERUBAHAN field data pengiriman yang bisa dikoreksi driver
 * setelah pertama diisi (catatan, realisasi_volume) — sebelumnya kalau
 * driver salah isi lalu benarkan, TIDAK ADA jejak nilai lama sama sekali,
 * dispatcher cuma lihat angka terakhir tanpa tahu itu sudah pernah diubah.
 * TERPISAH dari `audit_logs` milik TMS (itu untuk aksi PENGGUNA TMS, mis.
 * approval/reset PIN — ini untuk perubahan DATA PENGIRIMAN oleh driver).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_shipment_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->constrained('pod_shipments')->cascadeOnDelete();
            $table->string('field', 50);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('recorded_at')->useCurrent();

            $table->index(['pod_shipment_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_shipment_audit_logs');
    }
};
