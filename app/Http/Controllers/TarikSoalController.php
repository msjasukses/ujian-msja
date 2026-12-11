<?php

namespace App\Http\Controllers;

use App\Models\TarikSoal;
use App\Services\TarikSoal\GagalTarik;
use App\Services\TarikSoal\TarikSoalService;
use App\Support\Referensi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tarik bank soal dari aplikasi CBT lain (khusus admin).
 *
 * Alurnya: masukkan alamat + akun sumber → pilih mapel & pemetaan → soal
 * ditarik bertahap lewat permintaan AJAX ke langkah(). Lihat
 * App\Services\TarikSoal\TarikSoalService.
 */
class TarikSoalController extends Controller
{
    /** Banyak soal yang ditarik per permintaan langkah(). */
    protected const PER_LANGKAH = 8;

    public function __construct(protected TarikSoalService $tarik) {}

    public function index()
    {
        return view('soal.tarik.index', [
            'riwayat' => TarikSoal::with('user')->latest()->limit(20)->get(),
            'peran' => TarikSoalService::peran(),
            'platform' => TarikSoalService::platformDidukung(),
        ]);
    }

    /** Langkah 1 — login ke sumber. */
    public function hubungkan(Request $r)
    {
        $data = $r->validate([
            'url' => 'required|string|max:255',
            'peran' => ['required', Rule::in(array_keys(TarikSoalService::peran()))],
            'username' => 'required|string|max:150',
            'password' => 'required|string|max:255',
            'berwenang' => 'accepted',
        ], [
            'berwenang.accepted' => 'Centang pernyataan bahwa Anda berwenang mengambil soal dari aplikasi tersebut.',
        ], [
            'url' => 'Alamat aplikasi', 'peran' => 'Login sebagai',
        ]);

        $this->panjangkanWaktu();

        try {
            $sesi = $this->tarik->hubungkan($data['url'], $data['peran'], $data['username'], $data['password'], Auth::id());
        } catch (GagalTarik $e) {
            return back()->withInput($r->except('password'))->with('error', $e->getMessage());
        }

        return redirect()->route('soal.tarik.show', $sesi)
            ->with('success', 'Terhubung ke '.($sesi->nama_sumber ?: $sesi->host).'. Pilih mata pelajaran yang akan ditarik.');
    }

