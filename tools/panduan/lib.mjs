// Mesin perekam panduan: membuka aplikasi di Edge (Playwright), menampilkan
// takarir, kursor tiruan, dan sorotan pada elemen yang sedang dibahas, lalu
// merekam semuanya menjadi satu video per modul.
import { chromium } from 'playwright';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import fs from 'node:fs';
import path from 'node:path';
import { BASE, ADMIN, VIDEO_DIR } from './config.mjs';

export const UKURAN = { width: 1366, height: 768 };
const TMP = path.resolve('rekaman');

// ---------------------------------------------------------------------------
// Lapisan tampilan yang disuntikkan ke setiap halaman. Keadaannya (takarir,
// posisi kursor, kartu judul) disimpan di sessionStorage supaya langsung
// muncul lagi setelah pindah halaman.
// ---------------------------------------------------------------------------
const LAPISAN = () => {
  if (window.__pg) return;
  const ss = window.sessionStorage;
  const pasang = () => {
    if (document.getElementById('pg-akar')) return;
    const css = document.createElement('style');
    css.textContent = `
      #pg-akar{position:fixed;inset:0;z-index:2147483647;pointer-events:none;font-family:"Segoe UI",system-ui,sans-serif}
      #pg-takarir{position:absolute;left:50%;bottom:26px;transform:translateX(-50%);max-width:1120px;min-width:420px;
        background:rgba(15,23,42,.94);color:#fff;border-radius:14px;padding:14px 26px 16px;font-size:21px;line-height:1.45;
        box-shadow:0 10px 30px rgba(0,0,0,.35);border:1px solid rgba(255,255,255,.12);display:none;text-align:left}
      #pg-takarir .pg-no{display:inline-block;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;
        color:#93c5fd;margin-bottom:3px}
      #pg-takarir b{color:#fcd34d;font-weight:600}
      #pg-kursor{position:absolute;width:26px;height:26px;left:683px;top:384px;transition:left .65s cubic-bezier(.4,0,.2,1),top .65s cubic-bezier(.4,0,.2,1);
        filter:drop-shadow(0 2px 3px rgba(0,0,0,.45))}
      #pg-sorot{position:absolute;border:3px solid #f59e0b;border-radius:9px;box-shadow:0 0 0 5px rgba(245,158,11,.28);
        display:none;transition:all .35s ease}
      .pg-riak{position:absolute;width:16px;height:16px;margin:-8px 0 0 -8px;border-radius:50%;background:rgba(245,158,11,.55);
        animation:pg-riak .6s ease-out forwards}
      @keyframes pg-riak{to{transform:scale(4.5);opacity:0}}
      #pg-judul{position:absolute;inset:0;display:none;flex-direction:column;justify-content:center;align-items:center;
        background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 60%,#1d4ed8 100%);color:#fff;text-align:center;padding:60px}
      #pg-judul .pg-kecil{font-size:20px;letter-spacing:.18em;text-transform:uppercase;color:#93c5fd;margin-bottom:18px}
      #pg-judul .pg-besar{font-size:56px;font-weight:700;line-height:1.15;margin-bottom:22px}
      #pg-judul .pg-sub{font-size:24px;max-width:980px;line-height:1.5;color:#dbeafe}
      #pg-catatan{position:absolute;right:24px;top:84px;background:#fef3c7;color:#78350f;border:1px solid #f59e0b;border-radius:10px;
        padding:10px 16px;font-size:16px;max-width:420px;display:none;box-shadow:0 6px 18px rgba(0,0,0,.18)}`;
    document.documentElement.appendChild(css);
    const akar = document.createElement('div');
    akar.id = 'pg-akar';
    akar.innerHTML = `<div id="pg-sorot"></div><div id="pg-catatan"></div><div id="pg-takarir"></div><div id="pg-judul"></div>
      <svg id="pg-kursor" viewBox="0 0 24 24"><path d="M4 2l15 11-6.6 1.2L16.5 22l-3 1.4-4-7.6L4 20z" fill="#fff" stroke="#111" stroke-width="1.4" stroke-linejoin="round"/></svg>`;
    document.documentElement.appendChild(akar);
    const k = JSON.parse(ss.getItem('pg-kursor') || 'null');
    if (k) { const el = akar.querySelector('#pg-kursor'); el.style.transition = 'none'; el.style.left = k.x + 'px'; el.style.top = k.y + 'px'; requestAnimationFrame(() => el.style.transition = ''); }
    const t = JSON.parse(ss.getItem('pg-takarir') || 'null');
    if (t) api.takarir(t.teks, t.no, false);
    const j = JSON.parse(ss.getItem('pg-judul') || 'null');
    if (j) api.judul(j.kecil, j.besar, j.sub, false);
  };
  const $ = (id) => document.getElementById(id);
  const api = {
    takarir(teks, no, simpan = true) {
      if (simpan) ss.setItem('pg-takarir', JSON.stringify({ teks, no }));
      const el = $('pg-takarir'); if (!el) return;
      if (!teks) { el.style.display = 'none'; return; }
      el.innerHTML = (no ? `<div class="pg-no">${no}</div>` : '') + `<div>${teks}</div>`;
      el.style.display = 'block';
    },
    judul(kecil, besar, sub, simpan = true) {
      if (simpan) ss.setItem('pg-judul', besar ? JSON.stringify({ kecil, besar, sub }) : 'null');
      const el = $('pg-judul'); if (!el) return;
      if (!besar) { el.style.display = 'none'; return; }
      el.innerHTML = `<div class="pg-kecil">${kecil}</div><div class="pg-besar">${besar}</div><div class="pg-sub">${sub || ''}</div>`;
      el.style.display = 'flex';
    },
    kursor(x, y) {
      ss.setItem('pg-kursor', JSON.stringify({ x, y }));
      const el = $('pg-kursor'); if (el) { el.style.left = x + 'px'; el.style.top = y + 'px'; }
    },
    sorot(r) {
      const el = $('pg-sorot'); if (!el) return;
      if (!r) { el.style.display = 'none'; return; }
      Object.assign(el.style, { display: 'block', left: (r.x - 6) + 'px', top: (r.y - 6) + 'px', width: (r.width + 12) + 'px', height: (r.height + 12) + 'px' });
    },
    riak(x, y) {
      const d = document.createElement('div'); d.className = 'pg-riak'; d.style.left = x + 'px'; d.style.top = y + 'px';
      $('pg-akar')?.appendChild(d); setTimeout(() => d.remove(), 700);
    },
    catatan(teks) { const el = $('pg-catatan'); if (!el) return; el.innerHTML = teks || ''; el.style.display = teks ? 'block' : 'none'; },
  };
  window.__pg = api;
  // Dialog cetak tidak bisa tampil di perekam; ganti dengan catatan singkat.
  window.print = () => { api.catatan('🖨️ Jendela <b>Cetak</b> peramban terbuka — pilih printer atau “Simpan sebagai PDF”.'); setTimeout(() => api.catatan(''), 4000); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pasang); else pasang();
};

