<?php

namespace App\Http\Controllers\Laporan;

use App\Models\TindakLanjut;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Services\RegistrasiPesertaService;
use Illuminate\Http\Request;

/** Sub menu "Remidial" — siswa yang nilainya belum mencapai KKM. */
class RemidialController extends TindakLanjutController
{
    protected function jenis(): string
    {
        return TindakLanjut::REMIDIAL;
    }

    protected function routeDasar(): string
    {
        return 'laporan.remidial';
    }

    protected function folderView(): string
    {
        return 'laporan.remidial';
    }

    protected function memenuhiSyarat(UjianPeserta $peserta, float $kkm): bool
    {
        return (float) $peserta->nilai < $kkm;
    }

    protected function daftarBentuk(): array
    {
        return TindakLanjut::BENTUK_REMIDIAL;
    }

    /**
     * Buat jadwal ujian remidial dari ujian ini: paket soalnya sama, tetapi
     * pesertanya hanya siswa yang belum tuntas.
     */
    public function buatUjian(Request $r, Ujian $ujian, RegistrasiPesertaService $registrasi)
    {
        return $this->buatJadwalTurunan($r, $ujian, $registrasi, 'RMD', 'Remidial', true);
    }
}
