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
 * Tambahan waktu dari pengawas (ujian_peserta.tambahan_menit).
 *
 * Ujian uji dibuat dengan jendela sepanjang durasinya — keadaan paling umum
 * di sekolah — supaya terbukti tambahan ikut memperpanjang jam tutup bagi
 * peserta, bukan hanya durasinya.
 */
class TambahWaktuUjianTest extends TestCase
{
    use RefreshDatabase;

    protected const DURASI_MENIT = 60;

    protected Siswa $siswa;

    protected Ujian $ujian;

    protected UjianPeserta $peserta;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfSecond());

        $siswa = Siswa::first();

        if (! $siswa) {
            $this->markTestSkipped('Database datacenter belum berisi data siswa.');
        }

        $this->siswa = $siswa;

        $paket = PaketSoal::create(['kode_paket' => 'TW-1', 'nama_paket' => 'Paket', 'is_aktif' => true]);
        $soal = Soal::create([
            'jenis' => Soal::PG, 'pertanyaan' => 'Ibu kota Jabar?', 'bobot' => 1,
            'opsi' => [['key' => 'A', 'text' => 'Bandung'], ['key' => 'B', 'text' => 'Serang']],
            'kunci' => ['A'],
        ]);
        PaketSoalDetail::create([
            'paket_soal_id' => $paket->id, 'soal_id' => $soal->id, 'nomor_urut' => 1, 'bobot' => 1,
        ]);

        $this->ujian = Ujian::create([
            'kode_ujian' => 'TW', 'nama_ujian' => 'Ujian Tambah Waktu',
            'paket_soal_id' => $paket->id,
            'waktu_mulai' => now(), 'waktu_selesai' => now()->addMinutes(self::DURASI_MENIT),
            'durasi_menit' => self::DURASI_MENIT, 'kkm' => 75, 'status' => Ujian::AKTIF,
        ]);

        $this->peserta = UjianPeserta::create([
            'ujian_id' => $this->ujian->id, 'siswa_id' => $this->siswa->id,
            'nomor_peserta' => '001', 'status' => UjianPeserta::TERDAFTAR,
        ]);

        $this->admin = User::create([
            'name' => 'Pengawas Tambah', 'email' => 'pengawas-tambah@ujian.test',
            'password' => 'rahasia123', 'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]);

        $this->actingAs($this->siswa, 'siswa')
            ->post(route('siswa.ujian.mulai', $this->peserta))
            ->assertRedirect(route('siswa.ujian.kerjakan', $this->peserta));
    }

    public function test_tambah_waktu_satu_siswa_memperpanjang_sisa_dan_jam_tutup(): void
    {
        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.tambah-waktu', [$this->ujian, $this->peserta]), [
                'menit' => 10, 'alasan' => 'Laptop mati',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $p = $this->peserta->fresh();
        $this->assertSame(10, $p->tambahan_menit);
        $this->assertSame((self::DURASI_MENIT + 10) * 60, $p->sisaWaktuDetik());

        // Jejak mencatat siapa yang menambah dan alasannya.
        $log = UjianLog::where('ujian_peserta_id', $p->id)->where('event', 'tambah_waktu')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Pengawas Tambah', $log->keterangan);
        $this->assertStringContainsString('Laptop mati', $log->keterangan);

        // Lewat jam tutup jadwal, siswa ini masih boleh menyimpan jawaban.
        $this->travel(self::DURASI_MENIT + 5)->minutes();
        $soalId = $p->jawaban()->value('soal_id');

        $this->actingAs($this->siswa, 'siswa')
            ->postJson(route('siswa.ujian.simpan', $p), ['soal_id' => $soalId, 'jawaban' => 'A'])
            ->assertOk()
            ->assertJsonPath('sisa_detik', 5 * 60);

        // Denyut lembar ujian membawa sisa waktu terbaru.
        $this->actingAs($this->siswa, 'siswa')
            ->getJson(route('siswa.ujian.pengawasan', $p))
            ->assertOk()
            ->assertJsonPath('sisa_detik', 5 * 60)
            ->assertJsonPath('tambahan_menit', 10);

        // Monitoring tidak menutupnya otomatis selama tambahannya belum habis.
        $this->actingAs($this->admin, 'web')->get(route('monitoring.data', $this->ujian))->assertOk();
        $this->assertSame(UjianPeserta::MULAI, $p->fresh()->status);

        // Setelah tambahan habis, lembar ditutup seperti biasa.
        $this->travel(6)->minutes();
        $this->actingAs($this->admin, 'web')->get(route('monitoring.data', $this->ujian))->assertOk();
        $this->assertSame(UjianPeserta::SELESAI, $p->fresh()->status);
    }

    public function test_tambah_waktu_semua_peserta_dan_api_ikut_menyesuaikan(): void
    {
        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.tambah-waktu-semua', $this->ujian), [
                'menit' => 15, 'sasaran' => 'sedang',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(15, $this->peserta->fresh()->tambahan_menit);

        $mentah = SiswaApiToken::acak();
        SiswaApiToken::create([
            'siswa_id' => $this->siswa->id,
            'token' => SiswaApiToken::sidik($mentah),
            'perangkat' => 'Uji Android',
            'terakhir_dipakai_at' => now(),
            'kedaluwarsa_at' => now()->addDays(SiswaApiToken::UMUR_HARI),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$mentah)
            ->getJson("/api/v1/ujian/{$this->peserta->id}/denyut")
            ->assertOk()
            ->assertJsonPath('sisa_detik', (self::DURASI_MENIT + 15) * 60)
            ->assertJsonPath('tambahan_menit', 15);
    }

    public function test_peserta_selesai_tidak_bisa_ditambah_waktunya(): void
    {
        $this->peserta->update(['status' => UjianPeserta::SELESAI]);

        $this->actingAs($this->admin, 'web')
            ->post(route('monitoring.tambah-waktu', [$this->ujian, $this->peserta]), ['menit' => 10])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, $this->peserta->fresh()->tambahan_menit);
    }
}
