<?php

namespace Tests\Feature;

use App\Models\Guru;
use App\Models\GuruMapel;
use App\Models\MataPelajaran;
use App\Models\PaketSoal;
use App\Models\TingkatKelas;
use App\Models\Ujian;
use App\Support\Referensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laporan ujian dibagi antar guru yang se-mapel, se-tingkat, dan (di jenjang
 * berjurusan) se-jurusan — hanya untuk dibaca. Menilai essay, koreksi ulang,
 * dan tindak lanjut tetap hak pembuat ujian.
 */
class LaporanSeMapelTest extends TestCase
{
    use RefreshDatabase;

    protected Guru $guru;

    protected int $guruLain;

    protected int $mapelSaya;

    protected int $mapelLain;

    protected int $tingkatSaya;

    protected ?int $tingkatLain;

    protected ?int $jurusanSaya;

    protected function setUp(): void
    {
        parent::setUp();

        $tahunAjaranId = Referensi::tahunAjaranAktif()?->id;
        $guruId = GuruMapel::where('tahun_ajaran_id', $tahunAjaranId)
            ->whereNotNull('rombongan_belajar_id')->value('guru_id');
        $guru = $guruId ? Guru::find($guruId) : null;

        if (! $guru) {
            $this->markTestSkipped('Database datacenter belum berisi penugasan guru pada tahun ajaran aktif.');
        }

        $this->guru = $guru;
        $this->actingAs($guru, 'guru');

        $c = Referensi::cakupanGuru($guru->id);
        $mapelLain = MataPelajaran::aktif()->whereNotIn('id', $c['mapel'])->first();

        if ($c['mapel'] === [] || $c['tingkat'] === [] || ! $mapelLain) {
            $this->markTestSkipped('Butuh mapel & tingkat yang diampu serta mapel yang tidak diampu.');
        }

        $this->mapelSaya = $c['mapel'][0];
        $this->mapelLain = $mapelLain->id;
        $this->tingkatSaya = $c['tingkat'][0];
        $this->tingkatLain = TingkatKelas::whereNotIn('id', $c['tingkat'])->value('id');
        $this->jurusanSaya = $c['jurusan'][0] ?? null;
        $this->guruLain = Guru::where('id', '!=', $guru->id)->value('id') ?? $guru->id + 1000000;
    }

    public function test_ujian_guru_lain_semapel_setingkat_tampil_dan_bisa_dibaca(): void
    {
        $seMapel = $this->ujian($this->guruLain, $this->mapelSaya, $this->tingkatSaya, 'Ujian Rekan Se-Mapel');
        $mapelLain = $this->ujian($this->guruLain, $this->mapelLain, $this->tingkatSaya, 'Ujian Mapel Lain');

        $this->get('/laporan/nilai')
            ->assertOk()
            ->assertSee('Ujian Rekan Se-Mapel')
            ->assertDontSee('Ujian Mapel Lain');

        foreach (['nilai', 'statistik', 'analisis-butir', 'remidial', 'pengayaan', 'susulan'] as $menu) {
            $this->get("/laporan/{$menu}/{$seMapel->id}")->assertOk();
            $this->get("/laporan/{$menu}/{$mapelLain->id}")->assertNotFound();
        }

        $this->get("/laporan/nilai/{$seMapel->id}/export")->assertOk();

        // Halaman baca tidak menawarkan tombol yang mengubah data.
        $this->get("/laporan/nilai/{$seMapel->id}")
            ->assertSee('hanya dapat diubah oleh pembuatnya')
            ->assertDontSee(route('laporan.nilai.koreksi-ulang', $seMapel), false);
    }

    public function test_ujian_semapel_tingkat_lain_tetap_tertutup(): void
    {
        if (! $this->tingkatLain) {
            $this->markTestSkipped('Tidak ada tingkat di luar ajaran guru.');
        }

        $ujian = $this->ujian($this->guruLain, $this->mapelSaya, $this->tingkatLain, 'Ujian Tingkat Lain');

        $this->get('/laporan/nilai')->assertOk()->assertDontSee('Ujian Tingkat Lain');
        $this->get("/laporan/nilai/{$ujian->id}")->assertNotFound();
    }

    public function test_aksi_ubah_data_tetap_hak_pembuat(): void
    {
        $ujian = $this->ujian($this->guruLain, $this->mapelSaya, $this->tingkatSaya);

        $this->post(route('laporan.nilai.koreksi-ulang', $ujian))->assertNotFound();
        $this->post(route('laporan.remidial.simpan', $ujian), ['pilih' => [1], 'bentuk' => 'x'])->assertNotFound();
        $this->post(route('laporan.pengayaan.nilai-akhir', $ujian), ['nilai_akhir' => []])->assertNotFound();
        $this->post(route('laporan.remidial.buat-ujian', $ujian), [])->assertNotFound();
        $this->post(route('laporan.susulan.buat-ujian', $ujian), [])->assertNotFound();

        // Halaman di luar menu laporan juga tetap tertutup.
        $this->get("/ujian/{$ujian->id}/edit")->assertNotFound();
        $this->get("/monitoring/{$ujian->id}")->assertNotFound();
    }

    public function test_pembuat_tetap_bisa_mengubah(): void
    {
        $ujian = $this->ujian($this->guru->id, $this->mapelSaya, $this->tingkatSaya);

        $this->get("/laporan/nilai/{$ujian->id}")
            ->assertOk()
            ->assertSee(route('laporan.nilai.koreksi-ulang', $ujian), false);

        $this->post(route('laporan.nilai.koreksi-ulang', $ujian))->assertRedirect();
    }

    protected function ujian(int $guruId, int $mapelId, int $tingkatId, string $nama = 'Ujian'): Ujian
    {
        static $n = 0;
        $n++;

        $paket = PaketSoal::create([
            'kode_paket' => "LSM-{$n}", 'nama_paket' => "Paket {$n}", 'is_aktif' => true,
            'guru_id' => $guruId, 'mata_pelajaran_id' => $mapelId, 'tingkat_kelas_id' => $tingkatId,
            'jurusan_id' => Referensi::pakaiJurusan() ? $this->jurusanSaya : null,
        ]);

        return Ujian::create([
            'kode_ujian' => "LSM-U{$n}", 'nama_ujian' => $nama, 'paket_soal_id' => $paket->id,
            'mata_pelajaran_id' => $mapelId,
            'waktu_mulai' => now(), 'waktu_selesai' => now()->addHour(),
            'durasi_menit' => 60, 'kkm' => 75, 'status' => Ujian::SELESAI, 'guru_id' => $guruId,
        ]);
    }
}
