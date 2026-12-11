<?php

namespace App\Services\TarikSoal;

use App\Models\TarikSoal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pengatur alur tarik soal: hubungkan → pilih mapel → tarik bertahap.
 *
 * Penarikan dijalankan sedikit demi sedikit (langkah()) dari halaman
 * peramban, bukan lewat antrean pekerja: di hosting bersama pekerja antrean
 * sering tidak tersedia, sedangkan satu permintaan panjang akan terputus
 * batas waktu PHP. Posisinya tersimpan di tabel, jadi penarikan bisa
 * dilanjutkan kapan saja.
 */
class TarikSoalService
{
    /**
     * Driver yang dikenal. Driver baru cukup ditambahkan ke daftar ini.
     *
     * @var array<int, class-string<SumberCbt>>
     */
    public const DRIVER = [
        CyberEduSumber::class,
    ];

    public function __construct(protected PemetaSoalTarikan $pemeta) {}

    /** Nama-nama platform yang didukung, untuk ditampilkan di formulir. */
    public static function platformDidukung(): array
    {
        return array_map(fn ($d) => $d::nama(), self::DRIVER);
    }

    /** Peran login gabungan semua driver. */
    public static function peran(): array
    {
        $peran = [];
        foreach (self::DRIVER as $d) {
            $peran += $d::peran();
        }

        return $peran;
    }

    /**
     * Langkah 1 — kenali platform, login, baca daftar mapel, catat sesinya.
     */
    public function hubungkan(string $alamat, string $peran, string $username, string $password, ?int $userId, ?TarikSoal $sesi = null): TarikSoal
    {
        [$dasar, $driver] = $this->kenali($alamat);

        /** @var SumberCbt $sumber */
        $sumber = new $driver($dasar);
        $sumber->login($peran, $username, $password);

        $atribut = [
            'cookie' => $sumber->cookie(),
            'status' => TarikSoal::TERHUBUNG,
        ];

        if ($sesi) {
            // Hubungkan ulang sesi lama yang login-nya kedaluwarsa: antrean
            // dan posisi dipertahankan.
            $sesi->update($atribut + [
                'status' => $sesi->pengaturan && $sesi->status !== TarikSoal::SELESAI
                    ? TarikSoal::BERJALAN
                    : TarikSoal::TERHUBUNG,
            ]);

            return $sesi;
        }

        return TarikSoal::create($atribut + [
            'user_id' => $userId,
            'url_sumber' => $dasar,
            'platform' => $driver::kode(),
            'nama_sumber' => $this->aman(fn () => $sumber->namaSumber()),
            'mapel_sumber' => $sumber->daftarMapel(),
        ]);
    }

    /**
     * Langkah 2 — simpan pengaturan. Daftar ID soal disusun oleh langkah()
     * berikutnya, satu mapel per langkah, supaya satu permintaan tidak
     * menelusuri ratusan halaman daftar sekaligus.
     *
     * @param  array<string, mixed>  $pengaturan
     */
    public function mulai(TarikSoal $sesi, array $pengaturan): TarikSoal
    {
        $pengaturan['mapel_antre'] = array_values(array_map('strval', $pengaturan['mapel']));

        $sesi->update([
            'pengaturan' => $pengaturan,
            'antrean' => [],
            'posisi' => 0,
            'jumlah_baru' => 0,
            'jumlah_diperbarui' => 0,
            'jumlah_dilewati' => 0,
            'galat' => [],
            'status' => TarikSoal::BERJALAN,
            'selesai_at' => null,
        ]);

        return $sesi;
    }

    /** Masih menyusun daftar soal (belum mulai menarik isi soal)? */
    public static function sedangMenyusun(TarikSoal $sesi): bool
    {
        return ($sesi->pengaturan['mapel_antre'] ?? []) !== [];
    }

