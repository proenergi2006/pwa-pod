<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jejak audit tiap sinkronisasi baca dari `proenergi` (dan nanti push ke TMS). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('direction', ['syop_to_pod', 'pod_to_tms']);
            $table->string('sync_type', 50);
            $table->enum('status', ['success', 'failed']);
            $table->unsignedInteger('record_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_sync_logs');
    }
};
