/* Barqaror FPS: kuchsiz/o'rtacha kompyuterda (launcher aytgan quvvat) o'zi yoqiladi - o'q chaqnashi yorug'ligi, bo'laklar, yomg'ir o'chadi
 * (qon qoladi); kuchli kompyuterda o'chiq; Sozlamalar > Video da tugma to'g'ri holatda, o'chirilsa effektlar qaytadi */
const { page } = require('./lib');
(async () => {
  const res = []; const ok = (c, m) => res.push((c ? 'ok  ' : 'XATO') + ' ' + m);
  async function run(hw, label) {
    const { b, p, errs } = await page({ db: { device: 'testdev0008', fx: 0, lang: 'uz', pcid: 'testpc0000001', pck: 'k' }, wait: 800 });
    await p.route('**/xc_api.php*', r => { const d = r.request().postData() || '';
      if (/^a=opts&/.test(d)) return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, d: 'testpc0000001', o: { scr: '1920x1080', ver: '1.0.231', hw: hw } }) });
      return r.continue(); });
    await p.reload(); await p.waitForTimeout(4500);
    const log = await p.evaluate(() => window.LOG.join('|'));
    await p.evaluate(() => document.querySelectorAll('[data-act="close"]').forEach(c => { if (c.offsetParent) c.click(); }));
    await p.evaluate(() => { const e = document.querySelector('[data-act="settings"]'); if (e) e.click(); }); await p.waitForTimeout(400);
    await p.evaluate(() => { const e = document.querySelector('#mdSettings [data-tab="video"]'); if (e) e.click(); }); await p.waitForTimeout(300);
    const tgl = await p.evaluate(() => { const e = document.querySelector('#mdSettings [data-tg="sfps"]'); return e ? /\bon\b/.test(e.className) : null; });
    return { b, p, errs, log, tgl };
  }
  let r = await run({ ram: 8192, cpu: 4, gpu: 'Intel(R) UHD Graphics 620', os: 'Windows 10' }, 'mid');
  ok(/r_dynamic 0/.test(r.log) && /violence_hgibs 0/.test(r.log) && !/violence_hblood 0/.test(r.log), "o'rtacha kompyuter: yorug'lik va bo'laklar o'chdi, qon qoldi");
  ok(r.tgl === true, "o'rtacha kompyuter: Sozlamalar > Video da \"Barqaror FPS\" yoqiq");
  await r.p.click('#mdSettings [data-tg="sfps"]'); await r.p.waitForTimeout(200);
  await r.p.evaluate(() => { window.LOG.length = 0; const e = document.querySelector('#mdSettings [data-act="save"]'); if (e) e.click(); }); await r.p.waitForTimeout(800);
  const l2 = await r.p.evaluate(() => window.LOG.join('|'));
  ok(/violence_hgibs 1/.test(l2) && /cl_weather 1/.test(l2) && !/r_dynamic 0\|.*violence_hgibs 0/.test(l2), "o'chirib saqlansa - effektlar qaytadi (" + (l2.match(/violence_hgibs \d|cl_weather \d/g) || []).join(',') + ')');
  ok(!r.errs.length, 'JS xato yo\'q ' + r.errs.join(' | ')); await r.b.close();
  r = await run({ ram: 16384, cpu: 8, gpu: 'NVIDIA GeForce RTX 3060', os: 'Windows 11' }, 'strong');
  ok(!/violence_hgibs 0/.test(r.log), "kuchli kompyuter: effektlar o'zgarmaydi");
  ok(r.tgl === false, "kuchli kompyuter: \"Barqaror FPS\" o'chiq");
  ok(!r.errs.length, 'JS xato yo\'q ' + r.errs.join(' | ')); await r.b.close();
  res.forEach(x => console.log(x));
  const nb = res.filter(x => /^XATO/.test(x)).length;
  console.log((nb ? 'FAIL' : 'PASS') + ' sfps (' + (res.length - nb) + '/' + res.length + ')');
  process.exit(nb ? 1 : 0);
})().catch(e => { console.log('FAIL sfps ' + e.message); process.exit(1); });
