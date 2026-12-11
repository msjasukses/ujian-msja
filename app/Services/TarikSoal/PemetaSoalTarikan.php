<?php

namespace App\Services\TarikSoal;

use App\Models\Soal;
use App\Models\TarikSoal;
use App\Models\Topik;
use App\Services\GambarSoalService;
use App\Support\Referensi;
use App\Support\RumusLatex;
use App\Support\TeksSoal;

/**
 * Pengubah butir soal netral (keluaran driver SumberCbt) menjadi baris tabel
 * soal aplikasi ini, lalu menyimpannya.
 *
 * Yang dikerjakan di sini:
 *  - jenis & struktur opsi/kunci mengikuti komentar migration create_ujian_tables;
 *  - soal "isian" (fill the blank) — tidak ada padanannya di sini — dijadikan
 *    essay dengan kunci jawaban yang sama, atau dilewati, sesuai pilihan admin;
 *  - HTML tempelan Word disaring TeksSoal (gaya mso-*, font, dsb. dibuang);
 *  - rumus LaTeX diurai seperti pada import Word/Excel;
 *  - gambar diunduh dari sumber dan disimpan lewat GambarSoalService;
 *  - mapel & tingkat dipetakan sesuai pilihan admin, topik dibuat bila belum ada;
 *  - kode_soal = awalan sumber + ID sumber, sehingga penarikan ulang
 *    memperbarui soal yang sama, bukan menggandakannya.
 */
class PemetaSoalTarikan
{
    /** @var array<string, string|null> alamat gambar sumber => alamat lokal */
    protected array $gambarTersimpan = [];

    /** @var array<string, int> kode topik => id topik lokal */
    protected array $topikTersimpan = [];

    public function __construct(protected GambarSoalService $gambar) {}

    /**
     * Simpan satu butir. Mengembalikan 'baru', 'diperbarui', atau 'dilewati'
     * beserta alasannya.
     *
     * @param  array<string, mixed>  $butir
     * @return array{0: string, 1: string|null}
     */
    public function simpan(TarikSoal $sesi, SumberCbt $sumber, array $butir): array
    {
        $atur = $sesi->pengaturan ?? [];
        $mapelLokal = $atur['pemetaan_mapel'][$butir['mapel_id']] ?? null;

        if ($butir['jenis'] === 'isian' && ($atur['isian'] ?? 'essay') === 'lewati') {
            return ['dilewati', 'jenis Fill the Blank dilewati sesuai pengaturan'];
        }

        $kode = $sesi->awalan_kode.'-'.$butir['ref_id'];
        $soal = Soal::where('kode_soal', $kode)->first();

        if ($soal && ! ($atur['timpa'] ?? true)) {
            return ['dilewati', 'sudah ada di bank soal'];
        }

        $atribut = $this->atribut($sesi, $sumber, $butir) + [
            'kode_soal' => $kode,
            'mata_pelajaran_id' => $mapelLokal ?: null,
            'tingkat_kelas_id' => $this->tingkatLokal($butir['tingkat']),
            'tahun_ajaran' => Referensi::namaTahunAjaranAktif(),
            'is_aktif' => (bool) ($atur['aktif'] ?? true),
        ];

        $atribut['topik_id'] = $this->topikLokal($sesi, $butir, $atribut['mata_pelajaran_id'], $atribut['tingkat_kelas_id']);

        if ($soal) {
            $soal->update($atribut);

            return ['diperbarui', null];
        }

        Soal::create($atribut + ['bobot' => 1, 'guru_id' => null]);

        return ['baru', null];
    }

