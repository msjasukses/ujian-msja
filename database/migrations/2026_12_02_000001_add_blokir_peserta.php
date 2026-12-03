<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blokir peserta oleh pengawas.
 *
 * Berbeda dari kunci pelanggaran (dikunci_at) yang dipasang sistem dan
 * dibuka lagi pengawas: blokir adalah keputusan pengawas sendiri — misalnya
 * siswa ketahuan menyontek — sehingga siswa tidak bisa memulai, melanjutkan,
 * menyimpan jawaban, maupun mengumpulkan sampai pengawas membukanya. Reset
 * pengerjaan sengaja tidak menghapusnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->timestamp('diblokir_at')->nullable()->after('dikunci_at');
            $table->string('alasan_blokir', 255)->nullable()->after('diblokir_at');
        });
    }

    public function down(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropColumn(['diblokir_at', 'alasan_blokir']);
        });
    }
};
