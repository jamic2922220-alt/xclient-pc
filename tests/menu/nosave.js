/* O'yin paytida (serverda, menyu yopiq) menyu diskka (localStorage) yozmaydi - kuchsiz kompyuterlarda 1.7 s qotish ([api:save]).
 * Kill/o'lim hisoblanadi va menyu ochilganda / serverdan chiqqanda saqlanadi */
const { page } = require('./lib');
(async () => {
  const { b, p, errs } = await page({ noShown: true, db: { device: 'testdev0001', set: { name: 'testa', tag: '' } } });
  const fails = [];
  await p.evaluate(() => {
    window.__ls = 0; const o = Storage.prototype.setItem;
    Storage.prototype.setItem = function (k, v) { if (k === 'xclient' || k === 'xc_geo') window.__ls++; return o.call(this, k, v); };
  });
  await p.evaluate(() => (window.L.putinserver || []).forEach(f => f({ detail: { address: '1.2.3.4:27015' } })));
  await p.evaluate(() => (window.L.ui_hide || []).forEach(f => f()));
  await p.waitForTimeout(500);
  await p.evaluate(() => { window.__ls = 0; const c = window.L.con_message || []; const send = t => c.forEach(f => f({ detail: { text: t } }));
    send('testa killed Bot1 with ak47'); send('Bot4 killed testa with ak47'); send('testa killed Bot2 with m4a1'); send('Bot5 killed testa with awp'); });
  await p.waitForTimeout(3000);
  const inGame = await p.evaluate(() => window.__ls);
  if (inGame !== 0) fails.push('o\'yin paytida diskka yozildi: ' + inGame + ' marta');
  await p.evaluate(() => (window.L.ui_show || []).forEach(f => f()));
  await p.waitForTimeout(800);
  const onMenu = await p.evaluate(() => window.__ls);
  if (onMenu < 1) fails.push('menyu ochilganda saqlanmadi');
  await p.evaluate(() => { window.__ls = 0; (window.L.ui_hide || []).forEach(f => f()); const c = window.L.con_message || [];
    c.forEach(f => f({ detail: { text: 'testa killed Bot3 with deagle' } })); });
  await p.waitForTimeout(1500);
  if (await p.evaluate(() => window.__ls) !== 0) fails.push('2-marta o\'yin paytida diskka yozildi');
  await p.evaluate(() => (window.L.disconnect || []).forEach(f => f({})));
  await p.waitForTimeout(1500);
  if (await p.evaluate(() => window.__ls) < 1) fails.push('serverdan chiqqanda saqlanmadi');
  if (errs.length) fails.push('JS xatolar: ' + errs.join(' | '));
  console.log(fails.length ? 'FAIL nosave\n  ' + fails.join('\n  ') : 'PASS nosave (menyu ochilganda ' + onMenu + ' yozuv)');
  await b.close(); process.exit(fails.length ? 1 : 0);
})();
