/* Eski launcher: bosh ekranda (chap menyu tagida) tugma - launcher 1.0.225+; bosilsa tasdiq oynasi,
 * "Ha, qayta ochish" - launcherga "classic" buyrug'i. Eski launcherda (1.0.224 va eski) tugma ko'rinmaydi */
const { page } = require('./lib');
(async () => {
  const { b, p, errs } = await page({ db: { device: 'testdev0005', fx: 1, lang: 'uz', pcid: 'testpc0000001', pck: 'k' }, wait: 1000 });
  const res = []; const ok = (c, m) => res.push((c ? 'ok  ' : 'XATO') + ' ' + m);
  let ver = '1.0.224'; const vc = [];
  await p.route('**/xc_api.php*', r => { const d = r.request().postData() || '';
    if (/^a=opts&/.test(d)) return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, d: 'testpc0000001', o: { res: '', scr: '1920x1080', win: 0, age: 5, ver: ver } }) });
    if (/^a=vcmd&/.test(d)) { vc.push(decodeURIComponent(d)); return r.fulfill({ contentType: 'application/json', body: '{"ok":true}' }); }
    return r.continue(); });
  const vis = () => p.evaluate(() => { const e = document.getElementById('miClassic'); return e && e.offsetParent ? e.textContent.trim() : null; });
  await p.reload(); await p.waitForTimeout(4500);
  ok(await vis() === null, 'eski launcher (1.0.224): bosh ekranda tugma yo\'q');
  ver = '1.0.225'; await p.reload(); await p.waitForTimeout(4500);
  await p.evaluate(() => { document.querySelectorAll('[data-act="close"]').forEach(c => { if (c.offsetParent) c.click(); }); }); await p.waitForTimeout(300);
  const t1 = await vis();
  ok(t1 && /Eski launcher/.test(t1) && /Yengil/.test(t1), 'launcher 1.0.225: bosh ekranda "Eski launcher" tugmasi (yengil izohi bilan) (' + t1 + ')');
  const box = await p.evaluate(() => { const r = document.getElementById('miClassic').getBoundingClientRect(), m = document.getElementById('menu').getBoundingClientRect(); return { top: r.top, bottom: r.bottom, mb: m.bottom, h: innerHeight }; });
  ok(box.bottom <= box.h, 'tugma ekran ichida (' + Math.round(box.bottom) + ' <= ' + box.h + ')');
  await p.click('#miClassic'); await p.waitForTimeout(500);
  const side = await p.evaluate(() => document.getElementById('sideBody').textContent);
  ok(/Eski launcher/.test(side) && /Yangi launcher \(X CLIENT\)/.test(side) && /qotmasdan/.test(side) && vc.length === 0, 'bosilsa - tasdiq oynasi (yorliq va qaytish yo\'li), buyruq hali ketmaydi');
  await p.click('#sideBody [data-act="classicgo"]'); await p.waitForTimeout(800);
  ok(vc.length === 1 && /c=classic/.test(vc[0]) && /d=testpc0000001/.test(vc[0]), '"Ha, qayta ochish": launcherga "classic" buyrug\'i (' + (vc[0] || '-').slice(0, 60) + ')');
  ok(!errs.length, 'JS xato yo\'q ' + errs.join(' | '));
  res.forEach(x => console.log(x));
  const bad = res.filter(x => /^XATO/.test(x)).length;
  console.log((bad ? 'FAIL' : 'PASS') + ' classic (' + (res.length - bad) + '/' + res.length + ')');
  await b.close(); process.exit(bad ? 1 : 0);
})();
