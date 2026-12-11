<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BerkasSekolahController;
use App\Http\Controllers\CadanganController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportSoalController;
use App\Http\Controllers\KartuPesertaController;
use App\Http\Controllers\KinerjaController;
use App\Http\Controllers\Laporan\AnalisisButirController;
use App\Http\Controllers\Laporan\NilaiController;
use App\Http\Controllers\Laporan\PengayaanController;
use App\Http\Controllers\Laporan\RemidialController;
use App\Http\Controllers\Laporan\StatistikController;
use App\Http\Controllers\Laporan\SusulanController;
use App\Http\Controllers\LogLoginController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\PaketSoalController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ReferensiController as Ref;
use App\Http\Controllers\Siswa\UjianSiswaController;
use App\Http\Controllers\SoalController;
use App\Http\Controllers\TarikSoalController;
use App\Http\Controllers\TemplateSoalController;
use App\Http\Controllers\TopikController;
use App\Http\Controllers\UjianController;
use Illuminate\Support\Facades\Route;

// Aplikasi ini tidak punya halaman depan sendiri; berandanya milik sekolah
// (lihat UJIAN_URL_BERANDA). Pengunjung langsung dibawa ke halaman masuk —
// yang sesinya masih hidup diteruskan ke perandanya oleh AuthController.
Route::get('/', fn () => redirect()->route('login'));

