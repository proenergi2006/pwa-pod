<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemeriksaan awal (layar 03/DETAIL PENGIRIMAN — dokumen lengkap/segel
 * tangki sesuai/kendaraan siap) SEBELUMNYA murni state lokal di HP driver,
 * TIDAK PERNAH terekam ke server sama sekali — cuma jadi syarat tombol
 * "Mulai perjalanan" aktif lalu hilang. Kalau ada sengketa/audit soal
 * kondisi awal kendaraan/segel, sebelumnya tidak ada jejaknya di backend.
 * Tabel ini menutup celah itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_pretrip_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->unique()->constrained('pod_shipments')->cascadeOnDelete();
            $table->boolean('dokumen_lengkap');
            $table->boolean('segel_sesuai');
            $table->boolean('kendaraan_siap');
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_pretrip_checklists');
    }
};
