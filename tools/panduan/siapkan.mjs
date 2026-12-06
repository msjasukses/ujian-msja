// Mengembalikan database contoh ke keadaan awal sebelum perekaman:
// ujian_panduan dikosongkan, diisi ulang dengan akun bawaan + ContohSeeder,
// lalu satu ujian dibuka supaya alur siswa bisa direkam.
// Hanya menyentuh ujian_panduan — dibatalkan bila .env.panduan tidak benar.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { PHP, ROOT } from './config.mjs';

const envFile = `${ROOT}/.env.panduan`;
if (!existsSync(envFile) || !/^DB_DATABASE=ujian_panduan$/m.test(readFileSync(envFile, 'utf8'))) {
  console.error('.env.panduan tidak ada atau tidak menunjuk ujian_panduan — dibatalkan.');
  process.exit(1);
}
const env = { ...process.env, APP_ENV: 'panduan', DB_DATABASE: 'ujian_panduan', DATACENTER_DB_DATABASE: 'datacenter_panduan' };
const artisan = (...a) => execFileSync(PHP, ['artisan', ...a, '--env=panduan'], { cwd: ROOT, env, stdio: 'inherit' });

artisan('migrate:fresh', '--force', '--seed');
artisan('db:seed', '--class=ContohSeeder', '--force');
artisan('tinker', '--execute=' + [
  "\\App\\Models\\Ujian::where('kode_ujian','CTH-UJN-PTS-IPA')->update(['status'=>'aktif','waktu_mulai'=>now()->subMinutes(30),'waktu_selesai'=>now()->addDays(2),'proteksi_ketat'=>false,'acak_soal'=>false,'acak_opsi'=>false,'wajib_exambro'=>false]);",
  "\\Illuminate\\Support\\Facades\\Cache::flush();",
  "echo 'Database panduan siap.';",
].join(' '));
