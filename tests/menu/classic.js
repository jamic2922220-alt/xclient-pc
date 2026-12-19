/* Eski NextClient menyusi: Video bo'limida tugma (launcher 1.0.224+), birinchi bosishda tasdiq, ikkinchisida launcherga "classic" buyrug'i.
 * Eski launcherda (1.0.223) tugma ko'rinmaydi */
const { page } = require('./lib');
(async () => {
  const { b, p, errs } = await page({ db: { device: 'testdev0005', fx: 1, lang: 'uz', pcid: 'testpc0000001', pck: 'k' }, wait: 1000 });
  const res = []; const ok = (c, m) => res.push((c ? 'ok  ' : 'XATO') + ' ' + m);
  let ver = '1.0.223'; const vc = [];
  await p.route('**/xc_api.php*', r => { const d = r.request().postData() || '';
    if (/^a=opts&/.test(d)) return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, d: 'testpc0000001', o: { res: '', scr: '1920x1080', win: 0, age: 5, ver: ver } }) });
    if (/^a=vcmd&/.test(d)) { vc.push(decodeURIComponent(d)); return r.fulfill({ contentType: 'application/json', body: '{"ok":true}' }); }
    return r.continue(); });
  const act = (a) => p.evaluate((a) => { const e = document.createElement('a'); e.setAttribute('data-act', a); document.body.appendChild(e); e.click(); e.remove(); }, a);
  const video = async () => { await act('settings'); await p.waitForTimeout(400); await p.click('#setTabs a[data-tab="video"]'); await p.waitForTimeout(500); };
  const btn = () => p.evaluate(() => { const e = document.querySelector('#setBody [data-act="classic"]'); return e ? e.textContent : null; });
  await p.reload(); await p.waitForTimeout(4000); await video();
  ok(await btn() === null, 'eski launcher (1.0.223): "NextClient menyusi" tugmasi yo\'q');
  ver = '1.0.224'; await p.reload(); await p.waitForTimeout(4000); await video();
  const t1 = await btn();
  ok(t1 === 'NextClient menyusi', 'launcher 1.0.224: tugma bor (' + t1 + ')');
  const hint = await p.evaluate(() => { const e = document.querySelector('#setBody [data-act="classic"]'); return e ? e.parentNode.textContent : ''; });
  ok(/NextClient menyu/.test(hint) && /X CLIENT yorlig/.test(hint), 'tushuntirish: yorliq va qaytish yo\'li yozilgan');
  await p.click('#setBody [data-act="classic"]'); await p.waitForTimeout(400);
  ok(await btn() === 'Ha, qayta ochish' && vc.length === 0, '1-bosish: faqat tasdiq so\'raladi, buyruq ketmaydi');
  await p.click('#setBody [data-act="classic"]'); await p.waitForTimeout(800);
  ok(vc.length === 1 && /c=classic/.test(vc[0]) && /d=testpc0000001/.test(vc[0]), '2-bosish: launcherga "classic" buyrug\'i (' + (vc[0] || '-').slice(0, 60) + ')');
  ok(!errs.length, 'JS xato yo\'q ' + errs.join(' | '));
  res.forEach(x => console.log(x));
  const bad = res.filter(x => /^XATO/.test(x)).length;
  console.log((bad ? 'FAIL' : 'PASS') + ' classic (' + (res.length - bad) + '/' + res.length + ')');
  await b.close(); process.exit(bad ? 1 : 0);
})();
