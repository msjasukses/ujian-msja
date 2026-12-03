<?php

namespace App\Services;

use App\Models\UjianLog;
use App\Models\UjianPeserta;

/**
 * Penegakan tata tertib pengerjaan: tab baru, layar terbelah, dan jendela
 * mengambang.
 *
 * Perlu ditegaskan sejak awal karena menentukan seluruh rancangan kelas ini:
 * halaman web tidak dapat *melarang* sistem operasi membelah layar atau
 * membuka jendela mengambang. Yang dapat dilakukan lembar ujian hanyalah
 * mengenali bahwa hal itu terjadi, lalu menutup soalnya sehingga membelah
 * layar tidak lagi menguntungkan siapa pun. Penguncian di tingkat perangkat
 * tetap menjadi tugas ExamBro.
 *
 * Karena itu pertahanannya berlapis, dan lapisan inilah yang menghitung:
 * setiap pelanggaran dicatat ke jejak ujian, dijumlahkan per peserta, dan
 * setelah melewati batas, lembarnya dikunci sampai pengawas membukanya.
 *
 * Kuncinya sengaja tidak dapat dibuka siswa dengan token ujian. Token itu
 * diumumkan ke seluruh kelas saat ujian dimulai, jadi siswa yang melanggar
 * pasti mengetahuinya — kunci yang bisa dibuka sendiri sama saja dengan
 * tidak ada kunci.
 */
class PengawasanUjianService
{
    /**
     * Pelanggaran yang cukup dicatat tanpa menambah hitungan.
     *
     * Menyalin teks soal memang dilarang, tetapi percobaannya kerap tidak
     * disengaja — siswa menahan jarinya terlalu lama di layar sentuh. Terlalu
     * mahal bila tiga sentuhan panjang mengunci lembar jawaban.
     *
     * @var list<string>
     */
    public const RINGAN = ['salin_tempel'];

    /**
     * Pelanggaran yang langsung mengunci lembar, tanpa menunggu batas.
     *
     * Jendela sembulan dan jendela mengambang berbeda sifatnya dari
     * pelanggaran lain di daftar ini. Berpindah aplikasi atau keluar layar
     * penuh masih bisa terjadi karena kaget, salah tekan, atau telepon masuk —
     * karena itu diberi kesempatan. Sebaliknya, jendela kedua yang melayang di
     * atas lembar ujian tidak muncul dengan sendirinya: ia harus dibuka, dan
     * satu-satunya gunanya selama ujian adalah menaruh sesuatu untuk dibaca
     * berdampingan dengan soal.
     *
     * @var list<string>
     */
    public const BERAT = ['jendela_popup', 'layar_mengambang'];

    /**
     * Jarak waktu minimal antara dua laporan sejenis dari satu peserta.
     *
     * Satu perbuatan kerap melahirkan beberapa laporan sekaligus: Android
     * mengirim beberapa perubahan daur hidup untuk sekali berpindah aplikasi,
     * dan peramban memicu blur hampir bersamaan dengan visibilitychange.
     * Laporan kembar yang lahir dari satu perbuatan itu dicatat sekali saja.
     *
     * Akibatnya siswa yang benar-benar melanggar dua kali dalam lima detik
     * hanya terhitung sekali. Itu disengaja: terlalu sedikit menghitung hanya
     * memberi satu kesempatan lagi, sedangkan terlalu banyak menghitung
     * mengunci lembar siswa yang tidak bersalah di tengah ujian.
     */
    public const JEDA_ULANG_DETIK = 5;

