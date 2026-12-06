// Membangun public/panduan/index.html: daftar modul di kiri, video dan
// langkah-langkah tertulis di kanan. Klik sebuah langkah untuk melompat ke
// bagian video itu; langkah yang sedang diputar ikut tersorot.
// Halaman berdiri sendiri (tanpa CDN) supaya tetap jalan di server sekolah
// yang tidak terhubung internet.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { MODUL } from './skenario.mjs';
import { KELUARAN } from './config.mjs';

export function bangunHalaman() {
  const data = JSON.parse(fs.readFileSync(path.join(KELUARAN, 'data.json'), 'utf8'));
  const modul = MODUL.map((m, i) => {
    const d = data[m.id];
    return {
      id: m.id, no: i + 1, kelompok: m.kelompok, judul: m.judul, ringkas: m.ringkas,
      video: d ? `video/${d.berkas}` : null, durasi: d?.durasi ?? null,
      langkah: d ? d.langkah : [],
    };
  });
  const html = TEMPLAT.replace('/*DATA*/[]', JSON.stringify(modul).replace(/</g, '\\u003c'));
  fs.writeFileSync(path.join(KELUARAN, 'index.html'), html);
}

const TEMPLAT = `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Panduan Video · Aplikasi Ujian Sekolah</title>
<style>
  :root{--navy:#0f172a;--navy2:#1e293b;--biru:#2563eb;--biru-muda:#dbeafe;--abu:#64748b;--garis:#e2e8f0;--latar:#f1f5f9;--kuning:#f59e0b}
  *{box-sizing:border-box}
  body{margin:0;font-family:"Segoe UI",system-ui,-apple-system,sans-serif;background:var(--latar);color:#0f172a;display:flex;min-height:100vh}
  aside{width:300px;flex:none;background:var(--navy);color:#cbd5e1;position:sticky;top:0;height:100vh;overflow-y:auto;padding:22px 0 30px}
  aside h1{font-size:18px;color:#fff;margin:0 22px 4px}
  aside .sub{font-size:13px;color:#94a3b8;margin:0 22px 18px}
  aside input{display:block;width:calc(100% - 44px);margin:0 22px 14px;padding:9px 12px;border-radius:8px;border:1px solid #334155;background:#1e293b;color:#fff;font:inherit;font-size:14px}
  .grup{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#64748b;margin:18px 22px 6px;font-weight:700}
  aside a{display:flex;gap:10px;align-items:baseline;padding:8px 22px;color:#cbd5e1;text-decoration:none;font-size:14.5px;border-left:3px solid transparent}
  aside a:hover{background:#1e293b;color:#fff}
  aside a.aktif{background:#1e3a8a;color:#fff;border-left-color:#60a5fa}
  aside a .no{font-variant-numeric:tabular-nums;color:#64748b;font-size:12px;min-width:20px}
  aside a.aktif .no{color:#93c5fd}
  aside a .dur{margin-left:auto;font-size:11.5px;color:#64748b}
  main{flex:1;min-width:0;padding:28px 36px 60px}
  .kepala{display:flex;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:18px}
  .kepala .label{font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:var(--biru);font-weight:700}
  .kepala h2{margin:4px 0 6px;font-size:28px}
  .kepala p{margin:0;color:var(--abu);font-size:15.5px;max-width:760px;line-height:1.5}
  .tata{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:22px;align-items:start}
  .layar{background:#000;border-radius:14px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.18)}
  video{display:block;width:100%;aspect-ratio:1366/768;background:#000}
  .kosong{aspect-ratio:1366/768;display:flex;align-items:center;justify-content:center;color:#94a3b8;background:var(--navy2);font-size:15px}
  .kendali{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}
  .kendali button{border:1px solid var(--garis);background:#fff;border-radius:8px;padding:7px 12px;font:inherit;font-size:13.5px;cursor:pointer;color:#334155}
  .kendali button:hover{border-color:var(--biru);color:var(--biru)}
  .kendali button.on{background:var(--biru);border-color:var(--biru);color:#fff}
  .langkah{background:#fff;border-radius:14px;border:1px solid var(--garis);padding:8px 0;max-height:calc(100vh - 150px);overflow-y:auto;position:sticky;top:20px}
  .langkah h3{font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:var(--abu);margin:10px 18px 6px}
  .langkah ol{list-style:none;margin:0;padding:0}
  .langkah li{display:flex;gap:12px;padding:11px 18px;cursor:pointer;line-height:1.5;font-size:14.5px;border-left:3px solid transparent}
  .langkah li:hover{background:#f8fafc}
  .langkah li.kini{background:#eff6ff;border-left-color:var(--biru)}
  .langkah li .n{flex:none;width:24px;height:24px;border-radius:50%;background:var(--biru-muda);color:var(--biru);font-size:12.5px;font-weight:700;display:flex;align-items:center;justify-content:center;margin-top:1px}
  .langkah li.kini .n{background:var(--biru);color:#fff}
  .langkah li .w{display:block;font-size:11.5px;color:#94a3b8;margin-top:2px;font-variant-numeric:tabular-nums}
  .langkah b{color:#1e3a8a}
  .navbawah{display:flex;justify-content:space-between;margin-top:22px;gap:12px}
  .navbawah a{flex:1;max-width:48%;background:#fff;border:1px solid var(--garis);border-radius:12px;padding:12px 16px;text-decoration:none;color:inherit}
  .navbawah a:hover{border-color:var(--biru)}
  .navbawah small{display:block;color:var(--abu);font-size:12px}
  .navbawah .kanan{text-align:right;margin-left:auto}
  @media (max-width:1100px){.tata{grid-template-columns:1fr}.langkah{position:static;max-height:none}}
  @media (max-width:760px){body{display:block}aside{position:static;width:auto;height:auto}main{padding:18px}}
  @media print{aside,.kendali,.layar,.navbawah{display:none}.tata{display:block}.langkah{border:0;max-height:none}}
</style>
</head>
<body>
<aside>
  <h1>Panduan Video</h1>
  <p class="sub">Aplikasi Ujian Sekolah (CBT)</p>
  <input id="cari" type="search" placeholder="Cari menu atau langkah…">
  <nav id="daftar"></nav>
</aside>
<main>
  <div class="kepala"><div>
    <div class="label" id="lblModul"></div>
    <h2 id="judul"></h2>
    <p id="ringkas"></p>
  </div></div>
  <div class="tata">
    <div>
      <div class="layar" id="layar"></div>
      <div class="kendali" id="kendali">
        <button data-k="0.75">0.75×</button><button data-k="1" class="on">1×</button><button data-k="1.25">1.25×</button><button data-k="1.5">1.5×</button>
        <button id="ulang">↺ Ulangi langkah</button>
      </div>
      <div class="navbawah" id="navbawah"></div>
    </div>
    <div class="langkah"><h3>Langkah-langkah</h3><ol id="ol"></ol></div>
  </div>
</main>
<script>
const MODUL = /*DATA*/[];
const $ = (id) => document.getElementById(id);
const waktu = (d) => Math.floor(d / 60) + ':' + String(Math.floor(d % 60)).padStart(2, '0');
let kini = null, video = null, laju = 1;

function daftar(filter = '') {
  const q = filter.trim().toLowerCase();
  let html = '', grup = '';
  for (const m of MODUL) {
    const teks = (m.judul + ' ' + m.ringkas + ' ' + m.langkah.map((l) => l.teks).join(' ')).replace(/<[^>]+>/g, '').toLowerCase();
    if (q && !teks.includes(q)) continue;
    if (m.kelompok !== grup) { grup = m.kelompok; html += '<div class="grup">' + grup + '</div>'; }
    html += '<a href="#' + m.id + '" data-id="' + m.id + '"' + (kini && kini.id === m.id ? ' class="aktif"' : '') + '><span class="no">' + m.no + '</span><span>' + m.judul + '</span>' +
      (m.durasi ? '<span class="dur">' + waktu(m.durasi) + '</span>' : '') + '</a>';
  }
  $('daftar').innerHTML = html || '<div class="sub" style="margin-top:10px">Tidak ditemukan.</div>';
}

function tampil(id) {
  const m = MODUL.find((x) => x.id === id) || MODUL[0];
  kini = m;
  document.title = m.judul + ' · Panduan Aplikasi Ujian';
  $('lblModul').textContent = 'Modul ' + m.no + ' · ' + m.kelompok;
  $('judul').textContent = m.judul;
  $('ringkas').textContent = m.ringkas;
  $('layar').innerHTML = m.video
    ? '<video id="vid" controls preload="metadata" src="' + m.video + '"></video>'
    : '<div class="kosong">Video modul ini belum direkam.</div>';
  video = $('vid');
  if (video) { video.playbackRate = laju; video.addEventListener('timeupdate', sorot); }
  $('ol').innerHTML = m.langkah.map((l, i) =>
    '<li data-t="' + l.t + '"><span class="n">' + (i + 1) + '</span><span>' + l.teks + '<span class="w">' + waktu(l.t) + '</span></span></li>').join('');
  const i = MODUL.indexOf(m), sbl = MODUL[i - 1], ssd = MODUL[i + 1];
  $('navbawah').innerHTML = (sbl ? '<a href="#' + sbl.id + '"><small>← Sebelumnya</small>' + sbl.judul + '</a>' : '') +
    (ssd ? '<a class="kanan" href="#' + ssd.id + '"><small>Berikutnya →</small>' + ssd.judul + '</a>' : '');
  daftar($('cari').value);
  window.scrollTo({ top: 0 });
}

function sorot() {
  const t = video.currentTime;
  const li = [...$('ol').children];
  let aktif = -1;
  li.forEach((el, i) => { if (t >= +el.dataset.t) aktif = i; });
  li.forEach((el, i) => el.classList.toggle('kini', i === aktif));
}

$('ol').addEventListener('click', (e) => {
  const li = e.target.closest('li'); if (!li || !video) return;
  video.currentTime = +li.dataset.t; video.play();
});
$('ulang').addEventListener('click', () => {
  if (!video) return;
  const k = $('ol').querySelector('li.kini');
  video.currentTime = k ? +k.dataset.t : 0; video.play();
});
$('kendali').addEventListener('click', (e) => {
  const b = e.target.closest('button[data-k]'); if (!b) return;
  laju = +b.dataset.k; if (video) video.playbackRate = laju;
  $('kendali').querySelectorAll('button[data-k]').forEach((x) => x.classList.toggle('on', x === b));
});
$('cari').addEventListener('input', (e) => daftar(e.target.value));
window.addEventListener('hashchange', () => tampil(location.hash.slice(1)));
tampil(location.hash.slice(1));
</script>
</body>
</html>
`;

if (process.argv[1] === fileURLToPath(import.meta.url)) bangunHalaman();
