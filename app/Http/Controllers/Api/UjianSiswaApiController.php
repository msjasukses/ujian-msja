<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Models\Ujian;
use App\Models\UjianLog;
use App\Models\UjianPeserta;
use App\Services\PengawasanUjianService;
use App\Services\PengerjaanUjianService;
use App\Support\ApiSiswa;
use App\Support\JaringanUjian;
use App\Support\Pengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ruang ujian peserta versi aplikasi ponsel.
 *
 * Kembaran dari Siswa\UjianSiswaController, dan sengaja tetap setipis itu:
 * seluruh aturan pengerjaan — boleh mulai atau tidak, pengacakan, koreksi,
 * penguncian karena pelanggaran — tinggal di service yang sama. Yang berbeda
 * hanya pembungkusnya: di sini JSON, di sana halaman Blade. Dengan begitu
 * siswa yang memakai aplikasi dan yang memakai peramban tidak pernah
 * tunduk pada dua aturan yang berbeda.
 */
class UjianSiswaApiController extends Controller
{
    public function __construct(
        protected PengerjaanUjianService $pengerjaan,
        protected PengawasanUjianService $pengawasan,
    ) {}

    /** Daftar ujian milik peserta: yang sedang berlangsung dan selebihnya. */
    public function index()
    {
        $peserta = UjianPeserta::with(['ujian.mataPelajaran'])
            ->where('siswa_id', Pengguna::siswaId())
            ->whereHas('ujian', fn ($q) => $q->whereIn('status', [Ujian::AKTIF, Ujian::SELESAI]))
            ->get()
            ->sortByDesc(fn ($p) => $p->ujian->waktu_mulai)
            ->values();

        // Jendela per peserta, mengikuti tambahan waktu dari pengawas.
        $berlangsung = $peserta->filter(fn ($p) => $p->jendelaTerbuka()
            && $p->status !== UjianPeserta::SELESAI);

        return response()->json([
            'siswa' => ApiSiswa::siswa(Pengguna::siswa()),
            'berlangsung' => $berlangsung->map(fn ($p) => ApiSiswa::ujianRingkas($p))->values(),
            'lainnya' => $peserta->reject(fn ($p) => $berlangsung->contains($p))
                ->map(fn ($p) => ApiSiswa::ujianRingkas($p))->values(),
        ]);
    }

    /** Rincian sebelum masuk lembar: jumlah butir, perlu token atau tidak. */
    public function show(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        $peserta->load('ujian.paketSoal', 'ujian.mataPelajaran');

        return response()->json(ApiSiswa::ujianRingkas($peserta) + [
            'jumlah_butir' => $peserta->ujian->paketSoal->detail()->count(),
            'pengawasan' => $this->pengawasan->keadaan($peserta),
        ]);
    }

