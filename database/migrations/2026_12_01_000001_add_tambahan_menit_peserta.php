<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambahan waktu pengerjaan yang diberikan pengawas di tengah ujian.
 *
 * Disimpan per peserta, bukan per ujian: tambahan untuk "seluruh peserta"
 * cukup menaikkan angka ini pada semua lembar yang belum selesai, sedangkan
 * tambahan untuk siswa yang terkendala teknis hanya menaikkan miliknya.
 * Satu kolom, satu rumus — lihat UjianPeserta::sisaWaktuDetik().
 *
 * Jadwal asli ujian (waktu_selesai, durasi_menit) sengaja tidak diubah,
 * supaya kartu peserta dan laporan tetap menampilkan jadwal yang diumumkan.
 * Bawaannya 0: ujian yang sudah berjalan tidak berubah perilakunya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->unsignedSmallInteger('tambahan_menit')->default(0)->after('sisa_detik');
        });
    }

    public function down(): void
    {
        Schema::table('ujian_peserta', function (Blueprint $table) {
            $table->dropColumn('tambahan_menit');
        });
    }
};