    /**
     * Jendela penyaring untuk laporan yang ditandai **kiriman ulang**.
     *
     * Aplikasi mengantrekan laporan yang gagal terkirim — kepergian dari
     * aplikasi dilaporkan tepat ketika Android menjeda aplikasinya dan
     * memotong jaringan, jadi kegagalan itu justru lazim. Sebagian di
     * antaranya sebenarnya **sempat sampai**: hanya balasannya yang tidak
     * pernah kembali ke perangkat. Kiriman ulangnya karena itu tidak boleh
     * dihitung lagi.
     *
     * Dibuat selebar denyut aplikasi (15 detik) dikalikan beberapa kali,
     * supaya antrean yang baru terkirim setelah jaringan pulih tetap
     * tersaring. Hanya berlaku bagi laporan bertanda ulang — kejadian baru
     * yang dilaporkan langsung tetap memakai jendela lima detik, dan siswa
     * yang benar-benar keluar dua kali dalam satu menit tetap terhitung dua
     * kali.
     */
    public const JEDA_ULANG_KIRIMAN_DETIK = 90;

    /**
     * Jenis kejadian yang membuat seorang siswa terhitung "melanggar" di menu
     * Monitoring: pelanggaran yang memang dihitung sistem. Percobaan menyalin
     * tidak, dan kejadian "dikunci" bukan perbuatan siswa.
     *
     * Satu sumber untuk halaman daftar dan halaman detail, supaya kedua angka
     * itu tidak pernah berbeda pendapat.
     *
     * @return list<string>
     */
    public static function jenisMelanggar(): array
    {
        return array_values(array_diff(UjianLog::PELANGGARAN, self::RINGAN, ['dikunci']));
    }

    /**
     * Catat satu pelanggaran, lalu kunci lembarnya bila batasnya terlampaui.
     *
     * @return array{pelanggaran:int, maks:int, terkunci:bool, sisa:int}
     */
    public function catat(
        UjianPeserta $peserta,
        string $jenis,
        ?string $keterangan = null,
        bool $ulang = false,
    ): array {
        $ujian = $peserta->ujian;

        abort_unless(array_key_exists($jenis, UjianLog::EVENT)
            && in_array($jenis, UjianLog::PELANGGARAN, true), 422, 'Jenis pelanggaran tidak dikenal.');

        if ($this->kembar($peserta, $jenis, $ulang
            ? self::JEDA_ULANG_KIRIMAN_DETIK
            : self::JEDA_ULANG_DETIK)) {
            return $this->keadaan($peserta);
        }

        UjianLog::catat($ujian->id, $peserta->id, $jenis, $keterangan);

        $dihitung = $ujian->proteksi_ketat
            && ! in_array($jenis, self::RINGAN, true)
            && $peserta->status === UjianPeserta::MULAI;

        if ($dihitung) {
            $peserta->increment('pelanggaran');
            $peserta->refresh();

            $maks = (int) $ujian->maks_pelanggaran;
            $berat = in_array($jenis, self::BERAT, true);

            // Batas 0 berarti guru memang memilih lembar tidak pernah dikunci
            // sendiri oleh sistem. Pilihan itu dihormati bahkan untuk
            // pelanggaran berat — kalau tidak, setelan "Tidak pernah" berbohong.
            $kunci = $maks > 0 && ($berat || $peserta->pelanggaran >= $maks);

            if ($kunci && ! $peserta->dikunci_at) {
                $peserta->forceFill(['dikunci_at' => now()])->save();

                UjianLog::catat($ujian->id, $peserta->id, 'dikunci', $berat
                    ? UjianLog::EVENT[$jenis].' — dikunci seketika.'
                    : "Pelanggaran mencapai batas {$maks} kali.");
            }
        }

        return $this->keadaan($peserta->refresh());
    }

    /**
     * Laporan ini kembaran dari laporan sejenis yang baru saja masuk.
     *
     * Dibandingkan dengan jejak ujian, bukan dengan kolom di peserta, supaya
     * jenis yang berbeda tetap terhitung sendiri-sendiri: siswa yang membelah
     * layar lalu berpindah aplikasi pada detik yang sama memang melakukan dua
     * hal.
     */
    protected function kembar(
        UjianPeserta $peserta,
        string $jenis,
        ?int $detik = null,
    ): bool {
        return UjianLog::where('ujian_peserta_id', $peserta->id)
            ->where('event', $jenis)
            ->where('created_at', '>=', now()->subSeconds($detik ?? self::JEDA_ULANG_DETIK))
            ->exists();
    }

