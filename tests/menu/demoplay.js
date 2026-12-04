/* Demo pleyeri: o'yin konsoli matnni so'zma-so'z bo'laklab yuboradi, menyu buyruqlari (echo) ham konsolga qaytadi -
 * o'yindagi holat. Tekshiriladi: demo taniladi, tugmalar bog'lanadi va o'chib qolmaydi, 10 s oldinga/orqaga, END */
const { page } = require('./lib');
(async () => {
  const { b, p, errs } = await page({});
  let fail = 0; const ok = (c, m) => { console.log((c ? 'ok   ' : 'FAIL ') + m); if (!c) fail++; };
  await p.evaluate(() => {
    window.emit = (s) => { const parts = s.match(/\S+\s*|\n/g) || []; parts.forEach(x => (window.L.con_message || []).forEach(f => f({ detail: { text: x } }))); };
    const ex = window.nextclient.exec;
    window.nextclient.exec = (c) => { ex(c); c = String(c);
      /* o'yin: echo matnini konsolga chiqaradi (bo'laklab) - setTimeout bilan, o'yindagidek keyingi kadrda */
      const m = /^echo (.*)$/s.exec(c.trim()); if (m) setTimeout(() => window.emit(m[1] + '\n'), 5);
      /* dvigatel: "condebug" - almashtirgich, javob yozadi */
      if (c.trim() === 'condebug') { window.CD = !window.CD; window.CDN = (window.CDN || 0) + 1; const st = window.CD; setTimeout(() => window.emit('condebug ' + (st ? 'enabled' : 'disabled') + '\n'), 5); } };
  });
  const has = (re) => p.evaluate((s) => window.LOG.some(x => new RegExp(s).test(x)), re.source);
  const clear = () => p.evaluate(() => { window.LOG = []; });
  ok(!(await p.evaluate(() => window.CDN)), 'oddiy o\'yinda konsol faylga yozilmaydi (condebug yo\'q - serverga kirishda qotmasin)');
  await p.evaluate(() => window.emit('Playing demo from UZBARENA__de_dust2_1.dem.\n'));
  await p.waitForTimeout(800);
  ok(await p.evaluate(() => window.CD === true && window.CDN === 1), 'demo boshlandi - condebug yoqildi (bir marta)');
  ok(await has(/^echo \[X CLIENT\] Playing demo from UZBARENA__de_dust2_1\.$/), 'launcherga demo nomi qayta aytildi');
  ok(await has(/^bind F6 xcd_p/), 'demo tanildi - F6 (probel) bog\'landi');
  ok(await has(/^bind F4 /) && await has(/^bind F3 /) && await has(/^bind F2 xcd_stop/), 'F2/F3/F4 (END, chap, o\'ng) bog\'landi');
  ok(!(await has(/^unbind F6/)), 'demo boshlanishi bilan o\'chib qolmadi');
  await clear();
  await p.evaluate(() => window.emit('Disconnected.\nDemo playback stopped.\n'));   // CS pleyeri ochishda yozadi
  await p.waitForTimeout(300);
  ok(!(await has(/^unbind F6/)), '"Demo playback stopped" (boshida) demoni tugatmadi');
  await p.waitForTimeout(2500);
  await clear();
  await p.evaluate(() => window.emit('[X CLIENT] demo fwd\n'));
  await p.waitForTimeout(400);
  ok(await has(/^xcd_f0$/) && await has(/^host_framerate 0\.5/), 'o\'ng strelka - 10 s oldinga (kadrlar bo\'yicha)');
  ok(await has(/demo seek 1[0-9]/), 'panelga yangi vaqt yuborildi');
  const al = await p.evaluate(() => window.LOG.find(x => /^alias xcd_f0/.test(x)) || '');
  ok((al.match(/wait/g) || []).length === 20, 'aynan 20 kadr (10 s / 0.5) - ' + (al.match(/wait/g) || []).length);
  await clear();
  await p.evaluate(() => window.emit('X CLIENT demo: 2x\n'));
  await p.waitForTimeout(300);
  await p.evaluate(() => window.emit('[X CLIENT] demo back\n'));
  await p.waitForTimeout(400);
  ok(await has(/^playdemo "UZBARENA__de_dust2_1"/), 'chap strelka - demo boshidan ochildi');
  await p.waitForTimeout(3000);
  ok(await has(/^xcd_f0$/), '...va kerakli joygacha o\'tkazildi');
  const bk = await p.evaluate(() => window.LOG.filter(x => /^alias xcd_f/.test(x)).pop() || '');
  ok(/xcd_3"$/.test(bk), 'o\'tkazishdan keyin 2x tezlik qaytadi');
  await clear();
  await p.evaluate(() => window.emit('[X CLIENT] demo stop\n'));
  await p.waitForTimeout(500);
  ok(await has(/^bind SPACE \+jump/) && await has(/^unbind F2/), 'END - demo tugadi, tugmalar asliga qaytdi');
  await p.waitForTimeout(300);
  ok(await p.evaluate(() => window.CD === false), 'demo tugadi - condebug o\'chdi (' + await p.evaluate(() => window.CDN) + ' marta bosildi)');
  /* CS pleyerida (konsol viewdemo) demo tugashi bilan boshqasi / o'zi qayta ochildi - 3 s ichida bo'lsa ham tashlab yuborilmaydi */
  await clear();
  await p.evaluate(() => window.emit('Playing demo from B2.dem.\nDisconnected.\nDemo playback stopped.\n'));
  await p.waitForTimeout(800);
  ok(!(await has(/^bind F2 xcd_stop/)), 'demo tugaganidan darhol keyin - hali kutyapti');
  await p.waitForTimeout(3500);
  ok(await has(/^bind F2 xcd_stop/) && await has(/^hideconsole$/), 'tugaganidan 3 s ichida ochilgan demo ham taniladi (menyu yopildi, tugmalar bog\'landi)');
  await clear();
  await p.evaluate(() => window.emit('[X CLIENT] demo stop\n'));
  await p.waitForTimeout(300);
  await p.evaluate(() => window.emit('Playing demo from B3.dem.\nCompleted demo\n'));
  await p.waitForTimeout(4000);
  ok(!(await has(/^bind F2 xcd_stop/)), 'darhol to\'xtagan demo - qayta tanilmaydi');
  ok(!errs.length, 'JS xatolari yo\'q ' + errs.join(' | '));
  console.log(fail ? 'FAIL demoplay (' + fail + ')' : 'PASS demoplay');
  await b.close(); process.exit(fail ? 1 : 0);
})();
