<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi dokumen PDF POD (Bagian 6.14 / 7.2 PRD).
 *
 * Tinggal sementara di database `ospod` sampai dikonfirmasi apakah sebaiknya
 * dipindah ke `proenergi` sebagai `pro_pod_document` mengikuti konvensi
 * penamaan tabel pro_pod_* yang sudah ada (lihat PRD Bagian 7.2).
 *
 * id_dsd merujuk ke pro_po_ds_detail.id_dsd di database operasional —
 * tanpa FK constraint karena beda koneksi (lihat PRD Bagian 5.2 poin d).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_dsd')->index();
            $table->string('no_spj', 30)->nullable();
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
