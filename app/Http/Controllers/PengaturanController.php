<?php

namespace App\Http\Controllers;

use App\Models\Jurusan;
use App\Models\Pengaturan;
use App\Support\JaringanUjian;
use App\Support\Referensi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Menu "Pengaturan" (khusus admin/operator).
 *
 * Berisi jenjang sekolah — pada SMA dan SMK, setiap isian tingkat kelas
 * (topik, bank soal, import soal, dan paket soal) disertai pilihan jurusan —
 * dan alamat aplikasi ujian yang dibagikan portal kepada aplikasi ponsel.
 */
class PengaturanController extends Controller
{
    public function index()
    {
        return view('pengaturan.index', [
            'jenjang' => Referensi::jenjang(),
            'jenjangDataCenter' => Referensi::jenjangDataCenter(),
            'tersimpan' => filled(Pengaturan::ambil(Pengaturan::JENJANG)),
            'jurusan' => Jurusan::orderBy('nama_jurusan')->get(),
            'alamatAplikasi' => Pengaturan::ambil(Pengaturan::ALAMAT_APLIKASI_SISWA),
            'alamatAplikasiLokal' => Pengaturan::ambil(Pengaturan::ALAMAT_APLIKASI_SISWA_LOKAL),
            // Alamat yang sedang dipakai admin membuka halaman ini — tebakan
            // terbaik untuk alamat yang juga dipakai ponsel siswa.
            'alamatHalamanIni' => rtrim(url('/'), '/'),
            'jaringanUjian' => implode("\n", JaringanUjian::daftar()),
            'hpCloud' => Pengaturan::ambil(Pengaturan::HP_CLOUD, 'tolak'),
            'ipSaya' => request()->ip(),
            // Di balik Cloudflare atau proxy lain, semua siswa tampak datang
            // dari alamat proxy yang sama — pembatasannya tidak berarti.
            'lewatProxy' => request()->headers->has('CF-Connecting-IP')
                || request()->headers->has('X-Forwarded-For'),
        ]);
    }

    public function update(Request $r)
    {
        $data = $r->validate([
            'jenjang' => ['required', Rule::in(array_keys(Referensi::daftarJenjang()))],
        ], [], ['jenjang' => 'Jenjang sekolah']);

        Pengaturan::simpan(Pengaturan::JENJANG, $data['jenjang']);

        $pesan = 'Jenjang sekolah disimpan: '.Referensi::daftarJenjang()[$data['jenjang']].'.';

        if (Referensi::pakaiJurusan()) {
            $pesan .= ' Pilihan jurusan kini muncul di menu Topik, Bank Soal, dan Pemilihan Soal Diujikan.';
        }

        return redirect()->route('pengaturan.index')->with('success', $pesan);
    }

    /** Pencegahan HP cloud: jaringan yang diizinkan dan sikap bila terdeteksi. */
    public function keamananUjian(Request $r)
    {
        $data = $r->validate([
            'hp_cloud' => ['required', Rule::in(['tolak', 'catat'])],
            'jaringan_ujian' => ['nullable', 'string', 'max:2000', function ($atribut, $nilai, $gagal) {
                foreach (JaringanUjian::urai((string) $nilai) as $j) {
                    if (! JaringanUjian::sah($j)) {
                        $gagal("\"{$j}\" bukan alamat IP atau rentang jaringan yang benar. Contoh: 103.10.20.30 atau 172.16.0.0/12.");
                    }
                }
            }],
        ]);

        $jaringan = JaringanUjian::urai((string) ($data['jaringan_ujian'] ?? ''));

        Pengaturan::simpan(Pengaturan::JARINGAN_UJIAN, $jaringan ? implode("\n", $jaringan) : null);
        Pengaturan::simpan(Pengaturan::HP_CLOUD, $data['hp_cloud']);

        return redirect()->route('pengaturan.index')->with('success', $jaringan
            ? 'Disimpan. Ujian hanya bisa dibuka dari jaringan yang terdaftar.'
            : 'Disimpan. Ujian masih bisa dibuka dari jaringan mana saja.');
    }

    /**
     * Alamat aplikasi ujian untuk aplikasi ponsel siswa.
     *
     * Dulu hanya bisa diisi lewat UJIAN_URL di .env portal — artinya membuka
     * server tiap kali alamatnya berpindah, misalnya dari VPS ke server lokal
     * saat ujian tanpa internet. Sekarang admin mengisinya di sini, dan portal
     * membacanya dari tabel pengaturan aplikasi ini.
     */
    public function alamatAplikasi(Request $r)
    {
        $r->merge([
            'alamat_aplikasi' => trim((string) $r->input('alamat_aplikasi')),
            'alamat_aplikasi_lokal' => trim((string) $r->input('alamat_aplikasi_lokal')),
        ]);

        $contoh = 'Alamat harus lengkap dengan http:// atau https://, misalnya ';
        $data = $r->validate([
            'alamat_aplikasi' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'alamat_aplikasi_lokal' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ], [
            'alamat_aplikasi.url' => $contoh.'https://cbt.sekolah.sch.id.',
            'alamat_aplikasi_lokal.url' => $contoh.'https://172.16.100.20/ujian-msja.',
        ], [
            'alamat_aplikasi' => 'Alamat online',
            'alamat_aplikasi_lokal' => 'Alamat lokal',
        ]);

        $online = filled($data['alamat_aplikasi']) ? rtrim($data['alamat_aplikasi'], '/') : null;
        $lokal = filled($data['alamat_aplikasi_lokal']) ? rtrim($data['alamat_aplikasi_lokal'], '/') : null;

        Pengaturan::simpan(Pengaturan::ALAMAT_APLIKASI_SISWA, $online);
        Pengaturan::simpan(Pengaturan::ALAMAT_APLIKASI_SISWA_LOKAL, $lokal);

        $pesan = match (true) {
            $online && $lokal => "Alamat disimpan. Aplikasi siswa memakai {$lokal} saat di jaringan sekolah, dan {$online} saat di luar.",
            (bool) $online => "Alamat online disimpan: {$online}.",
            (bool) $lokal => "Alamat lokal disimpan: {$lokal}. Tanpa alamat online, aplikasi hanya bisa dipakai di jaringan sekolah.",
            default => 'Alamat dikosongkan. Portal kembali memakai UJIAN_URL di .env-nya atau mencarinya sendiri.',
        };

        return redirect()->route('pengaturan.index')->with('success', $pesan);
    }
}
