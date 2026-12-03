/* MP4 papkasi: launcher hello da &vd=<hex> yuboradi -> menyu Demo bo'limida yo'l va sifat ko'rinadi ->
 * "Papkani tanlash" / "Standart papka" launcher navbatiga vdir / vdrst -> launcher yangi yo'lni vadd t=vd bilan yuboradi */
const { page, BASE } = require('./lib');
const A = BASE + '/xc_api.php', PC = 'testpcvdir001';
const hex = (s) => Buffer.from(s, 'utf8').toString('hex');
(async () => {
  const res = []; const ok = (c, m) => res.push((c ? 'ok  ' : 'XATO') + ' ' + m);
  const get = (q) => fetch(A + '?' + q).then(r => r.text());
  const P1 = 'C:\\Users\\Ali\\Videos\\X CLIENT', P2 = 'D:\\Мои видео\\CS';
  await get('a=hello&d=' + PC + '&v=1.0.205&lang=uz&vd=' + hex(P1) + '&vl=xc_20261201_101010~12');
  const { b, p, errs } = await page({ db: { token: process.env.XC_TOKEN, device: 'testdev0001', fx: 0, lang: 'uz' } });
  const act = (a) => p.evaluate((a) => { const e = document.createElement('a'); e.setAttribute('data-act', a); document.body.appendChild(e); e.click(); e.remove(); }, a);
  await act('settings'); await p.waitForTimeout(500);
  await p.click('#setTabs a[data-tab="demo"]'); await p.waitForTimeout(1500);
  const txt = await p.$eval('#setBody .vdir', e => e.textContent).catch(() => '');
  ok(txt.indexOf(P1) >= 0, 'menyu: MP4 papkasi ko\'rinadi (' + txt.slice(0, 80) + ')');
  ok(/Sifat/.test(txt), 'menyu: sifat yozilgan');
  await p.click('#setBody [data-vdir]'); await p.waitForTimeout(800);
  let q = await get('a=vpoll&d=' + PC);
  ok(/^vdir/m.test(q), '"Papkani tanlash" -> launcherga vdir (' + q.trim() + ')');
  ok((await get('a=vadd&t=vd&d=' + PC + '&vd=' + hex(P2) + '&vl=')) === 'ok', 'launcher: yangi papka saytga (vadd t=vd)');
  await p.waitForTimeout(3500);
  const txt2 = await p.$eval('#setBody .vdir', e => e.textContent).catch(() => '');
  ok(txt2.indexOf(P2) >= 0, 'menyu: yangi papka (kirillcha) o\'zi yangilandi (' + txt2.slice(0, 60) + ')');
  await get('a=vadd&t=vd&d=' + PC + '&vd=' + hex('C:\\a\nb'));
  const o = await fetch(A + '?a=hello&d=' + PC + '&v=1.0.205').then(r => r.json());
  ok(o.o.vd === P2, 'boshqaruv belgili yo\'l qabul qilinmaydi (' + JSON.stringify(o.o.vd) + ')');
  await p.waitForTimeout(3100);
  await p.click('#setBody [data-vdrst]'); await p.waitForTimeout(800);
  q = await get('a=vpoll&d=' + PC);
  ok(/^vdrst/m.test(q), '"Standart papka" -> launcherga vdrst (' + q.trim() + ')');
  const fails = res.filter(r => r.startsWith('XATO'));
  console.log(res.join('\n'));
  console.log((fails.length || errs.length ? 'FAIL' : 'PASS') + ' vdir (' + (res.length - fails.length) + '/' + res.length + (errs.length ? ', JS xato: ' + errs.join('|') : '') + ')');
  await get('a=hello&d=testpc0000001&v=1.0.64&lang=uz');   // keyingi testlar uchun
  await b.close(); process.exit(fails.length || errs.length ? 1 : 0);
})();
