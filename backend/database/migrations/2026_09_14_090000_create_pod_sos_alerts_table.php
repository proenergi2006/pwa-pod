<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tombol darurat/SOS driver — sebelumnya TIDAK ADA cara cepat bagi driver
 * memberi tahu dispatcher saat kecelakaan/mogok/gangguan keamanan di jalan
 * selain menelepon manual (lambat kalau sedang panik/tidak sempat bicara,
 * dan tidak otomatis membawa lokasi GPS). Baris di sini murni LOG KEJADIAN
 * mentah dari sisi OSPOD — status "sudah ditindaklanjuti siapa/kapan"
 * disimpan di sisi TMS lewat mekanisme resolve notifikasi yang SUDAH ADA
 * (lihat migration add_resolved_to_notifications_table di TMS), bukan
 * diduplikasi di sini, supaya cuma ada SATU sumber kebenaran soal tindak
 * lanjut.
 *
 * syop_id_dsd NULLABLE dengan sengaja — driver bisa memicu SOS walau tidak
 * sedang membawa shipment aktif (mis. standby, atau baru saja shipment
 * selesai tapi ada masalah di lokasi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_sos_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pod_driver_id')->constrained('pod_drivers')->cascadeOnDelete();
            $table->unsignedBigInteger('syop_id_dsd')->nullable();
            $table->string('jenis', 30);
            $table->text('note')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_sos_alerts');
    }
};
