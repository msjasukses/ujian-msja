<?php

namespace App\Services\TarikSoal;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Driver aplikasi "CBT Modern" buatan Humam Studio (dipakai di
 * *.cyberedugarage.id, mis. SMP Negeri 40 Jakarta).
 *
 * Aplikasinya Laravel + Alpine.js. Yang dibaca:
 *  - /login                     form biasa: _token, role, username, password
 *  - /bank-soal?mapel=&page=    daftar soal 15 per halaman (ID + tingkat kesukaran)
 *  - /bank-soal/{id}/edit       data lengkap satu soal. Sebagian besar isinya
 *                               (jenis, kunci PG, pasangan penjodohan, mapel,
 *                               tingkat, topik) tidak ada di atribut form,
 *                               melainkan di argumen x-data="bankSoalForm({...})"
 *                               yang ditulis lewat Js::from() — dibaca dari sana.
 */
class CyberEduSumber implements SumberCbt
{
    /** Pemetaan slug jenis di sumber ke jenis netral. */
    protected const JENIS = [
        'pg' => 'pg',
        'pgk' => 'pg_kompleks',
        'fill-blank' => 'isian',
        'penjodohan' => 'penjodohan',
        'benar-salah' => 'benar_salah',
        'benar-salah-kompleks' => 'benar_salah_kompleks',
        'esai' => 'essay',
    ];

    /** Batas halaman daftar yang ditelusuri per mapel (15 soal/halaman). */
    protected const MAKS_HALAMAN = 500;

    protected CookieJar $jar;

    /** @var array<string, mixed> */
    protected array $opsiKoneksi;

    /**
     * @param  string  $dasar  alamat dasar aplikasi, mis. https://x.cyberedugarage.id/cbt
     * @param  array<int, array<string, mixed>>  $cookie
     */
    public function __construct(protected string $dasar, array $cookie = [])
    {
        $this->dasar = rtrim($dasar, '/');
        $this->jar = new CookieJar(false, $cookie);
        $this->opsiKoneksi = PengamanUrl::opsiKoneksi($this->dasar);
    }

    public static function kode(): string
    {
        return 'cyberedu';
    }

    public static function nama(): string
    {
        return 'CBT Modern (Humam Studio / CyberEdu)';
    }

    public static function kenali(string $htmlLogin): bool
    {
        $punyaForm = str_contains($htmlLogin, 'name="role"')
            && str_contains($htmlLogin, 'name="username"')
            && str_contains($htmlLogin, 'name="_token"');

        return $punyaForm && (
            stripos($htmlLogin, 'Humam Studio') !== false
            || stripos($htmlLogin, 'cyberedugarage') !== false
            || stripos($htmlLogin, 'platform CBT Modern') !== false
        );
    }

    public static function peran(): array
    {
        return ['admin' => 'Admin', 'guru' => 'Guru'];
    }

    /**
     * Alamat dasar dari alamat apa pun yang ditempel admin — halaman login,
     * dashboard, atau bank soal.
     */
    public static function alamatDasar(string $alamat): string
    {
        return (string) preg_replace(
            '#/(login|logout|dashboard|bank-soal|topik|tes|hasil|setting|profil)(/.*)?$#i',
            '',
            rtrim($alamat, '/')
        );
    }

    // =====================================================================

    public function login(string $peran, string $username, string $password): void
    {
        $halaman = $this->get('/login');
        $token = $this->xpath($halaman->body())->evaluate('string(//input[@name="_token"]/@value)');

        if ($token === '') {
            throw new GagalTarik('Halaman login sumber tidak memuat token CSRF; format halamannya mungkin sudah berubah.');
        }

        $jawab = $this->klien()
            ->withOptions(['allow_redirects' => false])
            ->asForm()
            ->withHeaders(['Referer' => $this->dasar.'/login'])
            ->post($this->dasar.'/login', [
                '_token' => $token,
                'role' => $peran,
                'username' => $username,
                'password' => $password,
            ]);

        $tujuan = (string) $jawab->header('Location');

        if (! $jawab->redirect() || preg_match('#/login/?$#', parse_url($tujuan, PHP_URL_PATH) ?? '')) {
            throw new GagalTarik('Login ke aplikasi sumber ditolak. Periksa peran, username, dan password.');
        }

        // Pastikan akun ini memang bisa membuka bank soal (akun siswa, atau
        // guru tanpa akses, akan dialihkan / ditolak).
        $bank = $this->get('/bank-soal');

        if (! str_contains($bank->body(), 'name="mapel"')) {
            throw new GagalTarik('Login berhasil, tetapi akun ini tidak bisa membuka Bank Soal di aplikasi sumber. Gunakan akun Admin atau Guru.');
        }
    }

