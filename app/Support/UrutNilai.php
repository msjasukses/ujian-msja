<?php

namespace App\Support;

use App\Models\UjianPeserta;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Urutan tabel peserta berdasarkan nilai, dipakai bersama oleh Daftar Nilai
 * dan Monitoring. Tanpa pilihan, urutan bawaan (kelas lalu nama) dibiarkan.
 *
 * Peserta yang belum selesai belum punya nilai, jadi selalu ditaruh paling
 * bawah — kalau ikut dihitung nol, mereka akan menutupi "nilai terendah".
 * Sesama nilai yang sama tetap berurutan kelas lalu nama karena pengurutan
 * PHP stabil.
 */
class UrutNilai
{
    /** @var array<string, string> */
    public const PILIHAN = [
        'tertinggi' => 'Nilai tertinggi',
        'terendah' => 'Nilai terendah',
    ];

    public static function dari(Request $r): ?string
    {
        $urut = $r->get('urut');

        return is_string($urut) && array_key_exists($urut, self::PILIHAN) ? $urut : null;
    }

    /**
     * @param  Collection<int, UjianPeserta>  $peserta
     * @return Collection<int, UjianPeserta>
     */
    public static function terapkan(Collection $peserta, ?string $urut): Collection
    {
        if (! $urut) {
            return $peserta;
        }

        $arah = $urut === 'tertinggi' ? -1 : 1;

        return $peserta->sortBy([
            fn ($a, $b) => ($b->status === UjianPeserta::SELESAI) <=> ($a->status === UjianPeserta::SELESAI),
            fn ($a, $b) => $a->status === UjianPeserta::SELESAI
                ? $arah * ((float) $a->nilai <=> (float) $b->nilai)
                : 0,
        ])->values();
    }
}
