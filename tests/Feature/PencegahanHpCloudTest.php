<?php

namespace Tests\Feature;

use App\Models\PaketSoal;
use App\Models\Pengaturan;
use App\Models\Siswa;
use App\Models\SiswaApiToken;
use App\Models\Ujian;
use App\Models\UjianLog;
use App\Models\UjianPeserta;
use App\Models\User;
use App\Support\JaringanUjian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ujian tidak bisa dikerjakan dari HP cloud (Redfinger dan sejenisnya). */
class PencegahanHpCloudTest extends TestCase
{
    use RefreshDatabase;

    private UjianPeserta $peserta;

    private array $kepala;

    protected function setUp(): void
    {
        parent::setUp();

        $siswa = Siswa::first();
        if (! $siswa) {
            $this->markTestSkipped('Database datacenter belum berisi data siswa.');
        }

        $paket = PaketSoal::create(['kode_paket' => 'HPC-1', 'nama_paket' => 'Paket', 'is_aktif' => true]);
        $ujian = Ujian::create([
            'kode_ujian' => 'HPC', 'nama_ujian' => 'Ujian', 'paket_soal_id' => $paket->id,
            'waktu_mulai' => now()->subMinutes(5), 'waktu_selesai' => now()->addHour(),
            'durasi_menit' => 60, 'kkm' => 75, 'status' => Ujian::AKTIF,
        ]);
        $this->peserta = UjianPeserta::create([
            'ujian_id' => $ujian->id, 'siswa_id' => $siswa->id,
            'nomor_peserta' => '001', 'status' => UjianPeserta::TERDAFTAR,
        ]);

        $mentah = SiswaApiToken::acak();
        SiswaApiToken::create([
            'siswa_id' => $siswa->id, 'token' => SiswaApiToken::sidik($mentah), 'perangkat' => 'Uji',
            'terakhir_dipakai_at' => now(), 'kedaluwarsa_at' => now()->addDay(),
        ]);
        $this->kepala = ['Authorization' => 'Bearer '.$mentah];
    }

    private function dari(string $ip, string $metode, string $aksi, array $isi = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->json($metode, "/api/v1/ujian/{$this->peserta->id}/{$aksi}", $isi, $this->kepala);
    }

    public function test_tanpa_daftar_jaringan_ujian_terbuka_dari_mana_saja(): void
    {
        $this->dari('47.88.1.2', 'POST', 'mulai')->assertOk();
    }

    public function test_dari_luar_jaringan_sekolah_tidak_bisa_memulai(): void
    {
        Pengaturan::simpan(Pengaturan::JARINGAN_UJIAN, "172.16.0.0/12\n103.10.20.30");

        $this->dari('47.88.1.2', 'POST', 'mulai')->assertStatus(422)->assertJsonPath('pesan', JaringanUjian::PESAN);
        $this->assertSame(UjianPeserta::TERDAFTAR, $this->peserta->fresh()->status);
        $this->assertDatabaseHas('ujian_log', ['event' => 'tolak_jaringan', 'ip_address' => '47.88.1.2']);

        $this->dari('172.16.5.9', 'POST', 'mulai')->assertOk();
    }

    public function test_lembar_yang_sudah_mulai_tidak_bisa_dipindah_ke_luar(): void
    {
        Pengaturan::simpan(Pengaturan::JARINGAN_UJIAN, '172.16.0.0/12');
        $this->dari('172.16.5.9', 'POST', 'mulai')->assertOk();

        $this->dari('47.88.1.2', 'GET', 'lembar')->assertStatus(403);
        $this->dari('172.16.5.9', 'GET', 'lembar')->assertOk();
        // Wi-Fi putus di tengah ujian: denyut lewat data seluler tetap jalan.
        $this->dari('47.88.1.2', 'GET', 'denyut')->assertOk();
    }

    public function test_hp_cloud_ditolak_dan_tercatat_sekali(): void
    {
        $isi = ['virtual' => true, 'temuan' => 'sentuhan bukan dari layar'];
        $this->dari('172.16.5.9', 'POST', 'perangkat', $isi)->assertOk()->assertJsonPath('tolak', true);
        $this->dari('172.16.5.9', 'POST', 'perangkat', $isi)->assertOk();

        $this->assertSame(1, UjianLog::where('event', 'perangkat_virtual')->count());
    }

    public function test_admin_bisa_mengizinkan_hp_yang_salah_dikenali(): void
    {
        Pengaturan::simpan(Pengaturan::HP_CLOUD, 'catat');

        $this->dari('172.16.5.9', 'POST', 'perangkat', ['virtual' => true])->assertJsonPath('tolak', false);
        $this->assertDatabaseHas('ujian_log', ['event' => 'perangkat_virtual']);
    }

    public function test_perangkat_mencurigakan_dicatat_tanpa_ditolak(): void
    {
        $this->dari('172.16.5.9', 'POST', 'perangkat', ['virtual' => false])->assertJsonPath('tolak', false);
        $this->assertDatabaseHas('ujian_log', ['event' => 'perangkat_dicurigai']);
    }

    public function test_admin_menyimpan_jaringan_dan_yang_keliru_ditolak(): void
    {
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => 'hpc@ujian.test', 'password' => 'rahasia123',
            'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]));

        $this->get('/pengaturan')->assertOk()->assertSee('Pencegahan HP Cloud');

        foreach (['sekolah', '172.16.0.0/40', '0.0.0.0/0'] as $salah) {
            $this->put('/pengaturan/keamanan-ujian', ['hp_cloud' => 'tolak', 'jaringan_ujian' => $salah])
                ->assertSessionHasErrors('jaringan_ujian');
        }

        $this->put('/pengaturan/keamanan-ujian', ['hp_cloud' => 'catat', 'jaringan_ujian' => "172.16.0.0/12\r\n103.10.20.30 "])
            ->assertSessionHasNoErrors();
        $this->assertSame(['172.16.0.0/12', '103.10.20.30'], JaringanUjian::daftar());
    }
}