    public function namaSumber(): ?string
    {
        $html = $this->get('/bank-soal')->body();
        $judul = trim($this->xpath($html)->evaluate('string(//title)'));

        // "Bank Soal · SMP Negeri 40 Jakarta"
        $bagian = preg_split('/\s+[·|\-]\s+/u', $judul);

        return $bagian ? trim((string) end($bagian)) ?: null : null;
    }

    public function daftarMapel(): array
    {
        $xp = $this->xpath($this->get('/bank-soal')->body());
        $mapel = [];

        foreach ($xp->query('//select[@name="mapel"]/option') as $opsi) {
            /** @var DOMElement $opsi */
            $id = trim($opsi->getAttribute('value'));

            if ($id === '') {
                continue;
            }

            $mapel[] = [
                'id' => $id,
                'nama' => trim($opsi->textContent),
                'jumlah' => $this->jumlahSoal($id),
            ];
            $this->jeda();
        }

        return $mapel;
    }

    public function daftarSoal(string $mapelId, array $tingkat = []): array
    {
        $hasil = [];

        foreach ($tingkat === [] ? [''] : $tingkat as $t) {
            for ($hal = 1; $hal <= self::MAKS_HALAMAN; $hal++) {
                $html = $this->get('/bank-soal', array_filter([
                    'mapel' => $mapelId,
                    'tingkat' => $t,
                    'page' => $hal,
                ]))->body();

                $baru = 0;

                foreach ($this->kartuSoal($html) as $id => $kesukaran) {
                    if (! isset($hasil[$id])) {
                        $hasil[$id] = ['id' => (string) $id, 'kesukaran' => $kesukaran];
                        $baru++;
                    }
                }

                // Halaman sesudah yang terakhir menampilkan daftar kosong —
                // atau, pada sebagian versi, mengulang halaman terakhir.
                if ($baru === 0) {
                    break;
                }

                $this->jeda();
            }
        }

        return array_values($hasil);
    }

    public function ambilSoal(string $id): array
    {
        $html = $this->get('/bank-soal/'.rawurlencode($id).'/edit')->body();
        $xp = $this->xpath($html);

        $form = $xp->query('//form[.//*[@name="question"]]')->item(0);
        $xdata = (string) $xp->evaluate('string(//*[@x-data][contains(@x-data, "bankSoalForm")]/@x-data)');

        if (! $form instanceof DOMElement || $xdata === '') {
            throw new GagalTarik("Halaman soal #{$id} tidak berisi formulir soal yang dikenali.");
        }

        $data = $this->uraiXData($xdata);
        $nilai = fn (string $nama, ?string $tag = null) => $this->nilaiField($xp, $form, $nama, $tag);

        $typesMap = (array) ($data['typesMap'] ?? []);
        $slug = $typesMap[(string) ($data['currentType'] ?? '')] ?? 'pg';
        $jenis = self::JENIS[$slug] ?? null;

        if ($jenis === null) {
            throw new GagalTarik("Jenis soal \"{$slug}\" pada soal #{$id} belum dikenali.");
        }

        $butir = [
            'ref_id' => (string) $id,
            'judul' => $nilai('title'),
            'jenis' => $jenis,
            'pertanyaan' => $nilai('question', 'textarea'),
            'mapel_id' => (string) ($data['mapelId'] ?? ''),
            'tingkat' => (string) ($data['tingkat'] ?? ''),
            'topik' => $this->topik($data),
            'level_kognitif' => $this->terpilih($xp, $form, 'level_kognitif'),
            'tujuan_pembelajaran' => $nilai('tujuan_pembelajaran', 'textarea'),
            'indikator' => $nilai('indikator', 'textarea'),
        ];

        switch ($jenis) {
            case 'pg':
            case 'pg_kompleks':
                $opsi = [];
                for ($i = 0; $i < max(2, (int) ($data['pgCount'] ?? 5)); $i++) {
                    $opsi[$i] = $nilai("options[{$i}]", 'textarea');
                }
                $butir['opsi'] = $opsi;
                $butir['kunci'] = $jenis === 'pg'
                    ? (($data['pgCorrect'] ?? '') === '' ? [] : [(int) $data['pgCorrect']])
                    : array_map('intval', (array) ($data['pgkCorrect'] ?? []));
                break;

            case 'benar_salah':
                $butir['bs'] = strtoupper((string) ($data['bsAnswer'] ?? '')) === 'B' ? 'benar' : 'salah';
                break;

            case 'benar_salah_kompleks':
                $butir['pernyataan'] = array_values(array_filter(array_map(
                    fn ($b) => [trim((string) ($b['text'] ?? '')), $this->nilaiBs($b['key'] ?? '')],
                    (array) ($data['bskRows'] ?? [])
                ), fn ($b) => $b[0] !== ''));
                break;

            case 'penjodohan':
                $butir['pasangan'] = array_values(array_filter(array_map(
                    fn ($b) => [trim((string) ($b['left'] ?? '')), trim((string) ($b['right'] ?? ''))],
                    (array) ($data['matchRows'] ?? [])
                ), fn ($b) => $b[0] !== '' && $b[1] !== ''));
                break;

            case 'isian':
                $butir['jawaban'] = $nilai('correct_answer_text', 'input');
                break;

            case 'essay':
                $butir['jawaban'] = $nilai('correct_answer_text', 'textarea');
                break;
        }

        return $butir;
    }

