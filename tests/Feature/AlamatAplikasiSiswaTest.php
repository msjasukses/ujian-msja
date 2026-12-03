<?php

namespace Tests\Feature;

use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alamat aplikasi ujian untuk aplikasi ponsel siswa diisi admin di menu
 * Pengaturan, bukan lagi lewat UJIAN_URL di .env portal. Portal membaca
 * kunci `alamat_aplikasi_siswa` langsung dari tabel pengaturan ini.
 */
class AlamatAplikasiSiswaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::create([
            'name' => 'Admin Uji', 'email' => 'alamat@ujian.test', 'password' => 'rahasia123',
            'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]));
    }

    public function test_halaman_pengaturan_menawarkan_alamat_halaman_ini(): void
    {
        $this->get('/pengaturan')
            ->assertOk()
            ->assertSee('Alamat Aplikasi Ujian untuk Aplikasi Siswa')
            ->assertSee(rtrim(url('/'), '/'));
    }

    public function test_admin_menyimpan_alamat_tanpa_garis_miring_di_ujung(): void
    {
        $this->put('/pengaturan/alamat-aplikasi', ['alamat_aplikasi' => ' https://172.16.100.20/ujian-msja/ '])
            ->assertRedirect('/pengaturan')
            ->assertSessionHas('success');

        // Kunci inilah yang dibaca portal — mengganti namanya memutus portal.
        $this->assertDatabaseHas('pengaturan', [
            'kunci' => 'alamat_aplikasi_siswa',
            'nilai' => 'https://172.16.100.20/ujian-msja',
        ]);
        $this->assertSame('alamat_aplikasi_siswa', Pengaturan::ALAMAT_APLIKASI_SISWA);
    }

    public function test_alamat_tanpa_skema_ditolak(): void
    {
        $this->put('/pengaturan/alamat-aplikasi', ['alamat_aplikasi' => '172.16.100.20/ujian-msja'])
            ->assertSessionHasErrors('alamat_aplikasi');

        $this->assertNull(Pengaturan::ambil(Pengaturan::ALAMAT_APLIKASI_SISWA));
    }

    public function test_alamat_online_dan_lokal_disimpan_berdampingan(): void
    {
        $this->put('/pengaturan/alamat-aplikasi', [
            'alamat_aplikasi' => 'https://cbt.sekolah.sch.id/',
            'alamat_aplikasi_lokal' => 'https://172.16.100.20/ujian-msja',
        ])->assertRedirect('/pengaturan')->assertSessionHas('success');

        // Dua kunci inilah yang dibaca portal.
        $this->assertSame('https://cbt.sekolah.sch.id', Pengaturan::ambil('alamat_aplikasi_siswa'));
        $this->assertSame('https://172.16.100.20/ujian-msja', Pengaturan::ambil('alamat_aplikasi_siswa_lokal'));
    }

    public function test_dikosongkan_kembali_ke_env_portal(): void
    {
        Pengaturan::simpan(Pengaturan::ALAMAT_APLIKASI_SISWA, 'https://172.16.100.20/ujian-msja');

        $this->put('/pengaturan/alamat-aplikasi', ['alamat_aplikasi' => ''])
            ->assertRedirect('/pengaturan');

        $this->assertNull(Pengaturan::ambil(Pengaturan::ALAMAT_APLIKASI_SISWA));
    }

    public function test_tamu_tidak_bisa_mengubah_alamat(): void
    {
        auth('web')->logout();

        $this->put('/pengaturan/alamat-aplikasi', ['alamat_aplikasi' => 'https://jahat.test'])
            ->assertRedirect();

        $this->assertNull(Pengaturan::ambil(Pengaturan::ALAMAT_APLIKASI_SISWA));
    }
}
