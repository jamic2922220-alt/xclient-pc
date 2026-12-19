/* Tillar (XC_MIN=1, tools/build_menu.py): o'zbekcha va ruscha doim bor, inglizcha (tr/az/tm bilan) faqat kerak bo'lganda yuklanadi;
 * saqlangan 'en' oldindan yuklanadi. To'liq xc_lang.js bilan - o'tkazib yuboriladi */
const { page } = require('./lib');
let pass = 0, fail = 0;
const ok = (c, m) => { console.log((c ? 'ok   ' : 'FAIL ') + m); c ? pass++ : fail++; };
const pick = (p, l) => p.evaluate((l) => { const e = document.createElement('a'); e.setAttribute('data-lang', l); document.body.appendChild(e); e.click(); e.remove(); }, l);
const state = (p) => p.evaluate(() => ({ split: !!window.XC_LANG_SPLIT, cur: (JSON.parse(localStorage.getItem('xclient') || '{}').lang || 'uz'), ru: !!window.XC_LANG.ru, en: !!window.XC_LANG.en,
  tl: ((document.querySelector('[data-t="v_cl"]') || {}).textContent || ''),
  packs: Array.from(document.scripts).map(s => s.src).filter(s => /xc_lang_/.test(s)).map(s => s.replace(/^.*\/|\?.*$/g, '')) }));
(async () => {
  let { b, p, errs } = await page({ db: { lang: 'uz' } });
  let s = await state(p);
  if (!s.split) { console.log('SKIP langsplit (to\'liq xc_lang.js - XC_MIN=1 bilan ishlaydi)'); await b.close(); process.exit(0); }
  ok(s.cur === 'uz' && !s.packs.length && s.tl === 'Eski launcher' && s.ru && !s.en, "o'zbekcha: ruscha bor, inglizcha fayl yuklanmadi (" + s.packs.join(',') + ')');
  await pick(p, 'ru'); await p.waitForTimeout(1200); s = await state(p);
  ok(s.cur === 'ru' && !s.packs.length && s.tl === '\u0421\u0442\u0430\u0440\u044b\u0439 \u043b\u0430\u0443\u043d\u0447\u0435\u0440', 'uz -> ru: darhol ruscha, qo\'shimcha fayl yo\'q (' + s.tl + ')');
  await pick(p, 'tr'); await p.waitForTimeout(1200); s = await state(p);
  ok(s.cur === 'tr' && s.en && s.packs.indexOf('xc_lang_en.js') >= 0, 'ru -> tr: xc_lang_en.js yuklandi (tr + inglizcha zaxira)');
  ok(s.tl === 'Old launcher' || !/Eski/.test(s.tl), 'tr: tarjimasi yo\'q so\'z inglizcha (' + s.tl + ')');
  await pick(p, 'kz'); await p.waitForTimeout(600); s = await state(p);
  ok(s.cur === 'kz' && s.packs.length === 1, 'kz: ruscha (doim bor), yangi fayl yuklanmadi');
  await pick(p, 'en'); await p.waitForTimeout(600); s = await state(p);
  ok(s.cur === 'en' && s.tl === 'Old launcher' && s.packs.length === 1, 'en: inglizcha fayl qayta yuklanmadi');
  ok(!errs.length, 'JS xato yo\'q ' + errs.join(' | '));
  await b.close();
  ({ b, p, errs } = await page({ db: { lang: 'en' } }));
  s = await state(p);
  ok(s.cur === 'en' && s.en && s.tl === 'Old launcher', "saqlangan 'en': ochilishdayoq inglizcha (oldindan yuklandi)");
  ok(!errs.length, 'JS xato yo\'q ' + errs.join(' | '));
  await b.close();
  console.log((fail ? 'FAIL' : 'PASS') + ' langsplit (' + pass + '/' + (pass + fail) + ')');
  process.exit(fail ? 1 : 0);
})().catch(e => { console.log('FAIL langsplit ' + e.message); process.exit(1); });
