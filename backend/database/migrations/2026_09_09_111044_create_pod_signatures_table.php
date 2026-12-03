<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Padanan lokal `proenergi.pro_pod_signature` — satu tanda tangan final per shipment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->unique()->constrained('pod_shipments')->cascadeOnDelete();
            $table->string('nama_penerima', 150);
            $table->string('file_path');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('signed_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_signatures');
    }
};
