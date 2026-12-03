<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dua tahap baru (PWA): "mulai_loading" (setelah tiba_terminal, sebelum selesai_muat) dan "sampai_pool"
 * (setelah selesai bongkar, driver tiba kembali di pool). Aditif; klien lama tidak mengirimnya — lihat
 * ShipmentResource (`status`/`progress` tetap versi lama; tahap baru di `status_detail`/`progress_lengkap`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_tracking MODIFY status ENUM('mulai','tiba_terminal','selesai_muat','tiba_customer','mulai_bongkar','selesai','mulai_loading','sampai_pool') NOT NULL");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::table('pod_tracking')->whereIn('status', ['mulai_loading', 'sampai_pool'])->delete();
        DB::statement("ALTER TABLE pod_tracking MODIFY status ENUM('mulai','tiba_terminal','selesai_muat','tiba_customer','mulai_bongkar','selesai') NOT NULL");
    }
};