    public function unduh(string $alamat): ?string
    {
        $alamat = $this->alamatAbsolut($alamat);

        // Hanya berkas dari host sumber yang sama — alamat gambar di dalam
        // soal tidak boleh dipakai untuk menjangkau host lain.
        if ($alamat === null || ! PengamanUrl::hostSama($alamat, $this->dasar)) {
            return null;
        }

        try {
            $jawab = $this->klien()->timeout(30)->get($alamat);
        } catch (ConnectionException) {
            return null;
        }

        return $jawab->successful() ? $jawab->body() : null;
    }

    public function alamatAbsolut(string $alamat): ?string
    {
        $alamat = trim(html_entity_decode($alamat, ENT_QUOTES | ENT_HTML5));

        if ($alamat === '' || str_starts_with($alamat, 'data:')) {
            return null;
        }

        if (preg_match('#^https?://#i', $alamat)) {
            return $alamat;
        }

        $bagian = parse_url($this->dasar);
        $asal = $bagian['scheme'].'://'.$bagian['host'].(isset($bagian['port']) ? ':'.$bagian['port'] : '');

        if (str_starts_with($alamat, '//')) {
            return $bagian['scheme'].':'.$alamat;
        }

        if (str_starts_with($alamat, '/')) {
            return $asal.$alamat;
        }

        return $this->dasar.'/'.ltrim($alamat, './');
    }

    public function cookie(): array
    {
        return $this->jar->toArray();
    }

    // =====================================================================

    protected function klien(): PendingRequest
    {
        return Http::withOptions($this->opsiKoneksi + ['cookies' => $this->jar])
            ->withUserAgent('Mozilla/5.0 (compatible; TarikSoalCBT/1.0)')
            ->timeout(25)
            ->connectTimeout(10);
    }

    /** @param  array<string, mixed>  $query */
    protected function get(string $jalur, array $query = []): Response
    {
        try {
            $jawab = $this->klien()->get($this->dasar.$jalur, $query);
        } catch (ConnectionException $e) {
            throw new GagalTarik('Aplikasi sumber tidak bisa dihubungi: '.$e->getMessage());
        }

        // Sesi yang berakhir dialihkan kembali ke halaman login.
        $akhir = (string) ($jawab->effectiveUri()?->getPath() ?? '');

        if ($jalur !== '/login' && preg_match('#/login/?$#', $akhir)) {
            throw GagalTarik::sesiBerakhir();
        }

        if ($jawab->status() === 419 || $jawab->status() === 401) {
            throw GagalTarik::sesiBerakhir();
        }

        if (! $jawab->successful()) {
            throw new GagalTarik("Aplikasi sumber menjawab HTTP {$jawab->status()} untuk {$jalur}.");
        }

        return $jawab;
    }

    protected function jumlahSoal(string $mapelId): ?int
    {
        $html = $this->get('/bank-soal', ['mapel' => $mapelId])->body();

        if (preg_match('/of\s+([\d.,]+)\s+results/i', strip_tags($html), $m)
            || preg_match('/dari\s+([\d.,]+)\s+(hasil|data|soal)/i', strip_tags($html), $m)) {
            return (int) str_replace(['.', ','], '', $m[1]);
        }

        // Kurang dari satu halaman: paginasi tidak ditampilkan.
        return count($this->kartuSoal($html));
    }

    /**
     * ID soal pada satu halaman daftar beserta tingkat kesukarannya.
     *
     * @return array<string, string|null>
     */
    protected function kartuSoal(string $html): array
    {
        $xp = $this->xpath($html);
        $hasil = [];

        foreach ($xp->query('//a[contains(@href, "/bank-soal/")][contains(@href, "/edit")]') as $a) {
            /** @var DOMElement $a */
            if (! preg_match('#/bank-soal/(\d+)/edit#', $a->getAttribute('href'), $m) || isset($hasil[$m[1]])) {
                continue;
            }

            $kartu = $xp->query('ancestor::div[contains(concat(" ", normalize-space(@class), " "), " card ")][1]', $a)->item(0);
            $kesukaran = null;

            if ($kartu) {
                foreach ($xp->query('.//span[starts-with(@class, "badge-")]', $kartu) as $lencana) {
                    $teks = strtolower(trim($lencana->textContent));
                    if (in_array($teks, ['mudah', 'sedang', 'sukar', 'sulit'], true)) {
                        $kesukaran = $teks === 'sulit' ? 'sukar' : $teks;
                        break;
                    }
                }
            }

            $hasil[$m[1]] = $kesukaran;
        }

        return $hasil;
    }