    /** Hubungkan ulang sesi yang login-nya kedaluwarsa, tanpa kehilangan posisi. */
    public function hubungkanUlang(Request $r, TarikSoal $tarik)
    {
        $data = $r->validate([
            'peran' => ['required', Rule::in(array_keys(TarikSoalService::peran()))],
            'username' => 'required|string|max:150',
            'password' => 'required|string|max:255',
        ]);

        $this->panjangkanWaktu();

        try {
            $this->tarik->hubungkan($tarik->url_sumber, $data['peran'], $data['username'], $data['password'], Auth::id(), $tarik);
        } catch (GagalTarik $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('soal.tarik.show', $tarik)->with('success', 'Terhubung kembali. Penarikan bisa dilanjutkan.');
    }

    /** Langkah 2 (pengaturan) atau 3 (kemajuan), tergantung status sesi. */
    public function show(TarikSoal $tarik)
    {
        return view('soal.tarik.show', [
            'sesi' => $tarik,
            'mapelLokal' => Referensi::mapel(),
            'tingkatLokal' => Referensi::tingkat(),
            'tebakan' => $this->tebakPemetaan($tarik->mapel_sumber ?? []),
            'peran' => TarikSoalService::peran(),
            'menyusun' => TarikSoalService::sedangMenyusun($tarik),
        ]);
    }

    public function mulai(Request $r, TarikSoal $tarik)
    {
        $idSumber = array_column($tarik->mapel_sumber ?? [], 'id');

        $data = $r->validate([
            'mapel' => 'required|array|min:1',
            'mapel.*' => ['string', Rule::in($idSumber)],
            'pemetaan' => 'array',
            'pemetaan.*' => ['nullable', 'integer', Rule::in(Referensi::mapel()->pluck('id')->all())],
            'tingkat' => 'array',
            'tingkat.*' => 'integer|between:1,12',
            'isian' => 'required|in:essay,lewati',
            'aktif' => 'boolean',
            'timpa' => 'boolean',
        ], [], ['mapel' => 'Mata pelajaran']);

        if ($tarik->status === TarikSoal::BERJALAN) {
            return back()->with('error', 'Penarikan sedang berjalan.');
        }

        if (! $tarik->cookie) {
            return back()->with('error', 'Sesi login ke sumber sudah berakhir. Hubungkan ulang terlebih dahulu.');
        }

        $this->tarik->mulai($tarik, [
            'mapel' => $data['mapel'],
            'pemetaan_mapel' => array_map(fn ($v) => $v ? (int) $v : null, array_intersect_key($data['pemetaan'] ?? [], array_flip($data['mapel']))),
            'tingkat' => array_values(array_map('strval', $data['tingkat'] ?? [])),
            'isian' => $data['isian'],
            'aktif' => (bool) ($data['aktif'] ?? false),
            'timpa' => (bool) ($data['timpa'] ?? false),
        ]);

        return redirect()->route('soal.tarik.show', $tarik);
    }

    /** Langkah 3 — dipanggil berulang oleh halaman kemajuan (AJAX). */
    public function langkah(TarikSoal $tarik)
    {
        $this->panjangkanWaktu();

        // Dua tab yang membuka sesi yang sama tidak boleh menarik bersamaan.
        $kunci = Cache::lock('tarik-soal:'.$tarik->id, 120);

        if (! $kunci->get()) {
            return response()->json($this->ringkasan($tarik->fresh()) + ['sibuk' => true]);
        }

        try {
            $this->tarik->langkah($tarik, self::PER_LANGKAH);
        } catch (GagalTarik $e) {
            return response()->json($this->ringkasan($tarik->fresh()) + ['pesan' => $e->getMessage()], $e->sesiHabis() ? 409 : 422);
        } finally {
            $kunci->release();
        }

        return response()->json($this->ringkasan($tarik->fresh()));
    }

    /** Hentikan penarikan yang sedang berjalan; bisa dilanjutkan lagi. */
    public function jeda(TarikSoal $tarik)
    {
        if ($tarik->status === TarikSoal::BERJALAN) {
            $tarik->update(['status' => TarikSoal::TERHUBUNG]);
        }

        return redirect()->route('soal.tarik.show', $tarik)->with('success', 'Penarikan dihentikan sementara.');
    }

    public function lanjutkan(TarikSoal $tarik)
    {
        if ($tarik->status === TarikSoal::TERHUBUNG && $tarik->pengaturan) {
            $tarik->update(['status' => TarikSoal::BERJALAN]);
        }

        return redirect()->route('soal.tarik.show', $tarik);
    }

    public function destroy(TarikSoal $tarik)
    {
        $tarik->delete();

        return redirect()->route('soal.tarik.index')
            ->with('success', 'Riwayat penarikan dihapus. Soal yang sudah ditarik tetap ada di bank soal.');
    }

    // =====================================================================

    /** @return array<string, mixed> */
    protected function ringkasan(TarikSoal $sesi): array
    {
        return [
            'status' => $sesi->status,
            'menyusun' => TarikSoalService::sedangMenyusun($sesi),
            'mapel_sisa' => count($sesi->pengaturan['mapel_antre'] ?? []),
            'posisi' => $sesi->posisi,
            'total' => $sesi->jumlah_antrean,
            'persen' => $sesi->persen,
            'baru' => $sesi->jumlah_baru,
            'diperbarui' => $sesi->jumlah_diperbarui,
            'dilewati' => $sesi->jumlah_dilewati,
            'galat' => array_slice($sesi->galat ?? [], -20),
            'jumlah_galat' => count($sesi->galat ?? []),
        ];
    }

    /**
     * Tebak mapel lokal untuk tiap mapel sumber berdasarkan namanya.
     *
     * @param  array<int, array{id: string, nama: string}>  $mapelSumber
     * @return array<string, int|null>
     */
    protected function tebakPemetaan(array $mapelSumber): array
    {
        $normal = fn (string $s) => (string) preg_replace(
            '/\b(dan|serta)\b|[^a-z]/',
            '',
            Str::lower(Str::ascii($s))
        );

        $lokal = Referensi::mapel()->mapWithKeys(fn ($m) => [$m->id => $normal($m->nama_mapel)])->all();
        $tebakan = [];

        foreach ($mapelSumber as $m) {
            $nama = $normal($m['nama']);
            $pilih = array_search($nama, $lokal, true) ?: null;

            if (! $pilih && $nama !== '') {
                foreach ($lokal as $id => $n) {
                    if ($n !== '' && (str_contains($nama, $n) || str_contains($n, $nama))) {
                        $pilih = $id;
                        break;
                    }
                }
            }

            $tebakan[$m['id']] = $pilih;
        }

        return $tebakan;
    }

    protected function panjangkanWaktu(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
    }
}
