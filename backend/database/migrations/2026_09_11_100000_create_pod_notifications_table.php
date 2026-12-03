<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi in-app untuk DRIVER (beda dari `notifications` milik TMS, yang
 * untuk pengguna TMS) — sebelumnya bel notifikasi di mobile (lihat
 * home_screen.dart) sengaja dibuat jujur menyatakan "belum ada fitur
 * notifikasi sungguhan", karena memang tidak ada backend-nya sama sekali.
 * Diisi dari titik-titik aksi admin yang berdampak ke driver (reset PIN,
 * nonaktifkan akun — lihat TmsDriverController) supaya driver tahu tanpa
 * harus dikabari manual lewat telepon/WA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_driver_id')->constrained('pod_drivers')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title', 150);
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pod_driver_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_notifications');
    }
};
