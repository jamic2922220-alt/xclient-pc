/* Lag aniqlagich (launcher 1.0.230+): serverga ulanganda launcherga "nsrv IP:port", chiqqanda "nsrv -"; ESC da launcher o'lchagan
 * natija (nmget) - "Internet barqaror" / "Lag: ..." belgisi, bosilsa batafsil va maslahat. Eski launcherga (1.0.229) buyruq ketmaydi.
 * Sayt: nmon yozadi, nmget kalitsiz (k) hech narsa bermaydi */
const { page, BASE } = require('./lib');
(async () => {
  const res = []; const ok = (c, m) => res.push((c ? 'ok  ' : 'XATO') + ' ' + m);
  /* sayt: launcher yozadi, menyu kalitsiz o'qiy olmaydi */
  const w = await fetch(BASE + '/xc_api.php?a=nmon&d=testpc0000001&s=v=srv;gp=2;gj=1;gl=0;ip=30;ij=3;il=0;sp=140;sj=60;sl=12;sm=400;dn=10;up=5;w=1;wf=1;h=').then(r => r.text());
  ok(w.trim() === 'ok', 'sayt: nmon qabul qildi (' + w.trim() + ')');
  const bad = await fetch(BASE + '/xc_api.php?a=nmon&d=testpc0000001&s=' + encodeURIComponent('v=ok;<script>')).then(r => r.text());
  ok(bad.trim() === '', 'sayt: noto\'g\'ri belgili nmon rad etildi');
  const g = await fetch(BASE + '/xc_api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'a=nmget&d=testpc0000001&k=notright' }).then(r => r.json());
  ok(g.ok === false, 'sayt: nmget noto\'g\'ri kalit bilan - ma\'lumot berilmaydi');

  const { b, p, errs } = await page({ db: { device: 'testdev0006', fx: 1, lang: 'uz', pcid: 'testpc0000001', pck: 'k' }, wait: 1000 });
  let ver = '1.0.229', nm = 'v=wait;gp=-1;gj=0;gl=0;ip=-1;ij=0;il=0;sp=-1;sj=0;sl=0;sm=0;dn=0;up=0;w=0;wf=0;h='; const vc = [];
  await p.route('**/xc_api.php*', r => { const d = r.request().postData() || '';
    if (/^a=opts&/.test(d)) return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, d: 'testpc0000001', o: { res: '', scr: '1920x1080', win: 0, age: 5, ver: ver } }) });
    if (/^a=vcmd&/.test(d)) { if (/c=nsrv/.test(d)) vc.push(decodeURIComponent(d)); return r.fulfill({ contentType: 'application/json', body: '{"ok":true}' }); }
    if (/^a=nmget&/.test(d)) return r.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, age: 5, s: nm }) });
    return r.continue(); });
  const conn = (a) => p.evaluate((a) => { (window.L.putinserver || []).forEach(f => f({ detail: { address: a } })); }, a);
  const show = () => p.evaluate(() => { (window.L.ui_show || []).forEach(f => f()); });
  const box = () => p.evaluate(() => { const e = document.getElementById('nmBox'); return e && e.offsetParent ? { t: e.textContent.trim(), c: e.className } : null; });
  await p.reload(); await p.waitForTimeout(4000);
  await conn('5.6.7.8:27015'); await p.waitForTimeout(800);
  ok(vc.length === 0, 'eski launcher (1.0.229): nsrv buyrug\'i ketmaydi');
  await p.evaluate(() => (window.L.disconnect || []).forEach(f => f())); await p.waitForTimeout(500);
  ver = '1.0.230'; await p.reload(); await p.waitForTimeout(4000);
  await conn('5.6.7.8:27015'); await p.waitForTimeout(800);
  ok(vc.length === 1 && /n=5\.6\.7\.8:27015/.test(vc[0]), 'serverga ulandi: launcherga "nsrv 5.6.7.8:27015" (' + (vc[0] || '-').slice(0, 70) + ')');
  await show(); await p.waitForTimeout(900);
  let x = await box();
  ok(x && /tekshirilmoqda/.test(x.t), 'ESC: hali o\'lchanmoqda - "Aloqa tekshirilmoqda" (' + (x && x.t) + ')');
  nm = 'v=ok;gp=2;gj=1;gl=0;ip=25;ij=2;il=0;sp=48;sj=3;sl=0;sm=60;dn=12;up=6;w=1;wf=1;h=';
  await p.waitForTimeout(4200); await show(); await p.waitForTimeout(900); x = await box();
  ok(x && /Internet barqaror/.test(x.t) && /Ping 48 ms/.test(x.t) && / ok/.test(x.c), 'ESC: lag yo\'q - "Internet barqaror · Ping 48 ms" yashil (' + (x && x.t) + ')');
  nm = 'v=band;gp=3;gj=40;gl=6;ip=60;ij=30;il=4;sp=130;sj=45;sl=6;sm=500;dn=900;up=40;w=1;wf=1;h=torrent,winupdate';
  await p.waitForTimeout(4200); await show(); await p.waitForTimeout(900); x = await box();
  ok(x && /boshqa dastur/.test(x.t) && / bad/.test(x.c), 'ESC: internet band - sariq ogohlantirish (' + (x && x.t) + ')');
  await p.click('#nmBox'); await p.waitForTimeout(500);
  const side = await p.evaluate(() => document.getElementById('sideBody').textContent);
  ok(/Router/.test(side) && /Server/.test(side) && /torrent/.test(side) && /Windows yangilanishi/.test(side) && /900 KB\/s/.test(side) && /Wi-Fi/.test(side), 'bosilsa: router/internet/server qatorlari, torrent va Windows yangilanishi, 900 KB/s, Wi-Fi qidiruvi');
  await p.evaluate(() => { document.querySelectorAll('[data-act="close"]').forEach(c => { if (c.offsetParent) c.click(); }); }); await p.waitForTimeout(300);
  nm = 'v=srv;gp=2;gj=1;gl=0;ip=30;ij=3;il=0;sp=140;sj=60;sl=12;sm=400;dn=10;up=5;w=0;wf=0;h=';
  await p.waitForTimeout(4200); await show(); await p.waitForTimeout(900); await p.click('#nmBox'); await p.waitForTimeout(500);
  const s2 = await p.evaluate(() => ({ t: document.getElementById('sideBody').textContent, btn: !!document.querySelector('#sideBody [data-act="servers"]') }));
  ok(/server lag qilyapti/.test(s2.t) && s2.btn, 'lag serverda: maslahat va "Boshqa server" tugmasi');
  await p.evaluate(() => { document.querySelectorAll('[data-act="close"]').forEach(c => { if (c.offsetParent) c.click(); }); }); await p.waitForTimeout(300);
  await p.evaluate(() => (window.L.disconnect || []).forEach(f => f())); await p.waitForTimeout(800);
  ok(vc.length === 2 && /n=-/.test(vc[1]), 'serverdan chiqdi: launcherga "nsrv -" (' + (vc[1] || '-').slice(0, 50) + ')');
  ok(await box() === null, 'serverdan chiqqach belgi yo\'q');
  ok(!errs.length, 'JS xato yo\'q ' + errs.join(' | '));
  res.forEach(x => console.log(x));
  const nb = res.filter(x => /^XATO/.test(x)).length;
  console.log((nb ? 'FAIL' : 'PASS') + ' netmon (' + (res.length - nb) + '/' + res.length + ')');
  await b.close(); process.exit(nb ? 1 : 0);
})().catch(e => { console.log('FAIL netmon ' + e.message); process.exit(1); });
