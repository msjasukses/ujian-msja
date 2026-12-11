<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat penarikan bank soal dari aplikasi CBT lain.
 *
 * Satu baris = satu sesi penarikan: admin memasukkan alamat aplikasi sumber
 * dan akun loginnya, memilih mapel yang diambil, lalu soal ditarik bertahap.
 * Antrean ID soal dan posisi terakhir disimpan di sini, sehingga penarikan
 * yang terputus (tab ditutup, koneksi putus) bisa dilanjutkan dari soal
 * terakhir tanpa mengulang dari awal.
 *
 * Password sumber TIDAK disimpan. Yang disimpan hanya cookie sesi hasil
 * login — terenkripsi, dan dihapus begitu penarikan selesai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarik_soal', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('url_sumber', 255);
            $table->string('platform', 30);
            $table->string('nama_sumber', 150)->nullable();
            // terhubung | berjalan | selesai | gagal
            $table->string('status', 20)->default('terhubung');
            $table->text('cookie')->nullable();               // terenkripsi
            $table->json('mapel_sumber')->nullable();          // [{id, nama, jumlah}]
            $table->json('pengaturan')->nullable();            // pemetaan mapel, tingkat, dsb.
            $table->json('antrean')->nullable();               // [{id, kesukaran}]
            $table->unsignedInteger('posisi')->default(0);
            $table->unsignedInteger('jumlah_baru')->default(0);
            $table->unsignedInteger('jumlah_diperbarui')->default(0);
            $table->unsignedInteger('jumlah_dilewati')->default(0);
            $table->json('galat')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarik_soal');
    }
};
