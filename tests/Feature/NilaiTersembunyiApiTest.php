<?php

namespace Tests\Feature;

use App\Models\PaketSoal;
use App\Models\Siswa;
use App\Models\SiswaApiToken;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Setelan "Tampilkan nilai & pembahasan ke siswa" berlaku juga untuk
 * aplikasi ponsel. Dulu hanya halaman peramban yang mematuhinya: API tetap
 * mengirim nilai, rekap benar/salah, dan skor, dan aplikasi menampilkannya.
 */
class NilaiTersembunyiApiTest extends TestCase
{
    use RefreshDatabase;

    private Siswa $siswa;

    private UjianPeserta $peserta;

    protected function setUp(): void
    {
        parent::setUp();

        $siswa = Siswa::first();

        if (! $siswa) {
            $this->markTestSkipped('Database datacenter belum berisi data siswa.');
        }

        $this->siswa = $siswa;

        $paket = PaketSoal::create(['kode_paket' => 'NIL-1', 'nama_paket' => 'Paket', 'is_aktif' => true]);
        $ujian = Ujian::create([
            'kode_ujian' => 'NIL', 'nama_ujian' => 'Ujian Nilai Tersembunyi',
            'paket_soal_id' => $paket->id,
            'waktu_mulai' => now()->subHours(2), 'waktu_selesai' => now()->subHour(),
            'durasi_menit' => 60, 'kkm' => 75, 'status' => Ujian::AKTIF,
            'tampilkan_hasil' => false,
        ]);

        $this->peserta = UjianPeserta::create([
            'ujian_id' => $ujian->id, 'siswa_id' => $siswa->id,
            'nomor_peserta' => '001', 'status' => UjianPeserta::SELESAI,
            'waktu_mulai' => now()->subMinutes(100), 'waktu_selesai' => now()->subMinutes(40),
            'nilai' => 81.98, 'skor_objektif' => 40.99, 'jumlah_benar' => 22, 'jumlah_salah' => 8,
        ]);
    }

    public function test_hasil_tidak_membawa_nilai_bila_guru_menyembunyikannya(): void
    {
        $j = $this->withHeader('Authorization', 'Bearer '.$this->token())
            ->getJson("/api/v1/ujian/{$this->peserta->id}/hasil")
            ->assertOk()
            ->assertJsonPath('nilai_disembunyikan', true)
            ->assertJsonPath('nilai', null)
            ->assertJsonPath('lulus', null)
            ->assertJsonPath('butir', [])
            ->json();

        $this->assertArrayNotHasKey('jumlah_benar', $j);
        $this->assertArrayNotHasKey('skor_objektif', $j);
    }

    public function test_daftar_ujian_tidak_membawa_nilai_bila_disembunyikan(): void
    {
        $isi = $this->withHeader('Authorization', 'Bearer '.$this->token())
            ->getJson('/api/v1/ujian')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('81.98', $isi);
    }

    public function test_nilai_tetap_dikirim_bila_guru_menampilkannya(): void
    {
        $this->peserta->ujian->update(['tampilkan_hasil' => true]);

        $this->withHeader('Authorization', 'Bearer '.$this->token())
            ->getJson("/api/v1/ujian/{$this->peserta->id}/hasil")
            ->assertOk()
            ->assertJsonPath('nilai_disembunyikan', false)
            ->assertJsonPath('nilai', 81.98)
            ->assertJsonPath('jumlah_benar', 22);
    }

    private function token(): string
    {
        $mentah = SiswaApiToken::acak();

        SiswaApiToken::create([
            'siswa_id' => $this->siswa->id,
            'token' => SiswaApiToken::sidik($mentah),
            'perangkat' => 'Uji Android',
            'terakhir_dipakai_at' => now(),
            'kedaluwarsa_at' => now()->addDays(SiswaApiToken::UMUR_HARI),
        ]);

        return $mentah;
    }
}
