<?php

namespace App\Http\Controllers\Laporan;

use App\Http\Controllers\Controller;
use App\Models\Sekolah;
use App\Models\TindakLanjut;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Models\UjianPeserta;
use App\Services\RegistrasiPesertaService;
use App\Support\ExcelExport;
use App\Support\Pengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Induk bersama sub menu Remidial dan Pengayaan. Keduanya berjalan atas
 * data yang sama — hasil ujian dibandingkan dengan KKM — hanya berbeda sisi:
 * remidial mengambil yang di bawah KKM, pengayaan yang sudah mencapai KKM.
 */
abstract class TindakLanjutController extends Controller
{
    /** TindakLanjut::REMIDIAL atau TindakLanjut::PENGAYAAN. */
    abstract protected function jenis(): string;

    /** Nama route dasar, mis. "laporan.remidial". */
    abstract protected function routeDasar(): string;

    /** Folder view, mis. "laporan.remidial". */
    abstract protected function folderView(): string;

    /** Peserta yang masuk kelompok ini. */
    abstract protected function memenuhiSyarat(UjianPeserta $peserta, float $kkm): bool;

    /** @return array<string, string> */
    abstract protected function daftarBentuk(): array;

    /**
     * Status lembar peserta yang dibaca. Remidial & pengayaan membaca yang
     * sudah selesai (punya nilai); susulan membaca yang belum mengerjakan.
     */
    protected function statusPeserta(): string
    {
        return UjianPeserta::SELESAI;
    }

    /** Apakah kelompok ini punya nilai ujian untuk dibandingkan dengan KKM. */
    protected function adaNilai(): bool
    {
        return $this->statusPeserta() === UjianPeserta::SELESAI;
    }

    public function index(Request $r)
    {
        $items = Ujian::query()
            ->bisaDilihatLaporan()
            ->with('mataPelajaran')
            ->withCount(['peserta as selesai_count' => fn ($q) => $q->where('status', UjianPeserta::SELESAI)])
            ->withCount(['peserta as belum_count' => fn ($q) => $q->where('status', UjianPeserta::TERDAFTAR)])
            ->when($r->q, fn ($q, $v) => $q->where('nama_ujian', 'like', "%{$v}%"))
            ->when($r->mata_pelajaran_id, fn ($q, $v) => $q->where('mata_pelajaran_id', $v))
            ->when($r->rombongan_belajar_id, fn ($q, $v) => $q->whereHas('kelas',
                fn ($k) => $k->where('rombongan_belajar_id', $v)))
            ->orderByDesc('waktu_mulai')
            ->paginate(20)
            ->withQueryString();

        return view($this->folderView().'.index', [
            'items' => $items,
            'jenis' => $this->jenis(),
            'routeDasar' => $this->routeDasar(),
        ]);
    }

    public function show(Request $r, Ujian $ujian)
    {
        return view($this->folderView().'.show', [
            'ujian' => $ujian->load('mataPelajaran'),
            'daftar' => $this->kandidat($ujian, $r->get('rombongan_belajar_id')),
            'bentuk' => $this->daftarBentuk(),
            'jenis' => $this->jenis(),
            'routeDasar' => $this->routeDasar(),
        ]);
    }

    /** Simpan rencana tindak lanjut untuk siswa-siswa yang dicentang. */
    public function simpan(Request $r, Ujian $ujian)
    {
        $r->validate([
            'pilih' => 'required|array|min:1',
            'pilih.*' => 'integer',
            'bentuk' => 'required|string|max:100',
            'tanggal' => 'nullable|date',
            'keterangan' => 'nullable|string|max:1000',
        ], [], [
            'pilih' => 'Siswa',
            'bentuk' => 'Bentuk tindak lanjut',
        ]);

        $nilaiAwal = $ujian->peserta()->whereIn('siswa_id', $r->pilih)->pluck('nilai', 'siswa_id');
        $jumlah = 0;

        foreach ($r->pilih as $siswaId) {
            TindakLanjut::updateOrCreate(
                ['ujian_id' => $ujian->id, 'siswa_id' => $siswaId, 'jenis' => $this->jenis()],
                [
                    'nilai_awal' => $nilaiAwal[$siswaId] ?? null,
                    'tanggal' => $r->input('tanggal') ?: now()->toDateString(),
                    'bentuk' => $r->input('bentuk'),
                    'keterangan' => $r->input('keterangan'),
                    'status' => 'direncanakan',
                ]
            );
            $jumlah++;
        }

        return back()->with('success', "Rencana {$this->jenis()} tersimpan untuk {$jumlah} siswa.");
    }

