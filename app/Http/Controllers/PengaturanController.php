<?php

namespace App\Http\Controllers;

use App\Models\Jurusan;
use App\Models\Pengaturan;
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
            // Alamat yang sedang dipakai admin membuka halaman ini — tebakan
            // terbaik untuk alamat yang juga dipakai ponsel siswa.
            'alamatHalamanIni' => rtrim(url('/'), '/'),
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
        $r->merge(['alamat_aplikasi' => trim((string) $r->input('alamat_aplikasi'))]);

        $data = $r->validate([
            'alamat_aplikasi' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ], [
            'alamat_aplikasi.url' => 'Alamat harus lengkap dengan http:// atau https://, misalnya https://172.16.100.20/ujian-msja.',
        ], ['alamat_aplikasi' => 'Alamat aplikasi ujian']);

        $alamat = filled($data['alamat_aplikasi']) ? rtrim($data['alamat_aplikasi'], '/') : null;

        Pengaturan::simpan(Pengaturan::ALAMAT_APLIKASI_SISWA, $alamat);

        return redirect()->route('pengaturan.index')->with('success', $alamat
            ? "Alamat aplikasi ujian disimpan: {$alamat}. Aplikasi siswa memakainya saat dibuka berikutnya."
            : 'Alamat aplikasi ujian dikosongkan. Portal kembali memakai UJIAN_URL di .env-nya atau mencarinya sendiri.');
    }
}
