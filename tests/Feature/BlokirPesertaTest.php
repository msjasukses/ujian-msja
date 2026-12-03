<?php

namespace Tests\Feature;

use App\Models\PaketSoal;
use App\Models\PaketSoalDetail;
use App\Models\Siswa;
use App\Models\SiswaApiToken;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianLog;
use App\Models\UjianPeserta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Blokir peserta oleh pengawas (ujian_peserta.diblokir_at): siswa yang
 * diblokir tidak bisa memulai, melanjutkan, menyimpan, atau mengumpulkan —
 * baik lewat peramban maupun aplikasi — sampai blokirnya dibuka.
 */
class BlokirPesertaTest extends TestCase
{
    use RefreshDatabase;

    protected Siswa $siswa;

    protected Ujian $ujian;

    protected UjianPeserta $peserta;

    protected User $admin;

    protected int $soalId;

    protected function setUp(): void
    {
        parent::setUp();

        $siswa = Siswa::first();

        if (! $siswa) {
            $this->markTestSkipped('Database datacenter belum berisi data siswa.');
        }

        $this->siswa = $siswa;

        $paket = PaketSoal::create(['kode_paket' => 'BL-1', 'nama_paket' => 'Paket', 'is_aktif' => true]);
        $soal = Soal::create([
            'jenis' => Soal::PG, 'pertanyaan' => 'Ibu kota Jabar?', 'bobot' => 1,
            'opsi' => [['key' => 'A', 'text' => 'Bandung'], ['key' => 'B', 'text' => 'Serang']],
            'kunci' => ['A'],
        ]);
        $this->soalId = $soal->id;
        PaketSoalDetail::create([
            'paket_soal_id' => $paket->id, 'soal_id' => $soal->id, 'nomor_urut' => 1, 'bobot' => 1,
        ]);

        $this->ujian = Ujian::create([
            'kode_ujian' => 'BL', 'nama_ujian' => 'Ujian Blokir',
            'paket_soal_id' => $paket->id,
            'waktu_mulai' => now()->subMinute(), 'waktu_selesai' => now()->addMinutes(60),
            'durasi_menit' => 60, 'kkm' => 75, 'status' => Ujian::AKTIF,
        ]);

        $this->peserta = UjianPeserta::create([
            'ujian_id' => $this->ujian->id, 'siswa_id' => $this->siswa->id,
            'nomor_peserta' => '001', 'status' => UjianPeserta::TERDAFTAR,
        ]);

        $this->admin = User::create([
            'name' => 'Pengawas Blokir', 'email' => 'pengawas-blokir@ujian.test',
            'password' => 'rahasia123', 'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]);
    }

    protected function mulai(): void
    {
        $this->actingAs($this->siswa, 'siswa')
            ->post(route('siswa.ujian.mulai', $this->peserta))
            ->assertRedirect(route('siswa.ujian.kerjakan', $this->peserta));
    }

    protected function blokir(string $alasan = 'Menyontek'): void
    {
        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.blokir', [$this->ujian, $this->peserta]), ['alasan' => $alasan])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_siswa_yang_sedang_mengerjakan_diblokir_tidak_bisa_lanjut(): void
    {
        $this->mulai();
        $this->blokir();

        $p = $this->peserta->fresh();
        $this->assertNotNull($p->diblokir_at);
        $this->assertSame('Menyontek', $p->alasan_blokir);
        $this->assertTrue(UjianLog::where('ujian_peserta_id', $p->id)->where('event', 'diblokir')->exists());

        $siswa = $this->actingAs($this->siswa, 'siswa');

        // Denyut memberi tahu lembar ujian.
        $siswa->getJson(route('siswa.ujian.pengawasan', $p))
            ->assertOk()
            ->assertJsonPath('diblokir', true);

        // Lembar tidak bisa dibuka lagi.
        $siswa->get(route('siswa.ujian.kerjakan', $p))
            ->assertRedirect(route('siswa.ujian.index'))
            ->assertSessionHas('error');

        $siswa->get(route('siswa.ujian.konfirmasi', $p))
            ->assertRedirect(route('siswa.ujian.index'));

        // Jawaban ditolak.
        $siswa->postJson(route('siswa.ujian.simpan', $p), ['soal_id' => $this->soalId, 'jawaban' => 'A'])
            ->assertStatus(423)
            ->assertJsonPath('diblokir', true);

        // Tidak bisa mengumpulkan sendiri.
        $siswa->post(route('siswa.ujian.selesai', $p))->assertSessionHas('error');
        $this->assertSame(UjianPeserta::MULAI, $p->fresh()->status);

        // Tidak bisa "melanjutkan" lewat tombol mulai.
        $siswa->post(route('siswa.ujian.mulai', $p))
            ->assertRedirect(route('siswa.ujian.index'))
            ->assertSessionHas('error');
    }

    public function test_siswa_belum_mulai_yang_diblokir_tidak_bisa_memulai(): void
    {
        $this->blokir();

        $this->actingAs($this->siswa, 'siswa')
            ->post(route('siswa.ujian.mulai', $this->peserta))
            ->assertRedirect(route('siswa.ujian.index'))
            ->assertSessionHas('error');

        $this->assertSame(UjianPeserta::TERDAFTAR, $this->peserta->fresh()->status);
    }

    public function test_buka_blokir_mengizinkan_siswa_melanjutkan(): void
    {
        $this->mulai();
        $this->blokir();

        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.buka-blokir', [$this->ujian, $this->peserta]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $p = $this->peserta->fresh();
        $this->assertNull($p->diblokir_at);
        $this->assertNull($p->alasan_blokir);

        $this->actingAs($this->siswa, 'siswa')
            ->postJson(route('siswa.ujian.simpan', $p), ['soal_id' => $this->soalId, 'jawaban' => 'A'])
            ->assertOk();

        $this->actingAs($this->siswa, 'siswa')
            ->get(route('siswa.ujian.kerjakan', $p))
            ->assertOk();
    }

    public function test_api_menolak_peserta_yang_diblokir(): void
    {
        $this->mulai();
        $this->blokir();

        $mentah = SiswaApiToken::acak();
        SiswaApiToken::create([
            'siswa_id' => $this->siswa->id,
            'token' => SiswaApiToken::sidik($mentah),
            'perangkat' => 'Uji Android',
            'terakhir_dipakai_at' => now(),
            'kedaluwarsa_at' => now()->addDays(SiswaApiToken::UMUR_HARI),
        ]);

        $api = $this->withHeader('Authorization', 'Bearer '.$mentah);
        $id = $this->peserta->id;

        $api->getJson("/api/v1/ujian/{$id}/denyut")->assertOk()->assertJsonPath('diblokir', true);
        $api->getJson("/api/v1/ujian/{$id}/lembar")->assertStatus(423);
        $api->postJson("/api/v1/ujian/{$id}/jawaban", ['soal_id' => $this->soalId, 'jawaban' => 'A'])
            ->assertStatus(423);
        $api->postJson("/api/v1/ujian/{$id}/mulai")->assertStatus(422);
        $api->postJson("/api/v1/ujian/{$id}/selesai")->assertStatus(422);
    }

    public function test_monitoring_menampilkan_status_blokir(): void
    {
        $this->mulai();
        $this->blokir('Bawa catatan');

        $this->actingAs($this->admin, 'web')
            ->getJson(route('monitoring.data', $this->ujian))
            ->assertOk()
            ->assertJsonPath('ringkasan.diblokir', 1)
            ->assertJsonPath('peserta.0.diblokir', true)
            ->assertJsonPath('peserta.0.alasan_blokir', 'Bawa catatan');

        $this->actingAs($this->admin, 'web')
            ->get(route('monitoring.show', $this->ujian))
            ->assertOk()
            ->assertSee('Diblokir');
    }

    public function test_peserta_selesai_tidak_bisa_diblokir(): void
    {
        $this->peserta->update(['status' => UjianPeserta::SELESAI]);

        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.blokir', [$this->ujian, $this->peserta]))
            ->assertSessionHas('error');

        $this->assertNull($this->peserta->fresh()->diblokir_at);
    }
}
