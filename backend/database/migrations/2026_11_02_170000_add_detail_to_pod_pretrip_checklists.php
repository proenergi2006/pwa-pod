<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// P2H lengkap sesuai form "Pemeriksaan & Perawatan Harian" PT Pro Energi: hasil per butir + kelengkapan + odometer.
// Tiga kolom boolean lama tetap diisi (turunan) supaya Flutter/TMS tidak terpengaruh.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('pod_pretrip_checklists', function (Blueprint $t) {
            $t->string('tipe_template', 20)->nullable();
            $t->unsignedInteger('odometer')->nullable();
            $t->json('detail')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pod_pretrip_checklists', function (Blueprint $t) {
            $t->dropColumn(['tipe_template', 'odometer', 'detail']);
        });
    }
};
