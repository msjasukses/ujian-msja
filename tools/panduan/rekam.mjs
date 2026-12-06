// Merekam video panduan.
//   node rekam.mjs                 -> semua modul
//   node rekam.mjs 02-topik 08     -> hanya modul yang id-nya diawali argumen
// Hasil: public/panduan/video/<id>.webm dan public/panduan/data.json,
// lalu halaman public/panduan/index.html dibangun ulang.
import fs from 'node:fs';
import path from 'node:path';
import { bukaPeramban, simpanSesiAdmin, rekamModul, kompres } from './lib.mjs';
import { MODUL } from './skenario.mjs';
import { KELUARAN } from './config.mjs';
import { bangunHalaman } from './halaman.mjs';

const pilihan = process.argv.slice(2);
const daftar = MODUL.map((m, i) => ({ ...m, no: i + 1 }))
  .filter((m) => !pilihan.length || pilihan.some((p) => m.id.startsWith(p)));

fs.mkdirSync(KELUARAN, { recursive: true });
const fileData = path.join(KELUARAN, 'data.json');
const data = fs.existsSync(fileData) ? JSON.parse(fs.readFileSync(fileData, 'utf8')) : {};

const browser = await bukaPeramban();
const sesi = path.resolve('rekaman', 'sesi-admin.json');
fs.mkdirSync(path.dirname(sesi), { recursive: true });
await simpanSesiAdmin(browser, sesi);

const semuaPeringatan = [];
for (const m of daftar) {
  process.stdout.write(`▶ ${m.no}. ${m.judul} … `);
  const hasil = await rekamModul(browser, m, { sesi });
  data[m.id] = { ...hasil, direkam: new Date().toISOString() };
  console.log(`${hasil.durasi} dtk, ${hasil.langkah.length} langkah${hasil.peringatan.length ? `, ${hasil.peringatan.length} peringatan` : ''}`);
  semuaPeringatan.push(...hasil.peringatan);
  fs.writeFileSync(fileData, JSON.stringify(data, null, 2));
}
await browser.close();

// Kompres setelah semua rekaman selesai supaya perekaman tidak tersendat.
for (const m of process.env.NOKOMPRES ? [] : daftar) {
  process.stdout.write(`⚙ kompres ${m.id} … `);
  const ukuran = await kompres(m.id);
  console.log((ukuran / 1048576).toFixed(1) + ' MB');
}

bangunHalaman();
console.log(`\nSelesai. Halaman: ${path.join(KELUARAN, 'index.html')}`);
if (semuaPeringatan.length) console.log('Peringatan:\n' + semuaPeringatan.map((p) => '  - ' + p).join('\n'));
