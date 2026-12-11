<?php

namespace App\Services\TarikSoal;

/**
 * Kontrak satu "driver" aplikasi CBT sumber.
 *
 * Tiap aplikasi CBT punya halaman login dan tampilan bank soal yang berbeda,
 * jadi cara membacanya ditulis per platform. Driver hanya bertugas membaca
 * data dari sumber dan menyerahkannya dalam bentuk netral (lihat
 * ambilSoal()); pengubahan ke format bank soal aplikasi ini dikerjakan
 * PemetaSoalTarikan, sehingga driver baru tidak perlu tahu apa pun tentang
 * tabel soal di sini.
 */
interface SumberCbt
{
    /** Kode platform, disimpan pada riwayat penarikan. */
    public static function kode(): string;

    /** Nama platform untuk ditampilkan. */
    public static function nama(): string;

    /** Apakah halaman login ini milik platform tersebut? */
    public static function kenali(string $htmlLogin): bool;

    /**
     * Peran login yang tersedia di sumber.
     *
     * @return array<string, string>  nilai => label
     */
    public static function peran(): array;

    /** Login ke sumber. Melempar GagalTarik bila ditolak. */
    public function login(string $peran, string $username, string $password): void;

    /** Nama sekolah/aplikasi sumber, bila bisa dibaca. */
    public function namaSumber(): ?string;

    /**
     * Mata pelajaran di sumber beserta jumlah soalnya.
     *
     * @return array<int, array{id: string, nama: string, jumlah: int|null}>
     */
    public function daftarMapel(): array;

    /**
     * Daftar ID soal satu mapel di sumber.
     *
     * @param  array<int, string>  $tingkat  kosong = semua tingkat
     * @return array<int, array{id: string, kesukaran: string|null}>
     */
    public function daftarSoal(string $mapelId, array $tingkat = []): array;

    /**
     * Satu butir soal dalam bentuk netral:
     *
     *   ref_id, judul, jenis (pg | pg_kompleks | isian | penjodohan |
     *   benar_salah | benar_salah_kompleks | essay), pertanyaan (HTML),
     *   opsi        [html, ...]                  — pg / pg_kompleks
     *   kunci       [indeks opsi, ...]           — pg / pg_kompleks
     *   bs          'benar' | 'salah'            — benar_salah
     *   pernyataan  [[text, benar|salah], ...]   — benar_salah_kompleks
     *   pasangan    [[kiri, kanan], ...]         — penjodohan
     *   jawaban     teks                         — essay / isian
     *   mapel_id, tingkat, topik {id, nama}|null, level_kognitif, kesukaran
     *
     * @return array<string, mixed>
     */
    public function ambilSoal(string $id): array;

    /** Isi biner sebuah berkas (gambar) dari sumber, null bila gagal. */
    public function unduh(string $alamat): ?string;

    /** Alamat absolut dari alamat relatif pada halaman sumber. */
    public function alamatAbsolut(string $alamat): ?string;

    /**
     * Cookie sesi untuk disimpan, supaya permintaan berikutnya tidak perlu
     * login ulang.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cookie(): array;
}
