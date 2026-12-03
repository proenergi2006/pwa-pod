<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Padanan lokal `proenergi.pro_pod_photo` — foto bukti (bongkaran/surat_jalan). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->constrained('pod_shipments')->cascadeOnDelete();
            $table->enum('jenis_foto', ['bongkaran', 'surat_jalan']);
            $table->string('file_path');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('taken_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_photos');
    }
};
