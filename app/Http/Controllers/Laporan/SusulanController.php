<?php

namespace App\Http\Controllers\Laporan;

use App\Models\TindakLanjut;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Services\RegistrasiPesertaService;
use Illuminate\Http\Request;

/**
 * Sub menu "Susulan" — siswa terdaftar yang belum mengerjakan ujian
 * (tidak hadir / berhalangan), beserta rencana ujian susulannya.
 */
class SusulanController extends TindakLanjutController
{
    protected function jenis(): string
    {
        return TindakLanjut::SUSULAN;
    }

    protected function routeDasar(): string
    {
        return 'laporan.susulan';
    }

    protected function folderView(): string
    {
        return 'laporan.susulan';
    }

    protected function statusPeserta(): string
    {
        return UjianPeserta::TERDAFTAR;
    }

    protected function memenuhiSyarat(UjianPeserta $peserta, float $kkm): bool
    {
        return true;
    }

    protected function daftarBentuk(): array
    {
        return TindakLanjut::BENTUK_SUSULAN;
    }

    /**
     * Buat jadwal ujian susulan dari ujian ini: paket soalnya sama, tetapi
     * pesertanya hanya siswa yang belum mengerjakan.
     */
    public function buatUjian(Request $r, Ujian $ujian, RegistrasiPesertaService $registrasi)
    {
        return $this->buatJadwalTurunan($r, $ujian, $registrasi, 'SSL', 'Susulan', false);
    }
}
