<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Padanan lokal `proenergi.pro_pod_exception` — partial/ditolak/customer tidak ada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->unique()->constrained('pod_shipments')->cascadeOnDelete();
            $table->enum('jenis', ['partial', 'ditolak', 'customer_tidak_ada']);
            $table->text('catatan')->nullable();
            $table->decimal('volume_realisasi', 12, 4)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_exceptions');
    }
};
