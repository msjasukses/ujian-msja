import { fileURLToPath } from 'node:url';
import path from 'node:path';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
export const PHP = process.env.PANDUAN_PHP || 'C:\\laragon\\bin\\php\\php-8.3.31-Win32-vs16-x64\\php.exe';
export const MYSQL = process.env.PANDUAN_MYSQL || 'C:\\laragon\\bin\\mysql\\mysql-8.0.30-winx64\\bin\\mysql.exe';
export const BASE = 'http://127.0.0.1:8077';

// Akun pada data contoh (bukan akun sungguhan).
export const ADMIN = { user: 'admin@ujian.test', pass: 'password' };
export const SANDI_CONTOH = 'panduan123'; // kata sandi semua siswa & guru di datacenter_panduan

// Hasil akhir: halaman panduan yang ikut dilayani aplikasi di /panduan/
export const KELUARAN = path.join(ROOT, 'public', 'panduan');
export const VIDEO_DIR = path.join(KELUARAN, 'video');
