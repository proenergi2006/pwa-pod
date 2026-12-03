<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pod_documents sebelumnya menyimpan id_dsd sebagai INT lepas (tanpa FK,
 * karena semula merujuk ke proenergi lintas koneksi). Sekarang shipment
 * sudah dicache lokal di pod_shipments (satu koneksi/database yang sama),
 * jadi relasinya diperbaiki menjadi FK sungguhan. Tabel masih kosong (belum
 * pernah dipakai produksi), aman dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('pod_documents');

        Schema::create('pod_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->unique()->constrained('pod_shipments')->cascadeOnDelete();
            $table->string('no_spj', 20)->nullable();
            $table->string('pdf_url');
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_documents');
    }
};
