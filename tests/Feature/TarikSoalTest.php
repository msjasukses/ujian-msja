<?php

namespace Tests\Feature;

use App\Models\Soal;
use App\Models\TarikSoal;
use App\Models\Topik;
use App\Models\User;
use App\Services\TarikSoal\GagalTarik;
use App\Services\TarikSoal\PengamanUrl;
use App\Support\Referensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Tests\TestCase;

/**
 * Tarik soal dari aplikasi CBT lain — driver CyberEdu (Humam Studio).
 *
 * Aplikasi sumber ditiru dengan Http::fake: halaman login, daftar bank soal,
 * dan halaman edit per soal disusun persis seperti aslinya, termasuk
 * x-data="bankSoalForm({...})" yang ditulis lewat Js::from().
 */
class TarikSoalTest extends TestCase
{
    use RefreshDatabase;

    protected const DASAR = 'http://10.9.8.7/cbt';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.tarik_soal.izinkan_lokal' => true, 'services.tarik_soal.jeda_ms' => 0]);
        Storage::fake('public');

        $this->actingAs(User::create([
            'name' => 'Admin Uji', 'email' => 'tarik@ujian.test', 'password' => 'rahasia123',
            'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]));
    }

    public function test_tarik_soal_dari_awal_sampai_selesai(): void
    {
        $mapelLokal = Referensi::mapel()->first(fn ($m) => stripos($m->nama_mapel, 'matematika') !== false);
        $tingkat7 = Referensi::tingkat()->firstWhere('nomor', 7);

        if (! $mapelLokal || ! $tingkat7) {
            $this->markTestSkipped('Datacenter perlu mapel Matematika dan tingkat 7.');
        }

        $this->palsukanSumber();

        // Langkah 1 — hubungkan.
        $this->post('/soal/tarik', [
            'url' => self::DASAR.'/login',
            'peran' => 'admin',
            'username' => 'admin',
            'password' => 'rahasia',
            'berwenang' => '1',
        ])->assertRedirect();

        $sesi = TarikSoal::firstOrFail();
        $this->assertSame('cyberedu', $sesi->platform);
        $this->assertSame(self::DASAR, $sesi->url_sumber);
        $this->assertSame('SMP Contoh', $sesi->nama_sumber);
        $this->assertSame([['id' => '1', 'nama' => 'Matematika', 'jumlah' => 6]], $sesi->mapel_sumber);
        $this->assertNotEmpty($sesi->cookie);

        // Halaman pengaturan menebak mapel lokal dari namanya.
        $this->get("/soal/tarik/{$sesi->id}")
            ->assertOk()
            ->assertSee('value="'.$mapelLokal->id.'" selected', false);

        // Langkah 2 — mulai.
        $this->post("/soal/tarik/{$sesi->id}/mulai", [
            'mapel' => ['1'],
            'pemetaan' => ['1' => $mapelLokal->id],
            'isian' => 'essay',
            'aktif' => '1',
            'timpa' => '1',
        ])->assertRedirect();

        // Langkah 3 — langkah berulang sampai selesai.
        $this->jalankanSampaiSelesai($sesi);

        $sesi->refresh();
        $this->assertSame(TarikSoal::SELESAI, $sesi->status);
        $this->assertSame(6, $sesi->jumlah_baru);
        $this->assertSame(0, $sesi->jumlah_dilewati, implode("\n", $sesi->galat ?? []));
        $this->assertNull($sesi->cookie, 'cookie sesi sumber dihapus setelah selesai');

        $kode = fn (int $id) => $sesi->awalan_kode.'-'.$id;

        // PG: opsi kosong dibuang, kunci indeks 2 → huruf C, gaya Word dibuang,
        // gambar diunduh ke penyimpanan sendiri.
        $pg = Soal::where('kode_soal', $kode(101))->firstOrFail();
        $this->assertSame(Soal::PG, $pg->jenis);
        $this->assertCount(4, $pg->opsi);
        $this->assertSame(['C'], $pg->kunci);
        $this->assertSame($mapelLokal->id, $pg->mata_pelajaran_id);
        $this->assertSame($tingkat7->id, $pg->tingkat_kelas_id);
        $this->assertSame('C2', $pg->level_kognitif);
        $this->assertSame('sedang', $pg->tingkat_kesukaran);
        $this->assertStringNotContainsString('mso-', $pg->pertanyaan);
        $this->assertStringNotContainsString('font-family', $pg->pertanyaan);
        $this->assertStringContainsString('Hasil dari 8 + 15', $pg->pertanyaan);
        $this->assertMatchesRegularExpression('#src="/storage/soal/[0-9a-f]{2}/[0-9a-f]{40}\.png"#', $pg->pertanyaan);
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $this->srcGambar($pg->pertanyaan)), '/'));

