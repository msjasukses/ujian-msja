<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Paginasi bawaan Laravel bergaya Tailwind; aplikasi ini memakai Bootstrap.
        Paginator::defaultView('partials.paginasi');
        Paginator::defaultSimpleView('pagination::simple-bootstrap-5');

        // Batas permintaan login. Satu sekolah biasanya keluar lewat SATU IP
        // publik (NAT Wi-Fi), jadi batas per IP saja akan memblokir ratusan
        // siswa yang login serentak. Maka: batas ketat per akun+IP (menahan
        // tebak sandi satu akun), plus batas longgar per IP (menahan banjir
        // permintaan dari satu sumber tanpa mengganggu satu sekolah penuh).
        RateLimiter::for('login', function (Request $request) {
            $akun = Str::lower((string) ($request->input('nisn') ?? $request->input('username')));

            return [
                Limit::perMinute(10)->by('akun:'.$akun.'|'.$request->ip()),
                Limit::perMinute(1500)->by('ip:'.$request->ip()),
            ];
        });
    }
}