    /**
     * Urai argumen bankSoalForm({...}) pada x-data.
     *
     * Bentuknya objek JavaScript, bukan JSON: kuncinya tanpa tanda kutip,
     * nilainya berupa angka, string ber-kutip tunggal, [] / {}, atau
     * JSON.parse('...') hasil Js::from() Laravel. Isi JSON.parse('...')
     * adalah isi literal string JSON (kutip ganda sudah menjadi "),
     * jadi cukup dibungkus kutip ganda lalu di-json_decode dua kali.
     *
     * @return array<string, mixed>
     */
    protected function uraiXData(string $xdata): array
    {
        $hasil = [];
        // Kuantor possessive (*+, ++) wajib: daftar topik di sumber bisa
        // belasan KB, dan pola biasa (?:[^']|\\.)* kehabisan batas
        // backtracking PCRE di sana — preg_match_all lalu diam-diam berhenti,
        // sehingga topik dan mapel tidak terbaca.
        $pola = '/(\w+)\s*:\s*(JSON\.parse\(\'((?:[^\'\\\\]++|\\\\.)*+)\'\)|\'((?:[^\'\\\\]++|\\\\.)*+)\'|-?\d+(?:\.\d+)?|\[\]|\{\}|null|true|false)/';

        if (preg_match_all($pola, $xdata, $cocok, PREG_SET_ORDER) === false) {
            throw new GagalTarik('Data formulir soal di sumber gagal diurai ('.preg_last_error_msg().').');
        }

        foreach ($cocok as $c) {
            $kunci = $c[1];

            if (array_key_exists($kunci, $hasil)) {
                continue;   // ambil kemunculan pertama saja
            }

            $mentah = $c[2];

            if (str_starts_with($mentah, 'JSON.parse')) {
                $json = json_decode('"'.$c[3].'"');
                $hasil[$kunci] = is_string($json) ? json_decode($json, true) : null;
            } elseif (str_starts_with($mentah, "'")) {
                $hasil[$kunci] = stripcslashes($c[4] ?? '');
            } elseif ($mentah === '[]' || $mentah === '{}') {
                $hasil[$kunci] = [];
            } elseif ($mentah === 'null') {
                $hasil[$kunci] = null;
            } elseif ($mentah === 'true' || $mentah === 'false') {
                $hasil[$kunci] = $mentah === 'true';
            } else {
                $hasil[$kunci] = $mentah + 0;
            }
        }

        return $hasil;
    }

    /** @param  array<string, mixed>  $data */
    protected function topik(array $data): ?array
    {
        $id = (string) ($data['topicId'] ?? '');

        if ($id === '') {
            return null;
        }

        foreach ((array) ($data['topics'] ?? []) as $t) {
            if ((string) ($t['id'] ?? '') === $id) {
                return ['id' => $id, 'nama' => trim((string) ($t['topic'] ?? ''))];
            }
        }

        return ['id' => $id, 'nama' => 'Topik #'.$id];
    }

    protected function nilaiField(DOMXPath $xp, DOMElement $form, string $nama, ?string $tag = null): string
    {
        $tag ??= '*';
        $simpul = $xp->query(".//{$tag}[@name=\"{$nama}\"]", $form)->item(0);

        if (! $simpul instanceof DOMElement) {
            return '';
        }

        return trim($simpul->tagName === 'textarea' ? $simpul->textContent : $simpul->getAttribute('value'));
    }

    protected function terpilih(DOMXPath $xp, DOMElement $form, string $nama): ?string
    {
        $nilai = trim((string) $xp->evaluate("string(.//select[@name=\"{$nama}\"]/option[@selected]/@value)", $form));

        return $nilai === '' ? null : $nilai;
    }

    protected function nilaiBs(mixed $kunci): string
    {
        $k = strtolower(trim((string) $kunci));

        return in_array($k, ['b', 'benar', 'true', '1', 'ya'], true) ? 'benar' : 'salah';
    }

    protected function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $sebelumnya = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($sebelumnya);

        return new DOMXPath($dom);
    }

    protected function jeda(): void
    {
        $ms = (int) config('services.tarik_soal.jeda_ms', 300);

        if ($ms > 0 && ! app()->runningUnitTests()) {
            usleep($ms * 1000);
        }
    }
}