    public function mulai(Request $request, UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        if ($peserta->status === UjianPeserta::SELESAI) {
            return response()->json(['pesan' => 'Anda sudah menyelesaikan ujian ini.'], 409);
        }

        try {
            $this->pengerjaan->mulai($peserta, $request->input('token'));
        } catch (\RuntimeException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        return response()->json(ApiSiswa::ujianRingkas($peserta->refresh()));
    }

    /**
     * Lembar pengerjaan: seluruh butir sekaligus.
     *
     * Dikirim sekali jalan, bukan sebutir demi sebutir. Jaringan sekolah
     * kerap putus-nyambung di tengah ujian, dan lembar yang sudah berada di
     * tangan aplikasi tetap bisa dikerjakan sementara pengiriman jawabannya
     * menyusul.
     */
    public function lembar(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        if ($peserta->status === UjianPeserta::SELESAI) {
            return response()->json(['pesan' => 'Ujian sudah dikumpulkan.', 'selesai' => true], 409);
        }

        if ($peserta->status !== UjianPeserta::MULAI) {
            return response()->json(['pesan' => 'Ujian belum dimulai.'], 409);
        }

        // Blokir pengawas: soal tidak dikirim sama sekali.
        if ($peserta->diblokir()) {
            return response()->json(['pesan' => $peserta->pesanBlokir(), 'diblokir' => true], 423);
        }

        // Waktu habis sementara aplikasi tertutup — kumpulkan otomatis,
        // persis seperti yang dilakukan lembar ujian di peramban.
        if ($peserta->sisaWaktuDetik() <= 0) {
            $this->pengerjaan->selesaikan($peserta, 'auto_selesai');

            return response()->json([
                'pesan' => 'Waktu ujian sudah habis, lembar jawaban Anda dikumpulkan otomatis.',
                'selesai' => true,
            ], 409);
        }

        // Dijaga juga di sini, bukan hanya saat "Mulai": lembar yang dimulai
        // di sekolah tidak boleh dilanjutkan dari HP cloud.
        if (! JaringanUjian::diizinkan()) {
            return response()->json(['pesan' => JaringanUjian::PESAN], 403);
        }

        $jawaban = $peserta->jawaban()->with('soal')->get();

        return response()->json([
            'peserta' => ApiSiswa::ujianRingkas($peserta),
            'sisa_detik' => $peserta->sisaWaktuDetik(),
            'pengawasan' => $this->pengawasan->keadaan($peserta),
            'butir' => $jawaban->map(fn ($j) => ApiSiswa::butir($j))->values(),
        ]);
    }

    /** Simpan jawaban satu butir. */
    public function jawaban(Request $request, UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        $request->validate([
            'soal_id' => 'required|integer',
            'ragu' => 'nullable|boolean',
        ]);

        if ($peserta->diblokir()) {
            return response()->json([
                'ok' => false,
                'diblokir' => true,
                'pesan' => $peserta->pesanBlokir(),
                'sisa_detik' => $peserta->sisaWaktuDetik(),
            ], 423);
        }

        // Lembar yang terkunci tetap menerima hitung mundur, tetapi tidak
        // menerima jawaban baru.
        if ($peserta->dikunci_at) {
            return response()->json([
                'ok' => false,
                'terkunci' => true,
                'pesan' => 'Lembar jawaban Anda dikunci. Panggil pengawas ruang.',
                'sisa_detik' => $peserta->sisaWaktuDetik(),
            ], 423);
        }

        $tersimpan = $this->pengerjaan->simpanJawaban(
            $peserta,
            (int) $request->input('soal_id'),
            $request->input('jawaban'),
            $request->boolean('ragu')
        );

        if (! $tersimpan) {
            return response()->json([
                'ok' => false,
                'pesan' => 'Sesi ujian sudah berakhir.',
                'sisa_detik' => 0,
            ], 409);
        }

        // Cukup kolom isinya: "terisi" hanya membaca isi jawabannya. Memuat soal
        // beserta seluruh teks dan opsinya di sini membuat setiap satu klik
        // jawaban membaca ulang seluruh paket soal peserta dari database.
        $terisi = $peserta->jawaban()->get(['id', 'soal_id', 'jawaban'])->filter(fn ($j) => $j->terisi);

        return response()->json([
            'ok' => true,
            'sisa_detik' => $peserta->sisaWaktuDetik(),
            'terjawab' => $terisi->count(),
            'soal_terjawab' => $terisi->pluck('soal_id')->values(),
        ]);
    }

    /**
     * Denyut dari aplikasi: satu permintaan yang menjawab tiga pertanyaan
     * sekaligus — berapa sisa waktunya, apakah lembarnya terkunci, dan apakah
     * pengawas sudah menutup sesinya dari jauh.
     */
    public function denyut(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        return response()->json([
            'status' => $peserta->status,
            // Sudah termasuk tambahan waktu dari pengawas; aplikasi cukup
            // menimpa hitung mundurnya dengan angka ini tiap denyut.
            'sisa_detik' => $peserta->sisaWaktuDetik(),
            'tambahan_menit' => (int) $peserta->tambahan_menit,
            // Ikut dikirim di denyut supaya aplikasi tidak perlu menghitung
            // ambangnya sendiri: tombol "Selesai" cukup mengikuti kabar ini.
            'boleh_kumpul' => $peserta->bolehKumpulkan(),
            'detik_tunggu_kumpul' => $peserta->detikMenungguKumpul(),
            // Diblokir pengawas: aplikasi menutup lembar dan menampilkan pesannya.
            'diblokir' => $peserta->diblokir(),
            'pesan_blokir' => $peserta->diblokir() ? $peserta->pesanBlokir() : null,
            // Tanpa pencarian log: aplikasi ponsel tidak memakai "terakhir",
            // dan denyut inilah permintaan terbanyak selama ujian.
            'pengawasan' => $this->pengawasan->keadaan($peserta, rinci: false),
        ]);
    }

    /**
     * Hasil pemeriksaan perangkat oleh aplikasi, sebelum ujian dimulai.
     *
     * Aplikasi hanya melapor bila ada yang janggal. Keputusan menolaknya ada
     * di sini supaya admin bisa melonggarkannya tanpa APK baru.
     */
    public function perangkat(Request $request, UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        $data = $request->validate([
            'virtual' => 'required|boolean',
            'temuan' => 'nullable|string|max:1000',
        ]);

        $virtual = $request->boolean('virtual');
        $event = $virtual ? 'perangkat_virtual' : 'perangkat_dicurigai';

        // Tombol "Mulai" yang ditekan berulang cukup tercatat sekali.
        $sudah = UjianLog::where('ujian_peserta_id', $peserta->id)
            ->where('event', $event)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->exists();

        if (! $sudah) {
            UjianLog::catat($peserta->ujian_id, $peserta->id, $event,
                Str::limit((string) ($data['temuan'] ?? ''), 240));
        }

        return response()->json([
            'tolak' => $virtual && Pengaturan::ambil(Pengaturan::HP_CLOUD, 'tolak') !== 'catat',
        ]);
    }

    /** Catat peserta meninggalkan layar ujian. */
    public function keluar(Request $request, UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        if ($peserta->status === UjianPeserta::MULAI) {
            UjianLog::catat($peserta->ujian_id, $peserta->id, 'keluar_halaman',
                $request->input('keterangan'));
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Terima laporan pelanggaran dari aplikasi.
     *
     * Pengenalannya terjadi di perangkat, tetapi hitungan dan penguncian
     * dikerjakan di sini — angka yang dikirim aplikasi tidak pernah dipercaya
     * sebagai jumlah, hanya sebagai kabar bahwa satu kejadian baru terjadi.
     */
    public function pelanggaran(Request $request, UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        $request->validate([
            'jenis' => 'required|string|in:'.implode(',', UjianLog::PELANGGARAN),
            'keterangan' => 'nullable|string|max:255',
            // Kiriman ulang dari antrean aplikasi, bukan kejadian baru.
            // Aplikasi lama tidak pernah mengirimnya, jadi nilainya opsional.
            'ulang' => 'sometimes|boolean',
        ]);

        // 'dikunci' hanya boleh lahir dari service, bukan dari kiriman klien.
        // Begitu pula temuan perangkat: jalurnya sendiri, lihat perangkat().
        abort_if(in_array($request->input('jenis'), ['dikunci', 'perangkat_virtual'], true), 422, 'Jenis pelanggaran tidak dikenal.');

        return response()->json($this->pengawasan->catat(
            $peserta,
            $request->input('jenis'),
            $request->input('keterangan'),
            $request->boolean('ulang'),
        ));
    }

    public function pengawasan(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        return response()->json($this->pengawasan->keadaan($peserta));
    }

    public function selesai(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        try {
            $this->pengerjaan->selesaikanOlehSiswa($peserta);
        } catch (\RuntimeException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        return response()->json(ApiSiswa::ujianRingkas($peserta->refresh()));
    }

    public function hasil(UjianPeserta $peserta)
    {
        $this->pastikanMilikSiswa($peserta);

        if ($peserta->status !== UjianPeserta::SELESAI) {
            return response()->json(['pesan' => 'Ujian ini belum dikumpulkan.'], 409);
        }

        $peserta->load('ujian.mataPelajaran', 'siswa');

        // Pembahasan hanya dibuka bila guru mengizinkan hasil ditampilkan dan
        // jendela waktu ujian sudah lewat, agar tidak bocor ke peserta lain.
        $bolehPembahasan = $peserta->ujian->tampilkan_hasil && $peserta->ujian->sudah_lewat;

        // Nilai disembunyikan guru: yang dikirim hanya bukti lembarnya sudah
        // terkumpul. Rekap benar/salah, skor, dan benar-salah per butir ikut
        // ditahan — dari situ nilainya bisa dihitung sendiri.
        if (! $peserta->ujian->tampilkan_hasil) {
            return response()->json(ApiSiswa::ujianRingkas($peserta) + [
                'waktu_mulai' => $peserta->waktu_mulai?->toIso8601String(),
                'waktu_selesai' => $peserta->waktu_selesai?->toIso8601String(),
                'jumlah_butir' => $peserta->jawaban()->count(),
                'boleh_lihat_pembahasan' => false,
                'butir' => [],
            ]);
        }

        return response()->json(ApiSiswa::ujianRingkas($peserta) + [
            'skor_objektif' => (float) $peserta->skor_objektif,
            'skor_essay' => (float) $peserta->skor_essay,
            'jumlah_benar' => (int) $peserta->jumlah_benar,
            'jumlah_salah' => (int) $peserta->jumlah_salah,
            'jumlah_kosong' => (int) $peserta->jumlah_kosong,
            'essay_dinilai' => (bool) $peserta->essay_dinilai,
            'waktu_mulai' => $peserta->waktu_mulai?->toIso8601String(),
            'waktu_selesai' => $peserta->waktu_selesai?->toIso8601String(),
            'boleh_lihat_pembahasan' => $bolehPembahasan,
            'butir' => $peserta->jawaban()->with('soal')->get()
                ->map(fn ($j) => ApiSiswa::butirHasil($j, $bolehPembahasan))->values(),
        ]);
    }

    protected function pastikanMilikSiswa(UjianPeserta $peserta): void
    {
        abort_unless($peserta->siswa_id === Pengguna::siswaId(), 403, 'Ini bukan lembar ujian Anda.');
    }
}
