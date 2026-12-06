# Panduan Video Aplikasi Ujian

Perekam otomatis video panduan per modul/menu. Setiap video berisi takarir
(teks keterangan) per langkah, kursor, dan sorotan pada tombol yang dibahas.
Hasilnya halaman `public/panduan/index.html` (video di kiri, langkah tertulis
di kanan — klik langkah untuk melompat ke bagian videonya) yang juga dibuka
dari menu **Bantuan → Panduan Video** di aplikasi.

Perekaman memakai **data contoh**, bukan data sekolah:

| Database             | Isi                                                                 |
|----------------------|---------------------------------------------------------------------|
| `ujian_panduan`      | akun bawaan + `ContohSeeder` (dibuat ulang tiap `npm run siapkan`)  |
| `datacenter_panduan` | salinan Data Center dengan nama, NISN, NIP, alamat siswa/guru diganti nama rekaan; kata sandi semua siswa & guru `panduan123`, tanda tangan kepala sekolah dikosongkan |

Koneksinya diatur `.env.panduan` (salinan `.env` dengan `DB_DATABASE=ujian_panduan`,
`DATACENTER_DB_DATABASE=datacenter_panduan`, `APP_URL=http://127.0.0.1:8077`).
Berkas itu tidak ikut git.

## Merekam ulang

```powershell
cd tools\panduan
npm install                       # sekali saja
npx playwright install ffmpeg     # sekali saja
npm run siapkan                   # kosongkan & isi ulang ujian_panduan
npm run server                    # biarkan jalan di jendela lain (port 8077)
npm run rekam                     # semua modul, ±30 menit + kompresi
npm run rekam -- 03 09            # hanya modul 03 dan 09
```

Perekam memakai Microsoft Edge yang sudah terpasang di Windows.
Jalankan `npm run siapkan` sebelum merekam semua modul: beberapa modul
menyimpan data (topik, soal, paket, jadwal, pengguna, jawaban siswa).

## Mengubah isi panduan

Semua teks dan langkah ada di `skenario.mjs` — satu entri per modul. Teks
`langkah(...)` tampil sebagai takarir di video sekaligus menjadi keterangan
tertulis di halaman. Setelah mengubah urutan menu atau tampilan aplikasi,
rekam ulang modul yang bersangkutan.

Bila `SHOT=1`, tangkapan layar setiap langkah disimpan di `rekaman/shots/`
untuk diperiksa cepat; `NOKOMPRES=1` melewati kompresi video.
