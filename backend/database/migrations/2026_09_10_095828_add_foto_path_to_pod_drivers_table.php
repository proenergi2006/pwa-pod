<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto profil driver yang diunggah lewat app (bukan dari proenergi, yang
 * sekarang read-only — lihat "Rearsitektur: pod_db terpisah, proenergi
 * jadi read-only"). Sekali driver upload foto sendiri, ini jadi sumber
 * foto_url yang diprioritaskan (lihat DriverResource) daripada
 * pro_master_driver.photo — sama pola dengan catatan/realisasi_volume di
 * PodShipment yang begitu lokal, tidak ditimpa sync lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_drivers', function (Blueprint $table) {
            $table->string('foto_path')->nullable()->after('no_telepon');
        });
    }

    public function down(): void
    {
        Schema::table('pod_drivers', function (Blueprint $table) {
            $table->dropColumn('foto_path');
        });
    }
};
