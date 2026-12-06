import { chromium } from 'playwright';
import { BASE, ADMIN } from './config.mjs';
const b = await chromium.launch({ channel: 'msedge' });
const p = await b.newPage({ viewport: { width: 1366, height: 768 } });
await p.goto(BASE+'/login'); await p.fill('#username', ADMIN.user); await p.fill('#password', ADMIN.pass);
await p.click('.tombol-masuk'); await p.waitForURL('**/dashboard');
for (const u of process.argv.slice(2)) {
  await p.goto(BASE+u); await p.waitForLoadState('networkidle').catch(()=>{});
  const r = await p.evaluate(() => [...document.querySelectorAll('main input, main select, main textarea, main [contenteditable], main button, main a.btn, main form')].map(e => {
    const vis = !!(e.offsetWidth||e.offsetHeight);
    if (e.type==='hidden') return null;
    const lab = e.id ? document.querySelector(`label[for="${e.id}"]`)?.innerText.trim() : '';
    return `${vis?'':'(h)'}${e.tagName.toLowerCase()}${e.id?'#'+e.id:''}${e.name?'[name='+e.name+']':''}${e.type&&e.tagName!=='BUTTON'?'['+e.type+']':''}${e.tagName==='FORM'?'[action='+e.getAttribute('action')+']':''} ${e.tagName==='SELECT'?'{'+[...e.options].slice(0,6).map(o=>o.value+':'+o.text.trim()).join(',')+'}':''} "${(lab||e.innerText||e.placeholder||e.value||'').toString().trim().slice(0,40)}" .${(e.className||'').toString().split(' ').slice(0,2).join('.')}`;
  }).filter(Boolean));
  console.log('\n##', u, '\n'+r.join('\n'));
}
await b.close();