const jeda = (ms) => new Promise((r) => setTimeout(r, ms));
const lamaBaca = (teks) => Math.min(11000, Math.max(3200, 1400 + teks.replace(/<[^>]+>/g, '').length * 62));

export class Perekam {
  constructor(page, modul) {
    this.page = page;
    this.modul = modul;
    this.no = 0;
    this.langkahList = [];
    this.peringatan = [];
    this.t0 = Date.now();
  }

  async ui(fn, ...args) {
    await this.page.evaluate(([f, a]) => window.__pg && window.__pg[f](...a), [fn, args]).catch(() => {});
  }

  // Kartu pembuka modul.
  async pembuka() {
    const m = this.modul;
    await this.ui('judul', `Panduan Aplikasi Ujian · Modul ${m.no}`, m.judul, m.ringkas);
    await jeda(4200);
    await this.ui('judul', '', '', '');
  }

  async penutup(teks = 'Selesai. Lanjutkan ke modul berikutnya pada halaman panduan.') {
    await this.ui('sorot', null);
    await this.ui('takarir', '', '');
    await this.ui('judul', `Modul ${this.modul.no} selesai`, this.modul.judul, teks);
    await jeda(3000);
  }

  // Satu langkah: takarir tampil, aksi dijalankan, lalu ditahan sampai
  // takarir sempat terbaca.
  async langkah(teks, aksi) {
    this.no += 1;
    this.langkahList.push({ teks, t: Math.max(0, (Date.now() - this.t0) / 1000 - 0.2) });
    const mulai = Date.now();
    await this.ui('takarir', teks, `Langkah ${this.no}`);
    await jeda(700);
    if (aksi) {
      try { await aksi(); } catch (e) {
        const pesan = `[${this.modul.id}] langkah ${this.no}: ${e.message.split('\n')[0]}`;
        this.peringatan.push(pesan); console.warn('  ⚠', pesan);
      }
    }
    if (process.env.SHOT) {
      fs.mkdirSync(path.join(TMP, 'shots'), { recursive: true });
      await this.page.screenshot({ path: path.join(TMP, 'shots', `${this.modul.id}-${String(this.no).padStart(2, '0')}.png`) }).catch(() => {});
    }
    const sisa = lamaBaca(teks) - (Date.now() - mulai);
    if (sisa > 0) await jeda(sisa);
    await this.ui('sorot', null);
  }