// ---------------------------------------------------------------------------
// Autentikasi
// ---------------------------------------------------------------------------
Route::get('login', [AuthController::class, 'showLogin'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('logout', [AuthController::class, 'logout'])->name('logout');

// Logo sekolah dari aplikasi Data Center, dilayani aplikasi ini supaya kop
// kartu peserta tidak bergantung pada peladen Data Center saat kartu dicetak.
// Di luar area terbatas: logo sekolah bukan rahasia dan halaman masuk pun
// memuatnya sebelum siapa pun masuk.
Route::get('logo-sekolah', [BerkasSekolahController::class, 'logo'])->name('logo-sekolah');

// ---------------------------------------------------------------------------
// Area pengelola: admin/operator dan guru
// ---------------------------------------------------------------------------
Route::middleware('pengelola')->group(function () {

    // Tanda tangan kepala sekolah pada kartu peserta. Tidak seterbuka logo:
    // tanda tangan dipakai mengesahkan dokumen, jadi hanya pengelola yang
    // boleh mengambilnya.
    Route::get('ttd-kepala-sekolah', [BerkasSekolahController::class, 'ttd'])->name('ttd-kepala-sekolah');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // --- Profil akun yang sedang masuk ---
    Route::get('profil', [ProfilController::class, 'index'])->name('profil.index');
    Route::patch('profil', [ProfilController::class, 'update'])->name('profil.update');
    Route::put('profil/sandi', [ProfilController::class, 'ubahSandi'])->name('profil.sandi');

    // --- 1. Topik (+ Sinkron CP-TP-ATP dari database kurikulum) ---
    Route::get('topik/sinkron', [TopikController::class, 'sinkron'])->name('topik.sinkron');
    Route::post('topik/sinkron', [TopikController::class, 'sinkronJalankan'])->name('topik.sinkron.jalankan');
    Route::get('topik/export', [TopikController::class, 'export'])->name('topik.export');
    Route::delete('topik/hapus-massal', [TopikController::class, 'hapusMassal'])->name('topik.hapus-massal');
    Route::resource('topik', TopikController::class)->except('show');

    // --- 2. Bank soal (+ import Word & Excel) ---
    Route::get('soal/import', [ImportSoalController::class, 'form'])->name('soal.import.form');
    Route::post('soal/import/pratinjau', [ImportSoalController::class, 'pratinjau'])->name('soal.import.pratinjau');
    Route::post('soal/import/simpan', [ImportSoalController::class, 'simpan'])->name('soal.import.simpan');
    Route::post('soal/import/batal', [ImportSoalController::class, 'batal'])->name('soal.import.batal');
    Route::get('soal/import/template-excel', [ImportSoalController::class, 'templateExcel'])->name('soal.import.template-excel');
    Route::get('soal/import/template-word', [ImportSoalController::class, 'templateWord'])->name('soal.import.template-word');
    Route::post('soal/gambar', [SoalController::class, 'unggahGambar'])->name('soal.gambar');
    Route::post('soal/template/rakit', [TemplateSoalController::class, 'rakit'])->name('soal.template.rakit');
    Route::get('soal/export', [SoalController::class, 'export'])->name('soal.export');
    Route::patch('soal/{soal}/toggle', [SoalController::class, 'toggle'])->name('soal.toggle');
    Route::delete('soal/hapus-massal', [SoalController::class, 'hapusMassal'])->name('soal.hapus-massal');
    Route::post('soal/salin', [SoalController::class, 'salin'])->name('soal.salin');

    // Tarik bank soal dari aplikasi CBT lain — khusus admin. Didaftarkan
    // sebelum Route::resource('soal') supaya "soal/tarik" tidak tertangkap
    // sebagai soal/{soal}.
    Route::middleware('admin')->prefix('soal/tarik')->name('soal.tarik.')->group(function () {
        Route::get('/', [TarikSoalController::class, 'index'])->name('index');
        Route::post('/', [TarikSoalController::class, 'hubungkan'])->name('hubungkan')->middleware('throttle:10,1');
        Route::get('{tarik}', [TarikSoalController::class, 'show'])->name('show');
        Route::post('{tarik}/hubungkan-ulang', [TarikSoalController::class, 'hubungkanUlang'])->name('hubungkan-ulang')->middleware('throttle:10,1');
        Route::post('{tarik}/mulai', [TarikSoalController::class, 'mulai'])->name('mulai');
        Route::post('{tarik}/langkah', [TarikSoalController::class, 'langkah'])->name('langkah');
        Route::post('{tarik}/jeda', [TarikSoalController::class, 'jeda'])->name('jeda');
        Route::post('{tarik}/lanjutkan', [TarikSoalController::class, 'lanjutkan'])->name('lanjutkan');
        Route::delete('{tarik}', [TarikSoalController::class, 'destroy'])->name('destroy');
    });

    Route::resource('soal', SoalController::class);

    // --- 3. Pemilihan soal yang diujikan (paket soal) ---
    Route::get('paket-soal/{paket_soal}/kelola', [PaketSoalController::class, 'kelola'])->name('paket-soal.kelola');
    Route::post('paket-soal/{paket_soal}/soal', [PaketSoalController::class, 'tambahSoal'])->name('paket-soal.tambah-soal');
    Route::delete('paket-soal/{paket_soal}/soal', [PaketSoalController::class, 'lepasSoalMassal'])->name('paket-soal.lepas-massal');
    Route::delete('paket-soal/{paket_soal}/soal/{detail}', [PaketSoalController::class, 'hapusSoal'])->name('paket-soal.hapus-soal');
    Route::put('paket-soal/{paket_soal}/urutan', [PaketSoalController::class, 'simpanUrutan'])->name('paket-soal.urutan');
    Route::post('paket-soal/{paket_soal}/acak', [PaketSoalController::class, 'ambilAcak'])->name('paket-soal.acak');
    Route::get('paket-soal/{paket_soal}/preview', [PaketSoalController::class, 'preview'])->name('paket-soal.preview');
    Route::get('paket-soal/{paket_soal}/export', [PaketSoalController::class, 'export'])->name('paket-soal.export');
    Route::delete('paket-soal/hapus-massal', [PaketSoalController::class, 'hapusMassal'])->name('paket-soal.hapus-massal');
    Route::resource('paket-soal', PaketSoalController::class)->except('show');

    // --- 4. Registrasi ujian ---
    Route::get('ujian/{ujian}/peserta', [UjianController::class, 'peserta'])->name('ujian.peserta');
    Route::post('ujian/{ujian}/peserta/sinkron', [UjianController::class, 'sinkronPeserta'])->name('ujian.peserta.sinkron');
    // Pemilihan peserta per siswa — untuk ujian kelas moving (peserta lintas kelas).
    Route::get('ujian/{ujian}/peserta/pilih', [UjianController::class, 'pilihPeserta'])->name('ujian.peserta.pilih');
    Route::post('ujian/{ujian}/peserta/tambah', [UjianController::class, 'tambahPeserta'])->name('ujian.peserta.tambah');
    Route::delete('ujian/{ujian}/peserta/{peserta}', [UjianController::class, 'hapusPeserta'])->name('ujian.peserta.hapus');
    Route::patch('ujian/{ujian}/peserta/{peserta}/toggle', [UjianController::class, 'togglePeserta'])->name('ujian.peserta.toggle');
    Route::get('ujian/{ujian}/peserta/export', [UjianController::class, 'exportPeserta'])->name('ujian.peserta.export');
    Route::get('ujian/{ujian}/preview-soal', [UjianController::class, 'previewSoal'])->name('ujian.preview-soal');
    Route::patch('ujian/{ujian}/status', [UjianController::class, 'ubahStatus'])->name('ujian.status');
    Route::patch('ujian/{ujian}/token', [UjianController::class, 'tokenBaru'])->name('ujian.token');
    Route::delete('ujian/hapus-massal', [UjianController::class, 'hapusMassal'])->name('ujian.hapus-massal');
    Route::resource('ujian', UjianController::class)->except('show');

    // Cetak kartu peserta: satu kartu per siswa untuk jadwal-jadwal terpilih.
    Route::get('kartu-peserta', [KartuPesertaController::class, 'index'])->name('kartu-peserta.index');

    // --- 5. Hasil & laporan ujian ---
    Route::prefix('laporan')->name('laporan.')->group(function () {

        // 5a. Daftar nilai ujian
        Route::get('nilai', [NilaiController::class, 'index'])->name('nilai.index');
        Route::get('nilai/{ujian}', [NilaiController::class, 'show'])->name('nilai.show');
        Route::get('nilai/{ujian}/export', [NilaiController::class, 'export'])->name('nilai.export');
        Route::post('nilai/{ujian}/koreksi-ulang', [NilaiController::class, 'koreksiUlang'])->name('nilai.koreksi-ulang');
        Route::get('nilai/{ujian}/peserta/{peserta}', [NilaiController::class, 'detail'])->name('nilai.detail');
        Route::post('nilai/{ujian}/peserta/{peserta}/essay', [NilaiController::class, 'nilaiEssay'])->name('nilai.essay');

        // 5b. Statistik ujian
        Route::get('statistik', [StatistikController::class, 'index'])->name('statistik.index');
        Route::get('statistik/{ujian}', [StatistikController::class, 'show'])->name('statistik.show');
        Route::get('statistik/{ujian}/export', [StatistikController::class, 'export'])->name('statistik.export');

        // 5c. Analisis butir soal
        Route::get('analisis-butir', [AnalisisButirController::class, 'index'])->name('analisis.index');
        Route::get('analisis-butir/{ujian}', [AnalisisButirController::class, 'show'])->name('analisis.show');
        Route::get('analisis-butir/{ujian}/export', [AnalisisButirController::class, 'export'])->name('analisis.export');

        // 5d. Remidial
        Route::get('remidial', [RemidialController::class, 'index'])->name('remidial.index');
        Route::get('remidial/{ujian}', [RemidialController::class, 'show'])->name('remidial.show');
        Route::get('remidial/{ujian}/export', [RemidialController::class, 'export'])->name('remidial.export');
        Route::post('remidial/{ujian}', [RemidialController::class, 'simpan'])->name('remidial.simpan');
        Route::post('remidial/{ujian}/nilai-akhir', [RemidialController::class, 'nilaiAkhir'])->name('remidial.nilai-akhir');
        Route::post('remidial/{ujian}/buat-ujian', [RemidialController::class, 'buatUjian'])->name('remidial.buat-ujian');
        Route::delete('remidial/{ujian}/{tindak_lanjut}', [RemidialController::class, 'hapus'])->name('remidial.hapus');

        // 5e. Pengayaan
        Route::get('pengayaan', [PengayaanController::class, 'index'])->name('pengayaan.index');
        Route::get('pengayaan/{ujian}', [PengayaanController::class, 'show'])->name('pengayaan.show');
        Route::get('pengayaan/{ujian}/export', [PengayaanController::class, 'export'])->name('pengayaan.export');
        Route::post('pengayaan/{ujian}', [PengayaanController::class, 'simpan'])->name('pengayaan.simpan');
        Route::post('pengayaan/{ujian}/nilai-akhir', [PengayaanController::class, 'nilaiAkhir'])->name('pengayaan.nilai-akhir');
        Route::delete('pengayaan/{ujian}/{tindak_lanjut}', [PengayaanController::class, 'hapus'])->name('pengayaan.hapus');

        // 5f. Susulan
        Route::get('susulan', [SusulanController::class, 'index'])->name('susulan.index');
        Route::get('susulan/{ujian}', [SusulanController::class, 'show'])->name('susulan.show');
        Route::get('susulan/{ujian}/export', [SusulanController::class, 'export'])->name('susulan.export');
        Route::post('susulan/{ujian}', [SusulanController::class, 'simpan'])->name('susulan.simpan');
        Route::post('susulan/{ujian}/nilai-akhir', [SusulanController::class, 'nilaiAkhir'])->name('susulan.nilai-akhir');
        Route::post('susulan/{ujian}/buat-ujian', [SusulanController::class, 'buatUjian'])->name('susulan.buat-ujian');
        Route::delete('susulan/{ujian}/{tindak_lanjut}', [SusulanController::class, 'hapus'])->name('susulan.hapus');
    });

    // --- 6. Monitoring ujian ---
    Route::get('monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::get('monitoring/{ujian}', [MonitoringController::class, 'show'])->name('monitoring.show');
    Route::get('monitoring/{ujian}/data', [MonitoringController::class, 'data'])->name('monitoring.data');
    Route::get('monitoring/{ujian}/jejak', [MonitoringController::class, 'jejak'])->name('monitoring.jejak');
    Route::get('monitoring/{ujian}/export', [MonitoringController::class, 'export'])->name('monitoring.export');
    Route::post('monitoring/{ujian}/peserta/{peserta}/reset', [MonitoringController::class, 'reset'])->name('monitoring.reset');
    Route::post('monitoring/{ujian}/peserta/{peserta}/selesai', [MonitoringController::class, 'selesaikan'])->name('monitoring.selesai');
    Route::post('monitoring/{ujian}/peserta/{peserta}/buka-kunci', [MonitoringController::class, 'bukaKunci'])->name('monitoring.buka-kunci');
    Route::post('monitoring/{ujian}/peserta/{peserta}/blokir', [MonitoringController::class, 'blokir'])->name('monitoring.blokir');
    Route::post('monitoring/{ujian}/peserta/{peserta}/buka-blokir', [MonitoringController::class, 'bukaBlokir'])->name('monitoring.buka-blokir');
    Route::post('monitoring/{ujian}/buka-kunci-semua', [MonitoringController::class, 'bukaKunciSemua'])->name('monitoring.buka-kunci-semua');
    Route::post('monitoring/{ujian}/peserta/{peserta}/izinkan-ulang', [MonitoringController::class, 'izinkanUlang'])->name('monitoring.izinkan-ulang');
    Route::post('monitoring/{ujian}/izinkan-ulang-semua', [MonitoringController::class, 'izinkanUlangSemua'])->name('monitoring.izinkan-ulang-semua');
    Route::post('monitoring/{ujian}/selesai-semua', [MonitoringController::class, 'selesaikanSemua'])->name('monitoring.selesai-semua');
    Route::post('monitoring/{ujian}/peserta/{peserta}/tambah-waktu', [MonitoringController::class, 'tambahWaktu'])->name('monitoring.tambah-waktu');
    Route::post('monitoring/{ujian}/tambah-waktu', [MonitoringController::class, 'tambahWaktuSemua'])->name('monitoring.tambah-waktu-semua');

    // --- Data referensi dari Data Center (read-only, khusus admin/operator) ---
    Route::middleware('admin')->prefix('referensi')->name('referensi.')->group(function () {
        Route::get('siswa', [Ref::class, 'siswa'])->name('siswa');
        Route::get('siswa/export', [Ref::class, 'exportSiswa'])->name('siswa.export');
        Route::get('guru', [Ref::class, 'guru'])->name('guru');
        Route::get('wali-kelas', [Ref::class, 'waliKelas'])->name('wali-kelas');
        Route::get('guru-mapel', [Ref::class, 'guruMapel'])->name('guru-mapel');
        Route::get('mata-pelajaran', [Ref::class, 'mapel'])->name('mapel');
        Route::get('tingkat-kelas', [Ref::class, 'tingkatKelas'])->name('tingkat-kelas');
        Route::get('tahun-ajaran', [Ref::class, 'tahunAjaran'])->name('tahun-ajaran');
    });

    // --- 7. Log login & pengguna (khusus admin) ---
    Route::middleware('admin')->group(function () {
        Route::get('log-login', [LogLoginController::class, 'index'])->name('log-login.index');
        Route::get('log-login/export', [LogLoginController::class, 'export'])->name('log-login.export');
        Route::delete('log-login', [LogLoginController::class, 'bersihkan'])->name('log-login.bersihkan');
        Route::post('log-login/buka-blokir', [LogLoginController::class, 'bukaBlokir'])->name('log-login.buka-blokir');
        Route::post('log-login/buka-semua-blokir', [LogLoginController::class, 'bukaSemuaBlokir'])->name('log-login.buka-semua-blokir');

        Route::delete('pengguna/hapus-massal', [PenggunaController::class, 'hapusMassal'])->name('pengguna.hapus-massal');
        Route::resource('pengguna', PenggunaController::class)->except('show');

        Route::get('pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
        Route::put('pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');
        Route::put('pengaturan/alamat-aplikasi', [PengaturanController::class, 'alamatAplikasi'])->name('pengaturan.alamat-aplikasi');
        Route::put('pengaturan/keamanan-ujian', [PengaturanController::class, 'keamananUjian'])->name('pengaturan.keamanan-ujian');

        // Kinerja & cache — dibatasi lagi ke peran admin di controllernya.
        Route::get('kinerja', [KinerjaController::class, 'index'])->name('kinerja.index');
        // Keduanya POST, bukan PUT: halaman ini satu formulir dengan dua tombol
        // (uji dan simpan), dan formaction tidak bisa ikut mengganti metode
        // yang sudah disamarkan _method.
        Route::post('kinerja/uji', [KinerjaController::class, 'uji'])->name('kinerja.uji');
        Route::post('kinerja', [KinerjaController::class, 'simpan'])->name('kinerja.simpan');

        // Cadangan & pemulihan — dibatasi lagi ke peran admin di controllernya.
        Route::get('cadangan', [CadanganController::class, 'index'])->name('cadangan.index');
        Route::post('cadangan', [CadanganController::class, 'buat'])->name('cadangan.buat');
        Route::post('cadangan/unggah', [CadanganController::class, 'unggah'])->name('cadangan.unggah');
        Route::get('cadangan/{nama}/unduh', [CadanganController::class, 'unduh'])->name('cadangan.unduh')->where('nama', '[A-Za-z0-9._-]+');
        Route::post('cadangan/{nama}/pulihkan', [CadanganController::class, 'pulihkan'])->name('cadangan.pulihkan')->where('nama', '[A-Za-z0-9._-]+');
        Route::delete('cadangan/{nama}', [CadanganController::class, 'hapus'])->name('cadangan.hapus')->where('nama', '[A-Za-z0-9._-]+');
    });
});

// ---------------------------------------------------------------------------
// Ruang ujian peserta
// ---------------------------------------------------------------------------
Route::middleware('siswa')->prefix('siswa')->name('siswa.')->group(function () {
    Route::get('profil', [ProfilController::class, 'siswa'])->name('profil');
    Route::put('profil/sandi', [ProfilController::class, 'ubahSandiSiswa'])->name('profil.sandi');
    Route::get('ujian', [UjianSiswaController::class, 'index'])->name('ujian.index');
    Route::get('ujian/{peserta}', [UjianSiswaController::class, 'konfirmasi'])->name('ujian.konfirmasi');
    Route::post('ujian/{peserta}/mulai', [UjianSiswaController::class, 'mulai'])->name('ujian.mulai');
    Route::get('ujian/{peserta}/kerjakan', [UjianSiswaController::class, 'kerjakan'])->name('ujian.kerjakan');
    Route::post('ujian/{peserta}/simpan', [UjianSiswaController::class, 'simpan'])->name('ujian.simpan');
    Route::post('ujian/{peserta}/keluar', [UjianSiswaController::class, 'catatKeluar'])->name('ujian.keluar');
    Route::post('ujian/{peserta}/pelanggaran', [UjianSiswaController::class, 'pelanggaran'])->name('ujian.pelanggaran');
    Route::get('ujian/{peserta}/pengawasan', [UjianSiswaController::class, 'statusPengawasan'])->name('ujian.pengawasan');
    Route::post('ujian/{peserta}/selesai', [UjianSiswaController::class, 'selesai'])->name('ujian.selesai');
    Route::get('ujian/{peserta}/hasil', [UjianSiswaController::class, 'hasil'])->name('ujian.hasil');
});
