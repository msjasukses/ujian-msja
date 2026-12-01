<?php

namespace App\Support;

use App\Http\Controllers\AuthController;
use App\Models\LoginAttempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Daftar dan pembukaan blokir login sementara.
 *
 * Blokir disimpan di cache per username + IP oleh tiga pembatas:
 *   - AuthController (login peramban)       kunci "login:{username}|{ip}"
 *   - Api\AuthSiswaController (aplikasi)    kunci "login-api:{nisn}|{ip}"
 *   - middleware throttle:login (per menit) kunci md5("login" . "akun:{username}|{ip}")
 * Kunci memuat IP, jadi pasangan username + IP diambil dari tabel
 * login_attempts, yang mencatat setiap percobaan beserta IP-nya.
 */
class BlokirLogin
{
    /**
     * Akun yang saat ini sedang terblokir.
     *
     * @return Collection<int, array{username:string, ip:string, guard:string, gagal:int, sisa_detik:int}>
     */
    public static function daftar(): Collection
    {
        // Blokir terlama 600 detik sejak percobaan terakhir; ambil sedikit lebih.
        $kandidat = LoginAttempt::query()
            ->where('success', false)
            ->where('created_at', '>=', now()->subSeconds(AuthController::JEDA_DETIK + 60))
            ->selectRaw('username, ip_address, guard, COUNT(*) as gagal')
            ->groupBy('username', 'ip_address', 'guard')
            ->get();

        return $kandidat->map(function (LoginAttempt $l) {
            $sisa = 0;
            foreach (static::kunci($l->username, (string) $l->ip_address) as [$kunci, $maks]) {
                if (RateLimiter::tooManyAttempts($kunci, $maks)) {
                    $sisa = max($sisa, RateLimiter::availableIn($kunci));
                }
            }

            return [
                'username' => $l->username,
                'ip' => (string) $l->ip_address,
                'guard' => $l->guard,
                'gagal' => (int) $l->gagal,
                'sisa_detik' => $sisa,
            ];
        })->filter(fn ($b) => $b['sisa_detik'] > 0)->sortByDesc('sisa_detik')->values();
    }

    /**
     * Hapus blokir satu username. Tanpa IP, semua IP yang pernah dipakai
     * username itu hari ini ikut dibuka.
     */
    public static function buka(string $username, ?string $ip = null): void
    {
        $ipList = $ip !== null
            ? [$ip]
            : LoginAttempt::where('username', $username)
                ->where('created_at', '>=', now()->subDay())
                ->distinct()
                ->pluck('ip_address')
                ->all();

        foreach ($ipList as $satuIp) {
            foreach (static::kunci($username, (string) $satuIp) as [$kunci]) {
                RateLimiter::clear($kunci);
            }
        }
    }

    /** Buka semua blokir yang sedang aktif; mengembalikan jumlah akun. */
    public static function bukaSemua(): int
    {
        $daftar = static::daftar();
        foreach ($daftar as $b) {
            static::buka($b['username'], $b['ip']);
        }

        return $daftar->count();
    }

    /** @return list<array{0:string, 1:int}> pasangan [kunci cache, batas percobaan] */
    protected static function kunci(string $username, string $ip): array
    {
        $u = Str::lower($username);

        return [
            ['login:'.$u.'|'.$ip, AuthController::MAKS_PERCOBAAN],
            ['login-api:'.$u.'|'.$ip, AuthController::MAKS_PERCOBAAN],
            [md5('login'.'akun:'.$u.'|'.$ip), 10],
        ];
    }
}