        $topik = Topik::findOrFail($pg->topik_id);
        $this->assertSame('MTK-7-ATS Ganjil-26', $topik->nama_topik);
        $this->assertSame(Topik::SUMBER_TARIK, $topik->sumber);

        // PG kompleks.
        $pgk = Soal::where('kode_soal', $kode(102))->firstOrFail();
        $this->assertSame(Soal::PG_KOMPLEKS, $pgk->jenis);
        $this->assertSame(['A', 'C'], $pgk->kunci);

        // Benar / salah.
        $bs = Soal::where('kode_soal', $kode(103))->firstOrFail();
        $this->assertSame(Soal::BENAR_SALAH, $bs->jenis);
        $this->assertSame(['benar'], $bs->kunci);
        $this->assertNull($bs->opsi);

        // Penjodohan.
        $jodoh = Soal::where('kode_soal', $kode(104))->firstOrFail();
        $this->assertSame(Soal::PENJODOHAN, $jodoh->jenis);
        $this->assertSame(['1' => 'A', '2' => 'B'], $jodoh->kunci);
        $this->assertSame('Tokyo', $jodoh->opsi['kanan'][0]['text']);

        // Fill the blank → essay.
        $isian = Soal::where('kode_soal', $kode(105))->firstOrFail();
        $this->assertSame(Soal::ESSAY, $isian->jenis);
        $this->assertSame('Jakarta', $isian->kunci['jawaban']);
        $this->assertSame(['Jakarta'], $isian->kunci['kata_kunci']);

        // Rumus LaTeX diurai.
        $rumus = Soal::where('kode_soal', $kode(106))->firstOrFail();
        $this->assertStringNotContainsString('\frac', $rumus->pertanyaan);
        $this->assertStringContainsString('pecahan', $rumus->pertanyaan);

        // Hasilnya bisa ditampilkan di bank soal.
        $this->get('/soal/'.$pg->id)->assertOk();

        // Penarikan ulang memperbarui, tidak menggandakan.
        $this->post("/soal/tarik/{$sesi->id}/hubungkan-ulang", [
            'peran' => 'admin', 'username' => 'admin', 'password' => 'rahasia',
        ])->assertRedirect();
        $this->post("/soal/tarik/{$sesi->id}/mulai", [
            'mapel' => ['1'], 'pemetaan' => ['1' => $mapelLokal->id], 'isian' => 'lewati', 'aktif' => '1', 'timpa' => '1',
        ]);
        $this->jalankanSampaiSelesai($sesi);

