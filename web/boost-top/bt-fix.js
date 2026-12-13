/* BOOST-TOP: tuzatishlar qatlami (2026-11-28) - boshqa fayllarga tegmasdan, sahifa chizilgandan keyin ishlaydi.
 *  1) rasmi yo'q xarita (404): avval o'xshash nomli xarita rasmi (de_inferno_harnas_lite_winter -> de_inferno), bo'lmasa noimage
 *  2) (server nomlari o'zgartirilmaydi - egasi qanday yozgan bo'lsa shunday)
 *  3) ruscha son bilan so'z: "124 игроков" -> "124 игрока", "4 серв." -> "4 сервера"
 *  4) bo'sh "Свободное место" kataklari: bittasi "Serveringiz shu yerda" taklifiga aylanadi, qolganlari yashiriladi
 *  5) "Подключиться" (steam://) yoniga "X CLIENT orqali kirish" (mmb.boost-top.com/j.php - X CLIENT o'zi ochilib ulanadi)
 *  6) alt yo'q rasmlarga alt
 * O'chirish: main.tpl dagi bt-fix.css / bt-fix.js qatorlarini olib tashlash kifoya. */
(function () {
  'use strict';
  var NOIMG = '/media/maps/cs16/noimage.png?v=2';   /* v=2: yangi umumiy rasm (CS 1.6) - brauzer keshidagi eskisi chiqmasin */
  var XC_JOIN = 'https://mmb.boost-top.com/j.php?s=';
  function lang() {
    var l = '';
    try { l = localStorage.getItem('boost_lang') || localStorage.getItem('bt-lang') || ''; } catch (e) {}
    l = (l || document.documentElement.lang || 'ru').slice(0, 2).toLowerCase();
    return l === 'uz' || l === 'en' ? l : 'ru';
  }
  var TXT = {
    ru: { xc: 'Через X CLIENT', xcT: 'Подключиться через X CLIENT (откроется сам)', promoT: 'Здесь может быть ваш сервер', promoS: 'Место в ТОП — больше игроков каждый день', promoB: 'Занять место' },
    uz: { xc: 'X CLIENT orqali', xcT: "X CLIENT orqali kirish (o'zi ochiladi)", promoT: "Serveringiz shu yerda bo'lishi mumkin", promoS: "TOP dagi joy - har kuni ko'proq o'yinchi", promoB: 'Joyni olish' },
    en: { xc: 'Via X CLIENT', xcT: 'Join via X CLIENT (opens automatically)', promoT: 'Your server could be here', promoS: 'A TOP spot means more players every day', promoB: 'Get this spot' }
  };
  function tx(k) { return (TXT[lang()] || TXT.ru)[k]; }

  /* ---------- 1) xarita rasmi topilmasa ---------- */
  function mapCandidates(src) {
    var m = String(src).match(/^(.*\/media\/maps\/[^\/]+\/)([^\/?#]+?)\.(jpg|jpeg|png)/i);
    if (!m) return [];
    var base = m[1], name = m[2].toLowerCase(), out = [], seen = {};
    function add(n) { if (n && n !== name && !seen[n]) { seen[n] = 1; out.push(base + n + '.jpg'); } }
    var parts = name.split('_');
    for (var i = parts.length - 1; i >= 2; i--) add(parts.slice(0, i).join('_'));   /* de_inferno_harnas_lite_winter -> de_inferno_harnas_lite ... de_inferno */
    add(name.replace(/_(v\d+|final|fix|new|winter|snow|2x2|lite|beta|\d+)$/g, ''));
    /* nomida mashhur xarita bo'lsa (de_winterdust2 -> de_dust2) - saytda bor rasmlar */
    var KW = [['dust2', 'de_dust2'], ['dust', 'de_dust'], ['inferno', 'de_inferno'], ['nuke', 'de_nuke'], ['train', 'de_train'], ['aztec', 'de_aztec'], ['cbble', 'de_cbble'],
      ['italy', 'cs_italy'], ['office', 'cs_office'], ['assault', 'cs_assault'], ['militia', 'cs_militia'], ['snow', 'fy_snow']];
    for (var k = 0; k < KW.length; k++) if (name.indexOf(KW[k][0]) >= 0) { add(KW[k][1]); break; }
    return out;
  }
  window.addEventListener('error', function (e) {
    var img = e.target;
    if (!img || img.tagName !== 'IMG') return;
    var src = img.getAttribute('src') || '';
    if (src.indexOf('/maps/') < 0 || src.indexOf('noimage') >= 0) return;
    if (!img.__btTry) img.__btTry = mapCandidates(img.src);
    var next = img.__btTry.shift();
    e.stopPropagation();                           /* o'zining onerror'i noimage qo'ymasin - avval o'xshash xaritani sinaymiz */
    img.src = next || NOIMG;
  }, true);

  /* hujjatga qo'shilmasdan oldin (innerHTML bilan yasalgan kartochkada) yiqilgan rasm yuqoridagi tinglovchiga yetmaydi -
   * noimage bo'lib qolgan xarita rasmlarini nomi (alt) bo'yicha qayta sinaymiz */
  function retryNoimg() {
    [].forEach.call(document.querySelectorAll('img[src*="noimage"]'), function (img) {
      if (img.__btScan) return; img.__btScan = 1;
      var nm = (img.getAttribute('alt') || '').trim();
      var c = /^[A-Za-z0-9_\-]{3,60}$/.test(nm) ? mapCandidates('/media/maps/cs16/' + nm + '.jpg') : [];
      if (!c.length) { if ((img.getAttribute('src') || '').indexOf('v=2') < 0) img.src = NOIMG; return; }
      img.__btTry = c;
      img.src = c.shift();
    });
  }

  /* "Популярные карты" plitkalari rasmni CSS fon (--btr-img) qilib oladi - rasm yo'q bo'lsa jigarrang fon qolardi */
  function fixMapTiles() {
    [].forEach.call(document.querySelectorAll('.bt-map-row'), function (r) {
      if (r.__btUrl) { if (r.style.getPropertyValue('--btr-img').indexOf(r.__btUrl) < 0) r.style.setProperty('--btr-img', 'url("' + r.__btUrl + '")', 'important'); return; }   /* boshqa skript qayta yozib yuborsa */
      if (r.__btImg) return; r.__btImg = 1;
      var n = ((r.querySelector('.mono') || {}).textContent || '').trim().replace(/[^a-zA-Z0-9_\-$.]/g, '');
      if (!n) return;
      var list = ['/media/maps/cs16/' + n + '.jpg'].concat(mapCandidates('/media/maps/cs16/' + n + '.jpg'), [NOIMG]);
      (function tryNext() {
        var u = list.shift(); if (!u) return;
        var im = new Image();
        im.onload = function () { r.__btUrl = u; r.style.setProperty('--btr-img', 'url("' + u + '")', 'important'); };
        im.onerror = tryNext;
        im.src = u;
      })();
    });
  }

  /* ---------- 3): ruscha son + so'z ---------- */
  var FORMS = {
    'игрок': ['игрок', 'игрока', 'игроков'], 'сервер': ['сервер', 'сервера', 'серверов'], 'слот': ['слот', 'слота', 'слотов'],
    'голос': ['голос', 'голоса', 'голосов'], 'страна': ['страна', 'страны', 'стран'], 'круг': ['круг', 'круга', 'кругов'],
    'балл': ['балл', 'балла', 'баллов'], 'карта': ['карта', 'карты', 'карт']
  };
  var WORD2KEY = {};
  Object.keys(FORMS).forEach(function (k) { FORMS[k].forEach(function (w) { WORD2KEY[w] = k; }); });
  WORD2KEY['серв.'] = 'сервер';
  var PL = /(^|[^\d.,\/])(\d{1,7})((?:\s| )+)(игроков|игрока|игрок|серверов|сервера|сервер|серв\.|слотов|слота|слот|голосов|голоса|голос|стран|страны|страна|кругов|круга|круг|баллов|балла|балл|карт|карты|карта)(?![а-яё])/gi;
  function form(n, k) {
    var f = FORMS[k], a = n % 100, b = n % 10;
    if (a >= 11 && a <= 14) return f[2];
    if (b === 1) return f[0];
    if (b >= 2 && b <= 4) return f[1];
    return f[2];
  }
  function fixText(s) {
    var t = s;
    if (/[а-яё]/i.test(t) && /\d/.test(t)) t = t.replace(PL, function (m, pre, n, sp, w) {
      var k = WORD2KEY[w.toLowerCase()]; if (!k) return m;
      var r = form(parseInt(n, 10), k);
      if (w.charAt(0) !== w.charAt(0).toLowerCase()) r = r.charAt(0).toUpperCase() + r.slice(1);
      return pre + n + sp + r;
    });
    return t;
  }
  var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, INPUT: 1, CODE: 1, PRE: 1, NOSCRIPT: 1 };
  function walk(root) {
    if (!root || SKIP[root.nodeName]) return;
    var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: function (n) { var p = n.parentNode; return p && !SKIP[p.nodeName] && !(p.isContentEditable) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT; } });
    var n, list = [];
    while ((n = w.nextNode())) list.push(n);
    list.forEach(function (node) { var v = node.nodeValue; if (!v || v.length > 600) return; var f = fixText(v); if (f !== v) node.nodeValue = f; });
  }
  function fixTitles(root) {
    [].forEach.call((root || document).querySelectorAll('[title]'), function (el) { var v = el.getAttribute('title'); var f = v && fixText(v); if (f && f !== v) el.setAttribute('title', f); });
  }

  /* ---------- 4) bo'sh TOP kataklari ---------- */
  function fixFreeSlots() {
    var boxes = [].slice.call(document.querySelectorAll('.tm-top-a .top-box'));
    if (!boxes.length) return;
    var free = boxes.filter(function (b) { return b.querySelector('.top-free-hostname'); });
    if (!free.length) return;
    var col = function (b) { return b.closest('[class*="uk-width"]') || b.parentElement; };
    free.forEach(function (b, i) {
      var c = col(b);
      if (i > 0) { c.style.display = 'none'; return; }
      c.classList.add('bt-fix-promo-col');
      if (b.querySelector('.bt-fix-promo')) return;
      var p = document.createElement('a');
      p.className = 'bt-fix-promo'; p.href = '/listing/';
      p.innerHTML = '<span class="bt-fix-promo-plus">+</span><b></b><small></small><em></em>';
      p.querySelector('b').textContent = tx('promoT'); p.querySelector('small').textContent = tx('promoS'); p.querySelector('em').textContent = tx('promoB') + ' →';
      b.classList.add('bt-fix-promo-box');
      b.appendChild(p);
    });
  }

  /* ---------- 5) X CLIENT orqali kirish ---------- */
  /* X CLIENT logotipi 36x36 (46 KB lik asl rasm o'rniga 4 KB, sahifada 31 marta ishlatiladi) */
  var XL_LOGO = 'data:image/png;base64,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';
  function addXc(root) {
    /* avval hamma o'lchamlar o'qiladi, keyin tugmalar qo'shiladi (har tugmada sahifa qayta o'lchanmasin) */
    var todo = [];
    [].forEach.call((root || document).querySelectorAll('a[href^="steam://connect/"]'), function (a) {
      if (a.__btXc || (a.nextElementSibling && a.nextElementSibling.classList.contains('bt-xc'))) return;
      a.__btXc = 1;
      var ip = a.getAttribute('href').replace('steam://connect/', '').replace(/\/.*$/, '');
      if (!/^[A-Za-z0-9.\-]+:\d{2,5}$/.test(ip)) return;
      var inTd = !!a.closest('.boost-server-connect, td');
      todo.push([a, ip, a.offsetWidth > 110, inTd]);
    });
    todo.forEach(function (it) {
      var a = it[0], ip = it[1], wide = it[2];
      var x = document.createElement('a');
      x.className = 'bt-xc' + (wide ? ' bt-xc-wide' : '');
      x.href = XC_JOIN + encodeURIComponent(ip); x.target = '_blank'; x.rel = 'noopener';
      x.title = tx('xcT');
      x.innerHTML = '<img class="bt-xc-logo" src="' + XL_LOGO + '" alt="X CLIENT" width="18" height="18">' + '<span class="bt-xc-t"></span>';
      var inTable = it[3];
      if (inTable) { x.className += ' bt-xc-ico'; x.removeChild(x.querySelector('.bt-xc-t')); }   /* jadvalda - faqat belgi (joy kam) */
      else x.querySelector('.bt-xc-t').textContent = wide ? tx('xc') : 'X CLIENT';
      a.parentNode.insertBefore(x, a.nextSibling);
    });
  }

  /* ---------- 6) alt ---------- */
  function addAlt(root) {
    [].forEach.call((root || document).querySelectorAll('img:not([alt])'), function (img) {
      var s = img.getAttribute('src') || '', m = s.match(/\/maps\/[^\/]+\/([^\/?#]+)\.\w+/), f = s.match(/\/flags\/(\w+)\./);
      img.setAttribute('alt', m ? m[1] : f ? f[1].toUpperCase() : (img.getAttribute('title') || ''));
    });
  }

  var busy = false, pending = false;
  function run() {
    if (busy) { pending = true; return; }
    busy = true;
    try { retryNoimg(); fixMapTiles(); walk(document.body); fixTitles(document); fixFreeSlots(); addXc(document); addAlt(document); } catch (e) {}
    busy = false;
    if (pending) { pending = false; setTimeout(run, 300); }
  }
  /* o'zgargan joylarnigina tekshiramiz (butun sahifani har soniyada aylanib chiqish telefonni sekinlashtirardi) */
  var roots = [], full = false, t = null;
  function runPart() {
    t = null;
    if (full || roots.length > 40) { roots = []; full = false; run(); return; }
    var list = roots; roots = [];
    try {
      var imgs = false;
      list.forEach(function (r) {
        if (!r.isConnected) return;
        var q = r.parentNode && r.parentNode.nodeType === 1 ? r.parentNode : r;   /* qo'shilgan elementning o'zi ham tekshirilsin */
        walk(r); fixTitles(q); addXc(q); addAlt(q);
        if (!imgs && (r.nodeName === 'IMG' || r.querySelector('img'))) imgs = true;
      });
      if (imgs) { retryNoimg(); fixMapTiles(); }
      fixFreeSlots();
    } catch (e) {}
  }
  function later(r) {
    if (r) { if (roots.indexOf(r) < 0) roots.push(r); } else full = true;
    if (!t) t = setTimeout(runPart, 400);
  }
  var SKIPM = '.bt-xc, .bt-clock, .bt-globe, .bt-globe-label, .boost-ticker-track, #btlTop, .btr-sring, .btr-sring-in, .btr-sring-pct';
  function start() {
    run();
    [800, 2000, 4500].forEach(function (d) { setTimeout(run, d); });
    try {
      new MutationObserver(function (ms) {
        for (var i = 0; i < ms.length; i++) {
          var m = ms[i], n = m.target; if (n && n.nodeType === 3) n = n.parentNode;
          if (!n || !n.closest || n.closest(SKIPM)) continue;   /* soat, globus, lenta har soniyada o'zgaradi */
          if (m.type === 'characterData') { later(n); continue; }
          for (var j = 0; j < m.addedNodes.length; j++) {
            var a = m.addedNodes[j]; if (a.nodeType === 3) a = a.parentNode;
            if (a && a.nodeType === 1 && !SKIP[a.nodeName]) later(a);
          }
        }
      }).observe(document.body, { childList: true, subtree: true, characterData: true });
    } catch (e) {}
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