  // ---- aksi dasar -------------------------------------------------------
  loc(target) { return typeof target === 'string' ? this.page.locator(target).first() : target.first(); }

  async buka(url) {
    await this.page.goto(url.startsWith('http') ? url : BASE + url, { waitUntil: 'domcontentloaded' });
    await this.page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
    await jeda(500);
  }

  async tunjuk(target, { tahan = 900 } = {}) {
    const el = this.loc(target);
    await el.waitFor({ state: 'visible', timeout: 7000 });
    await el.evaluate((e) => e.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    await jeda(550);
    const r = await el.boundingBox();
    if (!r) return null;
    const x = Math.round(r.x + Math.min(r.width / 2, 40)), y = Math.round(r.y + r.height / 2);
    await this.ui('sorot', { x: r.x, y: r.y, width: r.width, height: r.height });
    await this.ui('kursor', x, y);
    await this.page.mouse.move(x, y, { steps: 8 });
    await jeda(tahan);
    return { x, y };
  }

  async klik(target, { tunggu = true, tahan = 700 } = {}) {
    const p = await this.tunjuk(target, { tahan });
    if (p) await this.ui('riak', p.x, p.y);
    await jeda(250);
    await this.loc(target).click();
    if (tunggu) {
      await this.page.waitForLoadState('domcontentloaded').catch(() => {});
      await this.page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
    }
    await jeda(600);
  }

  async ketik(target, teks, { kosongkan = true, delay = 45 } = {}) {
    await this.klik(target, { tunggu: false, tahan: 400 });
    const el = this.loc(target);
    if (kosongkan) { await this.page.keyboard.press('Control+A'); await this.page.keyboard.press('Delete'); }
    await el.pressSequentially(teks, { delay });
    await jeda(400);
  }

  // Pilihan pada <select>; select2 dioperasikan seperti oleh pengguna.
  async pilih(name, teks) {
    const sel = this.page.locator(`select[name="${name}"]`).first();
    const s2 = sel.locator('xpath=following-sibling::span[contains(@class,"select2")][1]//span[contains(@class,"select2-selection")]');
    if (await s2.count()) {
      await this.klik(s2.first(), { tunggu: false, tahan: 400 });
      const cari = this.page.locator('.select2-container--open .select2-search__field');
      if (await cari.count() && await cari.first().isVisible()) await cari.first().pressSequentially(teks, { delay: 50 });
      await jeda(400);
      await this.klik(this.page.locator('.select2-container--open .select2-results__option', { hasText: teks }), { tunggu: false, tahan: 400 });
      await this.tunjuk(s2.first(), { tahan: 300 });
    } else {
      await this.tunjuk(sel, { tahan: 400 });
      const nilai = await sel.evaluate((s, t) => [...s.options].find((o) => o.text.includes(t))?.value, teks);
      await sel.selectOption(nilai ?? { label: teks });
      await jeda(500);
    }
  }

  async gulir(dy, langkah = 4) {
    for (let i = 0; i < langkah; i++) { await this.page.mouse.wheel(0, dy / langkah); await jeda(160); }
    await jeda(400);
  }

  async keAtas() { await this.page.evaluate(() => window.scrollTo({ top: 0, behavior: 'smooth' })); await jeda(600); }

  async catatan(teks) { await this.ui('catatan', teks); }
}

// ---------------------------------------------------------------------------
export async function bukaPeramban() {
  return chromium.launch({ channel: 'msedge', headless: true, args: ['--hide-scrollbars=false'] });
}

export async function simpanSesiAdmin(browser, file) {
  const ctx = await browser.newContext({ viewport: UKURAN });
  const p = await ctx.newPage();
  await p.goto(BASE + '/login');
  await p.fill('#username', ADMIN.user);
  await p.fill('#password', ADMIN.pass);
  await p.click('.tombol-masuk');
  await p.waitForURL('**/dashboard');
  await ctx.storageState({ path: file });
  await ctx.close();
}

export async function rekamModul(browser, modul, { sesi } = {}) {
  fs.mkdirSync(TMP, { recursive: true });
  fs.mkdirSync(VIDEO_DIR, { recursive: true });
  const ctx = await browser.newContext({
    viewport: UKURAN,
    storageState: modul.tanpaSesi ? undefined : sesi,
    recordVideo: { dir: TMP, size: UKURAN },
    acceptDownloads: true,
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
  });
  await ctx.addInitScript(LAPISAN);
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.accept().catch(() => {}));
  // Unduhan (export Excel, template) cukup diterima lalu dibuang.
  page.on('download', (d) => d.cancel().catch(() => {}));
  const r = new Perekam(page, modul);
  const awal = Date.now();
  await r.buka(modul.mulai || '/dashboard');
  await r.pembuka();
  await modul.jalan(r);
  await r.penutup();
  const video = page.video();
  await ctx.close();
  fs.mkdirSync(path.join(TMP, 'mentah'), { recursive: true });
  const tujuan = path.join(TMP, 'mentah', `${modul.id}.webm`);
  await video.saveAs(tujuan);
  await video.delete().catch(() => {});
  return { langkah: r.langkahList, durasi: Math.round((Date.now() - awal) / 1000), peringatan: r.peringatan, berkas: path.basename(tujuan) };
}

// Rekaman mentah Playwright (VP8, ~8 MB/menit) dikompres ke VP9 15 fps
// (~1 MB/menit) memakai ffmpeg bawaan Playwright.
export async function kompres(id) {
  const ff = path.join(process.env.LOCALAPPDATA, 'ms-playwright');
  const dir = fs.readdirSync(ff).filter((d) => d.startsWith('ffmpeg')).sort().pop();
  const exe = path.join(ff, dir, process.platform === 'win32' ? 'ffmpeg-win64.exe' : 'ffmpeg-linux');
  const masuk = path.join(TMP, 'mentah', `${id}.webm`);
  const keluar = path.join(VIDEO_DIR, `${id}.webm`);
  await promisify(execFile)(exe, ['-hide_banner', '-loglevel', 'error', '-y', '-i', masuk,
    '-c:v', 'libvpx-vp9', '-crf', '38', '-b:v', '0', '-deadline', 'good', '-cpu-used', '5', '-row-mt', '1', '-r', '15', keluar]);
  return fs.statSync(keluar).size;
}
