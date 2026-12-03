<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Redesign layar 07/TANDA TANGAN (docs/ChatGPT Image ... 05_15_06 PM.png)
 * minta jabatan penerima ("Petugas Gudang") selain nama — sebelumnya cuma
 * nama_penerima. Nullable: field ini baru, signature lama tidak punya nilai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_signatures', function (Blueprint $table) {
            $table->string('jabatan_penerima')->nullable()->after('nama_penerima');
        });
    }

    public function down(): void
    {
        Schema::table('pod_signatures', function (Blueprint $table) {
            $table->dropColumn('jabatan_penerima');
        });
    }
};
