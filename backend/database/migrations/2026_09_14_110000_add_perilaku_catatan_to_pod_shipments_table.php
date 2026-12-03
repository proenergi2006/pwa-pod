<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan/konteks DARI DRIVER atas insiden perilaku shipment ini (lihat
 * ShipmentResource::behaviorForThisShipment) — sebelumnya deteksi perilaku
 * (rem/gas mendadak, ngebut, istirahat kurang) SEARAH TOTAL: sistem
 * menandai, driver tidak pernah punya cara memberi konteks ("berhenti
 * karena macet parah", "rem mendadak karena motor motong jalan") sebelum
 * data itu dilihat tim logistik/manajemen di TMS — berisiko terasa tidak
 * adil karena selalu satu sisi.
 *
 * Kolom terpisah dari `catatan` yang sudah ada (itu catatan pengiriman
 * umum/serah-terima, tujuannya beda) — supaya tidak tercampur dan supaya
 * mobile app bisa menampilkan/mengedit keduanya secara independen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->text('perilaku_catatan')->nullable()->after('aktual_delivered_at');
            $table->timestamp('perilaku_catatan_at')->nullable()->after('perilaku_catatan');
        });
    }

    public function down(): void
    {
        Schema::table('pod_shipments', function (Blueprint $table) {
            $table->dropColumn(['perilaku_catatan', 'perilaku_catatan_at']);
        });
    }
};
