<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi alur driver:
 * - Foto baru: selfie P2H berangkat & pulang, foto segel, foto sampel (wajib saat selesai muat).
 * - P2H (pretrip checklist) kini punya dua jenis per shipment: 'berangkat' (sebelum mulai) dan
 *   'pulang' (setelah selesai bongkar). Aditif: baris lama otomatis berjenis 'berangkat'.
 */
return new class extends Migration
{
    private const ENUM_BARU = "'bongkaran','surat_jalan','meter_akhir','kendaraan_tiba','selfie_berangkat','selfie_pulang','segel','sampel'";

    private const ENUM_LAMA = "'bongkaran','surat_jalan','meter_akhir','kendaraan_tiba'";

    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE pod_photos MODIFY jenis_foto ENUM('.self::ENUM_BARU.') NOT NULL');
        }

        Schema::table('pod_pretrip_checklists', function (Blueprint $table) {
            $table->enum('jenis', ['berangkat', 'pulang'])->default('berangkat')->after('pod_shipment_id');
            // Unik komposit lebih dulu: FK pod_shipment_id masih butuh indeks saat unik lama dilepas.
            $table->unique(['pod_shipment_id', 'jenis'], 'pod_pretrip_shipment_jenis_unique');
        });

        Schema::table('pod_pretrip_checklists', function (Blueprint $table) {
            $table->dropUnique('pod_pretrip_checklists_pod_shipment_id_unique');
        });
    }

    public function down(): void
    {
        // Baris 'pulang' tidak punya padanan di skema lama; buang agar unik per shipment bisa dipasang kembali.
        DB::table('pod_pretrip_checklists')->where('jenis', 'pulang')->delete();

        Schema::table('pod_pretrip_checklists', function (Blueprint $table) {
            $table->unique('pod_shipment_id', 'pod_pretrip_checklists_pod_shipment_id_unique');
        });

        Schema::table('pod_pretrip_checklists', function (Blueprint $table) {
            $table->dropUnique('pod_pretrip_shipment_jenis_unique');
            $table->dropColumn('jenis');
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::table('pod_photos')->whereIn('jenis_foto', ['selfie_berangkat', 'selfie_pulang', 'segel', 'sampel'])->delete();
            DB::statement('ALTER TABLE pod_photos MODIFY jenis_foto ENUM('.self::ENUM_LAMA.') NOT NULL');
        }
    }
};
