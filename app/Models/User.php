<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun pengelola aplikasi ujian (admin / operator), disimpan di database
 * lokal "ujian". Guru dan siswa TIDAK disimpan di sini — keduanya login
 * memakai kredensial yang sudah ada di database "datacenter".
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_OPERATOR = 'operator';

    /**
     * Hak aksesnya sama dengan admin, tetapi akunnya tidak tampil di menu
     * Pengguna sehingga tidak bisa diubah atau dihapus dari sana. Dibuat
     * lewat perintah `php artisan pengguna:superadmin`.
     */
    public const ROLE_SUPERADMIN = 'superadmin';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_aktif',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'is_aktif' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SUPERADMIN], true);
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    /** Akun yang boleh tampil & dikelola di menu Pengguna. */
    public function scopeTampil($query)
    {
        return $query->where('role', '!=', self::ROLE_SUPERADMIN);
    }

    public function getNamaAttribute(): string
    {
        return (string) $this->name;
    }
}
