<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->unsignedInteger('kapasitas_kl')->nullable()->after('kendaraan_plat')
                ->comment('Cache pro_master_transportir_mobil.max_kap (kiloliter) — dasar saran tipe template P2H');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn('kapasitas_kl');
        });
    }
};
