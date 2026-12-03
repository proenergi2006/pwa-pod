<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Redesign visual (layar 05 "Tiba di Lokasi" & 06 "Bukti Penerimaan", lihat
 * docs/ChatGPT Image ... PM.png) butuh 2 slot foto baru yang sebelumnya tidak
 * ada bedanya dari 'surat_jalan'/'bongkaran': foto kendaraan saat tiba di
 * lokasi, dan foto meter akhir saat bongkar. DB::statement dipakai karena
 * ALTER ... MODIFY COLUMN enum tidak didukung langsung oleh Schema Builder
 * Laravel untuk MySQL.
 *
 * Guard driver mysql: `MODIFY` adalah sintaks MySQL, tidak dikenal SQLite
 * (dipakai phpunit.xml untuk testing) — tanpa guard ini SEMUA Feature test
 * yang pakai RefreshDatabase gagal total sejak migrasi ini ditambahkan. Di
 * SQLite/testing, kolom tetap terbentuk dengan daftar nilai awal dari
 * create_pod_photos_table (cukup untuk test yang tidak menyentuh nilai baru
 * secara spesifik); produksi (selalu MySQL) tidak terpengaruh sama sekali.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_photos MODIFY jenis_foto ENUM('bongkaran', 'surat_jalan', 'meter_akhir', 'kendaraan_tiba') NOT NULL");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE pod_photos MODIFY jenis_foto ENUM('bongkaran', 'surat_jalan') NOT NULL");
    }
};
