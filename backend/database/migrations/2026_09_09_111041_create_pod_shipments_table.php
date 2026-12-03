<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cache lokal dari unit shipment yang dikerjakan driver (padanan
 * `proenergi.pro_po_ds_detail`), diisi via sinkronisasi read-only
 * (SyopShipmentSyncService) — bukan lagi dibaca/ditulis langsung ke
 * `proenergi` seperti implementasi awal. `no_spj`/`volume_muatan_liter`
 * disalin dari `pro_po_detail` induk (id_pod) saat sinkron, karena
 * keduanya melekat di trip, bukan di shipment leg individual (lihat
 * PRD FR-INT.7 — satu no_spj bisa menaungi banyak shipment bila
 * multidrop_po aktif).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_shipments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('syop_id_dsd')->unique()
                ->comment('proenergi.pro_po_ds_detail.id_dsd');
            $table->unsignedInteger('syop_id_pod')
                ->comment('proenergi.pro_po_detail.id_pod (trip induk)');
            $table->foreignId('pod_driver_id')->constrained('pod_drivers')->restrictOnDelete();
            $table->string('no_spj', 20)->nullable();
            $table->string('nomor_do', 50)->nullable();
            $table->string('customer', 250)->nullable()->comment('pro_po_ds_detail.sold_to');
            $table->date('tanggal_loading')->nullable();
            $table->text('catatan')->nullable();
            $table->decimal('volume_muatan_liter', 12, 2)->nullable()->comment('pro_po_detail.volume_po');
            $table->decimal('realisasi_volume', 12, 4)->nullable();
            $table->timestamp('tgl_realisasi')->nullable();
            $table->boolean('is_cancel')->default(false);
            $table->string('kendaraan_plat', 20)->nullable()->comment('Cache pro_master_mobil.plat_mobil');
            $table->string('terminal_nama', 150)->nullable()->comment('Cache pro_master_terminal.nama_terminal');
            $table->string('terminal_alamat', 300)->nullable()->comment('Cache pro_master_terminal.alamat_terminal');
            $table->decimal('terminal_lat', 10, 7)->nullable();
            $table->decimal('terminal_lng', 10, 7)->nullable();
            $table->timestamp('synced_from_syop_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_shipments');
    }
};
