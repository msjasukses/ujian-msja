<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Membuat (atau memperbarui) akun superadmin: hak akses setara admin, tetapi
 * tidak tampil di menu Pengguna sehingga tidak bisa diubah atau dihapus dari
 * sana. Sandi diminta secara tersembunyi supaya tidak tersimpan di riwayat
 * terminal maupun di kode.
 */
class BuatSuperadmin extends Command
{
    protected $signature = 'pengguna:superadmin
        {email : Email untuk masuk}
        {--nama=Super Administrator : Nama yang ditampilkan}';

    protected $description = 'Buat atau perbarui akun superadmin (tersembunyi dari menu Pengguna)';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $ada = User::where('email', $email)->first();

        if ($ada && ! $ada->isSuperadmin()
            && ! $this->confirm("Email {$email} sudah dipakai akun {$ada->role}. Jadikan superadmin?")) {
            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi (min. 8 karakter)');
        $ulang = (string) $this->secret('Ulangi kata sandi');

        $v = Validator::make(
            ['email' => $email, 'password' => $sandi, 'password_confirmation' => $ulang],
            ['email' => 'required|email|max:150', 'password' => ['required', 'confirmed', Password::min(8)]],
        );

        if ($v->fails()) {
            foreach ($v->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $email], [
            'name' => $this->option('nama'),
            'password' => $sandi,
            'role' => User::ROLE_SUPERADMIN,
            'is_aktif' => true,
        ]);

        // Sesi "ingat saya" lama ikut dibatalkan bila akunnya sudah ada.
        $user->setRememberToken(Str::random(60));
        $user->save();

        $this->info(($user->wasRecentlyCreated ? 'Akun superadmin dibuat: ' : 'Akun superadmin diperbarui: ').$email);

        return self::SUCCESS;
    }
}
