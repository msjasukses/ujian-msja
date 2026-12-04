<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * Setelan aplikasi berbentuk pasangan kunci–nilai, diubah admin lewat menu
 * Pengaturan. Seluruh isinya dibaca sekali per permintaan, karena setelan
 * seperti jenjang ditanyakan berulang kali oleh tiap formulir di satu halaman.
 */
class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    public const JENJANG = 'jenjang';

    /**
     * Alamat ONLINE (domain) aplikasi ujian yang dibagikan portal kepada
     * aplikasi siswa, mis. "https://cbt.sekolah.sch.id". Dibaca portal
     * langsung dari tabel ini; bila kedua alamat kosong, portal memakai
     * UJIAN_URL di .env-nya atau mencari sendiri di host yang sama.
     */
    public const ALAMAT_APLIKASI_SISWA = 'alamat_aplikasi_siswa';

    /**
     * Alamat LOKAL (IP jaringan sekolah) server yang sama, mis.
     * "https://172.16.100.20/ujian-msja" — dipakai saat ujian tanpa
     * internet. Aplikasi siswa mencoba alamat lokal lebih dulu dan pindah ke
     * alamat online bila tidak terjangkau, begitu pula sebaliknya. Sekolah
     * yang memakai VPS cukup mengisi alamat online.
     */
    public const ALAMAT_APLIKASI_SISWA_LOKAL = 'alamat_aplikasi_siswa_lokal';

    /** Jaringan asal yang boleh membuka ujian; kosong = dari mana saja. Lihat JaringanUjian. */
    public const JARINGAN_UJIAN = 'jaringan_ujian';

    /**
     * Sikap terhadap HP cloud/emulator yang dikenali aplikasi siswa: "tolak"
     * (bawaan) atau "catat" — ujian tetap terbuka, pengawas hanya diberi tahu.
     * Yang kedua adalah jalan keluar bila ada HP asli yang salah dikenali.
     */
    public const HP_CLOUD = 'hp_cloud';

    protected $fillable = ['kunci', 'nilai'];

    public static function ambil(string $kunci, ?string $bawaan = null): ?string
    {
        $semua = once(fn () => static::query()->pluck('nilai', 'kunci')->all());

        return $semua[$kunci] ?? $bawaan;
    }

    public static function simpan(string $kunci, ?string $nilai): void
    {
        static::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai]);

        // Bacaan sebelumnya sudah basi; permintaan yang sama harus melihat
        // nilai barunya.
        Once::flush();
    }
}
