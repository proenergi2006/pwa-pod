<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kredensial login driver milik OSPOD sendiri — sengaja terpisah dari
 * `proenergi.pro_master_transportir_sopir` (no_telepon/email_driver/pin),
 * karena kolom tersebut kosong untuk 2083 dari 2084 driver produksi (hanya
 * driver uji "BAMBANG" yang terisi). Login tetap tampil sebagai "Nomor
 * Telepon" di aplikasi (lihat mobile/login_screen.dart) — kolom `no_telepon`
 * di sini biasanya DIISI dengan nomor telepon asli driver saat provisioning,
 * tapi sumber kebenarannya sekarang OSPOD sendiri, bukan `proenergi`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_drivers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('syop_driver_id')->unique()
                ->comment('Referensi ke proenergi.pro_master_transportir_sopir.id_master, tanpa FK lintas koneksi');
            $table->string('nama', 70)->nullable()
                ->comment('Cache dari pro_master_transportir_sopir.nama_sopir, diperbarui saat sinkron/provisioning');
            $table->string('no_telepon', 30)->unique()
                ->comment('Identifier login OSPOD, biasanya nomor telepon driver — diisi saat provisioning, independen dari proenergi');
            $table->string('pin_hash');
            $table->unsignedTinyInteger('failed_pin_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_drivers');
    }
};
