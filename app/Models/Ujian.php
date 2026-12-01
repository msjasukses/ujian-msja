<?php

namespace App\Models;

use App\Models\Concerns\MilikGuru;
use App\Support\Pengguna;
use App\Support\Referensi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Jadwal ujian hasil menu "Registrasi Ujian": memasangkan satu paket soal
 * dengan kelas peserta, jendela waktu, durasi, token dan KKM.
 */
class Ujian extends Model
{
    use MilikGuru;

    protected $table = 'ujian';

    public const DRAFT = 'draft';

    public const AKTIF = 'aktif';

    public const SELESAI = 'selesai';

    /** @var array<string, string> */
    public const STATUS = [
        self::DRAFT => 'Draft',
        self::AKTIF => 'Aktif',
        self::SELESAI => 'Selesai',
    ];

    /** Peserta ditarik utuh dari kelas yang dipilih. */
    public const MODE_KELAS = 'kelas';

    /** Kelas moving: peserta dipilih per-siswa, boleh lintas kelas. */
    public const MODE_MANUAL = 'manual';

    /** @var array<string, string> */
    public const MODE_PESERTA = [
        self::MODE_KELAS => 'Seluruh siswa pada kelas yang dipilih',
        self::MODE_MANUAL => 'Kelas moving — pilih siswa tertentu lintas kelas',
    ];

