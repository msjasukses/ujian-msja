<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu sesi penarikan bank soal dari aplikasi CBT lain.
 *
 * Lihat migration create_tarik_soal_table dan App\Services\TarikSoal.
 */
class TarikSoal extends Model
{
    protected $table = 'tarik_soal';

    public const TERHUBUNG = 'terhubung';

    public const BERJALAN = 'berjalan';

    public const SELESAI = 'selesai';

    public const GAGAL = 'gagal';

    /** Batas galat yang disimpan, supaya kolomnya tidak membengkak. */
    public const MAKS_GALAT = 200;

    protected $fillable = [
        'user_id', 'url_sumber', 'platform', 'nama_sumber', 'status', 'cookie',
        'mapel_sumber', 'pengaturan', 'antrean', 'posisi', 'jumlah_baru',
        'jumlah_diperbarui', 'jumlah_dilewati', 'galat', 'selesai_at',
    ];

    protected $casts = [
        'cookie' => 'encrypted:array',
        'mapel_sumber' => 'array',
        'pengaturan' => 'array',
        'antrean' => 'array',
        'galat' => 'array',
        'selesai_at' => 'datetime',
    ];

    protected $hidden = ['cookie'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getJumlahAntreanAttribute(): int
    {
        return count($this->antrean ?? []);
    }

    public function getPersenAttribute(): int
    {
        $total = $this->jumlah_antrean;

        return $total === 0 ? 0 : (int) floor($this->posisi / $total * 100);
    }

    public function getHostAttribute(): string
    {
        return (string) parse_url($this->url_sumber, PHP_URL_HOST);
    }

    /**
     * Awalan kode soal/topik hasil tarikan, mis. "TRK-1a2b3c". Diturunkan dari
     * alamat sumber, sehingga soal yang sama dari sumber yang sama selalu
     * mendapat kode yang sama — penarikan ulang memperbarui, bukan
     * menggandakan.
     */
    public function getAwalanKodeAttribute(): string
    {
        return 'TRK-'.substr(md5(strtolower($this->host)), 0, 6);
    }

    public function catatGalat(string $pesan): void
    {
        $galat = $this->galat ?? [];

        if (count($galat) < self::MAKS_GALAT) {
            $galat[] = $pesan;
            $this->galat = $galat;
        }
    }
}
