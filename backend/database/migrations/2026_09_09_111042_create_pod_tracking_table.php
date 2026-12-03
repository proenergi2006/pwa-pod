<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Padanan lokal `proenergi.pro_pod_tracking` — log milestone status + GPS. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_shipment_id')->constrained('pod_shipments')->cascadeOnDelete();
            $table->enum('status', ['mulai', 'tiba_terminal', 'selesai_muat', 'tiba_customer', 'selesai']);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->timestamp('recorded_at')->useCurrent();
            $table->string('created_by', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pod_shipment_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_tracking');
    }
};
