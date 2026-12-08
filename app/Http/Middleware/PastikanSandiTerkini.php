<?php

namespace App\Http\Middleware;

use App\Services\SesiSiswaService;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi yang masuk dengan kata sandi lama berakhir begitu kata sandinya
 * berganti — entah diganti pemiliknya dari perangkat lain, entah diganti
 * admin dari menu Pengguna.
 *
 * Saat masuk, sidik kata sandi akun disimpan di sesi. Pada setiap permintaan
 * sidik itu dibandingkan dengan kata sandi yang tersimpan sekarang; bila
 * berbeda, guard itu dikeluarkan dan pemakainya harus masuk lagi. Hanya guard
 * yang berganti sandi yang dikeluarkan: satu peramban bisa memegang sesi admin
 * dan guru sekaligus.
 */
class PastikanSandiTerkini
{
    public const GUARD = ['web', 'guru', 'siswa'];

    public const PESAN = 'Kata sandi akun Anda telah diubah. Silakan masuk kembali dengan kata sandi yang baru.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $dikeluarkan = false;

        foreach (self::GUARD as $guard) {
            $auth = Auth::guard($guard);

            if (! $auth->check()) {
                continue;
            }

            $kunci = self::kunci($guard);
            $sidik = self::sidik($auth->user());
            $tersimpan = $request->session()->get($kunci);

            // Sesi yang dibuat sebelum pemeriksaan ini ada belum punya sidik,
            // atau sidiknya milik akun lain yang dulu masuk di sesi ini:
            // dicatat sekarang, lalu diperiksa mulai permintaan berikutnya.
            if (! is_string($tersimpan) || ! str_starts_with($tersimpan, $auth->id().'|')) {
                $request->session()->put($kunci, $sidik);

                continue;
            }

            if (! hash_equals($tersimpan, $sidik)) {
                // Penanda satu-perangkat milik peserta ikut dilepas, supaya
                // masuk berikutnya tidak tercatat sebagai login ganda.
                if ($guard === 'siswa') {
                    app(SesiSiswaService::class)->akhiri($request, (int) $auth->id());
                }

                $auth->logout();
                $request->session()->forget($kunci);
                $dikeluarkan = true;
            }
        }

        if ($dikeluarkan) {
            $request->session()->migrate(true);
            $request->session()->regenerateToken();
            $request->session()->flash('error', self::PESAN);
        }

        return $next($request);
    }

    /** Catat sidik kata sandi akun yang baru masuk ke sesinya. */
    public static function catat(Request $request, string $guard): void
    {
        $user = Auth::guard($guard)->user();

        if ($user) {
            $request->session()->put(self::kunci($guard), self::sidik($user));
        }
    }

    public static function kunci(string $guard): string
    {
        return 'sidik_sandi_'.$guard;
    }

    /**
     * Id akun beserta ringkasan hash kata sandinya — hash-nya sendiri tidak
     * ikut disimpan di sesi.
     */
    public static function sidik(Authenticatable $user): string
    {
        return $user->getAuthIdentifier().'|'
            .hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
