<?php

namespace App\Services\TarikSoal;

use RuntimeException;

/**
 * Kegagalan yang pesannya layak ditunjukkan ke admin apa adanya — login
 * ditolak, alamat tidak bisa dihubungi, platform tidak dikenali, dsb.
 */
class GagalTarik extends RuntimeException
{
    /** Sesi login di sumber sudah berakhir; perlu login ulang. */
    public static function sesiBerakhir(): self
    {
        return new self('Sesi login di aplikasi sumber sudah berakhir. Hubungkan ulang dengan memasukkan password.', 419);
    }

    public function sesiHabis(): bool
    {
        return $this->getCode() === 419;
    }
}