        $sesi->refresh();
        $this->assertSame(0, $sesi->jumlah_baru);
        $this->assertSame(5, $sesi->jumlah_diperbarui);
        $this->assertSame(1, $sesi->jumlah_dilewati, 'soal isian dilewati sesuai pengaturan');
        $this->assertSame(6, Soal::where('kode_soal', 'like', $sesi->awalan_kode.'-%')->count());
    }

    public function test_login_ditolak_menampilkan_pesan(): void
    {
        $this->palsukanSumber(loginBerhasil: false);

        $this->from('/soal/tarik')->post('/soal/tarik', [
            'url' => self::DASAR, 'peran' => 'admin', 'username' => 'x', 'password' => 'salah', 'berwenang' => '1',
        ])->assertRedirect('/soal/tarik')->assertSessionHas('error');

        $this->assertSame(0, TarikSoal::count());
    }

    public function test_wajib_menyatakan_berwenang(): void
    {
        $this->post('/soal/tarik', [
            'url' => self::DASAR, 'peran' => 'admin', 'username' => 'x', 'password' => 'y',
        ])->assertSessionHasErrors('berwenang');
    }

    public function test_alamat_jaringan_internal_ditolak(): void
    {
        config(['services.tarik_soal.izinkan_lokal' => false]);

        foreach (['http://127.0.0.1/cbt', 'http://192.168.1.10', 'http://169.254.169.254/latest'] as $alamat) {
            try {
                PengamanUrl::opsiKoneksi($alamat);
                $this->fail("{$alamat} seharusnya ditolak");
            } catch (GagalTarik $e) {
                $this->assertStringContainsString('jaringan lokal', $e->getMessage());
            }
        }

        $this->expectException(GagalTarik::class);
        PengamanUrl::rapikan('ftp://contoh.id/cbt');
    }

    public function test_platform_tak_dikenal_ditolak(): void
    {
        Http::fake(['*' => Http::response('<html><form><input name="email"></form></html>')]);

        $this->from('/soal/tarik')->post('/soal/tarik', [
            'url' => self::DASAR, 'peran' => 'admin', 'username' => 'x', 'password' => 'y', 'berwenang' => '1',
        ])->assertSessionHas('error', fn ($p) => str_contains($p, 'belum dikenali'));
    }

    // =====================================================================

    protected function jalankanSampaiSelesai(TarikSoal $sesi): void
    {
        for ($i = 0; $i < 20 && $sesi->refresh()->status === TarikSoal::BERJALAN; $i++) {
            $this->postJson("/soal/tarik/{$sesi->id}/langkah")->assertOk();
        }
    }

    protected function srcGambar(string $html): string
    {
        preg_match('#src="([^"]+)"#', $html, $m);

        return $m[1] ?? '';
    }

    /** Tiru aplikasi CyberEdu lengkap dengan enam butir soal. */
    protected function palsukanSumber(bool $loginBerhasil = true): void
    {
        $soal = $this->contohSoal();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        Http::fake(function (Request $r) use ($soal, $png, $loginBerhasil) {
            $jalur = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            if ($jalur === '/cbt/login' && $r->method() === 'GET') {
                return Http::response($this->halamanLogin());
            }

            if ($jalur === '/cbt/login' && $r->method() === 'POST') {
                return Http::response('', 302, [
                    'Location' => self::DASAR.($loginBerhasil ? '/dashboard' : '/login'),
                    'Set-Cookie' => 'sesi_cbt=abc123; path=/; httponly',
                ]);
            }

            if ($jalur === '/cbt/bank-soal') {
                $halaman = (int) ($q['page'] ?? 1);
                $ids = array_keys($soal);
                // 4 butir per halaman → 2 halaman, halaman 3 kosong.
                $potong = array_slice($ids, ($halaman - 1) * 4, 4);

                return Http::response($this->halamanDaftar($potong, count($ids)));
            }

            if (preg_match('#^/cbt/bank-soal/(\d+)/edit$#', $jalur, $m)) {
                return Http::response($this->halamanEdit($soal[(int) $m[1]]));
            }

            if ($jalur === '/cbt/storage/soal/grafik.png') {
                return Http::response($png, 200, ['Content-Type' => 'image/png']);
            }

            return Http::response('tidak ada', 404);
        });
    }

    /** @return array<int, array<string, mixed>> */
    protected function contohSoal(): array
    {
        $word = fn (string $t) => '<p class="MsoNormal" style="font-size: 12.0pt; font-family: \'Times New Roman\'; mso-fareast-font-family: Calibri;"><span lang="IN" style="mso-ansi-language: IN">'.$t.'</span></p>';

        return [
            101 => [
                'type' => 1, 'question' => $word('Hasil dari 8 + 15 x 2 - 5 adalah ...').'<p><img src="/cbt/storage/soal/grafik.png" width="200"></p>',
                'options' => [$word('41'), $word('39'), $word('33'), $word('23'), ''], 'pgCorrect' => '2', 'level' => 'C2',
            ],
            102 => [
                'type' => 2, 'question' => 'Manakah bilangan prima?', 'options' => ['2', '4', '7', '9', ''], 'pgkCorrect' => [0, 2],
            ],
            103 => ['type' => 5, 'question' => 'Air mendidih pada 100 °C.', 'bsAnswer' => 'B'],
            104 => [
                'type' => 4, 'question' => 'Jodohkan negara dengan ibu kotanya!',
                'matchRows' => [['left' => 'Jepang', 'right' => 'Tokyo'], ['left' => 'Korea', 'right' => 'Seoul']],
            ],
            105 => ['type' => 3, 'question' => 'Ibu kota negara Indonesia adalah ___', 'answer' => 'Jakarta'],
            106 => [
                'type' => 1, 'question' => '<p>Hasil dari \(\frac{1}{2}\) + \(\frac{1}{4}\) adalah ...</p>',
                'options' => ['3/4', '2/6', '1/8', '', ''], 'pgCorrect' => '0',
            ],
        ];
    }

    protected function halamanLogin(): string
    {
        return '<html><head><title>Login · SMP Contoh</title></head><body>'
            .'<form method="POST" action="'.self::DASAR.'/login" x-data="{ role: \'admin\' }">'
            .'<input type="hidden" name="_token" value="tok123"><input type="hidden" name="role" :value="role">'
            .'<input type="text" name="username"><input type="password" name="password"></form>'
            .'<div>© 2026 SMP Contoh — Powered by Humam Studio</div></body></html>';
    }

    /** @param  array<int, int>  $ids */
    protected function halamanDaftar(array $ids, int $total): string
    {
        $kartu = '';
        foreach ($ids as $id) {
            $kartu .= '<div class="card card-pad flex items-start"><input type="checkbox" value="'.$id.'">'
                .'<div><span class="badge-info">Pilihan Ganda</span><span class="badge-muted">Matematika</span>'
                .'<span class="badge-warning"> Sedang </span></div>'
                .'<a href="'.self::DASAR.'/bank-soal/'.$id.'/edit">Edit</a></div>';
        }

        return '<html><head><title>Bank Soal · SMP Contoh</title></head><body><main>'
            .'<form><select name="mapel"><option value="">Semua mapel</option><option value="1">Matematika</option></select></form>'
            .$kartu
            .($ids ? '<nav>Showing 1 to '.count($ids).' of '.$total.' results</nav>' : '')
            .'</main></body></html>';
    }

    /** @param  array<string, mixed>  $s */
    protected function halamanEdit(array $s): string
    {
        // Di sumber, daftar seluruh topik ikut ditulis di tiap halaman edit
        // — belasan KB. Ditiru sebesar itu, karena pola pengurai yang tidak
        // efisien baru gagal pada ukuran ini.
        $topics = [];
        for ($i = 1; $i <= 200; $i++) {
            $topics[] = ['id' => 1000 + $i, 'topic' => "ASAS GANJIL / Bab {$i} \"Kutip\" O'Neil", 'tingkat' => 9, 'mapel' => 7];
        }
        $topics[] = ['id' => 147, 'topic' => 'MTK-7-ATS Ganjil-26', 'tingkat' => 7, 'mapel' => 1];
        $typesMap = ['1' => 'pg', '2' => 'pgk', '3' => 'fill-blank', '4' => 'penjodohan', '5' => 'benar-salah', '6' => 'benar-salah-kompleks', '7' => 'esai'];

        // Ditulis persis seperti Blade sumber: Js::from() untuk larik/objek.
        $xdata = "bankSoalForm({\n"
            .'  typesMap: '.Js::from($typesMap).",\n"
            .'  currentType: '.$s['type'].",\n"
            ."  pgCorrect: '".($s['pgCorrect'] ?? '0')."',\n"
            .'  pgkCorrect: '.Js::from($s['pgkCorrect'] ?? []).",\n"
            ."  pgCount: 5,\n"
            ."  bsAnswer: '".($s['bsAnswer'] ?? 'S')."',\n"
            .'  bskRows: '.Js::from([['text' => '', 'key' => '']]).",\n"
            .'  matchRows: '.Js::from($s['matchRows'] ?? [['left' => '', 'right' => '']]).",\n"
            ."  matchMax: 10,\n"
            ."  tingkat: '7',\n"
            ."  topicId: '147',\n"
            .'  topics: '.Js::from($topics).",\n"
            ."  mapelId: '1',\n"
            ."  tingkatByMapel: null,\n"
            .'})';

        $opsi = '';
        foreach (($s['options'] ?? ['', '', '', '', '']) as $i => $o) {
            $opsi .= '<input type="radio" name="correct" value="'.$i.'"><textarea name="options['.$i.']">'.e($o).'</textarea>';
        }

        $level = '';
        foreach (['C1', 'C2', 'C3'] as $c) {
            $level .= '<option value="'.$c.'"'.(($s['level'] ?? null) === $c ? ' selected' : '').'>'.$c.'</option>';
        }

        return '<html><head><title>Edit Soal · SMP Contoh</title></head><body>'
            .'<form method="POST" action="'.self::DASAR.'/bank-soal/1" x-data="'.e($xdata).'">'
            .'<input type="hidden" name="_method" value="PUT">'
            .'<input type="text" name="title" value="Judul">'
            .'<textarea name="question">'.e($s['question']).'</textarea>'
            .$opsi
            .'<input type="text" name="correct_answer_text" value="'.e($s['answer'] ?? '').'">'
            .'<textarea name="correct_answer_text"></textarea>'
            .'<textarea name="tujuan_pembelajaran"></textarea><textarea name="indikator"></textarea>'
            .'<select name="level_kognitif"><option value="">— Pilih —</option>'.$level.'</select>'
            .'</form></body></html>';
    }
}