    /**
     * Kolom jenis, pertanyaan, opsi, kunci, level, dan kesukaran.
     *
     * @param  array<string, mixed>  $butir
     * @return array<string, mixed>
     */
    public function atribut(TarikSoal $sesi, SumberCbt $sumber, array $butir): array
    {
        $html = fn (?string $teks) => $this->html($sumber, (string) $teks);
        $huruf = range('A', 'Z');

        $pertanyaan = $html($butir['pertanyaan'] ?? '');

        if (TeksSoal::kosong($pertanyaan)) {
            throw new GagalTarik("soal #{$butir['ref_id']}: pertanyaannya kosong.");
        }

        $jenis = $butir['jenis'];
        $opsi = null;
        $kunci = [];

        switch ($jenis) {
            case 'pg':
            case 'pg_kompleks':
                // Opsi kosong di ujung (sumber selalu menyediakan 5 kotak)
                // dibuang; huruf disusun ulang tanpa celah, dan indeks kunci
                // diikutkan ke huruf barunya.
                $opsi = [];
                $hurufDariIndeks = [];
                foreach ((array) $butir['opsi'] as $i => $teks) {
                    $teks = $html($teks);
                    if (TeksSoal::kosong($teks)) {
                        continue;
                    }
                    $h = $huruf[count($opsi)];
                    $opsi[] = ['key' => $h, 'text' => $teks];
                    $hurufDariIndeks[$i] = $h;
                }

                $kunci = array_values(array_unique(array_filter(array_map(
                    fn ($i) => $hurufDariIndeks[$i] ?? null,
                    (array) $butir['kunci']
                ))));

                if (count($opsi) < 2) {
                    throw new GagalTarik("soal #{$butir['ref_id']}: opsi jawabannya kurang dari dua.");
                }
                if ($kunci === []) {
                    throw new GagalTarik("soal #{$butir['ref_id']}: kunci jawaban tidak ditemukan.");
                }
                if ($jenis === Soal::PG && count($kunci) > 1) {
                    $jenis = Soal::PG_KOMPLEKS;
                }
                break;

            case 'benar_salah':
                $kunci = [$butir['bs'] ?? 'salah'];
                break;

            case 'benar_salah_kompleks':
                $opsi = [];
                foreach ((array) $butir['pernyataan'] as $i => [$teks, $nilai]) {
                    $nomor = (string) ($i + 1);
                    $opsi[] = ['key' => $nomor, 'text' => $html($teks)];
                    $kunci[$nomor] = $nilai === 'benar' ? 'benar' : 'salah';
                }
                if (count($opsi) < 2) {
                    throw new GagalTarik("soal #{$butir['ref_id']}: pernyataan benar/salah kompleks kurang dari dua.");
                }
                break;

            case 'penjodohan':
                $kiri = [];
                $kanan = [];
                foreach ((array) $butir['pasangan'] as $i => [$teksKiri, $teksKanan]) {
                    $nomor = (string) ($i + 1);
                    $kiri[] = ['key' => $nomor, 'text' => $html($teksKiri)];
                    $kanan[] = ['key' => $huruf[$i], 'text' => $html($teksKanan)];
                    $kunci[$nomor] = $huruf[$i];
                }
                if (count($kiri) < 2) {
                    throw new GagalTarik("soal #{$butir['ref_id']}: pasangan penjodohan kurang dari dua.");
                }
                $opsi = ['kiri' => $kiri, 'kanan' => $kanan];
                break;

            case 'isian':
            case 'essay':
                $jawaban = trim((string) ($butir['jawaban'] ?? ''));
                $kunci = [
                    'jawaban' => $html($jawaban),
                    // Jawaban isian singkat sekaligus menjadi kata kuncinya,
                    // supaya koreksi otomatis tetap punya pegangan.
                    'kata_kunci' => $jenis === 'isian' && $jawaban !== ''
                        ? [TeksSoal::polos($jawaban)]
                        : [],
                ];
                $jenis = Soal::ESSAY;
                break;

            default:
                throw new GagalTarik("soal #{$butir['ref_id']}: jenis \"{$jenis}\" tidak didukung.");
        }

        $level = strtoupper((string) ($butir['level_kognitif'] ?? ''));

        return [
            'jenis' => $jenis,
            'pertanyaan' => $pertanyaan,
            'opsi' => $opsi,
            'kunci' => $kunci,
            'level_kognitif' => preg_match('/^C[1-6]$/', $level) ? $level : null,
            'tingkat_kesukaran' => in_array($butir['kesukaran'] ?? null, array_keys(Soal::KESUKARAN), true)
                ? $butir['kesukaran'] : null,
        ];
    }

    /**
     * Bersihkan sepotong HTML dari sumber: gambar dipindah ke penyimpanan
     * sendiri, tag/atribut di luar daftar TeksSoal dibuang, rumus diurai.
     */
    public function html(SumberCbt $sumber, string $teks): string
    {
        $teks = trim($teks);

        if ($teks === '') {
            return '';
        }

        if (! str_contains($teks, '<')) {
            // Teks polos: tidak di-escape di sini, karena TeksSoal::html()
            // meng-escape teks polos saat menampilkan.
            return RumusLatex::punya($teks) ? RumusLatex::keHtml($teks) : $teks;
        }

        $teks = $this->pindahkanGambar($sumber, $teks);
        $teks = TeksSoal::bersihkan($teks);

        return $this->uraiRumusDalamHtml($teks);
    }