    protected $fillable = [
        'kode_ujian',
        'nama_ujian',
        'paket_soal_id',
        'mata_pelajaran_id',
        'tahun_ajaran',
        'semester',
        'waktu_mulai',
        'waktu_selesai',
        'durasi_menit',
        'menit_boleh_kumpul',
        'token',
        'kkm',
        'tampilkan_hasil',
        'acak_soal',
        'acak_opsi',
        'proteksi_ketat',
        'maks_pelanggaran',
        'wajib_exambro',
        'status',
        'mode_peserta',
        'ujian_induk_id',
        'is_remidial',
        'guru_id',
    ];

    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
        'durasi_menit' => 'integer',
        'menit_boleh_kumpul' => 'integer',
        'kkm' => 'decimal:2',
        'tampilkan_hasil' => 'boolean',
        'acak_soal' => 'boolean',
        'acak_opsi' => 'boolean',
        'proteksi_ketat' => 'boolean',
        'maks_pelanggaran' => 'integer',
        'wajib_exambro' => 'boolean',
        'is_remidial' => 'boolean',
    ];

    /**
     * Ujian yang laporannya boleh dibaca pengguna yang sedang masuk.
     *
     * Admin: semuanya. Guru: ujian buatannya sendiri, ditambah ujian guru
     * lain yang mata pelajarannya juga ia ampu, tingkat kelasnya juga ia
     * ajar, dan — di jenjang berjurusan — jurusannya juga ia ajar. Tingkat &
     * jurusan dibaca dari paket soal ujian; bila paketnya belum mencatat
     * tingkat, dipakai kelas peserta ujiannya.
     *
     * Hanya membaca: menilai essay, koreksi ulang, dan tindak lanjut tetap
     * hak pembuat ujian (lihat resolveRouteBinding dan milik_saya).
     */
    public function scopeBisaDilihatLaporan(Builder $q): Builder
    {
        $guruId = Pengguna::guruId();

        if (! $guruId) {
            return $q;
        }

        $c = Referensi::cakupanGuru($guruId);
        $berbagi = $c['mapel'] !== [] && ($c['tingkat'] !== [] || $c['rombel'] !== []);

        return $q->where(fn ($w) => $w
            ->where($this->qualifyColumn('guru_id'), $guruId)
            ->when($berbagi, fn ($w) => $w->orWhere(fn ($seMapel) => $seMapel
                ->whereIn($this->qualifyColumn('mata_pelajaran_id'), $c['mapel'])
                ->where(fn ($t) => $t
                    // Tingkat (dan jurusan) tercatat di paket soalnya.
                    ->whereHas('paketSoal', fn ($p) => $p
                        ->whereIn('tingkat_kelas_id', $c['tingkat'])
                        ->when(Referensi::pakaiJurusan(), fn ($j) => $j->where(fn ($x) => $x
                            ->whereIn('jurusan_id', $c['jurusan'])
                            ->orWhereNull('jurusan_id'))))
                    // Paket belum mencatat tingkat: lihat kelas pesertanya.
                    ->orWhere(fn ($k) => $k
                        ->whereDoesntHave('paketSoal', fn ($p) => $p->whereNotNull('tingkat_kelas_id'))
                        ->whereHas('peserta', fn ($p) => $p->whereIn('rombongan_belajar_id', $c['rombel'])))))));
    }

    /**
     * Pada halaman laporan yang hanya membaca (GET), ujian guru se-mapel,
     * se-tingkat, se-jurusan ikut terbuka. Selain itu — termasuk aksi POST/
     * DELETE di menu laporan — tetap hanya milik sendiri (trait MilikGuru).
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $request = request();

        $query = $request->routeIs('laporan.*') && $request->isMethodSafe()
            ? $this->newQuery()->bisaDilihatLaporan()
            : $this->newQuery()->milikPengguna();

        return $this->resolveRouteBindingQuery($query, $value, $field)->first();
    }

    /** Apakah ujian ini buatan pengguna yang sedang masuk (admin: selalu ya). */
    public function getMilikSayaAttribute(): bool
    {
        $guruId = Pengguna::guruId();

        return ! $guruId || (int) $this->guru_id === $guruId;
    }

    public function paketSoal()
    {
        return $this->belongsTo(PaketSoal::class);
    }

    public function mataPelajaran()
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class);
    }

    public function ujianInduk()
    {
        return $this->belongsTo(Ujian::class, 'ujian_induk_id');
    }

    public function kelas(): HasMany
    {
        return $this->hasMany(UjianKelas::class);
    }

    public function kelasMovingTerpasang(): HasMany
    {
        return $this->hasMany(UjianKelasMoving::class);
    }

    public function peserta(): HasMany
    {
        return $this->hasMany(UjianPeserta::class);
    }

    public function log(): HasMany
    {
        return $this->hasMany(UjianLog::class);
    }

    public function tindakLanjut(): HasMany
    {
        return $this->hasMany(TindakLanjut::class);
    }

    /** Id rombel peserta ujian ini. @return array<int,int> */
    public function rombelIds(): array
    {
        return $this->kelas()->pluck('rombongan_belajar_id')->map('intval')->all();
    }

    /**
     * Rombel peserta ujian ini, untuk penyaring kelas di menu laporan.
     *
     * Yang dipakai rombel yang benar-benar terdaftar pada ujian ini, bukan
     * seluruh rombel sekolah: daftar kelas di laporan tidak boleh memuat
     * kelas yang tak pernah ikut ujian tersebut.
     *
     * Pada ujian kelas moving pesertanya dipilih per-siswa sehingga rombelnya
     * belum tentu terdaftar di ujian_kelas — kelas asal peserta ikut dihitung
     * supaya rekap nilai tetap bisa disaring per kelas.
     *
     * @return Collection<int, RombonganBelajar>
     */
    public function rombelDipakai(): Collection
    {
        $ids = array_values(array_unique(array_merge(
            $this->rombelIds(),
            $this->peserta()->whereNotNull('rombongan_belajar_id')
                ->distinct()->pluck('rombongan_belajar_id')->map('intval')->all(),
        )));

        return $ids === []
            ? collect()
            : RombonganBelajar::whereIn('id', $ids)->orderBy('tingkat')->orderBy('nama_rombel')->get();
    }

    /** Ujian kelas moving: pesertanya dipilih per-siswa, bukan per rombel. */
    public function getKelasMovingAttribute(): bool
    {
        return $this->mode_peserta === self::MODE_MANUAL;
    }

    /** Id kelas moving yang dipasang pada ujian ini. @return array<int,int> */
    public function kelasMovingIds(): array
    {
        return $this->kelasMovingTerpasang()->pluck('kelas_moving_id')->map('intval')->all();
    }

    /**
     * Kelas moving peserta ujian ini, beserta anggotanya. Kosong berarti
     * pesertanya murni dipilih guru satu per satu.
     *
     * @return Collection<int, KelasMoving>
     */
    public function kelasMovingDipakai(): Collection
    {
        $ids = $this->kelasMovingIds();

        return $ids === []
            ? collect()
            : KelasMoving::with('anggota')->whereIn('id', $ids)->orderBy('nama_kelas_moving')->get();
    }

    /** Tambahan waktu terbesar yang diberikan pada salah satu peserta (menit). */
    protected ?int $tambahanTerbesar = null;

    public function tambahanMenitTerbesar(): int
    {
        return $this->tambahanTerbesar ??= (int) $this->peserta()->max('tambahan_menit');
    }

    /**
     * Jam tutup ujian setelah tambahan waktu: jadwal asli + tambahan terbesar
     * yang diberikan pengawas pada salah satu pesertanya.
     *
     * Dipakai untuk "sudah lewat" — termasuk pembukaan pembahasan — supaya
     * pembahasan tidak terbuka bagi teman-temannya selagi satu siswa yang
     * diberi tambahan masih mengerjakan. Boleh-tidaknya seorang siswa masuk
     * diputuskan per peserta lewat UjianPeserta::jendelaTerbuka().
     */
    public function waktuTutupTerakhir(): \Illuminate\Support\Carbon
    {
        return $this->waktu_selesai->copy()->addMinutes($this->tambahanMenitTerbesar());
    }

    /**
     * Ujian yang jendela pelaksanaannya sedang terbuka pada saat ini,
     * termasuk yang diperpanjang lewat tambahan waktu peserta.
     */
    public function scopeSedangBerjalan($query)
    {
        return $query->where('waktu_mulai', '<=', now())
            ->where(fn ($q) => $q->where('waktu_selesai', '>=', now())
                ->orWhereHas('peserta', fn ($p) => $p->where('status', UjianPeserta::MULAI)
                    ->where('tambahan_menit', '>', 0)));
    }

    /** Ujian sedang berada dalam jendela waktu pelaksanaan. */
    public function getSedangBerlangsungAttribute(): bool
    {
        return $this->status === self::AKTIF
            && now()->gte($this->waktu_mulai)
            && ! $this->sudah_lewat;
    }

    public function getBelumMulaiAttribute(): bool
    {
        return now()->lt($this->waktu_mulai);
    }

    public function getSudahLewatAttribute(): bool
    {
        // Selama jadwal aslinya belum lewat, tambahan waktu tidak perlu
        // ditanyakan ke database — jalur inilah yang paling sering dilalui.
        if (now()->lte($this->waktu_selesai)) {
            return false;
        }

        return now()->gt($this->waktuTutupTerakhir());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /**
     * Waktu ditutup yang ringkas untuk siswa: jamnya saja bila tutup hari
     * ini, selain itu lengkap dengan tanggalnya — "Ditutup 18:21" pada ujian
     * yang dibuka seminggu terbaca seolah tutup sore ini.
     */
    public function getDitutupRingkasAttribute(): string
    {
        return $this->waktu_selesai->isToday()
            ? $this->waktu_selesai->format('H:i')
            : $this->waktu_selesai->translatedFormat('j M, H:i');
    }

    public function scopeAktif($query)
    {
        return $query->where('status', self::AKTIF);
    }

    /** Nilai maksimum yang bisa dicapai (total bobot butir di paket). */
    public function getTotalBobotAttribute(): float
    {
        return (float) PaketSoalDetail::where('paket_soal_id', $this->paket_soal_id)->sum('bobot');
    }
}
