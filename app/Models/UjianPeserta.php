<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu baris = satu siswa yang terdaftar pada satu ujian, sekaligus wadah
 * hasil akhirnya (nilai, jumlah benar/salah, waktu pengerjaan).
 */
class UjianPeserta extends Model
{
    protected $table = 'ujian_peserta';

    public const TERDAFTAR = 'terdaftar';

    public const MULAI = 'mulai';

    public const SELESAI = 'selesai';

    public const DIBATALKAN = 'dibatalkan';

    /** @var array<string, string> */
    public const STATUS = [
        self::TERDAFTAR => 'Belum Mengerjakan',
        self::MULAI => 'Sedang Mengerjakan',
        self::SELESAI => 'Selesai',
        self::DIBATALKAN => 'Dibatalkan',
    ];

    /** Peserta hasil tarik otomatis dari kelas yang dipilih pada ujian. */
    public const SUMBER_KELAS = 'kelas';

    /** Peserta yang ditambahkan guru satu per satu (ujian kelas moving). */
    public const SUMBER_MANUAL = 'manual';

    protected $fillable = [
        'ujian_id',
        'siswa_id',
        'rombongan_belajar_id',
        'sumber',
        'nomor_peserta',
        'status',
        'waktu_mulai',
        'waktu_selesai',
        'sisa_detik',
        'tambahan_menit',
        'nilai',
        'skor_objektif',
        'skor_essay',
        'jumlah_benar',
        'jumlah_salah',
        'jumlah_kosong',
        'reset_count',
        'pelanggaran',
        'dikunci_at',
        'diblokir_at',
        'alasan_blokir',
        'essay_dinilai',
        'ip_address',
        'browser',
    ];

    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
        'nilai' => 'decimal:2',
        'skor_objektif' => 'decimal:2',
        'skor_essay' => 'decimal:2',
        'essay_dinilai' => 'boolean',
        'dikunci_at' => 'datetime',
        'diblokir_at' => 'datetime',
        'tambahan_menit' => 'integer',
    ];

    /** Batas tambahan waktu yang boleh terkumpul pada satu lembar, dalam menit. */
    public const MAKS_TAMBAHAN_MENIT = 300;

    public function ujian()
    {
        return $this->belongsTo(Ujian::class);
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }

    public function rombel()
    {
        return $this->belongsTo(RombonganBelajar::class, 'rombongan_belajar_id');
    }

    public function jawaban(): HasMany
    {
        return $this->hasMany(UjianJawaban::class)->orderBy('nomor_urut');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /**
     * Sisa waktu pengerjaan dalam detik, dibatasi jendela waktu ujian.
     *
     * Tambahan waktu dari pengawas ikut memperpanjang keduanya — durasi
     * peserta maupun jam tutup ujian baginya. Kalau hanya durasinya yang
     * ditambah, siswa yang mulai tepat waktu pada ujian yang jendelanya
     * sepanjang durasi tetap terpotong jam tutup dan tambahannya tak berarti.
     */
    public function sisaWaktuDetik(): int
    {
        if ($this->status !== self::MULAI || ! $this->waktu_mulai) {
            return 0;
        }

        $batasDurasi = $this->waktu_mulai->copy()
            ->addMinutes((int) $this->ujian->durasi_menit + (int) $this->tambahan_menit);
        $batas = $batasDurasi->min($this->waktuTutup());

        return max(0, (int) now()->diffInSeconds($batas, false));
    }

    /** Jam tutup ujian bagi peserta ini: jadwal ujian + tambahan waktunya. */
    public function waktuTutup(): Carbon
    {
        return $this->ujian->waktu_selesai->copy()->addMinutes((int) $this->tambahan_menit);
    }

    /**
     * Ujian sedang terbuka bagi peserta ini.
     *
     * Dibedakan dari Ujian::sedang_berlangsung karena tambahan waktu bersifat
     * perorangan: siswa yang diberi tambahan masih boleh masuk sesudah jam
     * tutup jadwal, sementara teman sekelasnya tidak.
     */
    public function jendelaTerbuka(): bool
    {
        return $this->ujian->status === Ujian::AKTIF
            && now()->betweenIncluded($this->ujian->waktu_mulai, $this->waktuTutup());
    }

    /**
     * Bolehkah peserta sendiri menekan "Selesai & Kumpulkan" sekarang?
     *
     * Ambangnya diukur dari sisa waktu lembar ini — hasil sisaWaktuDetik(),
     * yang mana pun lebih dulu tiba antara akhir durasi peserta dan jam tutup
     * ujian — bukan semata dari jam selesai ujian. Peserta yang terlambat
     * mulai karena itu tetap mendapat jendela pengumpulan yang sama
     * panjangnya, diukur dari akhir lembarnya sendiri.
     *
     * Ambang 0 (bawaan) berarti bebas mengumpulkan kapan saja.
     */
    public function bolehKumpulkan(): bool
    {
        $ambang = (int) $this->ujian->menit_boleh_kumpul;

        return $ambang <= 0 || $this->sisaWaktuDetik() <= $ambang * 60;
    }

    /** Detik tersisa sampai tombol Selesai aktif; 0 berarti sudah aktif. */
    public function detikMenungguKumpul(): int
    {
        $ambang = (int) $this->ujian->menit_boleh_kumpul;

        if ($ambang <= 0) {
            return 0;
        }

        return max(0, $this->sisaWaktuDetik() - $ambang * 60);
    }

    /** Peserta sedang diblokir pengawas dari ujian ini. */
    public function diblokir(): bool
    {
        return $this->diblokir_at !== null;
    }

    /** Pesan untuk siswa yang diblokir, beserta alasannya bila ada. */
    public function pesanBlokir(): string
    {
        return 'Anda diblokir pengawas dan tidak dapat melanjutkan ujian ini.'
            .($this->alasan_blokir ? ' Alasan: '.$this->alasan_blokir.'.' : '')
            .' Hubungi pengawas ruang.';
    }

    /** Lulus KKM ujian yang bersangkutan. */
    public function getLulusAttribute(): ?bool
    {
        if ($this->nilai === null) {
            return null;
        }

        return (float) $this->nilai >= (float) $this->ujian->kkm;
    }

    public function scopeSelesai($query)
    {
        return $query->where('status', self::SELESAI);
    }
}