    // =====================================================================

    protected function pindahkanGambar(SumberCbt $sumber, string $html): string
    {
        return (string) preg_replace_callback(
            '#(<img\b[^>]*?\bsrc\s*=\s*)(["\'])(.*?)\2#is',
            function ($m) use ($sumber) {
                $asal = $m[3];

                if (! array_key_exists($asal, $this->gambarTersimpan)) {
                    $this->gambarTersimpan[$asal] = str_starts_with($asal, 'data:')
                        ? $this->gambar->dariDataUri($asal)
                        : $this->gambar->dariBiner($sumber->unduh($asal));
                }

                // Gambar yang gagal diunduh tetap dirujuk ke alamat aslinya,
                // supaya admin masih bisa melihat ada gambar yang hilang.
                $baru = $this->gambarTersimpan[$asal] ?? $sumber->alamatAbsolut($asal) ?? $asal;

                return $m[1].$m[2].e($baru).$m[2];
            },
            $html
        );
    }

    /** Urai LaTeX hanya pada bagian teks, bukan di dalam tag. */
    protected function uraiRumusDalamHtml(string $html): string
    {
        if (! RumusLatex::punya(strip_tags($html))) {
            return $html;
        }

        $bagian = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($bagian as $i => $potong) {
            if ($potong === '' || $potong[0] === '<' || ! RumusLatex::punya($potong)) {
                continue;
            }

            // keHtml meng-escape teks di luar rumus, jadi entitas yang sudah
            // ada diuraikan dulu supaya tidak ter-escape dua kali.
            $bagian[$i] = RumusLatex::keHtml(html_entity_decode($potong, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return implode('', $bagian);
    }

    protected function tingkatLokal(?string $tingkat): ?int
    {
        $nomor = (int) $tingkat;

        if ($nomor <= 0) {
            return null;
        }

        return Referensi::tingkat()->firstWhere('nomor', $nomor)?->id;
    }

    /** @param  array<string, mixed>  $butir */
    protected function topikLokal(TarikSoal $sesi, array $butir, ?int $mapelId, ?int $tingkatId): ?int
    {
        $topik = $butir['topik'] ?? null;

        if (! $topik || ($topik['nama'] ?? '') === '') {
            return null;
        }

        $kode = $sesi->awalan_kode.'-T'.$topik['id'];

        return $this->topikTersimpan[$kode] ??= $this->lengkapiTopik(Topik::firstOrCreate(
            ['kode_topik' => $kode, 'sumber' => Topik::SUMBER_TARIK],
            [
                'nama_topik' => mb_substr($topik['nama'], 0, 250),
                'mata_pelajaran_id' => $mapelId,
                'tingkat_kelas_id' => $tingkatId,
                'tahun_ajaran' => Referensi::namaTahunAjaranAktif(),
                'tujuan_pembelajaran' => TeksSoal::polos($butir['tujuan_pembelajaran'] ?? '') ?: null,
                'indikator_kktp' => TeksSoal::polos($butir['indikator'] ?? '') ?: null,
                'is_aktif' => true,
            ]
        ), $topik['nama'], $mapelId, $tingkatId)->id;
    }

    /**
     * Topik yang dibuat dari tarikan sebelumnya bisa belum lengkap — nama
     * pengganti "Topik #123" bila nama aslinya gagal terbaca, atau mapelnya
     * kosong. Yang kosong diisi; yang sudah diisi (mungkin disunting admin)
     * dibiarkan.
     */
    protected function lengkapiTopik(Topik $t, string $nama, ?int $mapelId, ?int $tingkatId): Topik
    {
        if (str_starts_with($t->nama_topik, 'Topik #') && ! str_starts_with($nama, 'Topik #')) {
            $t->nama_topik = mb_substr($nama, 0, 250);
        }

        $t->mata_pelajaran_id ??= $mapelId;
        $t->tingkat_kelas_id ??= $tingkatId;

        if ($t->isDirty()) {
            $t->save();
        }

        return $t;
    }
}