    /** Catat hasil akhir setelah tindak lanjut dilaksanakan. */
    public function nilaiAkhir(Request $r, Ujian $ujian)
    {
        $r->validate([
            'nilai_akhir' => 'required|array',
            'nilai_akhir.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $jumlah = 0;

        foreach ($r->input('nilai_akhir') as $tindakLanjutId => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }

            $tl = TindakLanjut::where('ujian_id', $ujian->id)->find($tindakLanjutId);

            if ($tl) {
                $tl->update(['nilai_akhir' => (float) $nilai, 'status' => 'selesai']);
                $jumlah++;
            }
        }

        return back()->with('success', "Nilai akhir {$this->jenis()} tersimpan untuk {$jumlah} siswa.");
    }

    public function hapus(Ujian $ujian, TindakLanjut $tindak_lanjut)
    {
        abort_unless($tindak_lanjut->ujian_id === $ujian->id, 404);

        $tindak_lanjut->delete();

        return back()->with('success', 'Rencana tindak lanjut dihapus.');
    }

    public function export(Request $r, Ujian $ujian)
    {
        $daftar = $this->kandidat($ujian, $r->get('rombongan_belajar_id'));
        $sekolah = Sekolah::profil();
        $label = strtoupper($this->jenis());

        $adaNilai = $this->adaNilai();

        $rows = $daftar->values()->map(fn ($d, $i) => [
            $i + 1,
            $d->nisn,
            $d->nama,
            $d->kelas,
            ...($adaNilai
                ? [$d->nilai, (float) $ujian->kkm, $d->selisih]
                : [UjianPeserta::STATUS[$this->statusPeserta()] ?? '-']),
            $d->rencana?->bentuk_label ?? 'Belum direncanakan',
            $d->rencana?->tanggal?->format('d/m/Y') ?? '-',
            $d->rencana?->nilai_akhir ?? '-',
            $d->rencana?->status ?? '-',
            $d->rencana?->keterangan ?? '-',
        ]);

        return ExcelExport::make($label)
            ->judul(
                'DAFTAR '.$label,
                $sekolah?->nama_sekolah ?? '',
                $ujian->nama_ujian.' ('.$ujian->kode_ujian.')',
                'Mata Pelajaran: '.($ujian->mataPelajaran->nama_mapel ?? '-').'   |   KKM: '.(float) $ujian->kkm,
                'Jumlah siswa: '.$daftar->count()
            )
            ->header(['No', 'NISN', 'Nama Siswa', 'Kelas',
                ...($adaNilai ? ['Nilai', 'KKM', 'Selisih'] : ['Status Ujian']),
                'Bentuk '.ucfirst($this->jenis()), 'Tanggal', 'Nilai Akhir', 'Status', 'Keterangan'])
            ->rows($rows)
            ->unduh($this->jenis().'-'.Str::slug($ujian->kode_ujian).'.xlsx');
    }

    /**
     * Siswa yang masuk kelompok ini beserta rencana tindak lanjutnya (bila ada).
     *
     * @return Collection<int, object>
     */
    protected function kandidat(Ujian $ujian, int|string|null $rombelId = null): Collection
    {
        $kkm = (float) $ujian->kkm;

        $rencana = TindakLanjut::where('ujian_id', $ujian->id)
            ->where('jenis', $this->jenis())
            ->get()
            ->keyBy('siswa_id');

        return $ujian->peserta()
            ->with(['siswa', 'rombel'])
            ->where('status', $this->statusPeserta())
            ->when($rombelId, fn ($q, $v) => $q->where('rombongan_belajar_id', $v))
            ->get()
            ->filter(fn (UjianPeserta $p) => $this->memenuhiSyarat($p, $kkm))
            ->map(fn (UjianPeserta $p) => (object) [
                'peserta_id' => $p->id,
                'siswa_id' => $p->siswa_id,
                'nisn' => $p->siswa->nisn ?? '-',
                'nama' => $p->siswa->nama_siswa ?? '-',
                'kelas' => $p->rombel->nama_rombel ?? '-',
                'nilai' => (float) $p->nilai,
                'selisih' => round((float) $p->nilai - $kkm, 2),
                'rencana' => $rencana[$p->siswa_id] ?? null,
            ])
            ->when(
                $this->adaNilai(),
                fn ($c) => $c->sortBy('nilai'),
                fn ($c) => $c->sortBy(fn ($d) => $d->kelas.'|'.$d->nama)
            )
            ->values();
    }

    /**
     * Buat jadwal ujian turunan (remidial / susulan) dari ujian ini: paket
     * soalnya sama (kecuali dipilih lain), pesertanya hanya siswa kandidat.
     */
    protected function buatJadwalTurunan(
        Request $r,
        Ujian $ujian,
        RegistrasiPesertaService $registrasi,
        string $prefixKode,
        string $label,
        bool $isRemidial,
    ) {
        $r->validate([
            'waktu_mulai' => 'required|date',
            'waktu_selesai' => 'required|date|after:waktu_mulai',
            'durasi_menit' => 'required|integer|min:5|max:600',
            'paket_soal_id' => 'nullable|integer|exists:paket_soal,id',
        ], [], ['waktu_selesai' => 'Waktu selesai']);

        $siswaIds = $this->kandidat($ujian)->pluck('siswa_id')->all();

        if ($siswaIds === []) {
            return back()->with('error', 'Tidak ada siswa yang perlu '.strtolower($label).' pada ujian ini.');
        }

        $baru = Ujian::create([
            'kode_ujian' => $prefixKode.'-'.now()->format('ymd').'-'.strtoupper(Str::random(4)),
            'nama_ujian' => $label.' — '.$ujian->nama_ujian,
            // Guru boleh memakai paket soal lain untuk naskahnya.
            'paket_soal_id' => $r->input('paket_soal_id') ?: $ujian->paket_soal_id,
            'mata_pelajaran_id' => $ujian->mata_pelajaran_id,
            'tahun_ajaran' => $ujian->tahun_ajaran,
            'semester' => $ujian->semester,
            'waktu_mulai' => $r->input('waktu_mulai'),
            'waktu_selesai' => $r->input('waktu_selesai'),
            'durasi_menit' => $r->input('durasi_menit'),
            'token' => strtoupper(Str::random(6)),
            'kkm' => $ujian->kkm,
            'tampilkan_hasil' => $ujian->tampilkan_hasil,
            'acak_soal' => $ujian->acak_soal,
            'acak_opsi' => $ujian->acak_opsi,
            'status' => Ujian::DRAFT,
            'ujian_induk_id' => $ujian->id,
            'is_remidial' => $isRemidial,
            'guru_id' => Pengguna::guruId() ?? $ujian->guru_id,
        ]);

        // Kelas peserta diwarisi supaya sinkron peserta berikutnya tetap benar.
        foreach ($ujian->rombelIds() as $rombelId) {
            UjianKelas::firstOrCreate([
                'ujian_id' => $baru->id,
                'rombongan_belajar_id' => $rombelId,
            ]);
        }

        // Pesertanya siswa pilihan, bukan seluruh isi kelas — ditandai manual
        // supaya sinkron peserta tidak mencabutnya.
        $jumlah = $registrasi->daftarkanSiswa($baru, $siswaIds, UjianPeserta::SUMBER_MANUAL);

        return redirect()->route('ujian.edit', $baru)->with(
            'success',
            "Ujian ".strtolower($label)." dibuat dengan {$jumlah} peserta. Periksa jadwalnya lalu ubah statusnya menjadi Aktif."
        );
    }
}
