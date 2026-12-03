<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Template wajah = vektor 128 angka (embedding), BUKAN foto. Tidak dapat dikembalikan menjadi gambar wajah.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('pod_drivers', function (Blueprint $t) {
            $t->text('face_template')->nullable();
            $t->timestamp('face_enrolled_at')->nullable();
            $t->unsignedTinyInteger('failed_face_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pod_drivers', function (Blueprint $t) {
            $t->dropColumn(['face_template', 'face_enrolled_at', 'failed_face_attempts']);
        });
    }
};
