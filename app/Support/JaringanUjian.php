<?php

namespace App\Support;

use App\Models\Pengaturan;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Jaringan asal yang boleh membuka lembar ujian.
 *
 * Penahan paling pasti terhadap HP cloud (Redfinger dan sejenisnya): aplikasi
 * ujian di sana berjalan di pusat data, sedangkan ponsel di tangan siswa hanya
 * menampilkan gambarnya dan bebas membuka aplikasi lain. Dari dalam HP cloud
 * semuanya tampak wajar, tetapi alamat IP-nya tidak pernah milik sekolah.
 *
 * Hanya diperiksa saat lembar dibuka (mulai, lanjut, memuat soal). Jawaban dan
 * denyut tetap diterima dari mana pun, supaya siswa yang Wi-Fi-nya putus di
 * tengah ujian dan berpindah ke data seluler tidak kehilangan jawabannya.
 */
final class JaringanUjian
{
    public const PESAN = 'Ujian hanya bisa dibuka dari jaringan sekolah. '
        .'Sambungkan HP ke Wi-Fi sekolah, matikan VPN, lalu coba lagi.';

    /** Jaringan lokal sekolah, untuk tombol isi cepat di Pengaturan. */
    public const LOKAL = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

    /** @return list<string> */
    public static function daftar(): array
    {
        return self::urai((string) Pengaturan::ambil(Pengaturan::JARINGAN_UJIAN));
    }

    /** @return list<string> */
    public static function urai(string $teks): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', $teks, -1, PREG_SPLIT_NO_EMPTY)));
    }

    /** Daftar kosong berarti ujian boleh dibuka dari mana saja. */
    public static function diizinkan(?string $ip = null): bool
    {
        $daftar = self::daftar();

        return $daftar === [] || IpUtils::checkIp((string) ($ip ?? request()->ip()), $daftar);
    }

    /** Alamat IP tunggal, atau rentang CIDR dengan panjang awalan yang wajar. */
    public static function sah(string $jaringan): bool
    {
        [$ip, $awalan] = array_pad(explode('/', $jaringan, 2), 2, null);

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // Awalan 0 berarti seluruh internet — sama saja tidak membatasi,
        // tetapi admin mengira sudah.
        $maks = str_contains($ip, ':') ? 128 : 32;

        return $awalan === null || (ctype_digit($awalan) && (int) $awalan >= 1 && (int) $awalan <= $maks);
    }
}
