// Menyalakan aplikasi untuk perekaman panduan di http://127.0.0.1:8077
// memakai .env.panduan (database ujian_panduan + datacenter_panduan).
// APP_ENV dipasang sebagai variabel lingkungan — bukan opsi --env — karena
// hanya variabel lingkungan yang ikut diteruskan ke proses PHP penyaji.
import { spawn } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { PHP, ROOT } from './config.mjs';

const envFile = `${ROOT}/.env.panduan`;
if (!existsSync(envFile) || !/^DB_DATABASE=ujian_panduan$/m.test(readFileSync(envFile, 'utf8'))) {
  console.error('.env.panduan tidak ada atau tidak menunjuk ujian_panduan — dibatalkan.');
  process.exit(1);
}

const child = spawn(PHP, ['artisan', 'serve', '--host=127.0.0.1', '--port=8077'], {
  cwd: ROOT,
  stdio: 'inherit',
  env: { ...process.env, APP_ENV: 'panduan', DB_DATABASE: 'ujian_panduan', DATACENTER_DB_DATABASE: 'datacenter_panduan' },
});
child.on('exit', (code) => process.exit(code ?? 0));
