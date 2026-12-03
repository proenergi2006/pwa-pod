<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Arah baru "pod_to_syop" — tulis balik status selesai muat/bongkar ke
 * proenergi.pro_po_ds_detail (lihat SyopWriteBackService), pengecualian
 * sempit terhadap "proenergi read-only" (PRD Bagian 5.2 revisi ke-2).
 * Guard driver mysql: sama alasan seperti migration jenis_foto sebelumnya —
 * ALTER MODIFY enum sintaks MySQL, SQLite (testing) tidak mendukungnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_sync_logs MODIFY direction ENUM('syop_to_pod', 'pod_to_tms', 'pod_to_syop') NOT NULL");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_sync_logs MODIFY direction ENUM('syop_to_pod', 'pod_to_tms') NOT NULL");
    }
};
