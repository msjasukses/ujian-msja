<?php

namespace Tests\Feature;

use App\Models\PaketSoal;
use App\Models\PaketSoalDetail;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianJawaban;
use App\Models\UjianPeserta;
use App\Services\PengerjaanUjianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengacakan harus berlaku untuk semua jenis soal objektif, supaya lembar
 * antar siswa berbeda dan tidak bisa saling disalin.
 *
 * Lembar disiapkan berulang kali; bila pengacakan bekerja, urutan yang
 * muncul pasti lebih dari satu macam (peluang 20 undian 4 opsi selalu sama
 * kira-kira 1 banding 10^26).
 */
class AcakSemuaJenisTest extends TestCase
{
    use RefreshDatabase;

    protected const ULANG = 20;

    protected Ujian $ujian;

    protected UjianPeserta $peserta;

    protected function setUp(): void
    {
        parent::setUp();

        $siswa = Siswa::first() ?? $this->markTestSkipped('Database datacenter belum berisi data siswa.');

        $abcd = fn ($p) => collect(['A', 'B', 'C', 'D'])->map(fn ($k) => ['key' => $k, 'text' => "$p $k"])->all();
        $angka = fn ($p) => collect(['1', '2', '3', '4'])->map(fn ($k) => ['key' => $k, 'text' => "$p $k"])->all();

        $butir = [
            [Soal::PG, $abcd('pg'), ['A']],
            [Soal::PG_KOMPLEKS, $abcd('pgk'), ['A', 'B']],
            [Soal::BENAR_SALAH, null, ['benar']],
            [Soal::BENAR_SALAH_KOMPLEKS, $angka('bsk'), ['1' => 'benar', '2' => 'salah', '3' => 'benar', '4' => 'salah']],
            [Soal::PENJODOHAN, ['kiri' => $angka('kiri'), 'kanan' => $abcd('kanan')], ['1' => 'A', '2' => 'B', '3' => 'C', '4' => 'D']],
            [Soal::ESSAY, null, null],
            [Soal::ESSAY, null, null],
        ];

        $paket = PaketSoal::create(['kode_paket' => 'ACK-SEMUA', 'nama_paket' => 'Paket', 'is_aktif' => true]);

        foreach ($butir as $i => [$jenis, $opsi, $kunci]) {
            $soal = Soal::create(['jenis' => $jenis, 'pertanyaan' => "$jenis $i", 'bobot' => 1, 'opsi' => $opsi, 'kunci' => $kunci]);
            PaketSoalDetail::create(['paket_soal_id' => $paket->id, 'soal_id' => $soal->id, 'nomor_urut' => $i + 1, 'bobot' => 1]);
        }

        $this->ujian = Ujian::create([
            'kode_ujian' => 'ACKS', 'nama_ujian' => 'Ujian Acak', 'paket_soal_id' => $paket->id,
            'waktu_mulai' => now()->subMinute(), 'waktu_selesai' => now()->addHours(2),
            'durasi_menit' => 60, 'kkm' => 75, 'status' => Ujian::AKTIF,
            'acak_soal' => true, 'acak_opsi' => true,
        ]);

        $this->peserta = UjianPeserta::create([
            'ujian_id' => $this->ujian->id, 'siswa_id' => $siswa->id,
            'nomor_peserta' => '001', 'status' => UjianPeserta::TERDAFTAR,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, UjianJawaban> */
    protected function lembarBaru()
    {
        $this->peserta->jawaban()->delete();

        $svc = app(PengerjaanUjianService::class);
        (new \ReflectionMethod($svc, 'siapkanLembarJawaban'))->invoke($svc, $this->peserta, $this->ujian);

        return $this->peserta->jawaban()->with('soal')->get();
    }

    /** Kumpulan urutan berbeda yang muncul, per jenis & sisi. */
    protected function variasi(): array
    {
        $hasil = [];

        for ($n = 0; $n < self::ULANG; $n++) {
            $lembar = $this->lembarBaru();

            $hasil['urutan_soal'][] = $lembar->pluck('soal_id')->implode(',');

            foreach ($lembar as $j) {
                $jenis = $j->soal->jenis;
                $hasil[$jenis.'.kiri'][] = collect($j->opsiTampil('kiri'))->pluck('key')->implode(',');
                $hasil[$jenis.'.kanan'][] = collect($j->opsiTampil('kanan'))->pluck('key')->implode(',');
                $hasil[$jenis.'.label'][] = collect($j->opsiTampil('kiri'))->pluck('label')->implode(',');
            }
        }

        return array_map(fn ($v) => array_values(array_unique($v)), $hasil);
    }

    public function test_urutan_soal_dan_opsi_semua_jenis_objektif_teracak(): void
    {
        $v = $this->variasi();

        $this->assertGreaterThan(1, count($v['urutan_soal']), 'Urutan soal tidak teracak');

        foreach ([Soal::PG, Soal::PG_KOMPLEKS, Soal::BENAR_SALAH_KOMPLEKS, Soal::PENJODOHAN] as $jenis) {
            $this->assertGreaterThan(1, count($v[$jenis.'.kiri']), "Opsi $jenis tidak teracak");
            // Abjad yang dibaca siswa tetap urut walau isinya berpindah.
            $this->assertCount(1, $v[$jenis.'.label'], "Abjad $jenis ikut teracak");
        }

        $this->assertGreaterThan(1, count($v[Soal::PENJODOHAN.'.kanan']), 'Kolom kanan penjodohan tidak teracak');
    }

    public function test_essay_tetap_di_akhir_dan_benar_salah_tidak_diubah(): void
    {
        for ($n = 0; $n < 5; $n++) {
            $jenis = $this->lembarBaru()->map(fn ($j) => $j->soal->jenis)->all();
            $this->assertSame([Soal::ESSAY, Soal::ESSAY], array_slice($jenis, -2));
        }

        $bs = $this->lembarBaru()->first(fn ($j) => $j->soal->jenis === Soal::BENAR_SALAH);
        $this->assertSame(['benar', 'salah'], array_column($bs->opsiTampil(), 'key'));
    }

    public function test_jawaban_penjodohan_yang_benar_tetap_dinilai_benar_setelah_diacak(): void
    {
        $j = $this->lembarBaru()->first(fn ($j) => $j->soal->jenis === Soal::PENJODOHAN);

        $this->assertIsArray($j->urutan_opsi['kiri'] ?? null);
        $this->assertIsArray($j->urutan_opsi['kanan'] ?? null);

        $hasil = $j->soal->koreksi(['1' => 'A', '2' => 'B', '3' => 'C', '4' => 'D']);
        $this->assertTrue($hasil['is_benar']);
    }

    public function test_lembar_penjodohan_lama_tetap_terbaca(): void
    {
        $j = $this->lembarBaru()->first(fn ($j) => $j->soal->jenis === Soal::PENJODOHAN);
        $j->urutan_opsi = ['C', 'A', 'D', 'B'];

        $this->assertSame(['1', '2', '3', '4'], array_column($j->opsiTampil('kiri'), 'key'));
        $this->assertSame(['C', 'A', 'D', 'B'], array_column($j->opsiTampil('kanan'), 'key'));
        $this->assertSame(['A', 'B', 'C', 'D'], array_column($j->opsiTampil('kanan'), 'label'));
    }

    public function test_opsi_yang_ditambah_setelah_lembar_dikunci_tidak_hilang(): void
    {
        $j = $this->lembarBaru()->first(fn ($j) => $j->soal->jenis === Soal::PG);
        $j->urutan_opsi = ['C', 'A', 'B'];

        $this->assertSame(['C', 'A', 'B', 'D'], array_column($j->opsiTampil(), 'key'));
    }
}
