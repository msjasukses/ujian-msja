// Skenario video panduan, satu entri per modul/menu.
// Teks tiap langkah tampil sebagai takarir di video sekaligus menjadi
// keterangan tertulis di halaman panduan. <b>…</b> menandai nama tombol/menu.
import { SANDI_CONTOH } from './config.mjs';

const menu = (r, teks) => r.page.locator('#sidebar a:visible, #sidebar button:visible', { hasText: teks });
// Pilihan jawaban yang tampil pada soal aktif (apa pun jenis soalnya).
const opsi = (r, n) => r.page.locator('main label:visible:not(.saklar-ragu)').nth(n);
const tombol = (r, teks) => r.page.locator('main a.btn:visible, main button:visible', { hasText: teks });

export const MODUL = [
  // -------------------------------------------------------------------------
  {
    id: '01-masuk-dashboard', kelompok: 'Memulai', judul: 'Masuk Aplikasi & Dashboard',
    ringkas: 'Cara login sebagai admin, guru, atau siswa, membaca Dashboard, dan mengubah profil serta kata sandi.',
    tanpaSesi: true, mulai: '/login',
    async jalan(r) {
      await r.langkah('Buka alamat aplikasi ujian di peramban. Halaman <b>Masuk</b> dipakai oleh semua pengguna: admin/operator, guru, dan siswa.', async () => {
        await r.tunjuk('form');
      });
      await r.langkah('Isi <b>Email / NIP / NISN</b>. Admin & operator memakai email, guru memakai NIP, dan siswa memakai NISN.', async () => {
        await r.ketik('#username', 'admin@ujian.test');
      });
      await r.langkah('Isi <b>Kata Sandi</b>. Guru dan siswa memakai kata sandi yang sama dengan aplikasi Data Center. Ikon mata menampilkan sandi yang diketik.', async () => {
        await r.ketik('#password', 'password');
      });
      await r.langkah('Tekan <b>Login</b>. Aplikasi mengenali perannya sendiri dan membuka halaman yang sesuai.', async () => {
        await r.klik('.tombol-masuk');
      });
      await r.langkah('Inilah <b>Dashboard</b>. Kartu di atas merangkum jumlah topik, butir soal, paket soal, dan ujian yang sedang aktif.', async () => {
        await r.tunjuk('main .row >> nth=0');
      });
      await r.langkah('<b>Ujian terdekat</b> menampilkan jadwal yang akan berlangsung, sedangkan <b>Komposisi bank soal</b> memperlihatkan sebaran jenis soal.', async () => {
        await r.tunjuk(r.page.getByText('Ujian terdekat'));
        await r.tunjuk(r.page.getByText('Komposisi bank soal'));
      });
      await r.langkah('Di bagian bawah ada <b>Aktivitas login terakhir</b> untuk memantau siapa saja yang masuk ke aplikasi.', async () => {
        await r.tunjuk(r.page.getByText('Aktivitas login terakhir'));
      });
      await r.langkah('Menu di sisi kiri dikelompokkan sesuai alur kerja: <b>Penyusunan Soal → Pelaksanaan → Hasil & Laporan</b>, lalu Data Referensi dan Sistem.', async () => {
        await r.keAtas();
        await r.tunjuk('#sidebar');
      });
      await r.langkah('Klik nama akun di pojok kanan atas untuk membuka <b>Profil Saya</b> atau untuk <b>Keluar</b>.', async () => {
        await r.klik(r.page.locator('header button, header .dropdown-toggle').filter({ hasText: 'Administrator' }), { tunggu: false });
      });
      await r.langkah('Di <b>Profil Saya</b> Anda dapat mengubah nama & email, mengganti kata sandi, dan melihat riwayat masuk akun sendiri.', async () => {
        await r.buka('/profil');
        await r.tunjuk(r.page.getByText('Ubah Kata Sandi').first());
      });
      await r.langkah('Untuk mengganti sandi: isi kata sandi saat ini, kata sandi baru, ulangi, lalu tekan <b>Ubah kata sandi</b>.', async () => {
        await r.tunjuk(r.page.locator('input[type=password]').first());
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '02-topik', kelompok: 'Penyusunan Soal', judul: 'Topik',
    ringkas: 'Membuat topik materi sebagai payung butir soal, secara manual atau ditarik dari CP-TP-ATP kurikulum.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Topik</b>. Topik adalah materi atau kompetensi yang menjadi payung bagi butir-butir soal.', async () => {
        await r.klik(menu(r, 'Topik'));
      });
      await r.langkah('Daftar topik dapat disaring menurut <b>mata pelajaran</b>, <b>tingkat</b>, dan <b>sumber</b>. Kolom <b>Soal</b> menunjukkan berapa butir yang memakai topik itu.', async () => {
        await r.tunjuk('main form:visible');
      });
      await r.langkah('Tekan <b>Tambah Topik</b> untuk membuat topik secara manual.', async () => {
        await r.klik(tombol(r, 'Tambah Topik'));
      });
      await r.langkah('Isi <b>Kode</b> dan <b>Nama topik</b>. Kolom Elemen, CP, TP, ATP, dan Indikator/KKTP bersifat opsional sebagai pelengkap administrasi.', async () => {
        await r.ketik('input[name=kode_topik]', 'IPA-7-05');
        await r.ketik('input[name=nama_topik]', 'Zat dan Perubahannya');
        await r.ketik('textarea[name=tujuan_pembelajaran]', 'Peserta didik dapat membedakan perubahan fisika dan perubahan kimia.', { delay: 20 });
      });
      await r.langkah('Tentukan <b>Penempatan</b>: mata pelajaran, tingkat kelas, semester, dan tahun ajaran. Topik nanti dipakai untuk menyaring soal.', async () => {
        await r.pilih('mata_pelajaran_id', 'Ilmu Pengetahuan Alam');
        await r.pilih('tingkat_kelas_id', 'Kelas 7');
        await r.pilih('semester', 'Ganjil');
      });
      await r.langkah('Tekan <b>Simpan</b>. Topik baru langsung muncul di daftar.', async () => {
        await r.klik(tombol(r, 'Simpan'));
      });
      await r.langkah('Bila sekolah memakai aplikasi SIM Kurikulum, tekan <b>Sinkron CP-TP-ATP</b> untuk menarik pemetaan kurikulum menjadi topik secara otomatis.', async () => {
        await r.klik(tombol(r, 'Sinkron CP-TP-ATP'));
      });
      await r.langkah('Pilih mata pelajaran, tingkat, dan semester, lalu <b>Tampilkan</b> untuk melihat calon topik. Tekan <b>Jalankan Sinkron</b> untuk menyimpannya.', async () => {
        await r.tunjuk('main form:visible');
        await r.tunjuk(tombol(r, 'Jalankan Sinkron'));
      });
      await r.langkah('Kembali ke daftar, topik juga dapat diunduh dengan <b>Export Excel</b> atau dihapus beberapa sekaligus dengan mencentangnya lalu <b>Hapus terpilih</b>.', async () => {
        await r.buka('/topik');
        await r.tunjuk(tombol(r, 'Export Excel'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '03-bank-soal', kelompok: 'Penyusunan Soal', judul: 'Bank Soal — Input Soal',
    ringkas: 'Mengelola kumpulan butir soal dan menulis soal baru: pilihan ganda, PG kompleks, essay, penjodohan, dan benar/salah.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Bank Soal</b>. Semua butir soal dari semua jenis tersimpan di sini.', async () => {
        await r.klik(menu(r, 'Bank Soal'));
        const sub = menu(r, 'Daftar Soal');
        if (await sub.count()) await r.klik(sub);
        else await r.buka('/soal');
      });
      await r.langkah('Saring soal menurut <b>pertanyaan</b>, <b>jenis</b>, <b>topik</b>, atau <b>mapel</b>. Tiap baris menampilkan kunci, bobot, dan tingkat kesukaran.', async () => {
        await r.tunjuk('main form:visible');
      });
      await r.langkah('Tombol di atas tabel: <b>Import Word / Excel</b>, <b>Export Excel</b>, <b>Template Soal</b>, dan <b>Input Soal</b>. Kita mulai dengan Input Soal.', async () => {
        await r.klik(tombol(r, 'Input Soal'));
      });
      await r.langkah('Pilih <b>Jenis Soal</b>. Formulir di bawahnya menyesuaikan: opsi jawaban untuk PG, pernyataan untuk benar/salah, rubrik untuk essay, atau pasangan untuk penjodohan.', async () => {
        await r.klik('label[for=jenis-essay]', { tunggu: false });
        await r.klik('label[for=jenis-pg]', { tunggu: false });
      });
      await r.langkah('Tulis <b>Pertanyaan</b> pada kotak penyunting. Tersedia papan simbol, rumus matematika, huruf Yunani, teks Arab, gambar, serta audio/video.', async () => {
        await r.ketik('.editor-kaya >> nth=0', 'Perubahan wujud dari cair menjadi padat disebut ...', { kosongkan: false });
        await r.tunjuk('#tombolRumus');
      });
      await r.langkah('Isi teks setiap <b>Opsi Jawaban</b>. Tekan <b>Tambah opsi</b> bila perlu lebih dari empat pilihan.', async () => {
        const opsi = ['mencair', 'membeku', 'menguap', 'mengembun'];
        const ed = r.page.locator('input[name="opsi_text[]"] + .editor-kaya, input[name="opsi_text[]"] ~ .editor-kaya');
        for (let i = 0; i < opsi.length; i++) await r.ketik(ed.nth(i), opsi[i], { kosongkan: false });
      });
      await r.langkah('Centang kotak di depan opsi yang benar sebagai <b>Kunci Jawaban</b>.', async () => {
        await r.klik(r.page.locator('input[name="kunci_pg[]"]').nth(1), { tunggu: false });
      });
      await r.langkah('Tulis <b>Pembahasan</b> bila ingin siswa melihat penjelasan jawaban setelah ujian.', async () => {
        const ed = r.page.locator('textarea[name=pembahasan] ~ .editor-kaya, textarea[name=pembahasan] + .editor-kaya');
        await r.ketik(ed, 'Membeku adalah perubahan wujud dari cair menjadi padat karena pelepasan kalor.', { kosongkan: false, delay: 20 });
      });
      await r.langkah('Atur <b>Penempatan & Atribut</b>: topik, mata pelajaran, tingkat kelas, bobot nilai, tingkat kesukaran, dan level kognitif.', async () => {
        await r.pilih('topik_id', 'Zat');
        await r.pilih('mata_pelajaran_id', 'Ilmu Pengetahuan Alam');
        await r.pilih('tingkat_kelas_id', 'Kelas 7');
        await r.pilih('tingkat_kesukaran', 'Mudah');
        await r.pilih('level_kognitif', 'C1');
      });
      await r.langkah('Tekan <b>Simpan</b>, atau <b>Simpan & input soal berikutnya</b> untuk langsung menulis butir selanjutnya.', async () => {
        await r.klik(tombol(r, 'Simpan').first());
      });
      await r.langkah('Butir baru masuk ke daftar. Ikon pada tiap baris dipakai untuk melihat, mengubah, menonaktifkan, atau menghapus soal; beberapa soal juga dapat <b>disalin</b> ke topik lain sekaligus.', async () => {
        await r.tunjuk('main table tbody tr >> nth=0');
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '04-import-soal', kelompok: 'Penyusunan Soal', judul: 'Import Soal dari Word / Excel',
    ringkas: 'Mengunggah banyak soal sekaligus dari naskah Microsoft Word (.docx) atau berkas Excel (.xlsx/.csv).',
    mulai: '/soal',
    async jalan(r) {
      await r.langkah('Dari <b>Bank Soal</b>, tekan <b>Import Word / Excel</b>.', async () => {
        await r.klik(tombol(r, 'Import Word / Excel'));
      });
      await r.langkah('Pilih <b>Sumber berkas</b>: Word (.docx) untuk naskah soal biasa, atau Excel (.xlsx / .csv) untuk soal dalam bentuk tabel.', async () => {
        await r.tunjuk(r.page.getByText('Sumber berkas'));
      });
      await r.langkah('Unduh <b>Contoh</b> naskah Word atau <b>Template</b> Excel terlebih dahulu, lalu tulis soal mengikuti format pada contoh tersebut.', async () => {
        await r.tunjuk(tombol(r, 'Contoh'));
        await r.klik(r.page.locator('main label:visible, main button:visible', { hasText: 'Excel (.xlsx' }), { tunggu: false });
        await r.tunjuk(tombol(r, 'Template'));
        await r.klik(r.page.locator('main label:visible, main button:visible', { hasText: 'Word (.docx)' }), { tunggu: false });
      });
      await r.langkah('Panduan format ada di sisi kanan: penomoran soal, penulisan opsi A–E, penanda kunci, serta cara menulis soal essay, penjodohan, dan benar/salah.', async () => {
        await r.tunjuk(r.page.getByText('Format naskah Word'));
      });
      await r.langkah('Pilih <b>Berkas</b>, lalu tentukan <b>Topik</b>, <b>Mata pelajaran</b>, dan <b>Tingkat kelas</b> yang akan diberikan ke semua soal hasil import.', async () => {
        await r.tunjuk('input[type=file]');
        await r.pilih('topik_id', 'Zat');
      });
      await r.langkah('Tekan <b>Baca & Tampilkan Pratinjau</b>. Aplikasi menampilkan hasil pembacaan dan menandai butir yang formatnya keliru.', async () => {
        await r.tunjuk(tombol(r, 'Baca & Tampilkan Pratinjau'));
      });
      await r.langkah('Periksa pratinjau. Bila sudah sesuai, tekan <b>Simpan</b> untuk memasukkan semua butir ke bank soal, atau <b>Batal</b> untuk mengulang.', async () => {
        await r.catatan('💡 Perbaiki naskah lalu unggah ulang bila ada butir yang ditandai merah.');
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '05-paket-soal', kelompok: 'Penyusunan Soal', judul: 'Pemilihan Soal Diujikan (Paket Soal)',
    ringkas: 'Menyusun paket soal: kumpulan butir terpilih dari bank soal yang siap dipasang ke jadwal ujian.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Pemilihan Soal Diujikan</b>. Paket soal adalah kumpulan butir yang nanti dipasang ke jadwal ujian.', async () => {
        await r.klik(menu(r, 'Pemilihan Soal Diujikan'));
      });
      await r.langkah('Daftar menunjukkan jumlah <b>butir</b> tiap paket dan berapa kali paket itu <b>dipakai ujian</b>. Tekan <b>Buat Paket</b>.', async () => {
        await r.klik(tombol(r, 'Buat Paket'));
      });
      await r.langkah('Isi <b>Nama paket</b> (kode dibuat otomatis), lalu pilih mata pelajaran, tingkat kelas, jenis ujian, dan semester.', async () => {
        await r.ketik('input[name=nama_paket]', 'Ulangan Harian IPA Kelas 7 — Zat');
        await r.pilih('mata_pelajaran_id', 'Ilmu Pengetahuan Alam');
        await r.pilih('tingkat_kelas_id', 'Kelas 7');
        await r.pilih('jenis_ujian', 'Ulangan Harian');
      });
      await r.langkah('<b>Pengacakan Bawaan</b>: centang Acak urutan soal dan Acak isi opsi agar setiap siswa mendapat susunan berbeda.', async () => {
        await r.tunjuk('#acak_soal');
        await r.tunjuk('#acak_opsi');
      });
      await r.langkah('Tekan <b>Simpan & Pilih Soal</b>.', async () => {
        await r.klik(tombol(r, 'Simpan & Pilih Soal'));
      });
      await r.langkah('Halaman kelola terbagi dua: kiri <b>Soal dalam Paket</b>, kanan <b>Bank Soal Tersedia</b> yang dapat disaring menurut jenis, kesukaran, dan topik.', async () => {
        await r.tunjuk(r.page.getByText('Bank Soal Tersedia'));
      });
      await r.langkah('Centang soal yang diinginkan lalu tekan <b>Tambahkan yang dicentang</b>.', async () => {
        const cb = r.page.locator('form[action$="/soal"] input[type=checkbox][name]:visible');
        const n = Math.min(await cb.count(), 4);
        for (let i = 0; i < n; i++) await r.klik(cb.nth(i), { tunggu: false, tahan: 300 });
        await r.klik(tombol(r, 'Tambahkan yang dicentang'));
      });
      await r.langkah('Atau gunakan <b>Ambil acak</b>: tentukan berapa soal mudah, sedang, dan sukar, lalu aplikasi memilihkannya secara acak.', async () => {
        await r.klik(tombol(r, 'Ambil acak'), { tunggu: false });
      });
      await r.langkah('Urutan dan <b>bobot</b> setiap butir dapat diubah langsung di tabel, lalu tekan <b>Simpan urutan & bobot</b>.', async () => {
        await r.tunjuk('input[name^=bobot]');
        await r.tunjuk(tombol(r, 'Simpan urutan & bobot'));
      });
      await r.langkah('Tekan <b>Preview</b> untuk melihat tampilan paket seperti naskah ujian, atau <b>Export</b> untuk mengunduhnya.', async () => {
        await r.tunjuk(tombol(r, 'Preview'));
      });
      await r.langkah('Setelah paket lengkap, tekan <b>Jadwalkan ujian dengan paket ini</b> untuk lanjut ke Registrasi Ujian.', async () => {
        await r.tunjuk(tombol(r, 'Jadwalkan ujian'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '06-registrasi-ujian', kelompok: 'Pelaksanaan', judul: 'Registrasi Ujian (Jadwal & Peserta)',
    ringkas: 'Menjadwalkan ujian, memilih paket soal dan kelas peserta, menetapkan token, KKM, dan aturan keamanan.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Registrasi Ujian</b>. Di sini semua jadwal ujian beserta token, jumlah peserta, dan statusnya ditampilkan.', async () => {
        await r.klik(menu(r, 'Registrasi Ujian'));
      });
      await r.langkah('Tekan <b>Registrasi Ujian</b> untuk membuat jadwal baru.', async () => {
        await r.klik(tombol(r, 'Registrasi Ujian'));
      });
      await r.langkah('<b>Identitas Ujian</b>: isi nama ujian dan pilih <b>Paket soal</b>. Tombol <b>Preview soal</b> menampilkan isi paket yang dipilih.', async () => {
        await r.ketik('input[name=nama_ujian]', 'Ulangan Harian IPA Kelas 7 — Zat');
        await r.pilih('paket_soal_id', 'PTS Ganjil IPA');
        await r.pilih('semester', 'Ganjil');
      });
      await r.langkah('<b>Status</b>: Draft untuk persiapan, <b>Aktif</b> agar ujian bisa dikerjakan siswa, dan Selesai untuk menutupnya.', async () => {
        await r.pilih('status', 'Aktif');
      });
      await r.langkah('<b>Waktu Pelaksanaan</b>: jendela waktu mulai–selesai ujian dibuka, serta <b>durasi</b> pengerjaan tiap siswa dalam menit.', async () => {
        await r.tunjuk('input[name=waktu_mulai]');
        await r.ketik('input[name=durasi_menit]', '60');
      });
      await r.langkah('<b>Peserta Ujian</b>: centang kelas yang ikut. Untuk kelas moving, pilih mode <b>Kelas moving</b> agar dapat memilih siswa lintas kelas.', async () => {
        await r.klik('#kelas-10', { tunggu: false });
        await r.klik('#kelas-11', { tunggu: false });
      });
      await r.langkah('<b>Aturan Ujian</b>: isi <b>Token</b> yang akan dibacakan pengawas, <b>KKM</b>, serta pilihan acak soal/opsi dan tampilkan nilai ke siswa.', async () => {
        await r.ketik('input[name=token]', 'ZAT7UH');
        await r.ketik('input[name=kkm]', '75');
        await r.tunjuk('#tampilkan_hasil');
      });
      await r.langkah('<b>Proteksi Kecurangan</b>: proteksi ketat mewajibkan layar penuh dan mencatat siswa yang berpindah tab; lembar dapat dikunci setelah sejumlah pelanggaran, atau diwajibkan lewat ExamBro.', async () => {
        await r.tunjuk('#proteksi_ketat');
        await r.tunjuk('#maks_pelanggaran');
      });
      await r.langkah('Tekan <b>Simpan</b>. Peserta dari kelas yang dipilih terdaftar otomatis.', async () => {
        await r.klik(tombol(r, 'Simpan'));
      });
      await r.langkah('Buka daftar peserta sebuah ujian untuk melihat NISN, kelas, nomor peserta, status, dan nilai tiap siswa.', async () => {
        await r.buka('/ujian/2/peserta');
      });
      await r.langkah('Dari sini Anda dapat membuat <b>Token baru</b>, <b>Ubah status</b>, <b>Tambah Peserta</b>, <b>Sinkron Peserta</b> dengan data kelas terbaru, <b>Export Daftar Hadir</b>, dan <b>Cetak Kartu Peserta</b>.', async () => {
        await r.tunjuk(tombol(r, 'Token baru'));
        await r.tunjuk(tombol(r, 'Sinkron Peserta'));
        await r.tunjuk(tombol(r, 'Export Daftar Hadir'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '07-kartu-peserta', kelompok: 'Pelaksanaan', judul: 'Kartu Peserta',
    ringkas: 'Mencetak kartu peserta ujian — satu kartu per siswa memuat semua jadwal ujian terpilih.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Kartu Peserta</b>.', async () => {
        await r.klik(menu(r, 'Kartu Peserta'));
      });
      await r.langkah('Pilih satu atau beberapa <b>Jadwal ujian</b>. Satu kartu akan memuat seluruh jadwal terpilih yang diikuti siswa tersebut.', async () => {
        await r.tunjuk('select[name="ujian_id[]"] + .select2, select[name="ujian_id[]"]');
      });
      await r.langkah('Pilih <b>Kelas</b> dan isi <b>Nama kegiatan</b> yang tercetak di kop kartu, misalnya "Penilaian Akhir Semester".', async () => {
        await r.pilih('rombongan_belajar_id', '7-1');
        await r.ketik('input[name=judul]', 'Penilaian Akhir Semester Ganjil');
      });
      await r.langkah('Tekan <b>Tampilkan</b> untuk melihat pratinjau kartu.', async () => {
        await r.klik(tombol(r, 'Tampilkan'));
      });
      await r.langkah('Kartu memuat logo & kop sekolah, identitas siswa, nomor peserta, akun login, jadwal ujian, serta tanda tangan kepala sekolah.', async () => {
        await r.gulir(380);
      });
      await r.langkah('Tekan <b>Cetak Kartu</b>. Gunakan kertas A4; beberapa kartu tercetak dalam satu halaman.', async () => {
        await r.keAtas();
        await r.klik(tombol(r, 'Cetak Kartu'), { tunggu: false });
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '08-monitoring', kelompok: 'Pelaksanaan', judul: 'Monitoring Ujian',
    ringkas: 'Mengawasi ujian secara langsung: status tiap siswa, sisa waktu, pelanggaran, serta tindakan pengawas.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Monitoring Ujian</b>. Daftar memperlihatkan jumlah peserta terdaftar, sedang mengerjakan, selesai, dan yang melanggar.', async () => {
        await r.klik(menu(r, 'Monitoring Ujian'));
      });
      await r.langkah('Tekan <b>Pantau</b> pada ujian yang sedang berlangsung.', async () => {
        await r.klik(r.page.locator('main tr', { hasText: 'Teks Deskripsi' }).locator('a, button').filter({ hasText: 'Pantau' }));
      });
      await r.langkah('Tabel peserta diperbarui otomatis: status, jumlah soal terjawab, <b>sisa waktu</b>, nilai sementara, jumlah <b>pelanggaran</b>, dan perangkat yang dipakai.', async () => {
        await r.tunjuk('main table thead');
      });
      await r.langkah('Saring peserta menurut nama, <b>status</b> (belum mulai, sedang mengerjakan, selesai, melanggar), atau kelas.', async () => {
        await r.pilih('status', 'Sedang mengerjakan');
      });
      await r.langkah('Kolom <b>Aksi</b> berisi tindakan per siswa: tambah waktu, izinkan ulang, buka kunci, blokir, reset, atau kumpulkan paksa lembar jawabannya.', async () => {
        await r.tunjuk('main table tbody tr >> nth=0 >> td >> nth=-1');
      });
      await r.langkah('<b>Tambah Waktu</b> memberi menit tambahan untuk semua siswa — misalnya saat listrik padam. Alasannya tercatat di Jejak Aktivitas.', async () => {
        await r.klik(tombol(r, 'Tambah Waktu'), { tunggu: false });
        await r.ketik('#menit_semua', '10');
        await r.ketik('#alasan_semua', 'Gangguan jaringan');
        await r.klik(r.page.locator('.modal.show button', { hasText: 'Batal' }), { tunggu: false });
      });
      await r.langkah('Tombol lain di atas: <b>Izinkan Ulang Semua</b>, <b>Kumpulkan Semua</b> untuk menutup ujian, dan <b>Export</b> rekap pengawasan.', async () => {
        await r.tunjuk(tombol(r, 'Kumpulkan Semua'));
      });
      await r.langkah('<b>Jejak Aktivitas</b> mencatat kapan siswa mulai, keluar dari layar penuh, berpindah tab, hingga mengumpulkan.', async () => {
        await r.klik(tombol(r, 'Jejak Aktivitas'), { tunggu: false });
        await r.gulir(400);
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '09-ujian-siswa', kelompok: 'Pelaksanaan', judul: 'Mengerjakan Ujian (Tampilan Siswa)',
    ringkas: 'Alur siswa dari login, memasukkan token, menjawab soal, menandai ragu-ragu, hingga mengumpulkan dan melihat hasil.',
    tanpaSesi: true, mulai: '/login',
    async jalan(r) {
      await r.langkah('Siswa membuka alamat aplikasi dan login memakai <b>NISN</b> serta kata sandi Data Center.', async () => {
        await r.ketik('#username', '0010000184');
        await r.ketik('#password', SANDI_CONTOH);
        await r.klik('.tombol-masuk');
      });
      await r.langkah('Halaman <b>Ujian Saya</b> menampilkan ujian yang bisa dikerjakan sekarang, sisa waktu jendela ujian, dan ujian yang sudah selesai.', async () => {
        await r.tunjuk(r.page.getByText('Ujian yang bisa dikerjakan sekarang'));
      });
      await r.langkah('Tekan <b>Mulai Ujian</b> pada ujian yang dituju.', async () => {
        await r.klik(r.page.locator('a', { hasText: 'Mulai Ujian' }).last());
      });
      await r.langkah('Baca ketentuan ujian, lalu masukkan <b>Token ujian</b> yang dibacakan pengawas di ruang ujian.', async () => {
        await r.ketik('#token', 'IPA7PTS');
      });
      await r.langkah('Tekan <b>Mulai Ujian Sekarang</b>. Hitung mundur berjalan sejak tombol ini ditekan.', async () => {
        await r.klik(r.page.locator('button', { hasText: 'Mulai Ujian Sekarang' }));
      });
      await r.langkah('Pilih jawaban dengan mengklik opsinya. Jawaban <b>tersimpan otomatis</b> setiap kali dipilih atau diketik.', async () => {
        await r.klik(opsi(r, 3), { tunggu: false });
      });
      await r.langkah('Belum yakin? Nyalakan <b>Ragu-ragu</b>. Nomor soal akan bertanda kuning di panel navigasi.', async () => {
        await r.klik(r.page.locator('label.saklar-ragu:visible'), { tunggu: false });
      });
      await r.langkah('Tekan <b>Berikutnya</b> atau klik nomor pada <b>Navigasi Soal</b> untuk berpindah soal.', async () => {
        await r.klik(r.page.locator('button:visible', { hasText: 'Berikutnya' }), { tunggu: false });
        await r.klik(opsi(r, 1), { tunggu: false });
        await r.klik(r.page.locator('button:visible', { hasText: 'Berikutnya' }), { tunggu: false });
        await r.klik(opsi(r, 0), { tunggu: false });
      });
      await r.langkah('Panel kanan memperlihatkan <b>sisa waktu</b>, kemajuan pengerjaan, dan warna nomor soal: biru sudah dijawab, putih belum, kuning ragu-ragu.', async () => {
        await r.tunjuk(r.page.getByText('Navigasi Soal'));
        await r.tunjuk(r.page.getByText('Kemajuan'));
      });
      await r.langkah('Setelah semua soal terjawab, tekan <b>Selesai & Kumpulkan</b> lalu konfirmasi. Lembar yang sudah dikumpulkan tidak bisa diubah lagi.', async () => {
        await r.klik(r.page.locator('button:visible', { hasText: 'Selesai & Kumpulkan' }), { tunggu: false });
        await r.page.waitForTimeout(1200);
        const ok = r.page.locator('.modal.show button, .swal2-confirm').filter({ hasText: /Kumpulkan|Ya/ });
        if (await ok.count()) await r.klik(ok.last());
      });
      await r.langkah('Bila guru mengizinkan, siswa langsung melihat <b>nilainya</b>; pembahasan terbuka setelah jendela ujian berakhir. Tekan nama akun di kanan atas untuk <b>Keluar</b>.', async () => {
        await r.gulir(300);
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '10-daftar-nilai', kelompok: 'Hasil & Laporan', judul: 'Daftar Nilai & Penilaian Essay',
    ringkas: 'Melihat rekap nilai peserta, menilai jawaban essay, melakukan koreksi ulang, dan mengekspor nilai.',
    async jalan(r) {
      await r.langkah('Buka <b>Hasil & Laporan Ujian → Daftar Nilai</b>. Kolom <b>Essay belum dinilai</b> mengingatkan lembar yang masih menunggu koreksi guru.', async () => {
        await r.klik(menu(r, 'Hasil & Laporan Ujian'), { tunggu: false });
        await r.klik(menu(r, 'Daftar Nilai'));
      });
      await r.langkah('Tekan <b>Buka</b> pada ujian yang ingin dilihat.', async () => {
        await r.klik(r.page.locator('main tr', { hasText: 'PAS Ganjil Matematika' }).locator('a', { hasText: 'Buka' }));
      });
      await r.langkah('Tabel menampilkan jumlah jawaban Benar, Salah, Kosong, nilai objektif, nilai essay, <b>nilai akhir</b>, dan ketuntasan terhadap KKM.', async () => {
        await r.tunjuk('main table thead');
      });
      await r.langkah('Klik nama siswa untuk membuka lembar jawabannya butir demi butir.', async () => {
        await r.klik(r.page.locator('main table tbody tr a').first());
      });
      await r.langkah('Untuk soal <b>essay</b>, baca jawaban siswa, bandingkan dengan jawaban model, lalu isi skornya dan simpan. Nilai akhir dihitung ulang otomatis.', async () => {
        const skor = r.page.locator('main input[type=number][step="0.5"]').first();
        await r.ketik(skor, '6');
        await r.klik(r.page.locator('main button', { hasText: 'Simpan Penilaian Essay' }).last());
      });
      await r.langkah('Kembali ke daftar nilai: <b>Koreksi Ulang</b> menghitung ulang semua nilai bila kunci jawaban diperbaiki; <b>Export Excel</b> mengunduh rekap nilai.', async () => {
        await r.buka('/laporan/nilai/1');
        await r.tunjuk(tombol(r, 'Koreksi Ulang'));
        await r.tunjuk(tombol(r, 'Export Excel'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '11-statistik', kelompok: 'Hasil & Laporan', judul: 'Statistik Ujian',
    ringkas: 'Melihat distribusi nilai, ukuran statistik, dan perbandingan hasil antar kelas.',
    async jalan(r) {
      await r.langkah('Buka <b>Hasil & Laporan Ujian → Statistik</b>, lalu pilih ujian.', async () => {
        await r.klik(menu(r, 'Hasil & Laporan Ujian'), { tunggu: false });
        await r.klik(menu(r, 'Statistik'));
        await r.klik(r.page.locator('main tr', { hasText: 'PAS Ganjil Matematika' }).locator('a').last());
      });
      await r.langkah('<b>Distribusi Nilai</b> memperlihatkan sebaran nilai siswa dalam bentuk grafik.', async () => {
        await r.tunjuk(r.page.getByText('Distribusi Nilai'));
      });
      await r.langkah('<b>Ukuran Statistik</b>: rata-rata, nilai tertinggi & terendah, simpangan baku, serta persentase ketuntasan.', async () => {
        await r.tunjuk(r.page.getByText('Ukuran Statistik'));
      });
      await r.langkah('<b>Perbandingan Antar Kelas</b> membantu melihat kelas mana yang perlu perhatian lebih.', async () => {
        await r.tunjuk(r.page.getByText('Perbandingan Antar Kelas'));
      });
      await r.langkah('Saring per <b>Kelas</b> bila perlu, dan tekan <b>Export Excel</b> untuk mengunduh laporan statistik.', async () => {
        await r.keAtas();
        await r.tunjuk(tombol(r, 'Export Excel'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '12-analisis-butir', kelompok: 'Hasil & Laporan', judul: 'Analisis Butir Soal',
    ringkas: 'Menilai kualitas setiap butir soal melalui tingkat kesukaran, daya pembeda, dan sebaran pilihan jawaban.',
    async jalan(r) {
      await r.langkah('Buka <b>Hasil & Laporan Ujian → Analisis Butir</b>, lalu pilih ujian yang sudah selesai.', async () => {
        await r.klik(menu(r, 'Hasil & Laporan Ujian'), { tunggu: false });
        await r.klik(menu(r, 'Analisis Butir'));
        await r.klik(r.page.locator('main tr', { hasText: 'PAS Ganjil Matematika' }).locator('a').last());
      });
      await r.langkah('Untuk setiap butir ditampilkan jumlah yang menjawab benar, <b>P</b> (tingkat kesukaran) beserta kategorinya, dan <b>D</b> (daya pembeda).', async () => {
        await r.tunjuk('main table thead >> nth=0');
      });
      await r.langkah('Kolom <b>Keputusan</b> memberi saran: soal diterima, diperbaiki, atau dibuang. Butir dengan daya pembeda negatif patut diperiksa kuncinya.', async () => {
        await r.gulir(350);
      });
      await r.langkah('Di bawah tiap butir pilihan ganda tampil <b>sebaran opsi</b>: berapa siswa memilih setiap opsi dan apakah pengecoh berfungsi.', async () => {
        await r.gulir(400);
      });
      await r.langkah('Tekan <b>Export Excel</b> untuk menyimpan hasil analisis sebagai arsip administrasi.', async () => {
        await r.keAtas();
        await r.tunjuk(tombol(r, 'Export Excel'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '13-remidial', kelompok: 'Hasil & Laporan', judul: 'Remidial',
    ringkas: 'Merencanakan dan mencatat remidial bagi siswa yang belum mencapai KKM, termasuk membuat jadwal ujian remidial.',
    async jalan(r) {
      await r.langkah('Buka <b>Hasil & Laporan Ujian → Remidial</b> dan pilih ujian. Yang tampil hanya siswa dengan nilai di bawah KKM.', async () => {
        await r.klik(menu(r, 'Hasil & Laporan Ujian'), { tunggu: false });
        await r.klik(menu(r, 'Remidial'));
        await r.klik(r.page.locator('main tr', { hasText: 'PAS Ganjil Matematika' }).locator('a').last());
      });
      await r.langkah('<b>Rencanakan Remidial</b>: pilih bentuknya (tes ulang, pembelajaran ulang, tutor sebaya, atau tugas individu), tanggal, dan keterangan.', async () => {
        await r.pilih('bentuk', 'Tes Ulang');
        await r.ketik('input[name=keterangan]', 'Materi bilangan bulat');
      });
      await r.langkah('Centang siswa yang akan diremidi — kolom <b>Selisih KKM</b> membantu menentukan prioritas — lalu tekan <b>Simpan Rencana untuk Siswa Terpilih</b>.', async () => {
        const cb = r.page.locator('input.pilih-siswa');
        for (let i = 0; i < 3; i++) await r.klik(cb.nth(i), { tunggu: false, tahan: 300 });
        await r.klik(tombol(r, 'Simpan Rencana'));
      });
      await r.langkah('<b>Catat Hasil Remidial</b>: isi nilai akhir setiap siswa setelah remidial lalu tekan <b>Simpan Nilai Akhir</b>.', async () => {
        await r.tunjuk(r.page.getByText('Catat Hasil Remidial'));
        await r.tunjuk('input[name^=nilai_akhir]');
      });
      await r.langkah('Untuk remidial berbentuk tes, gunakan <b>Buat Jadwal Ujian Remidial</b>: tentukan waktu dan paket soalnya, pesertanya otomatis siswa yang belum tuntas.', async () => {
        await r.tunjuk(r.page.getByText('Buat Jadwal Ujian Remidial'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '14-pengayaan', kelompok: 'Hasil & Laporan', judul: 'Pengayaan',
    ringkas: 'Merencanakan dan mencatat kegiatan pengayaan bagi siswa yang sudah tuntas.',
    async jalan(r) {
      await r.langkah('Buka <b>Hasil & Laporan Ujian → Pengayaan</b> dan pilih ujian. Yang tampil adalah siswa yang sudah mencapai KKM.', async () => {
        await r.klik(menu(r, 'Hasil & Laporan Ujian'), { tunggu: false });
        await r.klik(menu(r, 'Pengayaan'));
        await r.klik(r.page.locator('main tr', { hasText: 'PAS Ganjil Matematika' }).locator('a').last());
      });
      await r.langkah('Pilih <b>Bentuk pengayaan</b>, tanggal, dan keterangan, lalu centang siswa dan tekan <b>Simpan Rencana untuk Siswa Terpilih</b>.', async () => {
        await r.tunjuk('select[name=bentuk]');
        await r.tunjuk(tombol(r, 'Simpan Rencana'));
      });
      await r.langkah('Setelah kegiatan, isi nilainya di <b>Catat Hasil Pengayaan</b> dan tekan <b>Simpan Nilai Akhir</b>. Rekap dapat diunduh lewat <b>Export Excel</b>.', async () => {
        await r.tunjuk(r.page.getByText('Catat Hasil Pengayaan'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '15-data-referensi', kelompok: 'Data Referensi', judul: 'Data Referensi (Data Center)',
    ringkas: 'Melihat data siswa, guru, wali kelas, guru mapel, mata pelajaran, tingkat kelas, dan tahun ajaran dari aplikasi Data Center.',
    async jalan(r) {
      await r.langkah('Menu <b>Data Center</b> berisi data induk sekolah. Data ini <b>hanya dibaca</b> — perubahan dilakukan di aplikasi Data Center.', async () => {
        await r.klik(menu(r, 'Data Center'), { tunggu: false });
      });
      await r.langkah('<b>Data Siswa</b>: dapat dicari dan disaring menurut kelas, jenis kelamin, dan status, lalu diunduh dengan Export Excel.', async () => {
        await r.klik(menu(r, 'Data Siswa'));
        await r.tunjuk('main form:visible');
      });
      await r.langkah('<b>Data Guru</b>: NIP, mata pelajaran, jabatan, dan status kepegawaian. NIP inilah yang dipakai guru untuk login.', async () => {
        await r.klik(menu(r, 'Data Guru'));
      });
      await r.langkah('Submenu lainnya: <b>Wali Kelas</b>, <b>Guru Mapel</b>, <b>Mata Pelajaran</b>, <b>Tingkat Kelas</b>, dan <b>Tahun Ajaran</b>. Tahun ajaran aktif menentukan data yang tampil di seluruh aplikasi.', async () => {
        await r.klik(menu(r, /^\s*Mata Pelajaran/));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '16-pengguna', kelompok: 'Sistem', judul: 'Pengguna',
    ringkas: 'Mengelola akun admin dan operator aplikasi ujian.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Pengguna</b>. Menu ini khusus admin untuk mengelola akun <b>admin</b> dan <b>operator</b>. Akun guru & siswa berasal dari Data Center.', async () => {
        await r.klik(menu(r, 'Pengguna'));
      });
      await r.langkah('Tekan <b>Tambah Pengguna</b>.', async () => {
        await r.klik(tombol(r, 'Tambah Pengguna'));
      });
      await r.langkah('Isi <b>Nama</b>, <b>Email</b>, pilih <b>Peran</b>, lalu buat kata sandi dan ulangi. Hapus centang <b>Akun aktif</b> untuk menonaktifkan akun tanpa menghapusnya.', async () => {
        await r.ketik('input[name=name]', 'Operator Lab Komputer');
        await r.ketik('input[name=email]', 'operator.lab@ujian.test');
        await r.ketik('input[name=password]', 'rahasia123');
        await r.ketik('input[name=password_confirmation]', 'rahasia123');
      });
      await r.langkah('Tekan <b>Simpan</b>. Akun baru siap dipakai login.', async () => {
        await r.klik(tombol(r, 'Simpan'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '17-log-login', kelompok: 'Sistem', judul: 'Log Login',
    ringkas: 'Memantau percobaan masuk, login ganda, dan membuka blokir akun yang terkunci.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Log Login</b>. Semua percobaan masuk admin, guru, dan siswa tercatat di sini.', async () => {
        await r.klik(menu(r, 'Log Login'));
      });
      await r.langkah('<b>Akun Terblokir Sementara</b> menampilkan akun yang terkunci karena terlalu banyak salah sandi. Tekan <b>Buka blokir</b> agar siswa bisa langsung login lagi.', async () => {
        await r.tunjuk(r.page.getByText('Akun Terblokir Sementara'));
      });
      await r.langkah('<b>Riwayat Login</b> dapat disaring menurut username, peran, hasil, peramban ujian, <b>login ganda</b>, dan rentang tanggal.', async () => {
        await r.tunjuk(r.page.getByText('Riwayat Login'));
        await r.gulir(250);
      });
      await r.langkah('Setiap baris mencatat waktu, IP, perangkat, peramban/OS, dan percobaan ke berapa. <b>Bersihkan Log Lama</b> menghapus log sebelum tanggal tertentu.', async () => {
        await r.tunjuk('main table thead');
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '18-pengaturan', kelompok: 'Sistem', judul: 'Pengaturan',
    ringkas: 'Setelan aplikasi: jenjang sekolah, alamat aplikasi untuk aplikasi siswa, dan pencegahan HP cloud/emulator.',
    async jalan(r) {
      await r.langkah('Buka menu <b>Pengaturan</b>. Setelan di sini berlaku untuk seluruh pengguna.', async () => {
        await r.klik(menu(r, 'Pengaturan'));
      });
      await r.langkah('<b>Jenjang Sekolah</b>: SD, SMP, SMA, atau SMK. Jenjang menentukan istilah dan pilihan kelas yang dipakai aplikasi.', async () => {
        await r.tunjuk(r.page.getByText('Jenjang Sekolah'));
      });
      await r.langkah('<b>Alamat Aplikasi Ujian</b>: isi alamat online (domain) dan alamat lokal (IP jaringan sekolah) yang dipakai aplikasi siswa/ExamBro untuk terhubung.', async () => {
        await r.tunjuk(r.page.getByText('Alamat Aplikasi Ujian'));
      });
      await r.langkah('<b>Pencegahan HP Cloud & Emulator</b>: batasi jaringan yang boleh membuka ujian dan tentukan tindakan bila terdeteksi emulator.', async () => {
        await r.tunjuk(r.page.getByText('Pencegahan HP Cloud'));
      });
    },
  },
  // -------------------------------------------------------------------------
  {
    id: '19-kinerja-cadangan', kelompok: 'Sistem', judul: 'Kinerja & Cache, Cadangan & Pemulihan',
    ringkas: 'Mengatur penyimpanan cache/sesi (Database atau Redis) serta membuat dan memulihkan cadangan data.',
    async jalan(r) {
      await r.langkah('Buka <b>Kinerja & Cache</b>. Pilih penyimpan <b>tembolok</b> dan <b>sesi login</b>: Database (bawaan) atau Redis untuk ujian dengan banyak peserta sekaligus.', async () => {
        await r.klik(menu(r, 'Kinerja & Cache'));
      });
      await r.langkah('Bila memilih Redis, isi alamat, porta, dan kata sandinya, lalu tekan <b>Uji koneksi</b> sebelum <b>Simpan</b>.', async () => {
        await r.tunjuk(tombol(r, 'Uji koneksi'));
      });
      await r.langkah('Buka <b>Cadangan & Pemulihan</b>. Tekan <b>Buat Cadangan Sekarang</b> untuk membackup seluruh data ujian — bisa sekaligus gambar & audio/video soal.', async () => {
        await r.klik(menu(r, 'Cadangan'));
        await r.tunjuk(tombol(r, 'Buat Cadangan Sekarang'));
      });
      await r.langkah('Cadangan tersimpan di <b>Daftar Cadangan</b> dan dapat diunduh, dipulihkan, atau dihapus. Berkas cadangan dari server lain dapat dimasukkan lewat <b>Unggah & Periksa</b>.', async () => {
        await r.tunjuk(r.page.getByText('Daftar Cadangan'));
        await r.tunjuk(tombol(r, 'Unggah & Periksa'));
      });
      await r.langkah('Buatlah cadangan secara rutin, terutama sebelum dan sesudah masa ujian.', async () => {
        await r.catatan('💡 Simpan salinan cadangan di luar server (flashdisk / cloud).');
      });
    },
  },
];