    /**
     * Langkah 3 — kerjakan satu potong pekerjaan: menyusun daftar soal satu
     * mapel, atau menarik paling banyak $jumlah soal berikutnya.
     */
    public function langkah(TarikSoal $sesi, int $jumlah = 10): TarikSoal
    {
        if ($sesi->status !== TarikSoal::BERJALAN) {
            return $sesi;
        }

        try {
            $sumber = $this->sumber($sesi);
        } catch (GagalTarik $e) {
            if ($e->sesiHabis()) {
                $sesi->update(['status' => TarikSoal::GAGAL, 'cookie' => null]);
            }
            throw $e;
        }

        if (self::sedangMenyusun($sesi)) {
            return $this->susunAntrean($sesi, $sumber);
        }

        $antrean = $sesi->antrean ?? [];
        $batas = min(count($antrean), $sesi->posisi + $jumlah);
        $jeda = (int) config('services.tarik_soal.jeda_ms', 300);

        for ($i = $sesi->posisi; $i < $batas; $i++) {
            $item = $antrean[$i];

            try {
                $butir = $sumber->ambilSoal((string) $item['id']) + ['kesukaran' => $item['kesukaran'] ?? null];
                [$hasil, $alasan] = $this->pemeta->simpan($sesi, $sumber, $butir);

                match ($hasil) {
                    'baru' => $sesi->jumlah_baru++,
                    'diperbarui' => $sesi->jumlah_diperbarui++,
                    default => $sesi->jumlah_dilewati++,
                };

                if ($alasan && $hasil === 'dilewati' && $alasan !== 'sudah ada di bank soal') {
                    $sesi->catatGalat("Soal #{$item['id']}: {$alasan}");
                }
            } catch (GagalTarik $e) {
                if ($e->sesiHabis()) {
                    $sesi->status = TarikSoal::GAGAL;
                    $sesi->cookie = null;
                    $sesi->catatGalat($e->getMessage());
                    $sesi->save();

                    throw $e;
                }

                $sesi->jumlah_dilewati++;
                $sesi->catatGalat(ucfirst($e->getMessage()));
            } catch (\Throwable $e) {
                Log::warning('Tarik soal gagal', ['sesi' => $sesi->id, 'soal' => $item['id'], 'galat' => $e->getMessage()]);
                $sesi->jumlah_dilewati++;
                $sesi->catatGalat("Soal #{$item['id']}: ".$e->getMessage());
            }

            $sesi->posisi = $i + 1;

            if ($jeda > 0 && ! app()->runningUnitTests()) {
                usleep($jeda * 1000);
            }
        }

        if ($sesi->posisi >= count($antrean)) {
            $sesi->status = TarikSoal::SELESAI;
            $sesi->selesai_at = now();
            // Cookie sesi sumber tidak diperlukan lagi.
            $sesi->cookie = null;
        } else {
            $sesi->cookie = $sumber->cookie();
        }

        $sesi->save();

        return $sesi;
    }

    protected function susunAntrean(TarikSoal $sesi, SumberCbt $sumber): TarikSoal
    {
        $atur = $sesi->pengaturan;
        $mapelId = array_shift($atur['mapel_antre']);

        try {
            $daftar = $sumber->daftarSoal($mapelId, $atur['tingkat'] ?? []);
        } catch (GagalTarik $e) {
            if ($e->sesiHabis()) {
                $sesi->update(['status' => TarikSoal::GAGAL, 'cookie' => null]);
            }
            throw $e;
        }

        $antrean = $sesi->antrean ?? [];
        $sudah = array_flip(array_column($antrean, 'id'));

        foreach ($daftar as $soal) {
            if (! isset($sudah[$soal['id']])) {
                $antrean[] = $soal;
            }
        }

        $sesi->pengaturan = $atur;
        $sesi->antrean = $antrean;
        $sesi->cookie = $sumber->cookie();

        if ($atur['mapel_antre'] === [] && $antrean === []) {
            $sesi->status = TarikSoal::SELESAI;
            $sesi->selesai_at = now();
            $sesi->cookie = null;
        }

        $sesi->save();

        return $sesi;
    }

    /** Driver yang sudah memegang cookie login sesi ini. */
    public function sumber(TarikSoal $sesi): SumberCbt
    {
        foreach (self::DRIVER as $driver) {
            if ($driver::kode() === $sesi->platform) {
                if (! $sesi->cookie) {
                    throw GagalTarik::sesiBerakhir();
                }

                return new $driver($sesi->url_sumber, $sesi->cookie);
            }
        }

        throw new GagalTarik("Platform \"{$sesi->platform}\" tidak lagi didukung.");
    }

    // =====================================================================

    /**
     * Tentukan alamat dasar dan driver dari alamat yang dimasukkan admin.
     *
     * @return array{0: string, 1: class-string<SumberCbt>}
     */
    protected function kenali(string $alamat): array
    {
        $alamat = PengamanUrl::rapikan($alamat);

        foreach (self::DRIVER as $driver) {
            $dasar = $driver::alamatDasar($alamat);

            try {
                $jawab = Http::withOptions(PengamanUrl::opsiKoneksi($dasar))
                    ->withUserAgent('Mozilla/5.0 (compatible; TarikSoalCBT/1.0)')
                    ->timeout(20)
                    ->get($dasar.'/login');
            } catch (ConnectionException $e) {
                throw new GagalTarik('Aplikasi sumber tidak bisa dihubungi: '.$e->getMessage());
            }

            if ($jawab->successful() && $driver::kenali($jawab->body())) {
                return [$dasar, $driver];
            }
        }

        throw new GagalTarik(
            'Platform aplikasi di alamat ini belum dikenali. Yang didukung saat ini: '
            .implode(', ', self::platformDidukung()).'.'
        );
    }

    protected function aman(callable $f): mixed
    {
        try {
            return $f();
        } catch (\Throwable) {
            return null;
        }
    }
}
