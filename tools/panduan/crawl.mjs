import { chromium } from 'playwright';
import fs from 'fs';
const B='http://127.0.0.1:8077';
const urls = process.argv.slice(2);
const b = await chromium.launch({ channel: 'msedge' });
const p = await b.newPage({ viewport: { width: 1366, height: 768 } });
await p.goto(B+'/login');
await p.fill('#username', 'admin@ujian.test'); await p.fill('#password', 'password');
await p.click('.tombol-masuk'); await p.waitForURL('**/dashboard');
let out='';
for (const u of urls) {
  await p.goto(B+u); await p.waitForLoadState('networkidle').catch(()=>{});
  const info = await p.evaluate(() => {
    const main = document.querySelector('main') || document.body;
    const t = s => [...main.querySelectorAll(s)].map(e => e.innerText.trim().replace(/\s+/g,' ')).filter(Boolean);
    return { head: document.querySelector('header')?.innerText.replace(/\s+/g,' ').slice(0,150),
      h: t('h1,h2,h3,h4,.card-header,.judul-kartu,legend').slice(0,25),
      btn: [...new Set(t('a.btn,button,.tombol,a[class*=tombol]'))].slice(0,40),
      lbl: t('label').slice(0,40), th: t('th').slice(0,25), tabs: t('[role=tab],.nav-link').slice(0,15) };
  });
  out += `\n## ${u}\n${JSON.stringify(info)}\n`;
}
fs.writeFileSync('crawl.txt', out); await b.close();