    /** Pengawas membuka kembali lembar yang terkunci; hitungannya dinolkan. */
    public function bukaKunci(UjianPeserta $peserta, ?string $alasan = null): void
    {
        if (! $peserta->dikunci_at) {
            return;
        }

        $peserta->forceFill(['dikunci_at' => null, 'pelanggaran' => 0])->save();

        UjianLog::catat($peserta->ujian_id, $peserta->id, 'dibuka_pengawas', $alasan);
    }

    /**
     * Pengawas memblokir peserta: tidak boleh memulai, melanjutkan, menyimpan
     * jawaban, maupun mengumpulkan sampai blokirnya dibuka. Jawaban yang
     * sudah tersimpan tidak disentuh dan hitung mundurnya tetap berjalan.
     */
    public function blokir(UjianPeserta $peserta, ?string $alasan, string $oleh): void
    {
        $peserta->forceFill([
            'diblokir_at' => now(),
            'alasan_blokir' => $alasan ?: null,
        ])->save();

        UjianLog::catat($peserta->ujian_id, $peserta->id, 'diblokir',
            trim('Oleh '.$oleh.($alasan ? ' — '.$alasan : '')));
    }

    /** Pengawas membuka blokir; peserta dapat melanjutkan bila waktunya masih ada. */
    public function bukaBlokir(UjianPeserta $peserta, ?string $alasan, string $oleh): void
    {
        if (! $peserta->diblokir_at) {
            return;
        }

        $peserta->forceFill(['diblokir_at' => null, 'alasan_blokir' => null])->save();

        UjianLog::catat($peserta->ujian_id, $peserta->id, 'buka_blokir',
            trim('Oleh '.$oleh.($alasan ? ' — '.$alasan : '')));
    }

    /**
     * Keadaan pengawasan seorang peserta, dipakai lembar ujian maupun respons
     * pelaporan pelanggaran.
     *
     * $rinci = false melewatkan pencarian pelanggaran terakhir di tabel log.
     * Denyut aplikasi ponsel memakainya: ia datang dari setiap peserta tiap
     * setengah menit, sedangkan "terakhir" hanya dibutuhkan lembar peramban
     * yang baru dibuka lagi dan lembar yang sudah terkunci.
     *
     * @return array{pelanggaran:int, maks:int, terkunci:bool, sisa:int}
     */
    public function keadaan(UjianPeserta $peserta, bool $rinci = true): array
    {
        $maks = (int) $peserta->ujian->maks_pelanggaran;
        $jumlah = (int) $peserta->pelanggaran;

        // Pelanggaran terakhir ikut dikabarkan supaya lembar ujian dapat
        // menampilkan layar blokirnya setelah peramban ujian ditutup dan
        // dibuka lagi: kepergiannya tercatat, tetapi halamannya sudah mati
        // sebelum sempat menampilkan apa pun.
        $terakhir = ($rinci || $peserta->dikunci_at)
            ? UjianLog::where('ujian_peserta_id', $peserta->id)
                ->whereIn('event', array_diff(UjianLog::PELANGGARAN, ['dikunci']))
                ->latest('id')
                ->first()
            : null;

        return [
            'pelanggaran' => $jumlah,
            'maks' => $maks,
            'terkunci' => (bool) $peserta->dikunci_at,
            // Blokir pengawas: lembar ujian berhenti dan siswa dikeluarkan.
            'diblokir' => $peserta->diblokir(),
            'pesan_blokir' => $peserta->diblokir() ? $peserta->pesanBlokir() : null,
            // 0 berarti tanpa batas: lembar tidak pernah dikunci sendiri.
            'sisa' => $maks > 0 ? max(0, $maks - $jumlah) : 0,
            'terakhir' => $terakhir?->event,
            // Carbon 3 mengembalikan pecahan bertanda; lembar ujian hanya
            // membutuhkan umurnya dalam detik bulat.
            'terakhir_detik' => $terakhir ? (int) abs($terakhir->created_at->diffInSeconds(now())) : null,
        ];
    }
}
