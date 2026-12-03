<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tahap baru "mulai_bongkar" (driver menekan geser saat mulai membongkar, setelah tiba_customer dan sebelum selesai).
 * Aditif: baris lama tidak berubah. Klien lama tidak mengirim status ini — lihat ShipmentResource untuk kompatibilitas
 * (`status` & `progress` tetap 5 tahap lama; tahap baru hanya di `status_detail` & `progress_lengkap`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_tracking MODIFY status ENUM('mulai','tiba_terminal','selesai_muat','tiba_customer','mulai_bongkar','selesai') NOT NULL");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::table('pod_tracking')->where('status', 'mulai_bongkar')->delete();
        DB::statement("ALTER TABLE pod_tracking MODIFY status ENUM('mulai','tiba_terminal','selesai_muat','tiba_customer','selesai') NOT NULL");
    }
};
