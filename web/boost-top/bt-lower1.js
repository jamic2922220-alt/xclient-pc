/* PERF: saytni yengillashtirish.
   1) Globus kadrlari 20 fps, soat (millisekund) 10 fps - avval 60 fps edi.
   2) Cheksiz bezak animatsiyalari (porlash, pulsatsiya, aylanish) 2.5 s dan keyin to'xtatiladi -
      ular har kadrda butun sahifani qayta chizdirib, protsessorni 50-70% band qilardi.
      Faqat yugurik qator (btlMarq) va jonli nuqta (btxPulse) qoladi. */
(function () {
  var R = window.requestAnimationFrame, C = window.cancelAnimationFrame;
  if (!R || R.__btp) return;
  var K = new WeakMap(), L = new WeakMap(), ids = {}, seq = 0;
  function gap(cb) {
    var k = K.get(cb);
    if (k === undefined) {
      var s = ''; try { s = Function.prototype.toString.call(cb); } catch (e) {}
      k = /getMilliseconds/.test(s) ? 100 : (/draw\(now\)/.test(s) && /lastFocus|st\.visible/.test(s)) ? 50 : 0;
      try { K.set(cb, k); } catch (e) {}
    }
    return k;
  }
  var raf = function (cb) {
    var k = typeof cb === 'function' ? gap(cb) : 0;
    if (!k) return R.call(window, cb);
    var id = 'p' + (++seq);
    var g = function (t) {
      if (t - (L.get(cb) || 0) < k - 2) { ids[id] = R.call(window, g); return; }
      delete ids[id]; L.set(cb, t); cb(t);
    };
    ids[id] = R.call(window, g);
    return id;
  };
  raf.__btp = 1;
  window.requestAnimationFrame = raf;
  window.cancelAnimationFrame = function (id) {
    if (typeof id === 'string' && id.charAt(0) === 'p') { if (ids[id]) C.call(window, ids[id]); delete ids[id]; return; }
    return C.call(window, id);
  };
  var KEEP = { btlMarq: 1, btxPulse: 1 };
  function sweep() {
    if (!document.getAnimations || document.hidden) return;
    var a = document.getAnimations();
    for (var i = 0; i < a.length; i++) {
      try {
        var n = a[i].animationName;
        if (n && !KEEP[n] && a[i].effect && a[i].effect.getTiming().iterations === Infinity) a[i].cancel();
      } catch (e) {}
    }
  }
  setTimeout(function () { sweep(); setInterval(sweep, 3000); }, 2500);
})();
/* bt-lower1.js — bosh sahifadagi serverlar jadvalini o'yinchilar soni bo'yicha (ko'pdan kamga) tartiblaydi. */
(function () {
  if (!/^\/(index\.php)?$/.test(location.pathname)) return;
  function num(tr) {
    var el = tr.querySelector('.boost-server-players');
    var m = el && el.textContent.match(/(\d+)\s*\/\s*(\d+)/);
    return m ? [+m[1], +m[2]] : [-1, 0];
  }
  function votes(tr) { return +(tr.getAttribute('data-votes') || 0); }
  var busy = false;
  function sort() {
    var tb = document.querySelector('#all_servers tbody');
    if (!tb) return;
    var rows = Array.prototype.filter.call(tb.children, function (r) { return r.tagName === 'TR' && r.id !== 'empty'; });
    if (rows.length < 2) return;
    var sorted = rows.map(function (r, i) { return { r: r, i: i, p: num(r), v: votes(r) }; })
      .sort(function (a, b) { return (b.p[0] - a.p[0]) || (b.p[1] - a.p[1]) || (b.v - a.v) || (a.i - b.i); });
    var same = sorted.every(function (x, i) { return x.r === rows[i]; });
    if (same) return;
    busy = true;
    sorted.forEach(function (x) { tb.appendChild(x.r); });
    setTimeout(function () { busy = false; }, 0);
  }
  function start() {
    sort();
    setTimeout(sort, 1500);
    var tb = document.querySelector('#all_servers tbody');
    if (!tb || !window.MutationObserver) return;
    var t;
    new MutationObserver(function () {
      if (busy) return;
      clearTimeout(t); t = setTimeout(sort, 400);
    }).observe(tb, { childList: true, subtree: true, characterData: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

/* Videokartasiz (dasturiy WebGL: SwiftShader, llvmpipe) kompyuterda 3D globus har kadrda protsessorni to'liq band qiladi.
   Shunday holatda WebGL "yo'q" deb ko'rsatiladi: sayt 3D globusni yuklamaydi, oddiy globus qoladi. bt-redesign.js dan OLDIN ishlaydi. */
(function () {
  try {
    var c = document.createElement('canvas'), gl = c.getContext('webgl') || c.getContext('experimental-webgl');
    if (!gl) return;
    var ext = gl.getExtension('WEBGL_debug_renderer_info');
    var r = String(ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER));
    var lose = gl.getExtension('WEBGL_lose_context'); if (lose) lose.loseContext();
    if (!/swiftshader|llvmpipe|softpipe|software|basic render/i.test(r)) return;
    var orig = HTMLCanvasElement.prototype.getContext;
    HTMLCanvasElement.prototype.getContext = function (t) { if (/webgl/i.test(String(t))) return null; return orig.apply(this, arguments); };
    document.documentElement.classList.add('btq-nogl');
  } catch (e) {}
})();

/* Server nomlaridagi belgilarni (██ ▅▅▅ ...) saqlab, qayta ko'rsatadi.
   Bu fayl bt-redesign.js dan OLDIN ulanadi: asl nomlarni u tozalashidan avval eslab qoladi. */
(function () {
  var BLK = /[▀-▟■-◿]/;
  var ORIG = {};
  function ipOf(a) { var m = (a.getAttribute('href') || '').match(/\/servers\/([^\/]+)\//); return m ? decodeURIComponent(m[1]) : ''; }
  function grab() {
    document.querySelectorAll('td.boost-server-name a[href*="/servers/"]').forEach(function (a) {
      var ip = ipOf(a), t = (a.textContent || '').replace(/\s+/g, ' ').trim();
      if (ip && t && BLK.test(t) && !ORIG[ip]) ORIG[ip] = t;
    });
  }
  var st = document.createElement('style');
  st.textContent = '[data-btn]{font-size:0!important}[data-btn]>*{display:none!important}[data-btn]::before{content:attr(data-btn);font-size:var(--btn-fs,inherit)}';
  (document.head || document.documentElement).appendChild(st);
  function apply() {
    /* avval o'qish, keyin yozish: har nomda sahifa qayta hisoblanmasin */
    var todo = [];
    document.querySelectorAll('td.boost-server-name a[href*="/servers/"], a.btx-pod-name, a.boost-side-item[href*="/servers/"] .boost-side-item-name').forEach(function (a) {
      var link = a.closest('a[href*="/servers/"]') || a, n = ORIG[ipOf(link)];
      if (!n || a.getAttribute('data-btn') === n) return;
      if (a.querySelector('[data-btn]')) return;
      todo.push([a, n, getComputedStyle(a).fontSize]);
    });
    todo.forEach(function (t) { var a = t[0]; a.style.setProperty('--btn-fs', t[2]); a.setAttribute('data-btn', t[1]); a.title = t[1]; });
  }
  grab();
  function run() { grab(); apply(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  var k = 0, iv = setInterval(function () { run(); if (++k > 25) clearInterval(iv); }, 400);
})();

/* Bosh sahifa: hero ostidagi bo'sh joyga sayt haqida qisqa ma'lumot (3 tilda). */
(function () {
  if (!/^\/(index\.php)?$/.test(location.pathname)) return;
  var T = {
    ru: { t: 'Что умеет BOOST TOP', d: 'Мониторинг серверов Counter-Strike 1.6: онлайн, карта и заполненность каждого сервера обновляются сами — выбирай, где играть прямо сейчас.',
      f: [['Живой мониторинг', 'Онлайн и карта серверов в реальном времени'], ['Продвижение', 'VIP, TOP и Boost поднимают сервер выше'], ['Игра в 1 клик', 'Подключение через Steam или X CLIENT'], ['Голоса игроков', 'Игроки сами поднимают любимые серверы']],
      a: 'Добавить сервер', b: 'Услуги' },
    uz: { t: 'BOOST TOP nimalar qila oladi', d: "Counter-Strike 1.6 serverlari monitoringi: har bir serverning onlayni, xaritasi va bandligi o'zi yangilanadi — hozir qayerda o'ynashni tanlang.",
      f: [['Jonli monitoring', "Serverlarning onlayni va xaritasi real vaqtda"], ['Reklama', "VIP, TOP va Boost serverni yuqoriga chiqaradi"], ["1 bosishda o'yin", "Steam yoki X CLIENT orqali ulanish"], ["O'yinchilar ovozi", "O'yinchilar sevimli serverlarini ko'taradi"]],
      a: "Server qo'shish", b: 'Xizmatlar' },
    en: { t: 'What BOOST TOP does', d: 'Counter-Strike 1.6 server monitoring: players online, map and fill rate of every server update on their own — pick where to play right now.',
      f: [['Live monitoring', 'Players and maps in real time'], ['Promotion', 'VIP, TOP and Boost lift a server higher'], ['One-click play', 'Join via Steam or X CLIENT'], ['Player votes', 'Players push their favourite servers up']],
      a: 'Add server', b: 'Services' }
  };
  var IC = [
    '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    '<path d="M12 19V5M5 12l7-7 7 7"/>',
    '<path d="M7 4v16l13-8z"/>',
    '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>'
  ];
  function lg() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] ? l : 'ru'; }
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt != null) e.textContent = txt; return e; }
  var cur = '';
  function render() {
    var hero = document.querySelector('.bt-hero'); if (!hero) return;
    var l = lg(), box = hero.querySelector('.btl-about'), kp = document.querySelector('.bt-kpis');
    if (kp && kp.parentNode !== hero) hero.appendChild(kp); /* bt-redesign ham shunday qiladi; oldinroq qilib sakrashni yo'qotamiz */
    if (box && cur === l && (!kp || kp.nextSibling === box)) return;
    if (!box) box = el('div', 'btl-about');
    if (kp) { if (kp.nextSibling !== box) hero.insertBefore(box, kp.nextSibling); } else if (box.parentNode !== hero) hero.appendChild(box);
    if (cur === l && box.firstChild) return;
    cur = l; var t = T[l]; box.textContent = '';
    var hd = el('div', 'btl-ab-h'); hd.appendChild(el('b', null, t.t)); hd.appendChild(el('p', null, t.d)); box.appendChild(hd);
    var g = el('div', 'btl-ab-g');
    t.f.forEach(function (f, i) {
      var it = el('div', 'btl-ab-i');
      var ic = el('span', 'btl-ab-ic'); ic.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + IC[i] + '</svg>';
      it.appendChild(ic); var tx = el('span', 'btl-ab-tx'); tx.appendChild(el('strong', null, f[0])); tx.appendChild(el('small', null, f[1])); it.appendChild(tx);
      g.appendChild(it);
    });
    box.appendChild(g);
    var ac = el('div', 'btl-ab-a');
    var a1 = el('a', 'btl-ab-b1', t.a); a1.href = '/cabinet/'; var a2 = el('a', 'btl-ab-b2', t.b + ' →'); a2.href = '/listing/';
    ac.appendChild(a1); ac.appendChild(a2); box.appendChild(ac);
  }
  function start() { render(); var k = 0, iv = setInterval(function () { render(); if (++k > 30) clearInterval(iv); }, 500); document.addEventListener('click', function () { setTimeout(render, 300); }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
/* Qidiruv: yozganda topilgan serverlar qidiruv maydonining ostida alohida ro'yxat bo'lib chiqadi. */
(function () {
  if (!/^\/(index\.php)?$/.test(location.pathname)) return;
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt != null) e.textContent = txt; return e; }
  function norm(s) { return String(s || '').toLowerCase().replace(/[▀-▟■-◿]/g, ' ').replace(/\s+/g, ' ').trim(); }
  function servers() {
    return Array.prototype.map.call(document.querySelectorAll('#all_servers tbody tr'), function (r) {
      if (r.id === 'empty') return null;
      var a = r.querySelector('td.boost-server-name a'); if (!a) return null;
      var pl = ((r.querySelector('.boost-server-players') || {}).textContent || '').match(/(\d+)\s*\/\s*(\d+)/);
      var ipm = (a.getAttribute('href') || '').match(/\/servers\/([^\/]+)\//);
      var c = r.querySelector('a.btx-connect'), x = r.querySelector('a.bt-xc');
      var flag = r.querySelector('.bt-inline-addr img, td.boost-server-address img');
      return { n: a.getAttribute('data-btn') || a.textContent.replace(/\s+/g, ' ').trim(), h: a.getAttribute('href'),
        ip: ipm ? decodeURIComponent(ipm[1]) : '', map: r.getAttribute('data-boost-map') || '', p: pl ? +pl[1] : 0, mx: pl ? +pl[2] : 0,
        c: c ? c.getAttribute('href') : '', x: x ? x.getAttribute('href') : '', f: flag ? flag.getAttribute('src') : '',
        on: (r.getAttribute('data-boost-status') || '') !== 'offline' };
    }).filter(Boolean);
  }
  function init() {
    var form = document.querySelector('.bt-hero form.bt-search'); if (!form || form.getAttribute('data-btl')) return !!form;
    var input = form.querySelector('input'); if (!input) return false;
    form.setAttribute('data-btl', '1');
    var wrap = el('div', 'btl-sw'); form.parentNode.insertBefore(wrap, form); wrap.appendChild(form);
    var box = el('div', 'btl-res'); box.hidden = true; wrap.appendChild(box);
    function close() { box.hidden = true; wrap.classList.remove('on'); }
    function show() {
      var q = norm(input.value); if (!q) { close(); return; }
      var words = q.split(' ');
      var res = servers().filter(function (d) { var hay = norm(d.n + ' ' + d.ip + ' ' + d.map); return words.every(function (w) { return hay.indexOf(w) >= 0; }); })
        .sort(function (a, b) { return b.p - a.p || b.mx - a.mx; });
      box.textContent = '';
      var head = el('div', 'btl-res-h'); head.appendChild(el('b', null, res.length ? 'Найдено серверов: ' + res.length : 'Ничего не найдено'));
      var cl = el('button', 'btl-res-x', '×'); cl.type = 'button'; cl.title = 'Закрыть'; cl.addEventListener('click', close); head.appendChild(cl);
      box.appendChild(head);
      var list = el('div', 'btl-res-l');
      res.slice(0, 30).forEach(function (d) {
        var it = el('div', 'btl-res-i' + (d.on ? '' : ' off'));
        var tx = el('a', 'btl-res-tx'); tx.href = d.h;
        tx.appendChild(el('span', 'btl-res-nm', d.n));
        var meta = el('small', 'btl-res-mt');
        if (d.f) { var im = el('img'); im.src = d.f; im.alt = ''; im.width = 16; im.height = 11; meta.appendChild(im); }
        meta.appendChild(document.createTextNode(d.ip + (d.map ? ' · ' + d.map : '')));
        tx.appendChild(meta); it.appendChild(tx);
        it.appendChild(el('strong', 'btl-res-pl', d.p + '/' + d.mx));
        if (d.c) { var go = el('a', 'btl-go', 'Играть'); go.href = d.c; it.appendChild(go); }
        list.appendChild(it);
      });
      box.appendChild(list);
      box.hidden = false; wrap.classList.add('on');
    }
    input.addEventListener('input', show);
    input.addEventListener('focus', function () { if (input.value) show(); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    /* Enter bosilganda pastdagi jadvalga sakramasin — natija shu yerda ko'rinadi */
    form.addEventListener('submit', function (e) { if (norm(input.value)) { e.preventDefault(); e.stopImmediatePropagation(); show(); } }, true);
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) close(); });
    return true;
  }
  var k = 0, iv = setInterval(function () { if (init() || ++k > 40) clearInterval(iv); }, 250);
})();
/* Lenta: saytning eng tepasida, har bir sahifada. Ma'lumot bosh sahifadagi serverlar jadvalidan olinadi
   (boshqa sahifalarda bosh sahifa bir marta yuklanadi va 90 soniya saqlanadi). */
(function () {
  var T = { ru: { sv: 'серверов', on: 'онлайн', fill: 'заполненность', most: 'Больше всего игроков', top: 'TOP' },
            uz: { sv: 'server', on: 'onlayn', fill: 'bandlik', most: "Eng ko'p o'yinchi", top: 'TOP' },
            en: { sv: 'servers', on: 'online', fill: 'filled', most: 'Most players', top: 'TOP' } };
  var KEY = 'btl_stats_v1', TTL = 90000, HOME = /^\/(index\.php)?$/.test(location.pathname);
  function lg() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] ? l : 'ru'; }
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt != null) e.textContent = txt; return e; }
  function fmt(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  function calc(doc, live) {
    var rows = doc.querySelectorAll('#all_servers tbody tr'); if (!rows.length) return null;
    var sv = 0, pl = 0, sl = 0, best = null;
    Array.prototype.forEach.call(rows, function (r) {
      var m = ((r.querySelector('.boost-server-players') || {}).textContent || '').match(/(\d+)\s*\/\s*(\d+)/); if (!m) return;
      var p = +m[1], mx = +m[2], st = r.getAttribute('data-boost-status'), dot = r.querySelector('.servers');
      var on = st ? st !== 'offline' : !(dot && /offline/.test(dot.className));
      if (on) { sv++; pl += p; sl += mx; }
      if (!best || p > best.p || (p === best.p && mx > best.mx)) {
        var a = r.querySelector('td.boost-server-name a'), mp = r.querySelector('td.boost-server-map span');
        best = { p: p, mx: mx, n: a ? ((live && a.getAttribute('data-btn')) || a.textContent.replace(/\s+/g, ' ').trim()) : '', h: a ? a.getAttribute('href') : '/',
          map: r.getAttribute('data-boost-map') || (mp ? mp.textContent.trim() : '') };
      }
    });
    return sv || best ? { t: Date.now(), sv: sv, pl: pl, sl: sl, best: best } : null;
  }
  function save(d) { try { localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) {} }
  function load() { try { return JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { return null; } }
  var bar, strip, live, grp, run, vp, last = '';
  function build() {
    if (bar || !document.body) return;
    bar = el('div'); bar.id = 'btlTop'; document.documentElement.classList.add('btl-top-on');
    var inn = el('div', 'btl-in');
    live = el('span', 'btl-b-live', 'LIVE'); inn.appendChild(live);
    vp = el('div', 'btl-vp'); run = el('div', 'btl-run'); grp = el('div', 'btl-grp');
    strip = el('div', 'btl-strip'); grp.appendChild(strip);
    var tk = document.getElementById('boostServiceTicker');
    if (tk) { var trk = tk.querySelector('.boost-ticker-track'); if (trk && trk.children.length) grp.appendChild(el('span', 'btl-b-tl', T[lg()].top)); grp.appendChild(tk); }
    run.appendChild(grp); vp.appendChild(run); inn.appendChild(vp);
    var ln = el('span', 'btl-line'); ln.setAttribute('aria-hidden', 'true'); ln.appendChild(el('i'));
    bar.appendChild(inn); bar.appendChild(ln);
    document.body.insertBefore(bar, document.body.firstChild);
    window.addEventListener('resize', function () { clearTimeout(loop.t); loop.t = setTimeout(loop, 300); });
  }
  /* aylanib turadigan lenta: guruhning nusxasi yoniga qo'yiladi va ikkalasi to'xtovsiz chapga suriladi */
  function loop() { if (loop.raf) return; loop.raf = (window.requestAnimationFrame || setTimeout)(function () { loop.raf = 0; loopNow(); }); }
  function loopNow() {
    if (!run || !grp) return;
    grp.style.minWidth = vp.clientWidth + 'px';
    var old = run.querySelector('.btl-grp-c'); if (old) run.removeChild(old);
    var c = grp.cloneNode(true); c.className = 'btl-grp btl-grp-c'; c.setAttribute('aria-hidden', 'true');
    Array.prototype.forEach.call(c.querySelectorAll('[id]'), function (e) { e.removeAttribute('id'); });
    Array.prototype.forEach.call(c.querySelectorAll('a'), function (a) { a.setAttribute('tabindex', '-1'); });
    run.appendChild(c);
    var w = grp.offsetWidth; run.style.setProperty('--btl-w', w + 'px'); run.style.animationDuration = Math.max(14, w / 55) + 's';
  }
  function draw(d) {
    build(); if (!strip) return;
    var l = lg(), t = T[l], key = l + JSON.stringify(d && [d.sv, d.pl, d.sl, d.best]);
    if (key === last) return; last = key; strip.textContent = '';
    if (!d) { loop(); return; }
    [[d.sv, t.sv], [fmt(d.pl), t.on], [(d.sl ? Math.round(d.pl / d.sl * 100) : 0) + '%', t.fill]].forEach(function (k, i) {
      var s = el('span', 'btl-b-k btl-b-k' + i); s.appendChild(el('b', null, String(k[0]))); s.appendChild(el('span', null, k[1])); strip.appendChild(s);
    });
    var b = d.best;
    if (b && b.p > 0) {
      var tp = el('span', 'btl-b-top'); tp.appendChild(el('em', null, t.most));
      var a = el('a', 'btl-b-nm'); a.href = b.h;
      a.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#f5b301" d="M3 18h18l-1.5-9-4.5 4-3-7-3 7-4.5-4z"/></svg>';
      a.appendChild(el('span', null, b.n)); tp.appendChild(a);
      if (b.map) tp.appendChild(el('small', null, b.map));
      var pb = el('b', 'btl-b-pl'); pb.appendChild(document.createTextNode(String(b.p))); pb.appendChild(el('i', null, '/' + b.mx)); tp.appendChild(pb);
      strip.appendChild(tp);
    }
    loop();
  }
  var fetching = false;
  function refresh() {
    if (HOME) { var d = calc(document, true); if (d) { save(d); draw(d); } else draw(load()); return; }
    var c = load(); draw(c);
    if ((c && Date.now() - c.t < TTL) || fetching || !window.fetch || !window.DOMParser) return;
    fetching = true;
    fetch('/', { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var d = calc(new DOMParser().parseFromString(h, 'text/html'), false); if (d) { save(d); draw(d); }
    }).catch(function () {}).then(function () { fetching = false; });
  }
  function start() { refresh(); var k = 0, iv = setInterval(function () { refresh(); if (++k > 20) clearInterval(iv); }, 600); setInterval(refresh, 30000); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

/* Xizmatlar jadvali: sarlavha qatori + band foizi (--pct) */
(function(){
  if(!/^\/listing\/?/.test(location.pathname)) return;
  function run(){
    var box=document.querySelector('.btr-prices'); if(!box) return false;
    var L={ru:['Услуга','Цена','Занято','Места',''],uz:['Xizmat','Narx','Band',"O'rinlar",''],en:['Service','Price','Taken','Slots','']};
    var lang='ru'; try{lang=localStorage.getItem('boost_lang')||'ru'}catch(e){}
    var t=L[lang]||L.ru;
    if(!box.querySelector('.btx-jh')){
      var h=document.createElement('div'); h.className='btx-jh';
      t.forEach(function(s){var e=document.createElement('span');e.textContent=s;h.appendChild(e)});
      box.insertBefore(h,box.firstChild);
    }
    box.querySelectorAll('.btr-pc').forEach(function(c){
      var b=c.querySelector('.btr-sl b'); if(!b) return;
      var m=b.textContent.match(/(\d+)\s*\/\s*(\d+)/); if(!m) return;
      var a=+m[1], z=+m[2], p=z?Math.min(100,Math.round(a*100/z)):0;
      c.style.setProperty('--pct',p+'%'); c.style.setProperty('--pn',p);
      c.classList.toggle('btx-full',a>=z);
    });
    return true;
  }
  var k=0,iv=setInterval(function(){ run(); if(++k>40) clearInterval(iv); },500);
  if(document.readyState!=='loading') run(); else document.addEventListener('DOMContentLoaded',run);
})();

/* Bosh sahifa Dark Neon: yon ro'yxatga xarita rasmlari, halqaga gradient, globusni chiroyliroq qilish */
(function () {
  var home = document.documentElement;
  /* globus: bt-redesign.js yaratadigan globe.gl nusxasini ushlab, ranglarini o'zgartiramiz */
  try {
    if (!window.Globe) {
      var real;
      Object.defineProperty(window, 'Globe', { configurable: true, get: function () { return real; }, set: function (v) {
        real = typeof v === 'function' ? new Proxy(v, { apply: function (t, th, a) {
          var comp = t.apply(th, a);
          return new Proxy(comp, { apply: function (t2, th2, a2) { var g = t2.apply(th2, a2); try { tune(g); } catch (e) {} return g; } });
        } }) : v;
      } });
    }
  } catch (e) {}
  function acc() { var d = document.createElement('i'); d.style.color = 'var(--boost-accent, #3b82f6)'; document.body.appendChild(d); var c = getComputedStyle(d).color; d.remove(); var m = c.match(/\d+/g) || [59, 130, 246]; return m.slice(0, 3).map(Number); }
  function rgba(m, a) { return 'rgba(' + m[0] + ',' + m[1] + ',' + m[2] + ',' + a + ')'; }
  function dark() { return home.getAttribute('data-theme') === 'dark'; }
  function tune(g) {
    if (!g || g.__btn) return; g.__btn = 1;
    var oAtm = g.atmosphereColor, oCap = g.polygonCapColor, oStr = g.polygonStrokeColor, oHtml = g.htmlElementsData;
    var AC = function () { var m = acc(); return 'rgb(' + m.join(',') + ')'; };
    g.atmosphereColor = function (v) {
      if (!arguments.length) return oAtm.call(g);
      var m = acc(), dk = dark();
      try { var mt = g.globeMaterial(); mt.color.set(dk ? '#0a1230' : '#e9effc'); if (mt.emissive) { mt.emissive.setRGB(m[0] / 255 * (dk ? .1 : .03), m[1] / 255 * (dk ? .1 : .03), m[2] / 255 * (dk ? .12 : .03)); } mt.shininess = dk ? 18 : 6; } catch (e) {}
      return oAtm.call(g, rgba(m, 1));
    };
    g.polygonCapColor = function (fn) {
      if (!arguments.length) return oCap.call(g);
      var ac = AC(), m = acc();
      return oCap.call(g, function (f) { var c = typeof fn === 'function' ? fn(f) : fn; if (c && c.charAt(0) === '#' && (c === '#1e2a44' || c === '#ffffff')) return dark() ? 'rgba(42,58,104,.92)' : 'rgba(255,255,255,.96)'; return rgba(m, .95); });
    };
    g.polygonStrokeColor = function (fn) { if (!arguments.length) return oStr.call(g); var m = acc(); return oStr.call(g, function () { return rgba(m, dark() ? .45 : .35); }); };
    g.htmlElementsData = function (d) {
      if (!arguments.length) return oHtml.call(g);
      try { rings(d); } catch (e) {}
      return oHtml.call(g, d);
    };
    function rings(d) {
      var m = acc();
      g.ringsData((d || []).map(function (x) { return { lat: x.lat, lng: x.lng, p: x.p }; }))
        .ringColor(function () { return function (t) { return rgba(m, Math.max(0, 1 - t)); }; })
        .ringMaxRadius(function (x) { return 3 + Math.min(5, (x.p || 0) / 20); }).ringPropagationSpeed(2.2).ringRepeatPeriod(1300).ringAltitude(.014);
    }
    try { g.atmosphereAltitude(.22); } catch (e) {}
  }
  /* qolgan bezaklar faqat bosh sahifada */
  setInterval(function () {
    if (!home.classList.contains('btr-home')) return;
    /* halqaga gradient */
    var sv = document.querySelector('#btSbStats .btr-sring svg');
    if (sv && !sv.querySelector('#btnRg')) sv.insertAdjacentHTML('afterbegin', '<defs><linearGradient id="btnRg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--n1)" style="stop-color:var(--n1)"/><stop offset="1" style="stop-color:var(--n2)"/></linearGradient></defs>');
    /* yon "Топ серверов" ro'yxatiga xarita rasmi */
    var maps = {};
    [].forEach.call(document.querySelectorAll('tr[data-map-image]'), function (tr) { var a = tr.querySelector('.boost-server-address span'); if (a) maps[a.textContent.trim()] = tr.getAttribute('data-map-image'); });
    [].forEach.call(document.querySelectorAll('#boostSideCol .boost-side-item'), function (it) {
      var ad = it.querySelector('.boost-side-item-address'), src = ad && maps[ad.textContent.trim()], th = it.querySelector('.btn-th');
      if (!src) return;
      if (!th) { th = document.createElement('img'); th.className = 'btn-th'; th.alt = ''; th.loading = 'lazy'; var rk = it.querySelector('.btr-rk'); (rk || it.firstChild).insertAdjacentElement(rk ? 'afterend' : 'beforebegin', th); }
      if (th.getAttribute('src') !== '/' + src.replace(/^\//, '')) th.src = '/' + src.replace(/^\//, '');
    });
  }, 1500);
})();
/* Sahifa foni: chetdagi bo'sh joy kengligini o'lchab, --sw ga yozadi */
(function () {
  var h = document.documentElement;
  function m() { var c = document.querySelector('.tm-container') || document.querySelector('.uk-container'); if (!c) return; var l = c.getBoundingClientRect().left, v = Math.max(0, Math.round(l)) + 'px'; if (h.style.getPropertyValue('--sw') !== v) h.style.setProperty('--sw', v); if (h.classList.contains('btf-on') !== (l >= 110)) h.classList.toggle('btf-on', l >= 110); }   /* o'zgarmasa yozilmaydi: aks holda butun sahifa uslubi qayta hisoblanadi */
  m(); window.addEventListener('resize', m); document.addEventListener('DOMContentLoaded', m); setTimeout(m, 1500);
})();

/* === Til: tanlangan tilga to'liq o'tish + qolgan ruscha so'zlar === */
(function(){
 function lang(){try{return localStorage.getItem('boost_lang')||'ru'}catch(e){return 'ru'}}
 // sayt ba'zi bloklarni faqat ochilganda chizadi -> til o'zgarsa sahifani shu tilda qayta ochamiz
 function wrap(){var f=window.boostSetLanguage;if(typeof f!='function'||f.__btw)return;
  var g=function(l){var old=lang();var r=f.apply(this,arguments);if(l&&old!==l){try{document.documentElement.style.opacity='.55'}catch(e){}setTimeout(function(){location.reload()},80)}return r};
  g.__btw=1;window.boostSetLanguage=g}
 wrap();document.addEventListener('DOMContentLoaded',wrap);window.addEventListener('load',wrap);setTimeout(wrap,1500);
 var D={'Избранное':{uz:'Tanlangan',en:'Featured'},'Коннекты':{uz:'Ulanishlar',en:'Connects'},'Статистика':{uz:'Statistika',en:'Statistics'},
  'Контакты':{uz:'Kontaktlar',en:'Contacts'}};
 var GC={'Germany':'Germaniya','Uzbekistan':"O'zbekiston",'Russia':'Rossiya','Ukraine':'Ukraina','Poland':'Polsha','Bulgaria':'Bolgariya','Romania':'Ruminiya','Kazakhstan':"Qozog'iston",'Kyrgyzstan':"Qirg'iziston",'Tajikistan':'Tojikiston','Turkey':'Turkiya','France':'Fransiya','Netherlands':'Niderlandiya','Lithuania':'Litva','Latvia':'Latviya','Belarus':'Belarus','United States':'AQSH','Finland':'Finlandiya','Czechia':'Chexiya','Moldova':'Moldova','Georgia':'Gruziya','Azerbaijan':'Ozarbayjon','Armenia':'Armaniston','Serbia':'Serbiya','Spain':'Ispaniya','Italy':'Italiya','Sweden':'Shvetsiya','United Kingdom':'Buyuk Britaniya'};
 function tr(){var l=lang();if(l=='ru')return;var tw=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT),n,a=[];
  while(n=tw.nextNode())a.push(n);
  a.forEach(function(n){var p=n.parentElement;if(!p||p.closest('script,style,.boost-lang-option,.boost-player-name,.boost-server-name'))return;
   var t=n.nodeValue,s=t.trim();if(!s)return;var x=D[s];
   if(x&&x[l]){n.nodeValue=t.replace(s,x[l]);return}
   if(l=='uz'&&p.closest('.bt-globe,.btr-g3d,.bt-globe-stage')&&GC[s]){n.nodeValue=t.replace(s,GC[s]);return}
   if(p.closest('.bt-globe,.btr-g3d,.bt-globe-stage')&&/игрок|сервер/.test(t)){n.nodeValue=t.replace(/игрок(ов|а)?/g,l=='uz'?"o'yinchi":'players').replace(/сервер(ов|а)?/g,l=='uz'?'server':'servers');return}
   var m=s.match(/^Место №\s*(\d+)$/);if(m)n.nodeValue=t.replace(s,l=='uz'?m[1]+'-o‘rin':'Place #'+m[1])})}
 function run(){if(!document.body)return;tr()}
 document.addEventListener('DOMContentLoaded',function(){run();var k=0,iv=setInterval(function(){run();if(++k>8)clearInterval(iv)},1200);setInterval(function(){if(lang()!='ru'&&document.querySelector('.bt-globe'))tr()},2500)});
})();

/* podium: xarita rasmi yo'q bo'lsa radar fon */
(function(){function chk(){document.querySelectorAll('.btx-pod:not([data-btnm])').forEach(function(p){p.setAttribute('data-btnm','1');
 var m=(p.getAttribute('style')||'').match(/url\(["']?([^"')]+)/);if(!m){p.classList.add('btn-nomap');return}
 var i=new Image();i.onerror=function(){p.classList.add('btn-nomap')};i.src=m[1]})}
 setInterval(chk,1500);document.addEventListener('DOMContentLoaded',chk)})();

/* TOP-5 sarlavha + podium "onlayn TOP-3" belgisi */
(function(){var T={ru:['ТОП-5 · Премиум места','Платные места — всегда первыми на главной','занято','Занять место →','ОНЛАЙН ТОП-3'],
 uz:['TOP-5 · Premium joylar',"Pullik joylar — bosh sahifada doim birinchi",'band',"Joyni olish →",'ONLAYN TOP-3'],
 en:['TOP-5 · Premium spots','Paid spots — always first on the home page','taken','Get a spot →','ONLINE TOP-3']};
 function L(){var l;try{l=localStorage.getItem('boost_lang')}catch(e){}return T[l]?l:'ru'}
 var CR='<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 7l4.5 4L12 4l4.5 7L21 7l-2 12H5z"/></svg>';
 function run(){var t=T[L()],s=document.querySelector('.tm-top-a');
  if(s&&!document.querySelector('.btt-head')){var n=0,all=s.querySelectorAll('.top-box');all.forEach(function(b){if(!b.classList.contains('bt-fix-promo-box')&&!b.querySelector('.top-free-hostname'))n++});
   var h=document.createElement('div');h.className='btt-head';h.innerHTML='<span class="btt-crown">'+CR+'</span><span class="btt-tt"><b>'+t[0]+'</b><small>'+t[1]+'</small></span><span class="btt-cnt"><span>'+n+'/5 '+t[2]+'</span><a href="/listing/">'+t[3]+'</a></span>';
   s.parentNode.insertBefore(h,s)}
  var ph=document.querySelector('.btx-podium-head h2');if(ph&&!ph.querySelector('.btt-live')){var b=document.createElement('span');b.className='btt-live';b.innerHTML='<i></i>'+t[4];ph.insertBefore(b,ph.firstChild)}}
 document.addEventListener('DOMContentLoaded',run);var k=0,iv=setInterval(function(){run();if(++k>10)clearInterval(iv)},1000)})();

/* === Karta rasmi yo'q serverlar: o'zimiz chizgan CS uslubidagi rasm === */
(function(){
 var M=[[/^(zm|zombie|zp)_/,'ZM','#22c55e'],[/^awp_/,'AWP','#ef4444'],[/^aim_/,'AIM','#ec4899'],[/^fy_/,'FY','#a855f7'],[/^(jail|jb|ba_jail)/,'JAIL','#f97316'],
  [/^surf_/,'SURF','#06b6d4'],[/^(kz|bkz|bhop|xc)_/,'KZ','#14b8a6'],[/^(dm|gg|35hp|he)_/,'DM','#e11d48'],[/^(deathrun|dr)_/,'DR','#8b5cf6'],
  [/^css_/,'CSS','#0ea5e9'],[/^de_/,'DE','#f59e0b'],[/^cs_/,'CS','#3b82f6'],[/^as_/,'AS','#84cc16'],[/^(hns|hs)_/,'HNS','#d946ef']];
 var cache={};
 function ph(name){name=(name||'').toLowerCase().trim();if(cache[name])return cache[name];var m=['CS 1.6','#64748b'];
  for(var i=0;i<M.length;i++)if(M[i][0].test(name)){m=[M[i][1],M[i][2]];break}
  var c=m[1],t=m[0],fs=t.length>3?17:23;
  var s='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 90" preserveAspectRatio="xMidYMid slice">'+
   '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'+c+'" stop-opacity=".55"/><stop offset=".55" stop-color="#101827"/><stop offset="1" stop-color="#070b14"/></linearGradient>'+
   '<radialGradient id="r" cx=".74" cy=".42" r=".55"><stop offset="0" stop-color="'+c+'" stop-opacity=".5"/><stop offset="1" stop-color="'+c+'" stop-opacity="0"/></radialGradient>'+
   '<pattern id="p" width="10" height="10" patternUnits="userSpaceOnUse"><path d="M10 0H0V10" fill="none" stroke="#fff" stroke-opacity=".07"/></pattern></defs>'+
   '<rect width="160" height="90" fill="#0b1020"/><rect width="160" height="90" fill="url(#g)"/><rect width="160" height="90" fill="url(#p)"/><rect width="160" height="90" fill="url(#r)"/>'+
   '<g transform="translate(120 38)" fill="none" stroke="'+c+'"><circle r="9" stroke-opacity=".95" stroke-width="1.6"/><circle r="19" stroke-opacity=".6"/><circle r="29" stroke-opacity=".35"/>'+
   '<path d="M-38 0H-12M12 0H38M0-38V-12M0 12V38" stroke-opacity=".7" stroke-width="1.4"/><path d="M0 0L27-12A29 29 0 0 1 29 4Z" fill="'+c+'" fill-opacity=".3" stroke="none"/><circle r="2" fill="'+c+'" stroke="none"/>'+
   '<circle cx="-14" cy="-16" r="2" fill="#fff" stroke="none" fill-opacity=".8"/><circle cx="17" cy="11" r="2" fill="'+c+'" stroke="none"/></g>'+
   '<text x="11" y="34" font-family="Arial Black,Arial,sans-serif" font-weight="900" font-size="'+fs+'" fill="#fff" fill-opacity=".95" letter-spacing="1">'+t+'</text>'+
   '<rect x="11" y="41" width="26" height="3" rx="1.5" fill="'+c+'"/></svg>';
  return cache[name]='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(s)}
 window.btMapPh=ph;
 var bad={};
 function isNo(src){return !src||/noimage/i.test(src)||bad[src]}
 function test(src){if(!src||src in bad)return;bad[src]=false;var i=new Image();i.onerror=function(){bad[src]=true;run()};i.src=src}
 function run(){
  var AM={};[].forEach.call(document.querySelectorAll('tr[data-boost-map]'),function(tr){var a=tr.querySelector('.boost-server-address span');if(a)AM[a.textContent.trim()]=tr.getAttribute('data-boost-map')});
  [].forEach.call(document.querySelectorAll('tr[data-map-image]'),function(tr){var td=tr.querySelector('td.boost-server-map');if(!td)return;
   var src=tr.getAttribute('data-map-image');if(src&&!/noimage/i.test(src))test('/'+src.replace(/^\//,''));
   if(!isNo(src&&'/'+src.replace(/^\//,''))&&!/noimage/i.test(src||''))return;
   var u=ph(tr.getAttribute('data-boost-map')||td.textContent);if(td.getAttribute('data-btph')===u)return;
   td.classList.add('btx-map','btph');td.style.setProperty('--btx-map','url("'+u+'")');td.style.backgroundImage='url("'+u+'")';td.setAttribute('data-btph',u)});
  [].forEach.call(document.querySelectorAll('img.btn-th, .tm-top-a .top-image, img.top-image'),function(im){var s=im.getAttribute('src')||'';
   if(im.closest('.bt-fix-promo-box'))return;if(s.indexOf('data:')===0)return;
   var nm='';var box=im.closest('.top-box');if(box){var mn=box.querySelector('.map-name');nm=mn?mn.textContent:''}
   if(/noimage/i.test(s)||(im.complete&&im.naturalWidth===0&&s)){if(!nm){var it=im.closest('.boost-side-item'),ad=it&&it.querySelector('.boost-side-item-address');nm=ad&&AM[ad.textContent.trim()]||''}
    im.src=ph(nm)}});
 }
 document.addEventListener('DOMContentLoaded',run);window.addEventListener('load',run);setInterval(run,2000);
})();

/* server sahifasi: banner balandligi va xarita rasmi */
(function(){function run(){var m=document.querySelector('.boost-server-page .boost-server-main');if(!m)return;var h=m.querySelector(':scope>h1'),r=m.querySelector(':scope>.boost-server-meta-row');if(!h||!r)return;
 var hero=m.closest('.boost-server-hero'),st=hero&&hero.getAttribute('style')||'',u=st.match(/url\(["']?([^"')]+)/);
 if(u&&!/noimage/i.test(u[1]))m.style.setProperty('--bth-map','url("'+u[1]+'")');else if(window.btMapPh){var mp=document.querySelector('.boost-server-map-card .boost-server-map-name, .boost-server-map-card [class*=map-name]');m.style.setProperty('--bth-map','url("'+window.btMapPh(mp?mp.textContent:'')+'")')}
 var hh=r.getBoundingClientRect().bottom-m.getBoundingClientRect().top;if(hh>40)m.style.setProperty('--bth-h',Math.round(hh)+'px')}
 document.addEventListener('DOMContentLoaded',run);window.addEventListener('load',run);window.addEventListener('resize',run);var k=0,iv=setInterval(function(){run();if(++k>8)clearInterval(iv)},800)})();

/* === Telefon tezligi: protsessorni har kadrda band qiladigan "porlash" animatsiyalari o'chiriladi.
   Faqat transform/opacity (videokarta bajaradigan) animatsiyalar qoladi: lenta harakati, LIVE nuqtasi. === */
(function () {
  var mq = window.matchMedia ? window.matchMedia('(max-width: 1024px), (pointer: coarse), (prefers-reduced-motion: reduce)') : null;
  var weak = !!(mq && mq.matches);
  if (!weak || !document.getAnimations) return;
  document.documentElement.classList.add('btq-lite');
  var OK = { transform: 1, opacity: 1, rotate: 1, scale: 1, translate: 1, offset: 1, easing: 1, composite: 1, computedOffset: 1 };
  function cut() {
    try {
      document.getAnimations().forEach(function (a) {
        if (a.playState !== 'running' || !a.effect || !a.effect.getKeyframes) return;
        var t = a.effect.target; if (t && t.closest && t.closest('#boostCurtain, .bt-curtain')) return;
        var kf = a.effect.getKeyframes(), heavy = false, props = 0, META = { offset: 1, easing: 1, composite: 1, computedOffset: 1 };
        kf.forEach(function (k) { for (var p in k) { if (META[p]) continue; props++; if (!OK[p]) heavy = true; } });
        if (!props) heavy = true;   /* xususiyatsiz (masalan @property aylanishi) */
        if (heavy) a.cancel();
      });
    } catch (e) {}
  }
  [1200, 3000, 6000, 12000].forEach(function (d) { setTimeout(cut, d); });
  window.addEventListener('load', cut);
})();

/* Shriftlar yuklanib bo'lganini belgilaydi (kompyuterda bosh sahifa ro'yxati shrift almashganda sakramasin) */
(function () {
  var h = document.documentElement;
  function on() { h.classList.add('btq-fonts'); }
  function wait() { requestAnimationFrame(function () { try { if (document.fonts && document.fonts.ready) document.fonts.ready.then(on, on); else on(); } catch (e) { on(); } }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wait); else wait();
  setTimeout(on, 4000);
})();

/* Kirish / Ro'yxatdan o'tish sahifasi: katta karta, statistika, ijtimoiy kirish tugmalari, rozilik belgilari */
(function () {
  'use strict';
  var root = document.documentElement;
  function lang() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return { ru: 1, uz: 1, en: 1 }[l] ? l : 'ru'; }
  var TX = {
    uz: { big: 'Serveringizni<br>reklama qilish<br><em>shu yerdan boshlanadi</em>', sv: 'Serverlar', on: "O'yinchilar onlayn",
      authT: 'Kirish', authD: 'Serverlaringiz va ularning reklamasini boshqaring.', regT: "Ro'yxatdan o'tish", regD: "Server qo'shish va reklamani ulash uchun akkaunt kerak.",
      or: 'yoki', g: 'Google orqali', tg: 'Telegram orqali', key: 'Kirish kaliti bilan', soon: 'Tez orada',
      c1: '<a href="/pages/rules.htm" target="_blank">Oferta</a> va <a href="/pages/rules.htm" target="_blank">Xizmat qoidalari</a> shartlarini qabul qilaman',
      c2: 'Shaxsiy ma’lumotlarimni <a href="/pages/rules.htm" target="_blank">Maxfiylik siyosati</a> asosida qayta ishlashga roziman',
      need: 'Davom etish uchun ikkala belgini qo’ying', L: { login: 'Login', name: 'Ism', email: 'Email', password: 'Parol', re_password: 'Parolni takrorlang' }, kick: 'Yangi profil', sub: "Ro'yxatdan o'tish", haveN: "Akkauntingiz yo'qmi?", haveY: 'Akkauntingiz bormi?', show: "Parolni ko'rsatish" },
    ru: { big: 'Продвижение<br>вашего сервера<br><em>начинается здесь</em>', sv: 'Серверов', on: 'Игроков онлайн',
      authT: 'Вход', authD: 'Управляйте своими серверами и их продвижением.', regT: 'Регистрация', regD: 'Аккаунт нужен, чтобы добавить сервер и подключить рекламу.',
      or: 'или', g: 'Через Google', tg: 'Через Telegram', key: 'С ключом входа', soon: 'Скоро',
      c1: 'Принимаю условия <a href="/pages/rules.htm" target="_blank">оферты</a> и <a href="/pages/rules.htm" target="_blank">правил сервиса</a>',
      c2: 'Согласен на обработку персональных данных согласно <a href="/pages/rules.htm" target="_blank">политике конфиденциальности</a>',
      need: 'Чтобы продолжить, отметьте оба пункта', L: { login: 'Логин', name: 'Имя', email: 'Email', password: 'Пароль', re_password: 'Повторите пароль' }, kick: 'Новый профиль', sub: 'Регистрация', haveN: 'Нет аккаунта?', haveY: 'Уже есть аккаунт?', show: 'Показать пароль' },
    en: { big: 'Promoting<br>your server<br><em>starts here</em>', sv: 'Servers', on: 'Players online',
      authT: 'Sign in', authD: 'Manage your servers and their promotion.', regT: 'Sign up', regD: 'You need an account to add a server and run promotion.',
      or: 'or', g: 'With Google', tg: 'With Telegram', key: 'With a passkey', soon: 'Soon',
      c1: 'I accept the <a href="/pages/rules.htm" target="_blank">offer</a> and <a href="/pages/rules.htm" target="_blank">terms of service</a>',
      c2: 'I agree to the processing of my personal data under the <a href="/pages/rules.htm" target="_blank">privacy policy</a>',
      need: 'Tick both boxes to continue', L: { login: 'Login', name: 'Name', email: 'Email', password: 'Password', re_password: 'Repeat password' }, kick: 'New profile', sub: 'Sign up', haveN: 'No account?', haveY: 'Have an account?', show: 'Show password' }
  };
  var IC = {
    g: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5a5.6 5.6 0 0 1-2.4 3.6v3h3.9c2.2-2.1 3.5-5.1 3.5-8.8z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1A12 12 0 0 0 12 24z"/><path fill="#FBBC05" d="M5.3 14.3a7.2 7.2 0 0 1 0-4.6V6.6H1.3a12 12 0 0 0 0 10.8z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 0 0 1.3 6.6l4 3.1c.9-2.8 3.6-4.9 6.7-4.9z"/></svg>',
    tg: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#29A9EB"/><path fill="#fff" d="M5.4 11.8 16.9 7.4c.5-.2 1 .1.8.9l-2 9.3c-.1.7-.5.8-1.1.5l-3-2.2-1.4 1.4c-.2.2-.3.3-.6.3l.2-3.1 5.6-5.1c.2-.2 0-.3-.4-.1l-6.9 4.4-3-.9c-.6-.2-.6-.6.3-1z"/></svg>',
    key: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 9.2-9.2M17 6l3 3M14 9l2 2"/></svg>',
    eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
  };
  function stats() {
    var t = (document.getElementById('btlTop') || {}).textContent || '';
    var s = t.match(/(\d[\d\s]*)\s*(server|серв)/i), o = t.match(/(\d[\d\s]*)\s*(onlayn|онлайн|online)/i);
    return { s: s ? s[1].replace(/\s/g, '') : '', o: o ? o[1].replace(/\s/g, '') : '' };
  }
  function build() {
    var shell = document.querySelector('.boost-account-shell'); if (!shell || shell.dataset.btv) return !!shell;
    var aside = shell.querySelector('.boost-account-aside'), card = shell.querySelector('.boost-account-card'), form = card && card.querySelector('.boost-account-form');
    if (!aside || !card || !form) return false;
    shell.dataset.btv = '1';
    var T = TX[lang()], isReg = /\/reg\//.test(location.pathname);
    root.classList.add('btv-on', 'btv-v1', isReg ? 'btv-reg' : 'btv-auth');
    /* chap panel: katta shior + statistika */
    var big = document.createElement('div'); big.className = 'btv-big';
    big.innerHTML = '<div class="btv-art" aria-hidden="true"><i></i><i></i><i></i><b></b></div><h2>' + T.big + '</h2><div class="btv-stats"><span><small>' + T.sv + '</small><b data-k="s">–</b></span><span><small>' + T.on + '</small><b data-k="o">–</b></span></div>';
    aside.appendChild(big);
    function fill() { var st = stats(); big.querySelector('[data-k=s]').textContent = st.s || '–'; big.querySelector('[data-k=o]').textContent = st.o || '–'; return st.s; }
    if (!fill()) { var n = 0, iv = setInterval(function () { if (fill() || ++n > 20) clearInterval(iv); }, 500); }
    /* o'ng karta: sarlavha */
    var hd = document.createElement('div'); hd.className = 'btv-head';
    hd.innerHTML = '<h2>' + (isReg ? T.regT : T.authT) + '</h2><p>' + (isReg ? T.regD : T.authD) + '</p>';
    form.parentNode.insertBefore(hd, form);
    /* parolni ko'rsatish */
    form.querySelectorAll('input[type=password]').forEach(function (inp) {
      var w = document.createElement('span'); w.className = 'btv-pw'; inp.parentNode.insertBefore(w, inp); w.appendChild(inp);
      var b = document.createElement('button'); b.type = 'button'; b.className = 'btv-eye'; b.setAttribute('aria-label', T.show); b.innerHTML = IC.eye;
      b.addEventListener('click', function () { inp.type = inp.type === 'password' ? 'text' : 'password'; b.classList.toggle('on', inp.type === 'text'); });
      w.appendChild(b);
    });
    var submit = form.querySelector('.boost-account-submit');
    /* ro'yxatdan o'tish sahifasidagi ruscha qolgan yozuvlar */
    if (isReg) {
      Object.keys(T.L).forEach(function (id) { var lb = form.querySelector('label[for="' + id + '"]'); if (lb && lb.firstChild && lb.firstChild.nodeType === 3) lb.firstChild.nodeValue = T.L[id]; });
      var kk = aside.querySelector('.boost-account-kicker'); if (kk) kk.textContent = T.kick;
      if (submit && !submit.querySelector('*')) submit.textContent = T.sub;
    }
    /* ro'yxatdan o'tish: rozilik belgilari */
    if (isReg && submit) {
      var ag = document.createElement('div'); ag.className = 'btv-agree boost-account-field-wide';
      ag.innerHTML = '<label><input type="checkbox" data-a="1"><span>' + T.c1 + '</span></label><label><input type="checkbox" data-a="2"><span>' + T.c2 + '</span></label><div class="btv-need" hidden>' + T.need + '</div>';
      submit.parentNode.insertBefore(ag, submit);
      var boxes = ag.querySelectorAll('input'), need = ag.querySelector('.btv-need');
      function ok() { return boxes[0].checked && boxes[1].checked; }
      function upd() { submit.classList.toggle('btv-locked', !ok()); submit.setAttribute('aria-disabled', ok() ? 'false' : 'true'); if (ok()) need.hidden = true; }
      boxes.forEach(function (b) { b.addEventListener('change', upd); }); upd();
      /* belgilanmagan bo'lsa saytning o'z onclick'i ishga tushmaydi */
      submit.addEventListener('click', function (e) { if (!ok()) { e.preventDefault(); e.stopImmediatePropagation(); need.hidden = false; } }, true);
    }
    /* ijtimoiy kirish tugmalari (server tomoni ulanmaguncha "Tez orada") */
    var so = document.createElement('div'); so.className = 'btv-social boost-account-field-wide';
    so.innerHTML = '<div class="btv-or"><span>' + T.or + '</span></div><div class="btv-sb">' +
      [['g', T.g], ['tg', T.tg], ['key', T.key]].map(function (x) { return '<button type="button" class="btv-s btv-s-' + x[0] + '" data-soon="' + T.soon + '">' + IC[x[0]] + '<span>' + x[1] + '</span></button>'; }).join('') + '</div>' +
      '<p class="btv-alt">' + (isReg ? T.haveY + ' <a href="/account/auth/">' + T.authT + '</a>' : T.haveN + ' <a href="/account/reg/">' + T.regT + '</a>') + '</p>';
    form.appendChild(so);
    so.querySelectorAll('.btv-s').forEach(function (b) { b.addEventListener('click', function () { b.classList.add('btv-tip'); setTimeout(function () { b.classList.remove('btv-tip'); }, 1600); }); });
    return true;
  }
  if (!build()) { var mo = new MutationObserver(function () { if (build()) mo.disconnect(); }); mo.observe(document.documentElement, { childList: true, subtree: true }); setTimeout(function () { mo.disconnect(); }, 15000); }
})();

/* X AUTH: Telegram orqali kirish tugmasi, kabinetda "Telegram ni ulash", ?xa= xabarlari */
(function () {
  'use strict';
  function lang() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return { ru: 1, uz: 1, en: 1 }[l] ? l : 'ru'; }
  var M = {
    uz: { tg_cancel: "Telegram orqali kirish bekor qilindi", tg_bad: "Telegram orqali kirib bo'lmadi. Qayta urinib ko'ring", tg_off: "Telegram orqali kirish hali yoqilmagan", need_login: "Avval akkauntingizga kiring", tg_linked: "Telegram akkauntingizga ulandi. Endi Telegram orqali kirishingiz mumkin", tg_other: "Bu Telegram boshqa akkauntga ulangan", link_t: "Akkauntni Telegram yoki Gmail'ga ulash", link_d: "Ulangandan keyin faqat Telegram yoki Gmail orqali kirasiz, parol bilan kirib bo'lmaydi", link_b: "Ulash", link_a: "Eski akkauntni Telegram yoki Gmail'ga ulash", g_other: "Bu Gmail boshqa akkauntga ulangan", linked: "Telegram ulangan", tg_pw: "Bu Telegram parolli akkauntga ulangan. Login va parol bilan kiring", tg_link_off: "Telegramni ulash hozircha mavjud emas", xa_err: "Xatolik yuz berdi. Birozdan keyin qayta urinib ko'ring", g_off: "Google orqali kirish hali yoqilmagan", g_cancel: "Google orqali kirish bekor qilindi", g_bad: "Google orqali kirib bo'lmadi. Qayta urinib ko'ring", g_pw: "Bu Gmail bilan akkaunt bor. Login va parol bilan kiring" },
    ru: { tg_cancel: "Вход через Telegram отменён", tg_bad: "Не удалось войти через Telegram. Попробуйте ещё раз", tg_off: "Вход через Telegram пока не включён", need_login: "Сначала войдите в аккаунт", tg_linked: "Telegram привязан к аккаунту. Теперь можно входить через Telegram", tg_other: "Этот Telegram привязан к другому аккаунту", link_t: "Привязать аккаунт к Telegram или Gmail", link_d: "После привязки вход только через Telegram или Gmail, вход по паролю будет невозможен", link_b: "Привязать", link_a: "Привязать старый аккаунт к Telegram или Gmail", g_other: "Этот Gmail привязан к другому аккаунту", linked: "Telegram привязан", tg_pw: "Этот Telegram привязан к аккаунту с паролем. Войдите по логину и паролю", tg_link_off: "Привязка Telegram пока недоступна", xa_err: "Произошла ошибка. Попробуйте чуть позже", g_off: "Вход через Google пока не включён", g_cancel: "Вход через Google отменён", g_bad: "Не удалось войти через Google. Попробуйте ещё раз", g_pw: "Аккаунт с этим Gmail уже есть. Войдите по логину и паролю" },
    en: { tg_cancel: "Telegram sign-in was cancelled", tg_bad: "Could not sign in with Telegram. Please try again", tg_off: "Telegram sign-in is not enabled yet", need_login: "Please sign in first", tg_linked: "Telegram is linked. You can now sign in with Telegram", tg_other: "This Telegram is linked to another account", link_t: "Link your account to Telegram or Gmail", link_d: "After linking you sign in only with Telegram or Gmail; password sign-in will not work", link_b: "Link", link_a: "Link an existing account to Telegram or Gmail", g_other: "This Gmail is linked to another account", linked: "Telegram linked", tg_pw: "This Telegram is linked to a password account. Sign in with login and password", tg_link_off: "Linking Telegram is not available yet", xa_err: "Something went wrong. Please try again later", g_off: "Google sign-in is not enabled yet", g_cancel: "Google sign-in was cancelled", g_bad: "Could not sign in with Google. Please try again", g_pw: "An account with this Gmail already exists. Sign in with login and password" }
  };
  var T = M[lang()], path = location.pathname;
  var onAuth = /^\/account\/(auth|reg)\//.test(path), onCab = /^\/cabinet\/?$/.test(path);
  if (!onAuth && !onCab) return;
  var TG = '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#29A9EB"/><path fill="#fff" d="M5.4 11.8 16.9 7.4c.5-.2 1 .1.8.9l-2 9.3c-.1.7-.5.8-1.1.5l-3-2.2-1.4 1.4c-.2.2-.3.3-.6.3l.2-3.1 5.6-5.1c.2-.2 0-.3-.4-.1l-6.9 4.4-3-.9c-.6-.2-.6-.6.3-1z"/></svg>';
  /* xabar */
  var code = (location.search.match(/[?&]xa=([a-z_]+)/) || [])[1];
  if (code) {
    var txt = T[code] || T.tg_bad, good = code === 'tg_linked';
    var box = document.createElement('div'); box.className = 'xa-msg' + (good ? ' xa-ok' : ''); box.setAttribute('role', 'status'); box.textContent = txt;
    var sh = function () { document.body.appendChild(box); setTimeout(function () { box.classList.add('xa-hide'); }, 6000); };
    if (document.body) sh(); else document.addEventListener('DOMContentLoaded', sh);
    try { history.replaceState(null, '', path + location.search.replace(/([?&])xa=[a-z_]+&?/, '$1').replace(/[?&]$/, '') + location.hash); } catch (e) {}
  }
  var st = document.createElement('style');
  st.textContent = '.xa-msg{position:fixed;left:50%;top:max(16px,env(safe-area-inset-top,0px));transform:translateX(-50%);z-index:2147483600;max-width:calc(100vw - 32px);padding:13px 18px;border-radius:14px;background:#b91c1c;color:#fff;font:600 14px/1.4 system-ui,sans-serif;box-shadow:0 14px 40px -10px rgba(0,0,0,.45);transition:opacity .4s,transform .4s}.xa-msg.xa-ok{background:#15803d}.xa-msg.xa-hide{opacity:0;transform:translate(-50%,-10px);pointer-events:none}' +
    '.xa-link{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin:0 0 16px;padding:14px 16px;border-radius:16px;border:1px solid color-mix(in srgb,#29A9EB 35%,transparent);background:color-mix(in srgb,#29A9EB 9%,transparent)}.xa-link b{display:block;font-size:15px}.xa-link small{display:block;opacity:.75;font-size:13px;margin-top:2px}.xa-link div{flex:1;min-width:0}.xa-la{display:block;margin:10px 0 0;text-align:center;font-size:13px;font-weight:600;color:inherit!important;opacity:.75;text-decoration:underline!important}.xa-la:hover{opacity:1}.xa-link a{flex:none;padding:10px 16px;border-radius:12px;background:#29A9EB;color:#fff!important;font-weight:700;text-decoration:none!important}';
  (document.head || document.documentElement).appendChild(st);
  var me = null;
  function getMe(cb) {
    if (me) return cb(me);
    try { fetch('/xauth/me.php', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) { me = j || {}; cb(me); }, function () { me = {}; cb(me); }); } catch (e) { me = {}; cb(me); }
  }
  /* kirish sahifasi: Telegram tugmasi */
  if (onAuth) {
    var tries = 0, iv = setInterval(function () {
      var b = document.querySelector('.btv-s-tg');
      if (!b && ++tries < 40) return; clearInterval(iv); if (!b) return;
      getMe(function (m) {
        [['.btv-s-tg', m.tg_on, '/xauth/tg.php?go=1&l=' + lang()], ['.btv-s-g', m.g_on, '/xauth/google.php?go=1']].forEach(function (x) {
          var o = document.querySelector(x[0]); if (!o || !x[1]) return;
          var n = o.cloneNode(true); n.removeAttribute('data-soon'); o.parentNode.replaceChild(n, o);
          n.addEventListener('click', function () { n.disabled = true; setTimeout(function () { n.disabled = false; }, 4000); location.href = x[2]; });
          window.addEventListener('pageshow', function () { n.disabled = false; });
        });
        var sc = document.querySelector('.btv-social');
        if ((m.tg_on || m.g_on) && sc && !document.querySelector('.xa-la')) {
          var a = document.createElement('a'); a.className = 'xa-la'; a.href = '/xauth/link.php?l=' + lang(); a.textContent = T.link_a + ' →';
          sc.parentNode.insertBefore(a, sc.nextSibling);
        }
      });
    }, 250);
  }
  /* kabinet: Telegram ni ulash */
  if (onCab) {
    var go = function () {
      getMe(function (m) {
        if (!m.tg_on && !m.g_on) return;
        var host = document.querySelector('main.tm-content') || document.querySelector('.tm-content'); if (!host || host.querySelector('.xa-link')) return;
        var c = document.createElement('div'); c.className = 'xa-link';
        c.innerHTML = TG + '<div><b>' + T.link_t + '</b><small>' + T.link_d + '</small></div><a href="/xauth/link.php?l=' + lang() + '">' + T.link_b + '</a>';
        host.insertBefore(c, host.firstChild);
      });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go); else go();
  }
})();

/* ===== Menyu yashirish/chiqarish, tepaga qaytish, operator tugmasi ===== */
(function () {
  'use strict';
  var L = 'ru'; try { L = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {}
  var TX = { uz: ['Tepaga', 'Yordam — yozing'], ru: ['Наверх', 'Поддержка — напишите нам'], en: ['Back to top', 'Support — message us'] }[L] || ['Наверх', 'Поддержка — напишите нам'];
  var RM = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  function init() {
    var hdr = document.querySelector('.boost-sticky-header');
    /* tepaga qaytish */
    var tt = document.createElement('button');
    tt.type = 'button'; tt.className = 'bt-totop'; tt.setAttribute('aria-label', TX[0]); tt.title = TX[0];
    tt.innerHTML = '<svg viewBox="0 0 46 46" aria-hidden="true"><circle class="tt-bg" cx="23" cy="23" r="21"/><circle class="tt-pr" cx="23" cy="23" r="21"/></svg><i></i>';
    document.body.appendChild(tt);
    var pr = tt.querySelector('.tt-pr');
    tt.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: RM ? 'auto' : 'smooth' }); });
    /* chat tugmasi */
    var fab = document.getElementById('boostChatFab');
    function place() {
      if (!fab) return;
      var cs = getComputedStyle(fab), w = fab.offsetWidth, rt = parseFloat(cs.right), bt = parseFloat(cs.bottom);
      if (!w || isNaN(rt) || isNaN(bt)) return;
      tt.style.right = Math.round(rt + (w - 46) / 2) + 'px';
      tt.style.bottom = Math.round(bt + fab.offsetHeight + 12) + 'px';
      try { var ac = getComputedStyle(fab).backgroundColor; if (ac) tt.style.setProperty('--bt-tt-ac', ac); } catch (e) {}
    }
    if (fab && !fab.querySelector('.bt-op')) {
      fab.setAttribute('data-xtip', TX[1]);
      var op = document.createElement('span'); op.className = 'bt-op'; op.setAttribute('aria-hidden', 'true');
      op.innerHTML = '<svg viewBox="0 0 32 32" fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">' +
        '<path d="M6.5 29c.6-4.6 4.6-7.6 9.5-7.6s8.9 3 9.5 7.6" fill="rgba(255,255,255,.22)"/>' +
        '<circle cx="16" cy="12.6" r="6.2" fill="rgba(255,255,255,.22)"/>' +
        '<ellipse class="eye" cx="13.7" cy="12.6" rx=".9" ry="1.1" fill="#fff" stroke="none"/><ellipse class="eye" cx="18.3" cy="12.6" rx=".9" ry="1.1" fill="#fff" stroke="none"/>' +
        '<path d="M8.2 13.4V12a7.8 7.8 0 0 1 15.6 0v1.4"/><rect x="6.4" y="11.6" width="3.2" height="5" rx="1.4" fill="#fff"/><rect x="22.4" y="11.6" width="3.2" height="5" rx="1.4" fill="#fff"/>' +
        '<g class="mic"><path d="M8 16.4c0 3.4 2.2 4.6 5.4 4.6"/><circle cx="14.6" cy="21" r="1.3" fill="#fff" stroke="none"/></g></svg>';
      fab.insertBefore(op, fab.firstChild);
      var on = document.createElement('span'); on.className = 'bt-on'; on.setAttribute('aria-hidden', 'true'); fab.appendChild(on);
    }
    /* aylantirish */
    var lastY = scrollY, ticking = false;
    function busy() {
      var np = document.getElementById('boostNavPanel');
      if (np && np.classList.contains('boost-nav-open')) return true;
      var m = document.getElementById('boostLangMenu');
      if (m && getComputedStyle(m).visibility === 'visible' && getComputedStyle(m).opacity !== '0') return true;
      return hdr && (hdr.matches(':hover') || hdr.contains(document.activeElement));
    }
    function upd() {
      ticking = false;
      var y = scrollY, d = y - lastY, max = document.documentElement.scrollHeight - innerHeight;
      if (hdr) {
        if (y < 140) hdr.classList.remove('bt-hh');
        else if (d > 6 && !busy()) hdr.classList.add('bt-hh');
        else if (d < -6) hdr.classList.remove('bt-hh');
        hdr.classList.toggle('bt-hs', y > 20);
      }
      if (Math.abs(d) > 6 || y < 140) lastY = y;
      var show = y > 500; if (show && !tt.classList.contains('on')) place(); tt.classList.toggle('on', show);
      if (pr) pr.style.strokeDashoffset = String(132 - 132 * (max > 0 ? Math.min(1, y / max) : 0));
    }
    addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(upd); } }, { passive: true });
    addEventListener('resize', place, { passive: true });
    place(); setTimeout(place, 1500); upd();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* ===== Tungi rejimda palitra aksentini tiniqroq qilish =====
   bt-skin.js tanlangan rangni faqat ochartiradi; xira (kam to'yingan) ranglar qorong'i fonda "chang"dek ko'rinadi.
   Bu yerda faqat tungi rejim + tanlangan aksent uchun to'yinganlik va yorqinlik muvozanatlanadi. */
(function () {
  'use strict';
  var root = document.documentElement, el = null, last = '';
  function h2r(h) { h = h.replace('#', ''); if (h.length === 3) h = h.replace(/./g, '$&$&'); var n = parseInt(h, 16); return [n >> 16 & 255, n >> 8 & 255, n & 255]; }
  function r2h(c) { return '#' + c.map(function (x) { x = Math.round(Math.max(0, Math.min(255, x))).toString(16); return x.length < 2 ? '0' + x : x; }).join(''); }
  function rgb2hsl(c) { var r = c[0] / 255, g = c[1] / 255, b = c[2] / 255, mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, h = 0, s = 0, d = mx - mn;
    if (d) { s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn); h = mx === r ? (g - b) / d + (g < b ? 6 : 0) : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h *= 60; } return [h, s * 100, l * 100]; }
  function hsl2rgb(h, s, l) { s /= 100; l /= 100; var k = function (n) { return (n + h / 30) % 12; }, a = s * Math.min(l, 1 - l);
    var f = function (n) { return 255 * (l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1)))); }; return [f(0), f(8), f(4)]; }
  function lum(c) { var a = c.map(function (v) { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * a[0] + .7152 * a[1] + .0722 * a[2]; }
  function cl(x, a, b) { return Math.max(a, Math.min(b, x)); }
  function ok(x) { return x && x.accent && /^#[0-9a-f]{3,6}$/i.test(x.accent); }
  function run() {
    var P = {}; try { P = JSON.parse(localStorage.getItem('bt_pal') || '{}') || {}; } catch (e) {}
    /* bir rejimda tanlangan rang ikkinchisida ham tursin (u yerda alohida tanlanmagan bo'lsa) */
    var D = ok(P.dark) ? P.dark : (ok(P.light) ? P.light : null);
    var Lt = ok(P.light) ? null : (ok(P.dark) ? P.dark : null);
    var css = '';
    if (D) {
      var hs = rgb2hsl(h2r(D.accent)), b = D.bright == null ? 50 : +D.bright;
      var yel = hs[0] >= 40 && hs[0] <= 95;
      var S = hs[1] < 12 ? hs[1] : cl(hs[1] * 1.2 + 8, 52, yel ? 55 : 84);
      var L = cl((yel ? 48 : 60) + (b - 50) * 0.35, 46, 72);
      var acc = hsl2rgb(hs[0], S, L), dk = hsl2rgb(hs[0], S, L - 9), li = hsl2rgb(hs[0], cl(S + 5, 0, 100), cl(L + 15, 0, 90));
      var A = acc.map(Math.round).join(','), LI = li.map(Math.round).join(',');
      css += 'html:root:root[data-theme="dark"]{--boost-accent:' + r2h(acc) + ';--boost-accent-dark:' + r2h(dk) + ';--boost-blue:' + r2h(acc) +
        ';--bt-accent-light:' + r2h(li) + ';--bt-accent-rgb:' + A + ';--bt-accent-light-rgb:' + LI + ';--bt-on-accent:' + (lum(acc) > .45 ? '#10131a' : '#ffffff') +
        ';--bt-accent-soft:rgba(' + A + ',.16);--bt-accent-soft-border:rgba(' + A + ',.42)}';
    }
    if (Lt) {
      var h2 = rgb2hsl(h2r(Lt.accent)), b2 = Lt.bright == null ? 50 : +Lt.bright;
      var L2 = cl(h2[2] + (b2 - 50) * 0.5, 18, 82), S2 = h2[1];
      var a2 = hsl2rgb(h2[0], S2, L2), d2 = hsl2rgb(h2[0], S2, L2 - 8), l2 = hsl2rgb(h2[0], cl(S2 + 5, 0, 100), cl(L2 + 18, 0, 90));
      css += 'html:root:root[data-theme="light"]{--boost-accent:' + r2h(a2) + ';--boost-accent-dark:' + r2h(d2) + ';--boost-blue:' + r2h(a2) +
        ';--bt-accent-light:' + r2h(l2) + ';--bt-accent-rgb:' + a2.map(Math.round).join(',') + ';--bt-accent-light-rgb:' + l2.map(Math.round).join(',') +
        ';--bt-on-accent:' + (lum(a2) > .42 ? '#10131a' : '#ffffff') + ';--bt-accent-soft:' + r2h(hsl2rgb(h2[0], Math.min(S2, 80), 96)) +
        ';--bt-accent-soft-border:' + r2h(hsl2rgb(h2[0], Math.min(S2, 70), 84)) + '}';
    }
    css = css.replace(/;/g, ' !important;').replace(/\}/g, ' !important}');
    if (css === last) return; last = css;
    if (!el) { el = document.createElement('style'); el.id = 'btPalVivid'; }
    el.textContent = css;
    if (!el.parentNode) (document.head || root).appendChild(el);
  }
  run();
  new MutationObserver(function () { setTimeout(run, 0); }).observe(root, { attributes: true, attributeFilter: ['data-theme', 'data-palette'] });
  var hd = document.getElementById('btPalEarly');
  function watch(n) { new MutationObserver(function () { setTimeout(run, 0); }).observe(n, { childList: true, characterData: true, subtree: true }); }
  if (hd) watch(hd); else document.addEventListener('DOMContentLoaded', function () { var x = document.getElementById('btPalEarly'); if (x) watch(x); run(); });
  addEventListener('storage', function (e) { if (e.key === 'bt_pal') run(); });
})();

/* ===== Mobil "Menyu" tugmasi: sahifani tepaga sakratmasdan, turgan joyda ochish ===== */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest && e.target.closest('.bt-tab-menu');
    if (!btn) return;
    var t = document.getElementById('boostNavToggle');
    if (!t) return;
    e.stopPropagation(); e.preventDefault();
    var hdr = document.querySelector('.boost-sticky-header');
    if (hdr) hdr.classList.remove('bt-hh');
    t.click();
    var panel = document.getElementById('boostNavPanel');
    btn.setAttribute('aria-expanded', String(!!(panel && panel.classList.contains('boost-nav-open'))));
  }, true);
})();

/* bayroq tuzatish: geoip xato ko'rsatgan IP lar (2026-12) */
(function () {
  'use strict';
  var FIX = [['217.156.22.', 'ro']];
  function cc(ip) { for (var i = 0; i < FIX.length; i++) if (ip.indexOf(FIX[i][0]) === 0) return FIX[i][1]; return ''; }
  function run(root) {
    var imgs = (root || document).querySelectorAll('img[data-geoip-ip]');
    for (var i = 0; i < imgs.length; i++) {
      var im = imgs[i], c = cc(im.getAttribute('data-geoip-ip') || '');
      if (c && im.getAttribute('src').indexOf('/' + c + '.gif') < 0) {
        im.setAttribute('src', im.getAttribute('src').replace(/[a-z]{2}\.gif(\?.*)?$/i, c + '.gif'));
        var tr = im.closest && im.closest('tr[data-boost-country]');
        if (tr) tr.setAttribute('data-boost-country', c);
      }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { run(); }); else run();
  new MutationObserver(function (m) { for (var i = 0; i < m.length; i++) if (m[i].addedNodes.length) { run(); break; } })
    .observe(document.documentElement, { childList: true, subtree: true });
})();

/* 24 soatlik grafik: kunning cho'qqisi ustunida son (CSS bt-mx) (2026-12) */
(function () {
  'use strict';
  function run() {
    var sp = document.querySelectorAll('.bts-spark:not([data-btmx])');
    for (var i = 0; i < sp.length; i++) {
      var bars = sp[i].querySelectorAll('i'), mx = null, mv = -1;
      sp[i].setAttribute('data-btmx', '1');
      for (var k = 0; k < bars.length; k++) { var v = parseInt(bars[k].getAttribute('data-v'), 10); if (v > mv) { mv = v; mx = bars[k]; } }
      if (mx && mv > 0) { mx.className += ' bt-mx'; }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  new MutationObserver(function (m) { for (var i = 0; i < m.length; i++) if (m[i].addedNodes.length) { run(); break; } })
    .observe(document.documentElement, { childList: true, subtree: true });
})();

/* Palitra: "Saqlash" tugmasi. Sozlamalar baribir darhol saqlanadi (bt_pal); tugma tasdiqlab oynani yopadi (2026-12) */
(function () {
  'use strict';
  var T = { uz: ['Saqlash', 'Saqlandi'], ru: ['Сохранить', 'Сохранено'], en: ['Save', 'Saved'] };
  function lang() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] ? l : 'ru'; }
  var CK = '<svg width="14" height="14" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.5l3.2 3L13 4.5" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  function run() {
    var ft = document.querySelector('.btp-ft');
    if (!ft || ft.querySelector('.btp-save')) return;
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'btp-save';
    b.innerHTML = CK + '<span>' + T[lang()][0] + '</span>';
    b.addEventListener('click', function () {
      b.classList.add('ok'); b.querySelector('span').textContent = T[lang()][1];
      setTimeout(function () {
        var x = document.querySelector('.btp-x'); if (x) x.click();
        b.classList.remove('ok'); b.querySelector('span').textContent = T[lang()][0];
      }, 700);
    });
    ft.appendChild(b);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  new MutationObserver(function (m) { for (var i = 0; i < m.length; i++) if (m[i].addedNodes.length) { run(); break; } })
    .observe(document.documentElement, { childList: true, subtree: true });
})();

/* TOP-3: o'yinchilar sonini kartaga yozish (data-on, --pct, --rel) - CSS katta raqam/ustun uchun (2026-12) */
(function () {
  'use strict';
  var T = { uz: "o'yinchi onlayn", ru: 'игроков онлайн', en: 'players online' };
  function lang() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] ? l : 'ru'; }
  function run() {
    var g = document.querySelector('.btx-podium-grid'); if (!g) return;
    var pods = g.querySelectorAll('.btx-pod'), d = [], top = 1, i;
    for (i = 0; i < pods.length; i++) {
      var s = pods[i].querySelector('.btx-pod-load strong'), m = s && s.textContent.match(/(\d+)\s*\/\s*(\d+)/);
      d.push(m ? [+m[1], +m[2]] : null); if (m && +m[1] > top) top = +m[1];
    }
    for (i = 0; i < pods.length; i++) {
      if (!d[i]) continue;
      var ld = pods[i].querySelector('.btx-pod-load'), on = String(d[i][0]), lb = T[lang()];
      if (ld.getAttribute('data-on') !== on || ld.getAttribute('data-lbl') !== lb) { ld.setAttribute('data-on', on); ld.setAttribute('data-lbl', lb); ld.setAttribute('data-mx', '/' + d[i][1]); }
      var pct = (d[i][1] ? Math.min(100, d[i][0] / d[i][1] * 100) : 0).toFixed(1), rel = (d[i][0] / top).toFixed(3);
      if (pods[i].style.getPropertyValue('--pct') !== pct) pods[i].style.setProperty('--pct', pct);
      if (pods[i].style.getPropertyValue('--rel') !== rel) pods[i].style.setProperty('--rel', rel);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  var t = 0;
  new MutationObserver(function () { if (!t) t = setTimeout(function () { t = 0; run(); }, 120); })
    .observe(document.documentElement, { childList: true, subtree: true, characterData: true });
})();

/* Server ro'yxati: har qatorga 24 soatlik statistika (srvdata.php, faqat ko'ringan qatorlar, 5 daq kesh) (2026-12) */
(function () {
  'use strict';
  if (!window.fetch) return;
  var T = { uz: ['Hozir', "Cho'qqi", "O'rtacha", '24 soat', '-24s', '-12s', 'hozir'], ru: ['Сейчас', 'Пик', 'Среднее', '24 часа', '-24ч', '-12ч', 'сейчас'], en: ['Now', 'Peak', 'Average', '24 h', '-24h', '-12h', 'now'] };
  function L() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] || T.ru; }
  var mem = {}, q = [], busy = 0, TTL = 300000;
  function key(a) { return 'btst:' + a; }
  function cached(a) {
    if (mem[a] && Date.now() - mem[a].t < TTL) return mem[a].d;
    try { var s = JSON.parse(sessionStorage.getItem(key(a)) || 'null'); if (s && Date.now() - s.t < TTL) { mem[a] = s; return s.d; } } catch (e) {}
    return null;
  }
  function pump() {
    while (busy < 3 && q.length) {
      var job = q.shift(); busy++;
      (function (a, cbs) {
        fetch('/mmb/srvdata.php?s=' + encodeURIComponent(a) + '&_=' + Math.floor(Date.now() / 300000), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (d) { if (d && d.ok) { var s = { t: Date.now(), d: d }; mem[a] = s; try { sessionStorage.setItem(key(a), JSON.stringify(s)); } catch (e) {} } cbs.forEach(function (f) { f(d && d.ok ? d : null); }); })
          .catch(function () { cbs.forEach(function (f) { f(null); }); })
          .then(function () { busy--; pump(); });
      })(job.a, job.cbs);
    }
  }
  function get(a, cb) {
    var c = cached(a); if (c) return cb(c);
    for (var i = 0; i < q.length; i++) if (q[i].a === a) { q[i].cbs.push(cb); return; }
    q.push({ a: a, cbs: [cb] }); pump();
  }
  function svg(h, mx) {
    var W = 120, H = 34, n = h.length, top = Math.max(mx || 1, 1), pts = [], seg = [], i, d = '', area = '', last = null;
    for (i = 0; i < n; i++) {
      if (h[i] == null) { if (seg.length) pts.push(seg); seg = []; continue; }
      var x = n > 1 ? i * W / (n - 1) : W / 2, y = H - 2 - Math.min(h[i], top) / top * (H - 6);
      seg.push([x.toFixed(1), y.toFixed(1)]); last = [x, y];
    }
    if (seg.length) pts.push(seg);
    pts.forEach(function (s) {
      d += 'M' + s.map(function (p) { return p[0] + ' ' + p[1]; }).join('L');
      area += 'M' + s[0][0] + ' ' + H + 'L' + s.map(function (p) { return p[0] + ' ' + p[1]; }).join('L') + 'L' + s[s.length - 1][0] + ' ' + H + 'Z';
    });
    return '<svg class="bt-st-g" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" aria-hidden="true">' +
      '<path class="a" d="' + area + '"/><path class="l" d="' + d + '" vector-effect="non-scaling-stroke"/>' +
      (last ? '<circle cx="' + last[0].toFixed(1) + '" cy="' + last[1].toFixed(1) + '" r="2.4"/>' : '') + '</svg>';
  }
  function bars(h) {
    var top = 1, mi = -1, li = -1, i, o = '';
    for (i = 0; i < h.length; i++) if (h[i] != null) { li = i; if (mi < 0 || h[i] > h[mi]) mi = i; }
    if (mi >= 0) top = Math.max(1, h[mi]);
    for (i = 0; i < h.length; i++) {
      if (h[i] == null) { o += '<i class="n"></i>'; continue; }
      var c = (i === mi ? ' mx' + (li - mi > 3 ? ' lb' : '') : '') + (i === li ? ' ls lb' : '');
      o += '<i class="' + c.trim() + '" style="height:' + Math.max(4, Math.round(h[i] / top * 100)) + '%" data-v="' + h[i] + '"></i>';
    }
    return o;
  }
  function render(td, d) {
    var t = L(), h = (d.hist || []).slice(-24), v = h.filter(function (x) { return x != null; });
    var avg = v.length ? Math.round(v.reduce(function (s, x) { return s + x; }, 0) / v.length) : '–';
    var peak = d.peak != null ? d.peak : (v.length ? Math.max.apply(null, v) : '–');
    td.setAttribute('data-ok', '1');
    td.innerHTML = '<div class="bt-st-n"><span><em><b>' + d.players + '</b><i>/' + d.max + '</i></em><small>' + t[0] + '</small></span>' +
      '<span class="r"><small>' + t[1] + '</small><b>' + peak + '</b></span><span class="r"><small>' + t[2] + '</small><b>' + avg + '</b></span></div>' +
      '<div class="bt-st-c"><div class="bt-st-b">' + bars(h) + '</div><div class="bt-st-ax"><span>' + t[4] + '</span><span>' + t[5] + '</span><span>' + t[6] + '</span></div></div>';
  }
  var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) {
    es.forEach(function (e) { if (!e.isIntersecting) return; io.unobserve(e.target); var td = e.target; get(td.getAttribute('data-a'), function (d) { if (d) render(td, d); else td.setAttribute('data-ok', '0'); }); });
  }, { rootMargin: '200px' }) : null;
  function run() {
    var rows = document.querySelectorAll('#all_servers tbody tr');
    for (var i = 0; i < rows.length; i++) {
      var tr = rows[i]; if (tr.id === 'empty' || tr.querySelector('td.bt-st')) continue;
      var s = tr.querySelector('.bt-inline-addr span, td.boost-server-address span'); if (!s) continue;
      var a = s.textContent.trim(); if (!/^[\d.]+:\d+$/.test(a)) continue;
      var td = document.createElement('td'); td.className = 'bt-st'; td.setAttribute('data-a', a);
      td.innerHTML = '<div class="bt-st-c"><svg class="bt-st-g" viewBox="0 0 120 34"></svg></div>';
      tr.appendChild(td);
      if (io) io.observe(td); else get(a, (function (x) { return function (d) { if (d) render(x, d); }; })(td));
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  var tm = 0;
  new MutationObserver(function () { if (!tm) tm = setTimeout(function () { tm = 0; run(); }, 200); })
    .observe(document.documentElement, { childList: true, subtree: true });
})();

/* QOR: tushadi va faqat ekran pastida yig'iladi (yozuvlar ustida qolmaydi) (sahifa yangilansa yo'qoladi). 1-dekabr - 28-fevral.
   Pastda qor 10 s turib qolsa, Qorbobo bug'u bilan chiqib, qorni kurab-otib ketadi.
   Palitra yonidagi tugma bilan o'chirib-yoqiladi (localStorage bt_snow).
   Yengil: bitta canvas, 30 fps, tab yashirin bo'lsa to'xtaydi, uyum faqat o'zgarganda chiziladi. */
(function () {
  var mo = new Date().getMonth();
  if (!(mo === 11 || mo === 0 || mo === 1)) return;
  var KEY = 'bt_snow', run = null;
  function want() { try { return localStorage.getItem(KEY) !== '0'; } catch (e) { return true; } }
  function save(on) { try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) {} }
  function start() {
    if (run) return;
    var c = document.createElement('canvas'), p = document.createElement('canvas');
    c.id = 'btSnow'; p.id = 'btSnowPile';
    var st = 'position:fixed;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:2147483000';
    c.style.cssText = st; p.style.cssText = st;
    document.body.appendChild(p); document.body.appendChild(c);
    var x = c.getContext('2d'), px = p.getContext('2d');
    var W, H, COL = 4, cols, h, MAX, TRIG, SAN = null, trigT = 0, sdir = 1, flakes = [], N, dirty = true, last = 0, raf = 0, SC = 0.75, lastP = 0;
    /* qor parchalari oldindan rasmga chiziladi (sprite): kichiklari yumshoq dumaloq, kattalari 6 qirrali kristall.
       Kunduzgi rejimda havorang-kulrang chegara bilan - oq fonda ham ko'rinadi. */
    var LIGHT = null, SPR = [];
    function isLight() {
      var t = document.documentElement.getAttribute('data-theme');
      if (t) return t !== 'dark';
      try { return !matchMedia('(prefers-color-scheme: dark)').matches; } catch (e) { return false; }
    }
    function sprites() {
      var L = isLight(); if (L === LIGHT && SPR.length) return; LIGHT = L; SPR = [];
      var Z = 64, k;
      /* 0: yumshoq dumaloq */
      var d = document.createElement('canvas'); d.width = d.height = Z; k = d.getContext('2d');
      var g = k.createRadialGradient(32, 32, 0, 32, 32, 30);
      if (L) { g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(0.45, 'rgba(225,236,250,1)'); g.addColorStop(0.62, 'rgba(110,150,210,1)'); g.addColorStop(0.85, 'rgba(110,150,210,.55)'); g.addColorStop(1, 'rgba(110,150,210,0)'); }
      else { g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(0.6, 'rgba(255,255,255,.85)'); g.addColorStop(1, 'rgba(255,255,255,0)'); }
      k.fillStyle = g; k.beginPath(); k.arc(32, 32, 30, 0, 6.2832); k.fill(); SPR.push(d);
      /* 1-2: kristallar */
      for (var v = 0; v < 2; v++) {
        var e = document.createElement('canvas'); e.width = e.height = Z; k = e.getContext('2d'); k.translate(32, 32); k.lineCap = 'round';
        function arms(col, w) {
          k.strokeStyle = col; k.lineWidth = w;
          for (var i = 0; i < 6; i++) { k.save(); k.rotate(i * Math.PI / 3); k.beginPath();
            k.moveTo(0, 0); k.lineTo(0, -27);
            k.moveTo(0, -12); k.lineTo(-7, -19); k.moveTo(0, -12); k.lineTo(7, -19);
            if (v) { k.moveTo(0, -20); k.lineTo(-5, -25); k.moveTo(0, -20); k.lineTo(5, -25); }
            k.stroke(); k.restore(); }
        }
        if (L) arms('rgba(90,130,190,.95)', 8);
        else arms('rgba(160,200,255,.35)', 9);
        arms('#ffffff', 4.2);
        k.fillStyle = '#fff'; k.beginPath(); k.arc(0, 0, 4.5, 0, 6.2832); k.fill();
        SPR.push(e);
      }
    }
    var lastR = 0;
    function nf(any) {
      var r = Math.random() < 0.3 ? 3.2 + Math.random() * 2.6 : 1.3 + Math.random() * 1.9;
      var y0 = any ? Math.random() * H : -10; return { x: Math.random() * W, y: y0, py: y0, k: Math.random(), r: r, vy: 0.45 + r * 0.22, ph: Math.random() * 6.28, sw: 0.3 + Math.random() * 0.7, a: Math.random() * 6.28, va: (Math.random() - 0.5) * 0.03, s: Math.floor(Math.random() * 3) };
    }
    function size() {
      W = innerWidth; H = innerHeight;
      /* parchalar qatlami yarim o'lchamda chiziladi (4 marta kam piksel), uyum - to'liq */
      c.width = Math.ceil(W * SC); c.height = Math.ceil(H * SC); p.width = W; p.height = H;
      x.setTransform(SC, 0, 0, SC, 0, 0);
      var old = h; cols = Math.ceil(W / COL) + 1; h = new Float32Array(cols);
      if (old) for (var i = 0; i < cols && i < old.length; i++) h[i] = old[i];
      MAX = W < 700 ? 34 : 60; TRIG = 1.5; N = W < 700 ? 35 : 65; dirty = true;
      while (flakes.length < N) flakes.push(nf(true));
      flakes.length = N;
    }
    function land(f) {
      var i = Math.max(0, Math.min(cols - 1, Math.round(f.x / COL)));
      if (h[i] >= MAX) return;
      var a = f.r * (W < 700 ? 1.5 : 4.5);
      h[i] += a; if (i > 0) h[i - 1] += a * 0.5; if (i < cols - 1) h[i + 1] += a * 0.5;
      /* uyum sirpanadi: qo'shni ustundan 2 px dan baland bo'lsa, ortiqchasi yonga o'tadi */
      for (var k = 0; k < 3; k++) for (var j = 1; j < cols; j++) {
        var d = h[j] - h[j - 1];
        if (d > 2 || d < -2) { h[j] -= d / 3; h[j - 1] += d / 3; }
      }
      dirty = true;
    }
    function drawPile() {
      px.clearRect(0, 0, W, H);
      var top = 0; for (var i = 0; i < cols; i++) if (h[i] > top) top = h[i];
      if (top < 0.5) return;
      px.beginPath(); px.moveTo(0, H);
      for (var j = 0; j < cols; j++) px.lineTo(j * COL, H - h[j]);
      px.lineTo(W, H); px.closePath();
      var g = px.createLinearGradient(0, H - top, 0, H);
      g.addColorStop(0, 'rgba(255,255,255,.98)'); g.addColorStop(1, LIGHT ? 'rgba(200,218,242,.98)' : 'rgba(226,236,250,.95)');
      px.fillStyle = g; px.fill();
      px.strokeStyle = LIGHT ? 'rgba(95,135,195,.95)' : 'rgba(180,205,240,.9)'; px.lineWidth = LIGHT ? 1.6 : 1; px.stroke();
    }
    /* QORBOBO: pastda qor 10 s turib qolsa, bug'u bilan chiqadi, qorni kurab, orqasiga otib, ekrandan chiqib ketadi */
    function avgH() { var s = 0; for (var i = 0; i < cols; i++) s += h[i]; return s / cols; }
    /* Qorbobo va bug'u (canvas bilan chiziladi, rasm fayllari yo'q) */
    var TAU=6.2832;
    function C(k,x,y,r,f){k.fillStyle=f;k.beginPath();k.arc(x,y,r,0,TAU);k.fill();}
    function E(k,x,y,rx,ry,f,a){k.fillStyle=f;k.beginPath();k.ellipse(x,y,rx,ry,a||0,0,TAU);k.fill();}
    function L(k,x1,y1,x2,y2,w,s){k.strokeStyle=s;k.lineWidth=w;k.lineCap='round';k.beginPath();k.moveTo(x1,y1);k.lineTo(x2,y2);k.stroke();}
    function G(k,y0,y1,a,b){var g=k.createLinearGradient(0,y0,0,y1);g.addColorStop(0,a);g.addColorStop(1,b);return g;}
    function RG(k,x,y,r,a,b){var g=k.createRadialGradient(x-r*.35,y-r*.35,r*.1,x,y,r);g.addColorStop(0,a);g.addColorStop(1,b);return g;}
    function fur(k,pts,r){for(var i=0;i<pts.length;i++)C(k,pts[i][0],pts[i][1],r,'#fff');for(i=0;i<pts.length;i++)C(k,pts[i][0]-r*.3,pts[i][1]-r*.3,r*.45,'#f1f5f9');}
    function line(x1,y1,x2,y2,n){var o=[];for(var i=0;i<=n;i++)o.push([x1+(x2-x1)*i/n,y1+(y2-y1)*i/n]);return o;}
    function boot(k,a,len,col,back){k.save();k.translate(0,-22);k.rotate(a);L(k,0,0,0,len,8,back?'#7f1d1d':col);
      k.fillStyle=back?'#0b0b0b':'#1f1f1f';k.beginPath();k.ellipse(3,len+3,6.5,4,0,0,TAU);k.fill();C(k,5,len+1.5,1.2,'rgba(255,255,255,.35)');
      fur(k,line(-4,len-3,4,len-3,3),2);k.restore();}
    function shovel(k,sw){L(k,2,-46,34,-7,3.4,'#a16207');L(k,2,-46,34,-7,1.2,'#ca8a04');L(k,0,-48,5,-44,5,'#1f2937');
      var g=k.createLinearGradient(30,-12,48,0);g.addColorStop(0,'#e5e7eb');g.addColorStop(1,'#6b7280');k.fillStyle=g;k.strokeStyle='#374151';k.lineWidth=1.2;
      k.beginPath();k.moveTo(29,-11);k.lineTo(46,-13);k.quadraticCurveTo(50,-6,48,0);k.lineTo(31,0);k.closePath();k.fill();k.stroke();}
    function face(k,cx,cy,o){o=o||{};var r=o.r||8.5;
      C(k,cx,cy,r,RG(k,cx,cy,r,'#ffe4d0','#f2b48f'));
      C(k,cx+r*.55,cy+r*.35,r*.32,'rgba(244,114,128,.55)');
      if(o.big){C(k,cx+r*.35,cy-r*.1,r*.26,'#111');C(k,cx+r*.42,cy-r*.2,r*.1,'#fff');}
      else{k.strokeStyle='#111';k.lineWidth=1.3;k.beginPath();k.arc(cx+r*.4,cy-r*.15,r*.18,Math.PI*1.1,Math.PI*1.9);k.stroke();}
      L(k,cx+r*.1,cy-r*.5,cx+r*.6,cy-r*.55,1.8,'#fff');
      C(k,cx+r*.95,cy+r*.15,r*.26,RG(k,cx+r*.95,cy+r*.15,r*.26,'#fda4af','#e11d48'));}
    function beard(k,cx,cy,len,wid){var pts=[];for(var i=0;i<14;i++){var t=i/13,a=Math.PI*(0.15+0.75*t);pts.push([cx+Math.cos(a)*wid*.9-wid*.1,cy+Math.sin(a)*len*.6]);}
      for(i=0;i<5;i++)pts.push([cx+(i-2)*wid*.25,cy+len*(0.55+0.12*(i%2))]);pts.push([cx+wid*.1,cy+len*.9]);
      fur(k,pts,wid*.32);E(k,cx+wid*.35,cy+1,wid*.4,wid*.18,'#fff',-0.2);E(k,cx+wid*.85,cy+1,wid*.35,wid*.16,'#fff',0.3);}
    function hat(k,cx,cy,sw,col,dk){k.fillStyle=G(k,cy-16,cy,col,dk);k.beginPath();k.moveTo(cx-9,cy);k.quadraticCurveTo(cx-4,cy-18,cx-15-sw*2,cy-15);k.quadraticCurveTo(cx+4,cy-22,cx+12,cy);k.closePath();k.fill();
      fur(k,line(cx-9,cy,cx+12,cy,6),2.6);fur(k,[[cx-15-sw*2,cy-15]],3.6);}
    /* 1 KLASSIK */
    function v1(k,ph){var sw=Math.sin(ph),b=-Math.abs(sw)*2;k.save();k.translate(0,b);
      E(k,-15,-44,10,13,RG(k,-15,-44,13,'#d6a46a','#8a5a2b'),-0.2);L(k,-12,-56,-8,-58,2,'#5b3a1a');C(k,-18,-56,3,'#22c55e');C(k,-12,-58,2.6,'#3b82f6');
      boot(k,-sw*.5,16,'#b91c1c',1);shovel(k,sw);
      E(k,0,-36,15.5,16.5,RG(k,0,-36,17,'#f87171','#991b1b'));
      fur(k,line(-14,-23,14,-23,8),2.6);fur(k,line(0,-50,0,-26,6),1.6);
      k.fillStyle='#111';k.fillRect(-15.5,-39,31,4.5);k.strokeStyle='#fbbf24';k.lineWidth=1.6;k.strokeRect(-3.2,-39.8,6.4,6);
      boot(k,sw*.5,16,'#dc2626',0);
      face(k,3,-56);beard(k,3,-53,16,9);hat(k,3,-62,sw,'#ef4444','#b91c1c');
      L(k,1,-45,16,-32+sw,7,'#b91c1c');fur(k,[[15,-33+sw]],2.4);C(k,18,-31+sw,3.4,'#166534');k.restore();}
    /* 6 BUG'U BILAN: oldinda bug'u kurak (plug) itaradi, orqasida Qorbobo */
    function v6(k,ph){var sw=Math.sin(ph);
      k.save();k.translate(-22,0);v1(k,ph);k.restore();
      /* jilov */ k.strokeStyle='#7c2d12';k.lineWidth=1;k.beginPath();k.moveTo(-6,-52);k.quadraticCurveTo(10,-40,30,-34);k.stroke();
      k.save();k.translate(34,0);var b=-Math.abs(sw)*1.5;k.translate(0,b);
      function leg(x,a,c){k.save();k.translate(x,-20);k.rotate(a);L(k,0,0,0,18,3.2,c);E(k,0,19,2.6,1.6,'#1f1f1f');k.restore();}
      leg(-8,sw*.5,'#78350f');leg(10,-sw*.5,'#78350f');
      E(k,0,-26,16,9,RG(k,0,-26,16,'#c08457','#7c3f1d'));E(k,2,-22,10,4,'#fde7c8');
      leg(-5,-sw*.5,'#92400e');leg(13,sw*.5,'#92400e');
      k.fillStyle='#8b4a23';k.beginPath();k.moveTo(10,-31);k.lineTo(20,-46);k.lineTo(26,-44);k.lineTo(18,-26);k.closePath();k.fill();
      E(k,25,-46,7,5,'#8b4a23',.3);C(k,31,-44,3,RG(k,31,-44,3,'#fca5a5','#dc2626'));C(k,24,-48,1.3,'#111');E(k,20,-51,3,1.6,'#6b3a1a',-.6);
      k.strokeStyle='#6b4423';k.lineWidth=1.8;k.lineCap='round';k.beginPath();k.moveTo(22,-50);k.lineTo(18,-62);k.lineTo(13,-66);k.moveTo(18,-62);k.lineTo(22,-68);k.moveTo(20,-56);k.lineTo(15,-58);
      k.moveTo(25,-50);k.lineTo(27,-62);k.lineTo(32,-66);k.moveTo(27,-60);k.lineTo(24,-66);k.stroke();
      fur(k,line(8,-32,14,-28,2),2.2);C(k,13,-31,1.8,'#fbbf24');
      /* plug */ L(k,14,-24,22,-10,2.5,'#374151');var g=k.createLinearGradient(20,-16,30,0);g.addColorStop(0,'#fecaca');g.addColorStop(1,'#b91c1c');k.fillStyle=g;k.beginPath();k.moveTo(22,-16);k.quadraticCurveTo(31,-9,30,0);k.lineTo(19,0);k.quadraticCurveTo(23,-8,18,-16);k.closePath();k.fill();
      k.restore();}
    function stepSanta(dt) {
      var S = SAN, sc = W < 700 ? 0.9 : 1.3, ox = S.x;
      S.x += S.dir * 3.2 * dt; S.ph += 0.3 * dt;
      /* kurak tig'i o'tgan ustunlardagi qor olinadi */
      var b0 = ox + S.dir * 60 * sc, b1 = S.x + S.dir * 60 * sc, lo = Math.min(b0, b1), hi = Math.max(b0, b1), got = 0;
      for (var i = Math.max(0, Math.floor(lo / COL)); i <= Math.min(cols - 1, Math.ceil(hi / COL)); i++) { got += h[i] * 0.95; h[i] *= 0.05; }
      S.load = Math.min(30, S.load + got / 60);
      var nThrow = S.load > 0.5 ? Math.min(4, 1 + Math.floor(S.load / 6)) : 0;
      for (var n = 0; n < nThrow && S.parts.length < 140; n++) {
        S.parts.push({ x: b1, y: H - 8, vx: -S.dir * (1.5 + Math.random() * 3.5), vy: -(3.5 + Math.random() * 4), r: 1.6 + Math.random() * 2.6 });
        S.load -= 0.35;
      }
      for (var q = S.parts.length - 1; q >= 0; q--) { var o = S.parts[q]; o.x += o.vx * dt; o.y += o.vy * dt; o.vy += 0.28 * dt; if (o.y > H + 6) S.parts.splice(q, 1); }
      drawPile();
      /* tig' oldidagi surilayotgan qor uyumi */
      if (S.load > 0.5) { var rr = Math.min(16, 4 + S.load) * sc; px.fillStyle = '#fff'; px.strokeStyle = LIGHT ? 'rgba(95,135,195,.9)' : 'rgba(180,205,240,.9)'; px.lineWidth = 1.2;
        px.beginPath(); px.ellipse(b1 + S.dir * rr * 0.6, H, rr * 1.2, rr, 0, Math.PI, 0); px.fill(); px.stroke(); }
      px.save(); px.translate(S.x, H - 1); px.scale(S.dir * sc, sc); v6(px, S.ph); px.restore();
      for (var u = 0; u < S.parts.length; u++) { var e = S.parts[u], D = e.r * 3; px.drawImage(SPR[0], e.x - D / 2, e.y - D / 2, D, D); }
      if ((S.dir > 0 && S.x > W + 140) || (S.dir < 0 && S.x < -140)) { SAN = null; trigT = 0; dirty = true; lastP = 0; }
    }
    function frame(t) {
      raf = requestAnimationFrame(frame);
      if (document.hidden || t - last < 40) return;
      var dt = last ? Math.min(3, (t - last) / 16.7) : 1; last = t;
      if (t - lastR > 1500) { lastR = t; sprites(); }
      x.setTransform(SC, 0, 0, SC, 0, 0); x.clearRect(0, 0, W, H);
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i];
        f.ph += 0.02 * dt; f.y += f.vy * dt; f.x += Math.sin(f.ph) * f.sw * dt;
        if (f.x < -5) f.x = W + 5; else if (f.x > W + 5) f.x = -5;
        var gi = Math.max(0, Math.min(cols - 1, Math.round(f.x / COL)));
        if (f.y >= H - h[gi] - f.r * 0.5) { land(f); flakes[i] = nf(false); continue; }
        var D = f.r * (LIGHT ? 3.2 : 2.6);
        if (f.r < 3) { x.setTransform(SC, 0, 0, SC, 0, 0); x.drawImage(SPR[0], f.x - D / 2, f.y - D / 2, D, D); }
        else { f.a += f.va * dt; var cs = Math.cos(f.a) * SC, sn = Math.sin(f.a) * SC; D = f.r * 3.4;
          x.setTransform(cs, sn, -sn, cs, f.x * SC, f.y * SC); x.drawImage(SPR[1 + (f.s % 2)], -D / 2, -D / 2, D, D); }
      }
      x.setTransform(SC, 0, 0, SC, 0, 0);
      /* uyum kamdan-kam qayta chiziladi: 0.5 s da bir marta */
      if (SAN) { stepSanta(dt); return; }
      if (dirty && t - lastP > 500) { dirty = false; lastP = t; drawPile(); if (avgH() >= TRIG && !trigT) trigT = t; }
      /* pastda qor paydo bo'lgach 10 soniya kutiladi, keyin Qorbobo bug'u bilan chiqib kurab ketadi */
      if (trigT && t - trigT >= 10000) { trigT = 0; SAN = { x: sdir > 0 ? -110 : W + 110, dir: sdir, ph: 0, load: 0, parts: [] }; sdir = -sdir; }
    }
    sprites(); size(); addEventListener('resize', size);
    raf = requestAnimationFrame(frame);
    run = function () { cancelAnimationFrame(raf); removeEventListener('resize', size); c.remove(); p.remove(); };
  }
  function stop() { if (run) { run(); run = null; } }
  var TT = { uz: ['Qorni o\'chirish', 'Qorni yoqish'], ru: ['Выключить снег', 'Включить снег'], en: ['Turn snow off', 'Turn snow on'] };
  function lang() { try { var l = localStorage.getItem('boost_lang'); if (TT[l]) return l; } catch (e) {} return (document.documentElement.lang || 'ru').slice(0, 2) === 'uz' ? 'uz' : 'ru'; }
  var ICO = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M12 2v20M4.5 6.5l15 11M19.5 6.5l-15 11"/><path d="M9.5 3.5 12 6l2.5-2.5M9.5 20.5 12 18l2.5 2.5M3.2 9.6l3.4.9-.9 3.4M20.8 14.4l-3.4-.9.9-3.4M3.6 14.6l3.4-.9-.9-3.4M20.4 9.4l-3.4.9.9 3.4"/></svg>';
  function sync() {
    var on = !!run, t = TT[lang()][on ? 0 : 1];
    document.querySelectorAll('.bt-snow-tg').forEach(function (b) { b.classList.toggle('off', !on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.title = t; b.setAttribute('aria-label', t); });
  }
  function addBtns() {
    document.querySelectorAll('.bt-palette').forEach(function (pal) {
      var nx = pal.nextElementSibling;
      if (nx && nx.classList.contains('bt-snow-tg')) return;
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'bt-snow-tg'; b.innerHTML = ICO;
      b.addEventListener('click', function (e) { e.stopPropagation(); if (run) { stop(); save(false); } else { start(); save(true); } sync(); });
      pal.parentNode.insertBefore(b, pal.nextSibling);
    });
    sync();
  }
  function init() {
    var reduce = false; try { reduce = matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
    if (want() && !reduce) start();
    addBtns();
    var k = 0, iv = setInterval(function () { addBtns(); if (++k > 20) clearInterval(iv); }, 500);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* KONNEKTLAR: server sahifasidagi "Ulanishlar" tugmalariga "Bugun" / "Kecha" yozuvi qo'shiladi.
   Tugmalarni NDirect connects moduli chiqaradi; bu yerda faqat yozuv qo'yiladi (bosish ishi o'zgarmaydi). */
(function () {
  if (!/\/servers\//.test(location.pathname)) return;
  var T = { uz: ['Bugun', 'Kecha'], ru: ['Сегодня', 'Вчера'], en: ['Today', 'Yesterday'] };
  function lang() { try { var l = localStorage.getItem('boost_lang'); if (T[l]) return l; } catch (e) {} return (document.documentElement.lang || 'ru').slice(0, 2) === 'uz' ? 'uz' : 'ru'; }
  function put() {
    var done = false;
    document.querySelectorAll('.boost-server-facts').forEach(function (f) {
      var bs = f.querySelectorAll('button.uk-button-mini');
      if (bs.length < 2) return;
      var t = T[lang()];
      for (var i = 0; i < 2; i++) {
        var b = bs[i], n = b.getAttribute('data-btc');
        if (n == null) { n = b.textContent.trim(); b.setAttribute('data-btc', n); }
        var want = t[i] + ': ' + n;
        if (b.textContent !== want) b.textContent = want;
        b.title = t[i];
      }
      done = true;
    });
    return done;
  }
  var k = 0, iv = setInterval(function () { if (put() && ++k > 6 || ++k > 40) clearInterval(iv); }, 500);
})();

/* KONNEKTLAR RO'YXATDA HAMMAGA: kartadagi "Коннекты" joyi bo'sh qolgan (egasi bo'lmagan) serverlar uchun
   sonlar bt_connects_all.php dan bitta so'rovda olinadi. Tugma va oyna NDirect connects modulining o'zinikidek
   (createStatsComponent) - bosilsa bugun/kecha kim kirgani ochiladi. */
(function () {
  var L = { uz: ['Ulanishlar', 'Bugun', 'Kecha'], ru: ['Коннекты', 'Сегодня', 'Вчера'], en: ['Connects', 'Today', 'Yesterday'] };
  function lang() { try { var l = localStorage.getItem('boost_lang'); if (L[l]) return l; } catch (e) {} return (document.documentElement.lang || 'ru').slice(0, 2) === 'uz' ? 'uz' : 'ru'; }
  var busy = false, tries = 0;
  function empty() {
    return [].filter.call(document.querySelectorAll('.bts-card[data-address] .bts-conn'), function (c) { return !c.querySelector('button'); });
  }
  function fill(conn, addr, d, resp) {
    if (conn.querySelector('button')) return;
    var t = L[lang()], el;
    if (typeof window.createStatsComponent === 'function') el = window.createStatsComponent(d, resp, addr, false);
    else {
      el = document.createElement('div');
      [d.stats.today, d.stats.yesterday].forEach(function (n, i) { var b = document.createElement('button'); b.type = 'button'; b.className = 'uk-button uk-button-mini uk-button-primary'; b.textContent = n; el.appendChild(b); });
    }
    var bs = el.querySelectorAll('button'); if (bs[0]) bs[0].title = t[1]; if (bs[1]) bs[1].title = t[2];
    conn.appendChild(el);
    conn.insertAdjacentHTML('afterbegin', '<span class="bts-cl">' + t[0] + '</span>');
  }
  function run() {
    var list = empty(); if (busy || !list.length) return;
    var addrs = [];
    list.forEach(function (c) { var a = c.closest('.bts-card').getAttribute('data-address'); if (addrs.indexOf(a) < 0) addrs.push(a); });
    var fd = new FormData(); fd.append('action', 'btConnectsAll'); fd.append('addresses', addrs.slice(0, 80).join(','));
    busy = true;
    fetch('/NDirectModules/connects/ajax/actions.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (resp) {
        busy = false; if (!resp || !resp.data) return;
        empty().forEach(function (c) { var a = c.closest('.bts-card').getAttribute('data-address'), d = resp.data[a]; if (d && d.stats) fill(c, a, d, resp); });
      })
      .catch(function () { busy = false; });
  }
  /* modul o'zi egasining serverlarini 1-3 s ichida joylaydi - undan keyin qolganlari to'ldiriladi */
  function tick() { if (!document.querySelector('.bts-card')) { if (++tries < 10) setTimeout(tick, 1000); return; } run(); if (++tries < 4) setTimeout(tick, 3000); }
  setTimeout(tick, 3500);
})();

/* KONNEKTLAR OYNASI: "Клиент" ustunisiz, nik to'liq (qisqartirilmaydi), yangilari tepada.
   NDirect connects modulining openModal funksiyasi shu bilan almashtiriladi (modul tugmalari uni bosilganda chaqiradi).
   Niklar HTML sifatida emas, matn sifatida chiqadi. */
(function () {
  var T = {
    uz: { t: 'Serverga ulanishlar', u: 'Noyob kirishlar', d: { 'сегодня': 'bugun', 'вчера': 'kecha' }, n: 'Nik', tm: 'Vaqt', s: 'Manba', S: { INTERNET: 'Qidiruv', FAVORITES: 'Sevimlilar', GAMEMENU: 'Gamemenu', HISTORY: 'Tarix' } },
    ru: { t: 'Коннекты на сервер', u: 'Уникальных заходов за', d: {}, n: 'Ник', tm: 'Время', s: 'Источник', S: { INTERNET: 'Поиск', FAVORITES: 'Избранное', GAMEMENU: 'Gamemenu', HISTORY: 'История' } },
    en: { t: 'Connects to', u: 'Unique joins', d: { 'сегодня': 'today', 'вчера': 'yesterday' }, n: 'Nick', tm: 'Time', s: 'Source', S: { INTERNET: 'Search', FAVORITES: 'Favorites', GAMEMENU: 'Gamemenu', HISTORY: 'History' } }
  };
  function lang() { try { var l = localStorage.getItem('boost_lang'); if (T[l]) return l; } catch (e) {} return (document.documentElement.lang || 'ru').slice(0, 2) === 'uz' ? 'uz' : 'ru'; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function tm(ts) { if (!ts) return '--:--:--'; return new Date(ts * 1000).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
  function openModal(data, total, address, isMessage, day) {
    var t = T[lang()], dd = t.d[day] || day, rows;
    if (isMessage || !data || !data.map) rows = '<tr><td colspan="3" style="text-align:center">' + data + '</td></tr>';
    else rows = data.slice().sort(function (a, b) { return ((b.meta && b.meta.time) || 0) - ((a.meta && a.meta.time) || 0); }).map(function (it) {
      var pl = it.player || {}, cc = String(pl.country || 'unknown').toLowerCase().replace(/[^a-z]/g, '') || 'unknown';
      return '<tr><td class="bt-cn-nick"><img src="/media/flags/' + cc + '.gif" alt="" width="17" height="12"> ' + esc(pl.name || 'Unknown') + '</td>' +
        '<td style="white-space:nowrap">' + tm(it.meta && it.meta.time) + '</td><td style="white-space:nowrap">' + esc(t.S[it.meta && it.meta.source] || 'N/A') + '</td></tr>';
    }).join('');
    var html = '<div class="uk-padding-small bt-cn-modal"><a class="uk-modal-close uk-close" style="float:right"></a>' +
      '<h2 class="uk-modal-title" style="font-size:18px">' + esc(t.t) + ' ' + esc(address) + '</h2>' +
      '<div style="text-align:center;margin-bottom:10px"><span>' + esc(t.u) + ' (' + esc(dd) + '): <b>' + esc(total) + '</b></span></div>' +
      '<table class="uk-table uk-table-hover uk-table-divider uk-table-small"><thead><tr><th>' + esc(t.n) + '</th><th>' + esc(t.tm) + '</th><th>' + esc(t.s) + '</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
    if (window.UIkit && UIkit.modal && UIkit.modal.dialog) UIkit.modal.dialog(html).show();
  }
  function put() { if (window.openModal !== openModal) window.openModal = openModal; }
  put(); setTimeout(put, 0); setTimeout(put, 1500); setTimeout(put, 5000);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', put);
})();

/* ULASHISH MENYUSI: kartaning overflow:hidden i menyuni kesib qo'yardi (kompyuterda faqat oq chiziq ko'rinardi,
   telefonda pastki bo'limlar ustiga chiqib, pastki panel tagida qolardi). Menyu ochilganda body ga ko'chiriladi va
   o'zimiz joylaymiz: kompyuterda tugma yonida (pastda joy bo'lmasa tepada), telefonda pastki panel ustida, fon xiralashadi. */
(function () {
  var open = null, back = null;
  function mob() { return innerWidth <= 700; }
  function navH() {
    var e = (document.elementsFromPoint ? document.elementsFromPoint(innerWidth / 2, innerHeight - 4) : []).filter(function (x) { return !x.closest('.bt-sh-back, .bt-sh-pt'); })[0], h = 0;
    while (e && e !== document.body) { var s = getComputedStyle(e); if (s.position === 'fixed' && e.getBoundingClientRect().bottom >= innerHeight - 2) { h = e.getBoundingClientRect().height; break; } e = e.parentElement; }
    return h < innerHeight / 2 ? h : 0;
  }
  function place() {
    if (!open) return;
    var m = open.m, b = open.sh.querySelector('.bts-sb') || open.sh, r = b.getBoundingClientRect(), st = m.style;
    if (mob()) {
      st.cssText = 'display:block;position:fixed;left:12px;right:12px;width:auto;top:auto;bottom:' + (navH() + 12) + 'px;z-index:2147483100;max-height:' + Math.max(240, innerHeight - navH() - 40) + 'px;overflow:auto';
      return;
    }
    var w = 300, mh = m.offsetHeight || 330, left = Math.min(innerWidth - w - 12, Math.max(12, r.right - w)),
      top = r.bottom + 10 + mh <= innerHeight - 8 ? r.bottom + 10 : Math.max(8, r.top - 10 - mh);
    st.cssText = 'display:block;position:fixed;width:' + w + 'px;left:' + left + 'px;top:' + top + 'px;right:auto;bottom:auto;z-index:2147483100';
  }
  function close() {
    if (!open) return;
    open.m.remove(); open.sh.classList.remove('on');
    if (back) { back.remove(); back = null; }
    open = null;
  }
  function check() {
    if (open && !open.sh.classList.contains('on')) close();
    var sh = document.querySelector('.bts-share.on'); if (!sh) return;
    var m = sh.querySelector('.bts-menu'); if (!m) return;
    if (open && open.sh !== sh) close();
    /* body da --c-card kabi o'zgaruvchilar bo'lmasa, kartadagisi olinadi */
    var cs = getComputedStyle(m), card = sh.closest('.bts-card') || sh;
    ['--c-card', '--c-line', '--c-text', '--c-muted', '--c-soft', '--s'].forEach(function (v) { var x = getComputedStyle(card).getPropertyValue(v); if (x) m.style.setProperty(v, x.trim()); });
    var bg = cs.backgroundColor, keep = m.getAttribute('style') || '';
    document.body.appendChild(m); m.classList.add('bt-sh-pt');
    if (!m.style.getPropertyValue('--c-card')) m.style.background = bg;
    open = { sh: sh, m: m, keep: keep };
    if (mob()) { back = document.createElement('div'); back.className = 'bt-sh-back'; back.style.cssText = 'position:fixed;inset:0;background:rgba(2,6,23,.45);z-index:2147483099'; back.addEventListener('click', close); document.body.appendChild(back); }
    place();
    var vars = m.getAttribute('style'); /* place() style'ni almashtiradi - o'zgaruvchilarni qayta qo'yamiz */
    ['--c-card', '--c-line', '--c-text', '--c-muted', '--c-soft', '--s'].forEach(function (v) { var x = getComputedStyle(card).getPropertyValue(v); if (x) m.style.setProperty(v, x.trim()); });
    if (!getComputedStyle(m).getPropertyValue('--c-card')) m.style.background = bg;
  }
  document.addEventListener('click', function (e) {
    if (open && !open.m.contains(e.target) && !(e.target.closest && e.target.closest('.bts-sb'))) { close(); return; }
    setTimeout(check, 0);
  });
  addEventListener('scroll', function () { if (open && !mob()) place(); }, { passive: true });
  addEventListener('resize', function () { if (open) { place(); var c = open.sh.closest('.bts-card') || open.sh; ['--c-card', '--c-line', '--c-text', '--c-muted', '--c-soft', '--s'].forEach(function (v) { var x = getComputedStyle(c).getPropertyValue(v); if (x) open.m.style.setProperty(v, x.trim()); }); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();

/* ===== Kabinet: tungi temada oq fonli qatlamlarni to'q qilish ===== */
(function () {
  'use strict';
  if (!/^\/cabinet(\/|$)/.test(location.pathname)) return;
  document.documentElement.classList.add('bt-cab');
  function white(el) { return lite(getComputedStyle(el)); }
  function lite(st) {
    if (/gradient\([^)]*(#fff|255, 255, 255)/i.test(st.backgroundImage)) return true;
    var c = st.backgroundColor, m = c.match(/-?\d*\.?\d+/g); if (!m || m.length < 3) return false;
    var k = /^color\(/.test(c) ? 255 : 1, a = m.length > 3 ? +m[3] : 1;
    return a > 0.5 && m[0] * k > 200 && m[1] * k > 200 && m[2] * k > 200;
  }
  function stack() {
    var out = [], seeds = document.querySelectorAll('.xa-link, .btr-prof, #my_servers');
    for (var i = 0; i < seeds.length; i++) {
      var r = seeds[i].getBoundingClientRect(); if (!r.width) continue;
      [[r.left + 3, r.top + 3], [r.left + r.width / 2, r.bottom + 6], [r.left + 2, r.top + r.height / 2]].forEach(function (pt) {
        if (pt[1] < 0 || pt[1] > innerHeight) return;
        (document.elementsFromPoint(pt[0], pt[1]) || []).forEach(function (el) { if (out.indexOf(el) < 0 && el !== document.body && el !== document.documentElement) out.push(el); });
      });
    }
    return out;
  }
  function fix() {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    if (dark) stack().forEach(function (el) {
      if (el.closest('.xa-link a, .btr-prof, .btr-qa, #my_servers tbody')) return;
      if (lite(getComputedStyle(el))) el.setAttribute('data-btw', '1');
      if (lite(getComputedStyle(el, '::before'))) el.setAttribute('data-btwb', '1');
      if (lite(getComputedStyle(el, '::after'))) el.setAttribute('data-btwa', '1');
    });
    if (location.hash === '#btdbg') dbg();
    var seeds = document.querySelectorAll('.xa-link, #my_servers, .btr-prof, .boost-cabinet-menu-panel, .tm-article-content');
    for (var i = 0; i < seeds.length; i++) {
      for (var el = seeds[i].parentElement; el && el !== document.body; el = el.parentElement) {
        if (dark) { if (!el.hasAttribute('data-btw') && white(el)) { el.setAttribute('data-btw', '1'); } }
        else if (el.hasAttribute('data-btw')) el.removeAttribute('data-btw');
      }
    }
  }
  function dbg() {
    var b = document.getElementById('btdbg') || document.body.appendChild(Object.assign(document.createElement('pre'), { id: 'btdbg' }));
    b.style.cssText = 'position:fixed;left:4px;right:4px;top:60px;z-index:2147483647;max-height:70vh;overflow:auto;background:#000;color:#0f0;font:10px/1.3 monospace;padding:6px;white-space:pre-wrap;border:1px solid #0f0';
    b.textContent = 'theme=' + document.documentElement.getAttribute('data-theme') + ' cls=' + document.documentElement.className.slice(0, 80) + '\n' + stack().slice(0, 18).map(function (el) {
      var st = getComputedStyle(el), sb = getComputedStyle(el, '::before');
      return el.tagName + '.' + String(el.className).slice(0, 50) + (el.id ? '#' + el.id : '') + ' bg=' + st.backgroundColor + ' img=' + st.backgroundImage.slice(0, 50) + ' bef=' + sb.backgroundColor + (el.hasAttribute('data-btw') ? ' [W]' : '');
    }).join('\n');
  }
  var n = 0, t = setInterval(function () { fix(); if (++n > 20) clearInterval(t); }, 500);
  window.addEventListener('scroll', function () { clearTimeout(fix.t); fix.t = setTimeout(fix, 200); }, { passive: true });
  new MutationObserver(function () { setTimeout(fix, 50); }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
})();

/* ===== TOP auksioni: tepadagi lenta + taklif oynasi. Ma'lumot: /xauth/auc.php ===== */
(function () {
  'use strict';
  var L = 'ru'; try { L = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {}
  var TX = {
    uz: { live: 'JONLI AUKSION', soon: 'AUKSION', ttl: 'TOP-{p} joy uchun auksion', sub: 'Serveringizni 1 kunga TOP\'ga chiqaring!', subS: 'Tez orada boshlanadi — tayyorlaning!', pl: ['🏆 1 kun TOP\'da', '➕ Taklif +2 daqiqa', '↩️ Pul qaytadi'], subW: 'Birinchi taklif 15 daqiqalik taymerni ishga tushiradi!', leftL: 'qoldi', soonL: 'boshlanishiga', waitL: 'taklifdan keyin', waitT: 'Taymer birinchi taklifdan keyin boshlanadi', now: 'Hozirgi narx', go: 'Qatnashish', more: '+{n} auksion',
          cur: 'Hozirgi narx', left: 'Tugashiga', starts: 'Boshlanishiga', lead: 'Yetakchi', you: 'siz', none: 'Hali taklif yo\'q — birinchi bo\'ling!', first: 'Birinchi taklif', step: 'Narxni oshirish', srv: 'Server manzili (IP:port)', pay: 'Balansdan yechiladi: {s} ₽', bid: 'Taklif berish', agree: 'Qoidalarga roziman', bal: 'Balansingiz', topup: 'To\'ldirish', login: 'Qatnashish uchun saytga kiring', loginB: 'Kirish',
          pick: 'Narxni tanlang', ag: 'Qoidalarga rozilikni belgilang', ok: 'Taklif qabul qilindi! Siz yetakchisiz.', done: 'Auksion tugadi', win: 'G\'olib', nowin: 'Taklif bo\'lmadi', close: 'Yopish', soonT: 'Auksion boshlanishini kuting — taklif berish shu yerda ochiladi.',
          r: ['⏱ Birinchi taklifdan keyin 15 daqiqa', '➕ Har taklif +2 daqiqa', '♾ Taklif bo\'lmasa auksion kutib turadi', '🏆 G\'olib 1 kun TOP\'da', '↩️ Yutqazsangiz pul qaytadi'],
          e: { ban: 'Akkauntingiz yoki serveringiz auksionda bloklangan. Savol bo\'lsa, adminga yozing', auth: 'Avval saytga kiring', csrf: 'Sahifani yangilang', srv: 'Server manzilini IP:port ko\'rinishida yozing', srv404: 'Bu server boost-top\'da topilmadi', closed: 'Auksion yopilgan', step: 'Narx o\'zgardi, qayta tanlang', srvbusy: 'Bu server boshqa auksionda yetakchi', money: 'Balans yetarli emas', err: 'Xatolik, qayta urinib ko\'ring' } },
    ru: { live: 'ЖИВОЙ АУКЦИОН', soon: 'АУКЦИОН', ttl: 'Аукцион на ТОП-{p}', sub: 'Выведите свой сервер в ТОП на 1 день!', subS: 'Скоро старт — приготовьтесь!', pl: ['🏆 1 день в ТОП', '➕ Ставка +2 мин', '↩️ Возврат денег'], subW: 'Первая ставка запускает 15-минутный таймер!', leftL: 'осталось', soonL: 'до начала', waitL: 'после ставки', waitT: 'Таймер стартует после первой ставки', now: 'Текущая ставка', go: 'Участвовать', more: '+{n} аукц.',
          cur: 'Текущая ставка', left: 'До конца', starts: 'До начала', lead: 'Лидер', you: 'вы', none: 'Ставок пока нет — будьте первым!', first: 'Первая ставка', step: 'Поднять ставку', srv: 'Адрес сервера (IP:порт)', pay: 'С баланса будет списано: {s} ₽', bid: 'Сделать ставку', agree: 'Согласен с правилами', bal: 'Ваш баланс', topup: 'Пополнить', login: 'Войдите, чтобы участвовать', loginB: 'Войти',
          pick: 'Выберите сумму', ag: 'Отметьте согласие с правилами', ok: 'Ставка принята! Вы лидер.', done: 'Аукцион завершён', win: 'Победитель', nowin: 'Ставок не было', close: 'Закрыть', soonT: 'Дождитесь начала аукциона — ставки откроются здесь.',
          r: ['⏱ 15 минут после первой ставки', '➕ Каждая ставка +2 минуты', '♾ Без ставок аукцион ждёт', '🏆 Победитель 1 день в ТОП', '↩️ Перебили — деньги вернутся'],
          e: { ban: 'Ваш аккаунт или сервер заблокирован в аукционе. По вопросам пишите администратору', auth: 'Сначала войдите на сайт', csrf: 'Обновите страницу', srv: 'Укажите адрес сервера в виде IP:порт', srv404: 'Сервер не найден на boost-top', closed: 'Аукцион закрыт', step: 'Ставка изменилась, выберите заново', srvbusy: 'Этот сервер лидирует в другом аукционе', money: 'Недостаточно средств на балансе', err: 'Ошибка, попробуйте ещё раз' } },
    en: { live: 'LIVE AUCTION', soon: 'AUCTION', ttl: 'TOP-{p} place auction', sub: 'Put your server in the TOP for 1 day!', subS: 'Starting soon — get ready!', pl: ['🏆 1 day in TOP', '➕ Bid +2 min', '↩️ Money back'], subW: 'The first bid starts the 15-minute timer!', leftL: 'left', soonL: 'to start', waitL: 'after bid', waitT: 'The timer starts after the first bid', now: 'Current bid', go: 'Join', more: '+{n} more',
          cur: 'Current bid', left: 'Ends in', starts: 'Starts in', lead: 'Leader', you: 'you', none: 'No bids yet — be the first!', first: 'First bid', step: 'Raise bid', srv: 'Server address (IP:port)', pay: 'Will be charged: {s} ₽', bid: 'Place bid', agree: 'I accept the rules', bal: 'Your balance', topup: 'Top up', login: 'Log in to take part', loginB: 'Log in',
          pick: 'Choose an amount', ag: 'Accept the rules', ok: 'Bid accepted! You are leading.', done: 'Auction ended', win: 'Winner', nowin: 'No bids', close: 'Close', soonT: 'Wait for the auction to start — bidding opens here.',
          r: ['⏱ 15 minutes after the first bid', '➕ Every bid +2 minutes', '♾ No bids — the auction waits', '🏆 Winner gets 1 day in TOP', '↩️ Outbid — money returns'],
          e: { ban: 'Your account or server is blocked from the auction. Contact the admin with questions', auth: 'Log in first', csrf: 'Reload the page', srv: 'Enter the server address as IP:port', srv404: 'Server not found on boost-top', closed: 'Auction closed', step: 'Price changed, choose again', srvbusy: 'This server leads another auction', money: 'Not enough balance', err: 'Error, try again' } }
  }[L] || null;
  if (!TX) return;
  var API = '/xauth/auc.php';
  var GAVEL = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.3 2.3a1 1 0 0 1 1.4 0l4.9 4.9a1 1 0 0 1 0 1.4l-1.4 1.4a1 1 0 0 1-1.3.1l-.1.1-2.8 2.8 6.4 6.4a1.5 1.5 0 0 1-2.1 2.1l-6.4-6.4-2.8 2.8.1.1a1 1 0 0 1-.1 1.3l-1.4 1.4a1 1 0 0 1-1.4 0l-4.9-4.9a1 1 0 0 1 0-1.4l1.4-1.4a1 1 0 0 1 1.3-.1l.1-.1 7-7-.1-.1a1 1 0 0 1 .1-1.3zM3 21h8v2H3z"/></svg>';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function two(n) { return (n < 10 ? '0' : '') + n; }
  function fmt(s) { s = Math.max(0, Math.floor(s)); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; return (h ? h + ':' : '') + two(m) + ':' + two(x); }
  function box(s) { s = Math.max(0, Math.floor(s)); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; return (h ? '<i>' + h + '</i><em>:</em>' : '') + '<i>' + two(m) + '</i><em>:</em><i>' + two(x) + '</i>'; }
  function money(n) { n = +n || 0; return (n % 1 ? n.toFixed(2) : String(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }

  var D = null, got = 0, rb = null, md = null, cur = 0, pick = null, busy = false, note = '', noteOk = false;
  function el(a) { if (a.wait && a.st === 'live') return a.dur || 900; var l = (a.st === 'soon' ? a.start_in : a.left) - (Date.now() / 1000 - got); return Math.max(0, l); }
  function pct(a) { var l = el(a); return a.st === 'live' && !a.wait ? Math.max(0, Math.min(100, l / Math.max(a.dur || 900, l) * 100)) : 100; }
  function active() { return D ? D.list.filter(function (a) { return a.st !== 'done' && (a.wait && a.st === 'live' || el(a) > 0); }) : []; }
  function byId(id) { return D && D.list.filter(function (a) { return a.id === id; })[0]; }

  /* --- lenta --- */
  function paintRb() {
    var ls = active(), a = ls.filter(function (x) { return x.st === 'live'; })[0] || ls[0];
    if (!a) { if (rb) { rb.remove(); rb = null; document.documentElement.classList.remove('bt-auc-on'); } return; }
    if (!rb) {
      rb = document.createElement('a'); rb.className = 'bt-auc-rb'; rb.href = '#auksion'; rb.setAttribute('role', 'status');
      rb.addEventListener('click', function (e) { e.preventDefault(); openMd(+rb.getAttribute('data-id')); });
      document.body.insertBefore(rb, document.body.firstChild); document.documentElement.classList.add('bt-auc-on');
    }
    var live = a.st === 'live', l = el(a), wt = live && a.wait;
    rb.setAttribute('data-id', a.id);
    rb.classList.toggle('soon', !live); rb.classList.toggle('hot', live && !wt && l < 120); rb.classList.toggle('fire', live && !wt && l < 60);
    var rf = live && !wt ? pct(a) / 100 : a.st === 'soon' ? Math.max(0, Math.min(1, 1 - l / 7200)) : 1, rc = 2 * Math.PI * 21;
    rb.innerHTML = (live && !wt && l < 60 ? '<span class="bt-auc-flame" aria-hidden="true"><i></i><i></i><i></i></span>' : '') + '<span class="bt-auc-in">' +
      '<span class="bt-auc-ic bt-auc-icr"><svg class="bt-auc-rg" viewBox="0 0 48 48" aria-hidden="true"><circle class="t" cx="24" cy="24" r="21"/><circle class="p" cx="24" cy="24" r="21" stroke-dasharray="' + rc.toFixed(1) + '" stroke-dashoffset="' + (rc * (1 - rf)).toFixed(1) + '"/></svg>' + GAVEL + '</span>' +
      '<span class="bt-auc-tx"><span class="bt-auc-live">' + (live ? '<b class="bt-auc-dot"></b>' : '') + esc(live ? TX.live : TX.soon) + (a.test ? ' · TEST' : '') + '</span>' +
        '<b class="bt-auc-ttl">' + esc(TX.ttl.replace('{p}', a.pos)) + '</b><small>' + esc(wt ? TX.subW : live ? TX.sub : TX.subS) + '</small></span>' +
      '<span class="bt-auc-mid">' + (a.n ? ['<span class="bt-auc-pill ld">' + (a.lmap ? '<span class="bt-auc-lm" style="background-image:url(/media/maps/cs16/' + encodeURIComponent(a.lmap) + '.jpg)"></span>' : '👑 ') + esc(TX.lead) + ': <b>' + esc(a.leader) + '</b></span>', TX.pl[0]] : TX.pl).map(function (r, i) {
          return r.charAt(0) === '<' ? r : '<span class="bt-auc-pill p' + i + '">' + esc(r) + '</span>'; }).join('') + '</span>' +
      '<span class="bt-auc-tmw' + (wt ? ' wt' : '') + '"><span class="bt-auc-tm">' + box(l) + '</span><small>' + esc(wt ? TX.waitL : live ? TX.leftL : TX.soonL) + '</small></span>' +
      '<span class="bt-auc-pr"><small>' + esc(TX.now) + '</small><b>' + money(a.n ? a.sum : a.min) + ' ₽</b></span>' +
      (ls.length > 1 ? '<em class="bt-auc-more">' + esc(TX.more.replace('{n}', ls.length - 1)) + '</em>' : '') +
      '<span class="bt-auc-go"><span>⚡ ' + esc(TX.go) + '</span></span></span>' +
      (live && !wt ? '<span class="bt-auc-bar"><i style="width:' + pct(a).toFixed(2) + '%"></i></span>' : '');
    /* sig'magan belgilarni yashirish (kesilib qolmasin) */
    var mid = rb.querySelector('.bt-auc-mid');
    if (mid) { var ps = [].slice.call(mid.children); for (var k = ps.length - 1; k >= 0 && mid.scrollWidth > mid.clientWidth + 1; k--) { if (!ps[k].classList.contains('ld') || k === 0) ps[k].style.display = 'none'; } }
  }

  /* --- to'liq auksion bo'limi (#auksion): jonli auksion + takliflar lentasi + 30 kunlik tarix --- */
  var PG = {
    uz: { back: 'Orqaga', h1: 'TOP auksioni', lead: 'TOP joy bo\'shaganda u auksionga qo\'yiladi. Eng katta narx bergan server joyni 1 kunga oladi. Hammasi ochiq: kim qancha taklif bergani shu yerda ko\'rinadi.',
          st: ['O\'tgan auksionlar', 'Sotilgan joylar', 'Jami summa', 'O\'rtacha narx', 'Eng yuqori narx', 'Takliflar', 'Qatnashchilar'], d30: 'oxirgi 30 kun',
          feed: 'Takliflar lentasi', feedE: 'Hali taklif yo\'q', hist: 'Auksionlar tarixi', histS: 'Oxirgi 30 kun — har bir auksion va undagi barcha takliflar', histE: 'Hali tugagan auksion yo\'q',
          none: 'Hozir faol auksion yo\'q', noneT: 'TOP joy bo\'shaganda auksion shu yerda boshlanadi va saytning tepasida lenta chiqadi.', svc: 'Xizmatlarga o\'tish',
          bLead: 'Hozir TOP-{p} auksionida yetakchi', bWin: 'TOP-{p} auksioni g\'olibi · {s} ₽', bN: 'jami {n} marta yutgan', eye: '{n} kishi hozir kuzatyapti', eye1: 'Siz kuzatyapsiz', sbBid: '⚡ Taklif', sbTop: 'Kartaga', podT: 'TOP joylar', podS: 'Kim qaysi pog\'onada va qachongacha', celT: 'Auksion tugadi!', celW: 'G\'olib', celMe: '🎉 Tabriklaymiz, siz yutdingiz!', celD: '{d} kun TOP-{p} joyida', celN: '{n} ta taklif', celOk: 'Zo\'r!', pcT: 'Narx qanday ko\'tarildi', share: '📤 Ulashish', shT: 'Auksionni ulashish', shLead: 'Mening serverim TOP-{p} auksionida yetakchi!', shLive: 'TOP-{p} joy uchun auksion ketmoqda!', shSoon: 'TOP-{p} auksioni tez orada boshlanadi!', shWon: 'Serverim TOP-{p} auksionida g\'olib bo\'ldi!', shCur: 'Hozirgi narx', shJoin: 'Qatnashing:', shDl: 'Rasmni yuklab olish', shCopy: 'Havolani nusxalash', shCopied: 'Nusxalandi', shNative: 'Telefon orqali ulashish', shClose: 'Yopish', gT: 'Vaqt chizig\'i', gNow: 'hozir', gFree: 'bo\'sh — auksion admin tomonidan boshlanadi', gAuc: 'auksion', rem: '🔔 Eslatib qo\'y', remOn: '✅ Eslatma yoqilgan', remOff: 'bekor qilish', remT: 'Boshlanishidan 10 daqiqa oldin Telegram\'ga xabar keladi', remNoTg: 'Eslatma faqat Telegram orqali kirgan akkauntlarga yuboriladi', remLogin: 'Eslatma olish uchun saytga kiring', remErr: 'Eslatmani yoqib bo\'lmadi', my: 'Mening takliflarim', myS: 'Faqat sizga ko\'rinadi: har bir auksion, takliflar va pul hisobi', myE: 'Siz hali auksionda qatnashmagansiz', myT: ['Auksionlar', 'Takliflar', 'Yutganlar', 'Sarflangan', 'Qaytarilgan', 'Hozir band'], mySt: { lead: '👑 Yetakchisiz', outbid: '⚠️ Oshirib ketishdi', won: '🏆 Yutdingiz', lost: 'Yutqazdingiz', cancel: 'Bekor qilindi' }, myMax: 'Eng katta taklifingiz', myKept: 'Yechildi', myBack: 'Qaytdi', myCols: ['Vaqt', 'Server', 'Taklif', 'Yechildi', 'Holat'], myR: ['hisobda', 'qaytarildi', 'keyingi taklifga qo\'shildi'], myAll: 'Hammasini ko\'rish', myCab: 'Auksion: mening takliflarim', cal: 'TOP joylar kalendari', calS: 'Qaysi joy qachon bo\'shaydi — auksion muddat tugashidan 2 soat oldin o\'zi e\'lon qilinadi', free: 'Bo\'sh joy', frees: 'Bo\'shaydi', freeNow: 'Hozir bo\'sh', aucAt: 'Auksion', aucLive: 'Auksion ketmoqda', d: 'kun', h: 'soat', m: 'daq', pl: 'o\'yinchi', fame: 'Shon-sharaf zali', fameS: 'Barcha vaqtlar bo\'yicha', fSrv: 'Eng ko\'p yutgan serverlar', fUsr: 'Eng faol qatnashchilar', rec: 'Rekord narx', hot: 'Eng qizg\'in auksion', wins: 'g\'alaba', famE: 'Hali g\'oliblar yo\'q — birinchi bo\'ling!', snd: 'Ovoz', online: 'onlayn', offline: 'oflayn',
          cols: ['Vaqt', 'Server', 'Kim', 'Narx', ''], win: 'G\'olib', outbid: 'oshirildi', nowin: 'Taklif bo\'lmadi', bids: 'taklif', you: 'siz', given: 'TOP berildi', wait: 'TOP berilmoqda' },
    ru: { back: 'Назад', h1: 'Аукцион ТОП', lead: 'Когда ТОП-место освобождается, оно выставляется на аукцион. Сервер с самой высокой ставкой получает место на 1 день. Всё открыто: кто и сколько поставил — видно здесь.',
          st: ['Прошло аукционов', 'Продано мест', 'Общая сумма', 'Средняя цена', 'Максимальная цена', 'Ставок', 'Участников'], d30: 'за 30 дней',
          feed: 'Лента ставок', feedE: 'Ставок пока нет', hist: 'История аукционов', histS: 'Последние 30 дней — каждый аукцион и все ставки в нём', histE: 'Завершённых аукционов пока нет',
          none: 'Сейчас нет активного аукциона', noneT: 'Когда ТОП-место освободится, аукцион начнётся здесь, а вверху сайта появится лента.', svc: 'К услугам',
          bLead: 'Сейчас лидирует в аукционе ТОП-{p}', bWin: 'Победитель аукциона ТОП-{p} · {s} ₽', bN: 'всего побед: {n}', eye: 'сейчас смотрят: {n}', eye1: 'Вы смотрите', sbBid: '⚡ Ставка', sbTop: 'К карточке', podT: 'ТОП-места', podS: 'Кто на какой ступени и до когда', celT: 'Аукцион завершён!', celW: 'Победитель', celMe: '🎉 Поздравляем, вы победили!', celD: '{d} дн. на месте ТОП-{p}', celN: 'ставок: {n}', celOk: 'Отлично!', pcT: 'Как росла цена', share: '📤 Поделиться', shT: 'Поделиться аукционом', shLead: 'Мой сервер лидирует в аукционе ТОП-{p}!', shLive: 'Идёт аукцион за место ТОП-{p}!', shSoon: 'Скоро аукцион за ТОП-{p}!', shWon: 'Мой сервер выиграл аукцион ТОП-{p}!', shCur: 'Текущая ставка', shJoin: 'Участвуйте:', shDl: 'Скачать картинку', shCopy: 'Скопировать ссылку', shCopied: 'Скопировано', shNative: 'Поделиться с телефона', shClose: 'Закрыть', gT: 'Шкала времени', gNow: 'сейчас', gFree: 'свободно — аукцион запускает админ', gAuc: 'аукцион', rem: '🔔 Напомнить', remOn: '✅ Напоминание включено', remOff: 'отменить', remT: 'За 10 минут до начала придёт сообщение в Telegram', remNoTg: 'Напоминания приходят только аккаунтам, вошедшим через Telegram', remLogin: 'Войдите, чтобы получить напоминание', remErr: 'Не удалось включить напоминание', my: 'Мои ставки', myS: 'Видно только вам: каждый аукцион, ставки и деньги', myE: 'Вы ещё не участвовали в аукционах', myT: ['Аукционов', 'Ставок', 'Побед', 'Потрачено', 'Возвращено', 'Сейчас удержано'], mySt: { lead: '👑 Вы лидер', outbid: '⚠️ Вас перебили', won: '🏆 Вы победили', lost: 'Не выиграли', cancel: 'Отменён' }, myMax: 'Ваша макс. ставка', myKept: 'Списано', myBack: 'Возвращено', myCols: ['Время', 'Сервер', 'Ставка', 'Списано', 'Статус'], myR: ['на счету', 'возвращено', 'добавлено к следующей ставке'], myAll: 'Смотреть все', myCab: 'Аукцион: мои ставки', cal: 'Календарь ТОП-мест', calS: 'Когда освобождается каждое место — аукцион объявляется сам за 2 часа до окончания срока', free: 'Свободное место', frees: 'Освободится', freeNow: 'Свободно сейчас', aucAt: 'Аукцион', aucLive: 'Идёт аукцион', d: 'д', h: 'ч', m: 'мин', pl: 'игроков', fame: 'Зал славы', fameS: 'За всё время', fSrv: 'Чаще всех побеждали', fUsr: 'Самые активные участники', rec: 'Рекордная цена', hot: 'Самый жаркий аукцион', wins: 'побед', famE: 'Победителей пока нет — станьте первым!', snd: 'Звук', online: 'онлайн', offline: 'офлайн',
          cols: ['Время', 'Сервер', 'Кто', 'Ставка', ''], win: 'Победитель', outbid: 'перебита', nowin: 'Ставок не было', bids: 'ставок', you: 'вы', given: 'ТОП выдан', wait: 'ТОП выдаётся' },
    en: { back: 'Back', h1: 'TOP auction', lead: 'When a TOP place frees up, it goes to auction. The server with the highest bid gets the place for 1 day. Everything is public: who bid how much is shown here.',
          st: ['Auctions held', 'Places sold', 'Total', 'Average price', 'Highest price', 'Bids', 'Bidders'], d30: 'last 30 days',
          feed: 'Bid feed', feedE: 'No bids yet', hist: 'Auction history', histS: 'Last 30 days — every auction and all its bids', histE: 'No finished auctions yet',
          none: 'No active auction right now', noneT: 'When a TOP place frees up, the auction starts here and a ribbon appears at the top of the site.', svc: 'Go to services',
          bLead: 'Leading the TOP-{p} auction now', bWin: 'TOP-{p} auction winner · {s} ₽', bN: '{n} wins total', eye: '{n} watching now', eye1: 'You are watching', sbBid: '⚡ Bid', sbTop: 'To card', podT: 'TOP places', podS: 'Who holds which step and until when', celT: 'Auction finished!', celW: 'Winner', celMe: '🎉 Congratulations, you won!', celD: '{d} day(s) in TOP-{p}', celN: '{n} bids', celOk: 'Great!', pcT: 'How the price rose', share: '📤 Share', shT: 'Share the auction', shLead: 'My server leads the TOP-{p} auction!', shLive: 'The TOP-{p} place auction is live!', shSoon: 'The TOP-{p} auction starts soon!', shWon: 'My server won the TOP-{p} auction!', shCur: 'Current bid', shJoin: 'Join in:', shDl: 'Download image', shCopy: 'Copy link', shCopied: 'Copied', shNative: 'Share from phone', shClose: 'Close', gT: 'Timeline', gNow: 'now', gFree: 'free — the admin starts the auction', gAuc: 'auction', rem: '🔔 Remind me', remOn: '✅ Reminder on', remOff: 'cancel', remT: 'A Telegram message arrives 10 minutes before the start', remNoTg: 'Reminders are sent only to accounts signed in with Telegram', remLogin: 'Sign in to get a reminder', remErr: 'Could not turn on the reminder', my: 'My bids', myS: 'Only you can see this: every auction, bids and money', myE: 'You have not joined any auction yet', myT: ['Auctions', 'Bids', 'Wins', 'Spent', 'Refunded', 'Held now'], mySt: { lead: '👑 You lead', outbid: '⚠️ Outbid', won: '🏆 You won', lost: 'Lost', cancel: 'Cancelled' }, myMax: 'Your top bid', myKept: 'Charged', myBack: 'Refunded', myCols: ['Time', 'Server', 'Bid', 'Charged', 'Status'], myR: ['held', 'refunded', 'added to next bid'], myAll: 'See all', myCab: 'Auction: my bids', cal: 'TOP places calendar', calS: 'When each place frees up — an auction is announced automatically 2 hours before it expires', free: 'Free place', frees: 'Frees up', freeNow: 'Free now', aucAt: 'Auction', aucLive: 'Auction live', d: 'd', h: 'h', m: 'min', pl: 'players', fame: 'Hall of fame', fameS: 'All time', fSrv: 'Most wins', fUsr: 'Most active bidders', rec: 'Record price', hot: 'Hottest auction', wins: 'wins', famE: 'No winners yet — be the first!', snd: 'Sound', online: 'online', offline: 'offline',
          cols: ['Time', 'Server', 'Who', 'Bid', ''], win: 'Winner', outbid: 'outbid', nowin: 'No bids', bids: 'bids', you: 'you', given: 'TOP given', wait: 'TOP pending' }
  }[L] || null;
  var H = null, pg = null, hidden = [], viaClick = false, openRows = {};
  function dts(t) { var d = new Date(t * 1000); return two(d.getDate()) + '.' + two(d.getMonth() + 1) + '.' + d.getFullYear() + ' ' + two(d.getHours()) + ':' + two(d.getMinutes()); }
  function tms(t) { var d = new Date(t * 1000); return two(d.getHours()) + ':' + two(d.getMinutes()) + ':' + two(d.getSeconds()); }
  function onPage() { return location.hash === '#auksion' || location.hash === '#auksion-my'; }
  function openMd(id) { cur = id || cur; if (!onPage()) { viaClick = true; location.hash = 'auksion'; } else enterPage(); }
  function enterPage() {
    if (!pg) {
      pg = document.createElement('section'); pg.id = 'bt-aucp'; pg.className = 'bt-aucp';
      pg.innerHTML = '<div class="bt-aucp-top"><div class="bt-aucp-tb"><a href="#" class="bt-aucp-back">← ' + esc(PG.back) + '</a><button type="button" class="bt-aucp-snd"></button></div><h1>' + GAVEL + esc(PG.h1) + '</h1><p>' + esc(PG.lead) + '</p></div>' +
        '<div class="bt-aucp-stats"></div><div class="bt-aucp-tabs"></div>' +
        '<div class="bt-aucp-grid"><div class="bt-aucp-card"></div><aside class="bt-aucp-feed"><h3>' + esc(PG.feed) + '</h3><div class="bt-aucp-pc" hidden></div><ol></ol></aside></div>' +
        '<div class="bt-aucp-my" id="bt-aucp-my" hidden><div class="bt-aucp-hh"><h2>👤 ' + esc(PG.my) + '</h2><p>' + esc(PG.myS) + '</p></div><div class="bt-aucp-myt"></div><div class="bt-aucp-myl"></div></div>' +
        '<div class="bt-aucp-hh"><h2>📅 ' + esc(PG.cal) + '</h2><p>' + esc(PG.calS) + '</p></div><div class="bt-aucp-cal"></div>' +
        '<div class="bt-aucp-hh"><h2>🏆 ' + esc(PG.fame) + '</h2><p>' + esc(PG.fameS) + '</p></div><div class="bt-aucp-fame"></div>' +
        '<div class="bt-aucp-hh"><h2>' + esc(PG.hist) + '</h2><p>' + esc(PG.histS) + '</p></div><div class="bt-aucp-hist"></div>';
      pg.querySelector('.bt-aucp-snd').addEventListener('click', function () { setSnd(!sndOn()); sndBtn(); if (sndOn()) beep(1); });
      sndBtn();
      pg.querySelector('.bt-aucp-back').addEventListener('click', function (e) { e.preventDefault(); if (viaClick) history.back(); else { history.replaceState(null, '', location.pathname + location.search); leavePage(); } });
      pg.addEventListener('click', function (e) {
        var sh = e.target.closest('[data-sh]'); if (sh && MY) { e.preventDefault(); var ma = MY.list.filter(function (q) { return q.id === +sh.getAttribute('data-sh'); })[0]; if (ma) { var wb = ma.bids.filter(function (q) { return q.r === 0; })[0] || ma.bids[0]; share({ pos: ma.pos, kind: ma.st, sum: ma.cur, name: wb ? wb.name : '', srv: wb ? wb.srv : '', map: (H && H.cards && wb && H.cards[wb.srv] || {}).map || '' }); } return; }
        var t = e.target.closest('[data-tab]'); if (t) { e.preventDefault(); if (t.classList.contains('bt-aucp-sb')) window.scrollTo({ top: 0, behavior: 'smooth' }); cur = +t.getAttribute('data-tab'); pick = null; note = ''; build(); feed(); tabs(); }
        var r = e.target.closest('.bt-aucp-row > summary'); if (r) { var id = r.parentNode.getAttribute('data-id'), mid = r.parentNode.getAttribute('data-my'); setTimeout(function () { if (mid) myOpen[mid] = r.parentNode.open; else openRows[id] = r.parentNode.open; }, 0); }
      });
      md = pg.querySelector('.bt-aucp-card');
    }
    var box0 = document.querySelector('.tm-container'), head = box0 && box0.querySelector('.boost-sticky-header');
    if (!pg.parentNode) {
      if (box0) {   /* sahifaning qolgan qismlari vaqtincha yashiriladi (inline !important - sayt CSS'i ustun kelmasin) */
        [].forEach.call(box0.children, function (c) { if (c !== head && c !== pg && !(c.classList.contains('tm-main') && c.querySelector('.tm-footer'))) { hidden.push([c, c.style.getPropertyValue('display'), c.style.getPropertyPriority('display')]); c.style.setProperty('display', 'none', 'important'); } });
        box0.insertBefore(pg, head ? head.nextSibling : box0.firstChild);
      }
      else document.body.insertBefore(pg, rb ? rb.nextSibling : document.body.firstChild);
    }
    document.documentElement.classList.add('bt-aucp-on'); window.scrollTo(0, 0);
    if (!cur) { var a0 = active()[0]; if (a0) cur = a0.id; }
    build(); tabs(); load(); loadH(); bgStart(); sbInit();
  }
  function leavePage() {
    if (pg && pg.parentNode) pg.parentNode.removeChild(pg);
    if (sbar) { sbar.remove(); sbar = null; } if (sbIO) { sbIO.disconnect(); sbIO = null; } cardVis = true; document.documentElement.classList.remove('bt-auc-sbon', 'bt-auc-f10'); if (edge) { edge.remove(); edge = null; }
    hidden.forEach(function (h) { if (h[1]) h[0].style.setProperty('display', h[1], h[2]); else h[0].style.removeProperty('display'); }); hidden = [];
    document.documentElement.classList.remove('bt-aucp-on'); viaClick = false;
  }
  function closeMd() { if (viaClick) history.back(); else leavePage(); }
  function tabs() {
    if (!pg) return; var ls = active(), t = pg.querySelector('.bt-aucp-tabs');
    t.innerHTML = ls.length > 1 ? ls.map(function (a) { return '<button type="button" data-tab="' + a.id + '"' + (a.id === cur ? ' class="on"' : '') + '>TOP-' + a.pos + (a.st === 'soon' ? ' · ⏳' : a.wait ? '' : ' · ' + money(a.sum) + ' ₽') + '</button>'; }).join('') : '';
  }
  function stats() {
    if (!pg || !H) return; var s = H.stats;
    var v = [s.auctions, s.sold, money(s.total) + ' ₽', money(s.avg) + ' ₽', money(s.max) + ' ₽', s.bids, s.users];
    pg.querySelector('.bt-aucp-stats').innerHTML = v.map(function (x, i) { return '<div class="bt-aucp-st s' + i + '"><b>' + x + '</b><span>' + esc(PG.st[i]) + '</span><small>' + esc(PG.d30) + '</small></div>'; }).join('');
  }
  function hById(id) { return H && H.list.filter(function (a) { return a.id === id; })[0]; }
  function feed() {
    if (!pg) return; var ol = pg.querySelector('.bt-aucp-feed ol'), a = hById(cur);
    var bs = a ? a.bids.slice().reverse() : [], last = bs.length - 1, seen = feed.seen || {}, first = feed.aid !== cur, nearEnd = ol.scrollHeight - ol.scrollTop - ol.clientHeight < 40;
    feed.aid = cur; feed.seen = {};
    ol.innerHTML = bs.length ? bs.map(function (b, k) {
      var c = (H.cards || {})[b.srv] || {}, i = last - k, key = b.t + ':' + b.sum; feed.seen[key] = 1;
      return '<li class="bt-aucp-li' + (i === 0 ? ' lt' : '') + (b.me ? ' lme' : '') + (!first && !seen[key] ? ' nw' : '') + '"><a class="bt-aucp-map" href="/servers/' + esc(b.srv) + '/info/" target="_blank" rel="noopener" style="background-image:url(/media/maps/cs16/' + encodeURIComponent(c.map || 'noimage') + '.jpg),url(/media/maps/cs16/noimage.png)">' + (i === 0 ? '<i>👑</i>' : '') + (c.map ? '<em>' + esc(c.map) + '</em>' : '') + '</a>' +
        '<span class="bt-aucp-fn"><b>' + (c.flag ? '<img src="/media/flags/' + esc(c.flag) + '.gif" alt=""> ' : '') + esc(b.name || b.srv) + '</b><small>' + esc(b.srv) + ' · ' + esc(b.who) + (b.me ? ' (' + esc(PG.you) + ')' : '') + '</small>' +
        (c.pl != null ? '<span class="bt-aucp-onl' + (c.on ? '' : ' off') + '"><i></i>' + (c.on ? c.pl + ' ' + esc(PG.pl) : esc(PG.offline)) + '</span>' : '') + '</span><span class="bt-aucp-fs"><b>' + money(b.sum) + ' ₽</b><small>' + tms(b.t) + '</small></span></li>';
    }).join('') : '<li class="bt-aucp-li le">' + esc(PG.feedE) + '</li>';
    if (first || nearEnd) ol.scrollTop = ol.scrollHeight;
    pchart(pg.querySelector('.bt-aucp-pc'), bs, a);
  }
  /* --- narx grafigi (takliflar vaqt bo'yicha) --- */
  function pchart(box0, bs, a) {
    if (!box0) return; if (!a || bs.length < 2) { box0.hidden = true; box0.innerHTML = ''; return; }
    var W = 320, Hh = 120, pl = 6, pr = 6, pt = 18, pb = 18, t0 = bs[0].t, t1 = Math.max(bs[bs.length - 1].t, t0 + 1);
    var lo = Math.min(a.min || bs[0].sum, bs[0].sum), hi = bs[bs.length - 1].sum, sp = Math.max(1, hi - lo);
    var X = function (t) { return pl + (t - t0) / (t1 - t0) * (W - pl - pr); }, Y = function (v) { return pt + (1 - (v - lo) / sp) * (Hh - pt - pb); };
    var d = '', pts = '';
    bs.forEach(function (b, i) { var x = X(b.t).toFixed(1), y = Y(b.sum).toFixed(1); d += (i ? ' H' + x + ' V' + y : 'M' + x + ' ' + y); pts += '<circle cx="' + x + '" cy="' + y + '" r="' + (i === bs.length - 1 ? 5 : 3.2) + '"' + (i === bs.length - 1 ? ' class="l"' : '') + '><title>' + money(b.sum) + ' ₽ · ' + tms(b.t) + '</title></circle>'; });
    var last = bs[bs.length - 1], area = d + ' V' + (Hh - pb) + ' H' + X(t0).toFixed(1) + ' Z';
    box0.hidden = false;
    box0.innerHTML = '<div class="bt-aucp-pch"><span>📈 ' + esc(PG.pcT) + '</span><b>' + money(lo) + ' → ' + money(hi) + ' ₽</b></div>' +
      '<svg viewBox="0 0 ' + W + ' ' + Hh + '" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="btAucPc" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f97316" stop-opacity=".35"/><stop offset="1" stop-color="#f97316" stop-opacity="0"/></linearGradient></defs>' +
      '<line class="g" x1="0" x2="' + W + '" y1="' + Y(hi).toFixed(1) + '" y2="' + Y(hi).toFixed(1) + '"/><line class="g" x1="0" x2="' + W + '" y1="' + Y(lo).toFixed(1) + '" y2="' + Y(lo).toFixed(1) + '"/>' +
      '<path class="a" d="' + area + '"/><path class="s" d="' + d + '"/>' + pts + '</svg>' +
      '<div class="bt-aucp-pcx"><span>' + tms(t0) + '</span><span>' + bs.length + ' ' + esc(PG.bids) + '</span><span>' + tms(last.t) + '</span></div>';
  }
  /* --- g'olib bayrami: konfetti + katta karta --- */
  var celEl = null;
  function celSeen(id) { try { return (JSON.parse(localStorage.getItem('bt_auc_cel') || '[]')).indexOf(id) >= 0; } catch (e) { return false; } }
  function celMark(id) { try { var l = JSON.parse(localStorage.getItem('bt_auc_cel') || '[]'); l.push(id); localStorage.setItem('bt_auc_cel', JSON.stringify(l.slice(-30))); } catch (e) {} }
  function celebrate(a) {
    if (!a || !a.n || celSeen(a.id)) return; celMark(a.id);
    if (celEl) celEl.remove();
    celEl = document.createElement('div'); celEl.className = 'bt-auc-cel' + (a.me ? ' me' : ''); celEl.setAttribute('role', 'dialog'); celEl.setAttribute('aria-modal', 'true');
    celEl.innerHTML = '<canvas></canvas><div class="bt-auc-celc"><div class="bt-auc-celt">' + esc(a.test ? 'TEST · ' : '') + esc(PG.celT) + '</div><div class="bt-auc-celcup">🏆</div>' +
      '<div class="bt-auc-celp">TOP-' + a.pos + '</div><small>' + esc(a.me ? PG.celMe : PG.celW) + '</small><b class="bt-auc-celn">' + esc(a.leader) + '</b><em>' + esc(a.lsrv) + '</em>' +
      '<div class="bt-auc-cels"><span>' + money(a.sum) + ' ₽</span><span>' + esc(PG.celN.replace('{n}', a.n)) + '</span><span>' + esc(PG.celD.replace('{d}', D.days || 1).replace('{p}', a.pos)) + '</span></div>' +
      '<div class="bt-auc-celb">' + (a.me ? '<button type="button" class="sh">' + esc(PG.share) + '</button>' : '') + '<button type="button" class="ok">' + esc(PG.celOk) + '</button></div></div>';
    document.body.appendChild(celEl);
    var close = function () { if (celEl) { celEl.classList.add('out'); var e0 = celEl; celEl = null; setTimeout(function () { e0.remove(); }, 350); } };
    celEl.addEventListener('click', function (e) { if (e.target.closest('.ok') || e.target === celEl) close(); else if (e.target.closest('.sh')) { close(); share({ pos: a.pos, kind: 'won', sum: a.sum, name: a.leader, srv: a.lsrv, map: ((H && H.cards || {})[a.lsrv] || {}).map || '' }); } });
    document.addEventListener('keydown', function k(e) { if (e.key === 'Escape') { close(); document.removeEventListener('keydown', k); } });
    setTimeout(close, 12000); beep(1);
    if (!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) confetti(celEl.querySelector('canvas'));
  }
  function confetti(cv) {
    var g = cv.getContext('2d'), dpr = Math.min(2, window.devicePixelRatio || 1), W = cv.width = innerWidth * dpr, Hh = cv.height = innerHeight * dpr, C = ['#fde047', '#f97316', '#ef4444', '#22c55e', '#3b82f6', '#a855f7', '#fff'], P = [], t0 = Date.now();
    for (var i = 0; i < 170; i++) P.push({ x: W / 2 + (Math.random() - .5) * W * .3, y: Hh * .55, vx: (Math.random() - .5) * 26 * dpr, vy: -(Math.random() * 22 + 12) * dpr, s: (Math.random() * 7 + 5) * dpr, r: Math.random() * 6, vr: (Math.random() - .5) * .4, c: C[i % C.length] });
    (function fr() {
      if (!cv.isConnected) return; var dt = Date.now() - t0; g.clearRect(0, 0, W, Hh);
      P.forEach(function (p) { p.vy += .55 * dpr; p.vx *= .985; p.x += p.vx; p.y += p.vy; p.r += p.vr; g.save(); g.translate(p.x, p.y); g.rotate(p.r); g.globalAlpha = Math.max(0, 1 - dt / 5000); g.fillStyle = p.c; g.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2); g.restore(); });
      if (dt < 5000) requestAnimationFrame(fr); else g.clearRect(0, 0, W, Hh);
    })();
  }
  /* --- brauzer yorlig'ida taymer (sahifa boshqa yorliqda turganda) --- */
  var T0 = null;
  function mmss(l) { l = Math.max(0, Math.round(l)); var h = Math.floor(l / 3600), m = Math.floor(l % 3600 / 60), sc = l % 60; return (h ? h + ':' + two(m) : two(m)) + ':' + two(sc); }
  function ttl() {
    if (!document.hidden || !D) { if (T0 !== null) { document.title = T0; T0 = null; } return; }
    var ls = active().filter(function (a) { return a.st === 'live' || el(a) < 3600; }), a = ls.filter(function (x) { return x.me; })[0] || (cur && ls.filter(function (x) { return x.id === cur; })[0]) || ls[0];
    if (!a) { if (T0 !== null) { document.title = T0; T0 = null; } return; }
    if (T0 === null) T0 = document.title;
    document.title = a.st === 'soon' ? '⏳ ' + mmss(el(a)) + ' · TOP-' + a.pos : a.wait ? '⚡ TOP-' + a.pos + ' · ' + money(a.min) + ' ₽' : (a.me ? '👑 ' : '⏱ ') + mmss(el(a)) + ' · ' + money(a.sum) + ' ₽ · TOP-' + a.pos;
  }
  function hist() {
    if (!pg || !H) return; var el0 = pg.querySelector('.bt-aucp-hist');
    var ls = H.list.filter(function (a) { return a.st === 'done'; });
    el0.innerHTML = ls.length ? ls.map(function (a) {
      var rows = a.bids.map(function (b, i) { var w = i === 0; return '<tr class="' + (w ? 'w' : '') + (b.me ? ' me' : '') + '"><td>' + dts(b.t) + '</td><td><b>' + esc(b.name || b.srv) + '</b><small>' + esc(b.srv) + '</small></td><td>' + esc(b.who) + (b.me ? ' <em>' + esc(PG.you) + '</em>' : '') + '</td><td class="n">' + money(b.sum) + ' ₽</td><td>' + (w ? '<span class="bt-aucp-tag w">🏆 ' + esc(PG.win) + '</span>' : '<span class="bt-aucp-tag">' + esc(PG.outbid) + '</span>') + '</td></tr>'; }).join('');
      return '<details class="bt-aucp-row" data-id="' + a.id + '"' + (openRows[a.id] ? ' open' : '') + '><summary><span class="bt-aucp-pos">TOP-' + a.pos + '</span><span class="bt-aucp-dt">' + dts(a.end || a.start) + '</span>' +
        '<span class="bt-aucp-wn">' + (a.n ? '<b>🏆 ' + esc(a.leader) + '</b><small>' + esc(a.lsrv) + '</small>' : '<i>' + esc(PG.nowin) + '</i>') + '</span>' +
        '<span class="bt-aucp-nb">' + a.n + ' ' + esc(PG.bids) + '</span><span class="bt-aucp-pr">' + (a.n ? money(a.sum) + ' ₽' : '—') + '</span><span class="bt-aucp-cv">›</span></summary>' +
        (a.n ? '<div class="bt-aucp-tw"><table><thead><tr>' + PG.cols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>' + rows + '</tbody></table></div>' : '') + '</details>';
    }).join('') : '<div class="bt-aucp-empty">' + esc(PG.histE) + '</div>';
  }
  function dur(sec) { sec = Math.max(0, sec); var d = Math.floor(sec / 86400), h = Math.floor(sec % 86400 / 3600), m = Math.floor(sec % 3600 / 60); return d ? d + ' ' + PG.d + ' ' + h + ' ' + PG.h : h ? h + ' ' + PG.h + ' ' + m + ' ' + PG.m : m + ' ' + PG.m; }
  function cal() {
    if (!pg || !H) return; var el0 = pg.querySelector('.bt-aucp-cal'), sl = H.slots || [], now = Date.now() / 1000;
    if (!sl.length) { el0.innerHTML = ''; el0.previousElementSibling.style.display = 'none'; return; }
    el0.previousElementSibling.style.display = '';
    var ORD = { 1: 3, 2: 2, 3: 4, 4: 1, 5: 5 };
    el0.innerHTML = '<div class="bt-aucp-pod">' + sl.map(function (x) {
      var left = x.exp ? x.exp - now : 0, au = x.auc, st = au ? (au.st === 'live' ? 'live' : 'soon') : x.free ? 'free' : left < 7200 ? 'hot' : 'busy';
      var mp = x.map ? '/media/maps/cs16/' + encodeURIComponent(x.map) + '.jpg' : '';
      return '<div class="bt-aucp-pst p' + x.pos + ' ' + st + '" style="--o:' + (ORD[x.pos] || x.pos) + '"><div class="bt-aucp-pc2">' +
        '<span class="bt-aucp-pav"' + (mp ? ' style="background-image:url(' + mp + ')"' : '') + '>' + (x.free ? '✨' : mp ? '' : '🎮') + '</span>' +
        (au ? '<a href="#auksion" data-tab="' + au.id + '" class="bt-aucp-sb">' + (au.st === 'live' ? '<b class="bt-auc-dot"></b>' + esc(PG.aucLive) : (remOn(au.id) ? '🔔 ' : '⏳ ') + esc(PG.aucAt) + ' ' + dts(au.start).slice(0, 5) + ' ' + dts(au.start).slice(11)) + '</a>' : '') +
        (x.free ? '<b class="bt-aucp-sn">' + esc(PG.free) + '</b><small>' + esc(PG.freeNow) + '</small>' :
          '<b class="bt-aucp-sn">' + esc(x.name || x.srv) + '</b><small>' + esc(x.srv) + (x.max ? ' · ' + x.pl + '/' + x.max : '') + '</small>' +
          (x.exp ? '<span class="bt-aucp-se"><span>' + esc(PG.frees) + ': <b>' + dts(x.exp) + '</b></span><em>' + dur(left) + '</em></span>' : '')) +
        '</div><div class="bt-aucp-ped"><small>TOP</small><b>' + x.pos + '</b></div></div>';
    }).join('') + '</div>' + gantt(sl, now);
  }
  /* vaqt chizig'i: 5 ta joy, hozirdan 7 (yoki 14) kun oldinga */
  function gantt(sl, now) {
    var mx = 0; sl.forEach(function (x) { if (x.exp) mx = Math.max(mx, x.exp - now); });
    var days = mx > 7 * 86400 ? 14 : 7, span = days * 86400, d0 = new Date(now * 1000); d0.setHours(0, 0, 0, 0);
    var t0 = now, P = function (t) { return Math.max(0, Math.min(100, (t - t0) / span * 100)); };
    var head = '', DN = { uz: ['Yak', 'Du', 'Se', 'Chor', 'Pay', 'Ju', 'Sha'], ru: ['Вс', 'Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб'], en: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] }[L] || [];
    for (var k = 1; k <= days; k++) { var dt = new Date(d0.getTime() + k * 86400000), x = P(dt.getTime() / 1000); if (x > 0 && x < 100) head += '<span class="bt-aucp-gd" style="left:' + x.toFixed(2) + '%"><b>' + two(dt.getDate()) + '.' + two(dt.getMonth() + 1) + '</b><small>' + (DN[dt.getDay()] || '') + '</small></span>'; }
    var rows = sl.map(function (x) {
      var bar = '', au = x.auc;
      if (x.free) bar = '<span class="bt-aucp-gb free" style="left:0;width:100%"><em>' + esc(PG.gFree) + '</em></span>';
      else if (x.exp) { var w = P(x.exp); bar = '<span class="bt-aucp-gb' + (x.exp - now < 7200 ? ' hot' : '') + '" style="left:0;width:' + Math.max(w, 1.5).toFixed(2) + '%"><em>' + esc(x.name || x.srv) + '</em></span>' + (x.exp - now > span ? '<span class="bt-aucp-gar">→ ' + dts(x.exp).slice(0, 5) + '</span>' : ''); }
      if (au) bar += '<span class="bt-aucp-gm' + (au.st === 'live' ? ' live' : '') + '" style="left:' + P(Math.max(au.start, now)).toFixed(2) + '%" title="' + esc(PG.gAuc + ' ' + dts(au.start)) + '">⚡</span>';
      else if (x.exp && x.exp - now <= span) bar += '<span class="bt-aucp-gm next" style="left:' + P(x.exp).toFixed(2) + '%" title="' + esc(PG.gAuc + ' ' + dts(x.exp)) + '">⚡</span>';
      return '<div class="bt-aucp-gr"><span class="bt-aucp-gl">TOP-' + x.pos + '</span><span class="bt-aucp-gt">' + bar + '</span></div>';
    }).join('');
    return '<div class="bt-aucp-gw"><div class="bt-aucp-gantt"><div class="bt-aucp-gr gh"><span class="bt-aucp-gl">' + esc(PG.gNow) + '</span><span class="bt-aucp-gt">' + head + '</span></div>' + rows + '</div></div>';
  }
  /* --- ulashish kartasi (rasm + Telegram/WhatsApp/yuklab olish) --- */
  var shEl = null;
  function share(o) {
    var W = 1200, Hh = 630, cv = document.createElement('canvas'); cv.width = W; cv.height = Hh; var g = cv.getContext('2d');
    var title = (PG['sh' + { lead: 'Lead', live: 'Live', soon: 'Soon', won: 'Won' }[o.kind]] || PG.shLive).replace('{p}', o.pos), url = location.origin + '/#auksion';
    var draw = function (img) {
      var gr = g.createLinearGradient(0, 0, W, Hh); gr.addColorStop(0, '#3b0a0a'); gr.addColorStop(.5, '#991b1b'); gr.addColorStop(1, '#ea580c'); g.fillStyle = gr; g.fillRect(0, 0, W, Hh);
      if (img) { g.save(); g.globalAlpha = .28; var r = Math.max(W / img.width, Hh / img.height); g.drawImage(img, (W - img.width * r) / 2, (Hh - img.height * r) / 2, img.width * r, img.height * r); g.restore();
        var ov = g.createLinearGradient(0, 0, W, 0); ov.addColorStop(0, 'rgba(59,10,10,.92)'); ov.addColorStop(1, 'rgba(234,88,12,.35)'); g.fillStyle = ov; g.fillRect(0, 0, W, Hh); }
      g.fillStyle = 'rgba(255,255,255,.12)'; g.beginPath(); g.arc(W - 170, 170, 230, 0, 7); g.fill();
      g.fillStyle = '#fff'; g.font = '700 30px "JetBrains Mono",monospace'; g.fillText('BOOST TOP · ' + (o.kind === 'won' ? '🏆' : '⚡') + ' ' + PG.h1.toUpperCase(), 70, 92);
      g.fillStyle = '#fde047'; g.font = '400 150px "Russo One",sans-serif'; g.fillText('TOP-' + o.pos, 64, 255);
      g.fillStyle = '#fff'; g.font = '400 46px "Russo One",sans-serif'; wrap(g, title, 70, 330, W - 140, 56, 2);
      if (o.name) { g.fillStyle = 'rgba(0,0,0,.35)'; rr(g, 70, 420, W - 140, 92, 22); g.fill(); g.fillStyle = '#fff'; g.font = '700 36px "IBM Plex Sans",sans-serif'; g.fillText(clip(g, o.name, W - 520), 100, 464); g.fillStyle = 'rgba(255,255,255,.75)'; g.font = '500 26px "JetBrains Mono",monospace'; g.fillText(o.srv, 100, 498); }
      g.textAlign = 'right'; g.fillStyle = 'rgba(255,255,255,.8)'; g.font = '600 24px "JetBrains Mono",monospace'; g.fillText(PG.shCur.toUpperCase(), W - 100, o.name ? 455 : 450);
      g.fillStyle = '#fde047'; g.font = '800 54px "JetBrains Mono",monospace'; g.fillText(money(o.sum) + ' ₽', W - 100, o.name ? 504 : 505); g.textAlign = 'left';
      g.fillStyle = '#fff'; g.font = '700 30px "IBM Plex Sans",sans-serif'; g.fillText(PG.shJoin + ' boost-top.com', 70, 585);
      cv.toBlob(function (bl) { openShare(bl, cv.toDataURL('image/png'), title + (o.name ? ' — ' + o.name : '') + ' · ' + money(o.sum) + ' ₽', url, o.pos); }, 'image/png');
    };
    var go = function () { if (!o.map) return draw(null); var im = new Image(); im.onload = function () { draw(im); }; im.onerror = function () { draw(null); }; im.src = '/media/maps/cs16/' + encodeURIComponent(o.map) + '.jpg'; };
    if (document.fonts && document.fonts.load) Promise.all(['400 150px "Russo One"', '800 54px "JetBrains Mono"', '700 36px "IBM Plex Sans"'].map(function (f) { return document.fonts.load(f).catch(function () {}); })).then(go, go); else go();
  }
  function rr(g, x, y, w, h, r) { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); }
  function clip(g, t, w) { if (g.measureText(t).width <= w) return t; while (t.length > 3 && g.measureText(t + '…').width > w) t = t.slice(0, -1); return t + '…'; }
  function wrap(g, t, x, y, w, lh, max) { var ws = t.split(' '), line = '', n = 0; for (var i = 0; i < ws.length; i++) { var tt = line ? line + ' ' + ws[i] : ws[i]; if (g.measureText(tt).width > w && line) { g.fillText(line, x, y); y += lh; line = ws[i]; if (++n >= max - 1) { line = ws.slice(i).join(' '); break; } } else line = tt; } g.fillText(clip(g, line, w), x, y); }
  function openShare(blob, data, text, url, pos) {
    if (!shEl) {
      shEl = document.createElement('div'); shEl.className = 'bt-auc-sh'; shEl.setAttribute('role', 'dialog'); shEl.setAttribute('aria-modal', 'true');
      shEl.addEventListener('click', function (e) { if (e.target === shEl || e.target.closest('.bt-auc-shx')) shEl.hidden = true; });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && shEl && !shEl.hidden) shEl.hidden = true; });
      document.body.appendChild(shEl);
    }
    var file = null; try { file = new File([blob], 'boost-top-auksion-top' + pos + '.png', { type: 'image/png' }); } catch (e) {}
    var nat = !!(file && navigator.canShare && navigator.canShare({ files: [file] })), t = encodeURIComponent(text), u = encodeURIComponent(url);
    shEl.innerHTML = '<div class="bt-auc-shc"><div class="bt-auc-shh"><b>' + esc(PG.shT) + '</b><button type="button" class="bt-auc-shx" aria-label="' + esc(PG.shClose) + '">✕</button></div>' +
      '<img src="' + data + '" alt="">' +
      '<div class="bt-auc-shg">' + (nat ? '<button type="button" class="bt-auc-shn">📱 ' + esc(PG.shNative) + '</button>' : '') +
        '<a class="tg" href="https://t.me/share/url?url=' + u + '&text=' + t + '" target="_blank" rel="noopener">Telegram</a>' +
        '<a class="wa" href="https://wa.me/?text=' + t + '%20' + u + '" target="_blank" rel="noopener">WhatsApp</a>' +
        '<a class="dl" href="' + data + '" download="boost-top-auksion-top' + pos + '.png">⬇ ' + esc(PG.shDl) + '</a>' +
        '<button type="button" class="bt-auc-shcp">🔗 ' + esc(PG.shCopy) + '</button></div></div>';
    shEl.hidden = false;
    var nb = shEl.querySelector('.bt-auc-shn'); if (nb) nb.addEventListener('click', function () { navigator.share({ files: [file], text: text + ' ' + url }).catch(function () {}); });
    var cp = shEl.querySelector('.bt-auc-shcp'); cp.addEventListener('click', function () {
      var ok = function () { cp.textContent = '✓ ' + PG.shCopied; };
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(ok, function () { prompt('', url); }); else prompt('', url);
    });
  }
  function fame() {
    if (!pg || !H) return; var el0 = pg.querySelector('.bt-aucp-fame'), f = H.fame || {};
    if (!f.srv || !f.srv.length) { el0.innerHTML = '<div class="bt-aucp-empty">' + esc(PG.famE) + '</div>'; return; }
    var md2 = ['🥇', '🥈', '🥉', '4', '5'];
    el0.innerHTML = '<div class="bt-aucp-fc rec"><small>💎 ' + esc(PG.rec) + '</small>' + (f.rec ? '<b>' + money(f.rec.sum) + ' ₽</b><span>' + esc(f.rec.name) + '</span><em>TOP-' + f.rec.pos + ' · ' + dts(f.rec.t).slice(0, 10) + '</em>' : '<b>—</b>') + '</div>' +
      '<div class="bt-aucp-fc hot"><small>🔥 ' + esc(PG.hot) + '</small>' + (f.hot ? '<b>' + f.hot.n + ' ' + esc(PG.bids) + '</b><span>' + esc(f.hot.name) + '</span><em>TOP-' + f.hot.pos + ' · ' + dts(f.hot.t).slice(0, 10) + '</em>' : '<b>—</b>') + '</div>' +
      '<div class="bt-aucp-fl"><h4>' + esc(PG.fSrv) + '</h4><ol>' + f.srv.map(function (x, i) { return '<li><span class="bt-aucp-md m' + i + '">' + md2[i] + '</span><span class="bt-aucp-fn"><b>' + esc(x.name || x.srv) + '</b><small>' + esc(x.srv) + '</small></span><span class="bt-aucp-fs"><b>' + x.w + ' ' + esc(PG.wins) + '</b><small>' + money(x.total) + ' ₽</small></span></li>'; }).join('') + '</ol></div>' +
      '<div class="bt-aucp-fl"><h4>' + esc(PG.fUsr) + '</h4><ol>' + (f.users || []).map(function (x, i) { return '<li' + (x.me ? ' class="lme"' : '') + '><span class="bt-aucp-md m' + i + '">' + md2[i] + '</span><span class="bt-aucp-fn"><b>' + esc(x.who) + (x.me ? ' <em>' + esc(PG.you) + '</em>' : '') + '</b><small>' + x.w + ' ' + esc(PG.wins) + '</small></span><span class="bt-aucp-fs"><b>' + x.bids + ' ' + esc(PG.bids) + '</b><small>max ' + money(x.max) + ' ₽</small></span></li>'; }).join('') + '</ol></div>';
  }
  /* --- ovoz va effektlar --- */
  function sndOn() { try { return localStorage.getItem('bt_auc_snd') === '1'; } catch (e) { return false; } }
  function setSnd(v) { try { localStorage.setItem('bt_auc_snd', v ? '1' : '0'); } catch (e) {} }
  function sndBtn() { var b = pg && pg.querySelector('.bt-aucp-snd'); if (b) { b.textContent = (sndOn() ? '🔔 ' : '🔕 ') + PG.snd; b.classList.toggle('on', sndOn()); } }
  var AC = null;
  function beep(k) {
    if (!sndOn()) return;
    try { AC = AC || new (window.AudioContext || window.webkitAudioContext)(); var t = AC.currentTime;
      (k === 2 ? [880, 1320] : [660, 990]).forEach(function (f, i) { var o = AC.createOscillator(), g = AC.createGain(); o.frequency.value = f; o.type = 'triangle';
        g.gain.setValueAtTime(0.0001, t + i * 0.12); g.gain.exponentialRampToValueAtTime(0.18, t + i * 0.12 + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.12 + 0.18);
        o.connect(g); g.connect(AC.destination); o.start(t + i * 0.12); o.stop(t + i * 0.12 + 0.2); }); } catch (e) {}
  }
  function flash(els) { els.forEach(function (e) { if (!e) return; e.classList.remove('bt-auc-flash'); void e.offsetWidth; e.classList.add('bt-auc-flash'); }); }
  function loadH() {
    if (!pg || !pg.parentNode || document.hidden) return;
    var x = new XMLHttpRequest(); x.open('GET', API + '?hist=1', true); x.timeout = 10000;
    x.onload = function () { try { var d = JSON.parse(x.responseText); if (d && d.ok) { H = d; stats(); feed(); hist(); cal(); fame(); wg(); loadMy(); } } catch (e) {} };
    x.send();
  }
  function build() {
    if (!md || !pg) return;
    var a = byId(cur);
    if (!a) { md.innerHTML = '<div class="bt-auc bt-aucp-none"><div class="bt-aucp-nic">' + GAVEL + '</div><b>' + esc(PG.none) + '</b><p>' + esc(PG.noneT) + '</p><a class="bt-auc-bid" href="/listing/"><span>' + esc(PG.svc) + '</span></a></div>'; return; }
    var me = D.me || {}, live = a.st === 'live', wt = live && a.wait, done = a.st === 'done' || (live && !wt && el(a) <= 0);
    var base = a.n ? a.sum : a.min, opts = (a.n ? [] : [0]).concat(D.steps);
    var lc = a.n && H && H.cards ? H.cards[a.lsrv] || {} : {}, mapImg = lc.map ? '/media/maps/cs16/' + encodeURIComponent(lc.map) + '.jpg' : '';
    var h = '<div class="bt-auc bt-auc-arena' + (done ? ' done' : live ? ' live' : ' soon') + (wt ? ' wt' : '') + '">' +
      '<div class="bt-auc-stage"' + (mapImg ? ' style="--map:url(' + mapImg + ')"' : '') + '><span class="bt-auc-sbg"></span>' +
        '<div class="bt-auc-stop"><span class="bt-auc-live">' + (live && !done ? '<b class="bt-auc-dot"></b>' + esc(TX.live) : esc(done ? TX.done : TX.soon)) + (a.test ? ' · TEST' : '') + '</span>' +
          '<span class="bt-auc-eye"' + (WN ? '' : ' hidden') + '>' + eyeH() + '</span><button type="button" class="bt-auc-shb">' + esc(PG.share) + '</button></div>' +
        '<div class="bt-auc-sgrid"><div class="bt-auc-ring">' + ring(a, done) + '<div class="bt-auc-rc"><small>TOP</small><b>' + a.pos + '</b>' +
            '<span class="bt-auc-k2' + (wt ? ' wt' : '') + '"><b class="bt-auc-clock">' + (done ? '—' : box(el(a))) + '</b><small>' + esc(wt ? TX.waitL : a.st === 'soon' ? TX.soonL : TX.leftL) + '</small></span></div></div>' +
          '<div class="bt-auc-sinf"><b class="bt-auc-stt">' + esc(TX.ttl.replace('{p}', a.pos)) + '</b><small class="bt-auc-sst">' + esc(wt ? TX.subW : live ? TX.sub : done ? '' : TX.subS) + '</small>' +
            '<div class="bt-auc-k1"><small>' + esc(TX.cur) + '</small><b>' + rollP(a.id, money(base)) + ' <u>₽</u></b></div>' +
            '<div class="bt-auc-ld' + (a.n ? ' has' : '') + '">' + (a.n ? (mapImg ? '<span class="bt-auc-lmap" style="background-image:url(' + mapImg + ')"></span>' : '<span class="bt-auc-crown">' + (done ? '🏆' : '👑') + '</span>') + '<span><small>' + (done ? '🏆 ' : '👑 ') + esc(done ? TX.win : TX.lead) + (a.me ? ' · ' + esc(TX.you) : '') + '</small><b>' + esc(a.leader) + '</b>' + (lc.pl != null ? '<em>' + esc(a.lsrv) + ' · ' + lc.pl + ' ' + esc(PG.pl) + '</em>' : '<em>' + esc(a.lsrv) + '</em>') + '</span>' : '<span>' + esc(done ? TX.nowin : TX.none) + '</span>') + '</div>' +
          '</div></div></div>' +
      '<div class="bt-auc-body">';
    if (a.st === 'soon') h += '<div class="bt-auc-wait">' + esc(TX.soonT) + '</div>' + remBox(a);
    if (live && !done) {
      if (!me.logged) h += '<div class="bt-auc-k">' + esc(TX.login) + '</div><a class="bt-auc-bid" href="/account/auth/"><span>' + esc(TX.loginB) + '</span></a>';
      else {
        h += '<div class="bt-auc-k">' + esc(a.n ? TX.step : TX.first) + '</div><div class="bt-auc-steps">' + opts.map(function (s) {
            return '<button type="button" data-s="' + s + '"' + (pick === s ? ' class="on"' : '') + '>' + (s ? '+' + s : money(base) + ' ₽') + '</button>'; }).join('') + '</div>' +
          '<label class="bt-auc-srv"><span>' + esc(TX.srv) + '</span><input type="text" inputmode="decimal" autocomplete="off" placeholder="1.2.3.4:27015" value="' + esc(md._srv != null ? md._srv : (me.srv || '')) + '"></label>' +
          '<div class="bt-auc-pay' + (noteOk ? ' ok' : '') + '">' + esc(note || (pick != null ? TX.pay.replace('{s}', money(a.me ? pick : base + pick)) : '')) + '</div>' +
          '<div class="bt-auc-row"><label class="bt-auc-ag"><input type="checkbox"' + (md._ag ? ' checked' : '') + '> ' + esc(TX.agree) + '</label>' +
          '<span class="bt-auc-bal">' + esc(TX.bal) + ': <b>' + money(me.balance) + ' ₽</b> <a href="/cabinet/balance/">' + esc(TX.topup) + '</a></span></div>' +
          '<button type="button" class="bt-auc-bid"' + (busy ? ' disabled' : '') + '><span>⚡ ' + esc(TX.bid) + '</span></button>';
      }
    }
    h += '<div class="bt-auc-rules">' + TX.r.map(function (r) { return '<span>' + esc(r) + '</span>'; }).join('') + '</div></div></div>';
    md.innerHTML = h;
    var inp = md.querySelector('.bt-auc-srv input'), ag = md.querySelector('.bt-auc-ag input');
    if (inp) inp.addEventListener('input', function () { md._srv = inp.value; });
    if (ag) ag.addEventListener('change', function () { md._ag = ag.checked; });
    [].forEach.call(md.querySelectorAll('.bt-auc-steps button'), function (b) { b.addEventListener('click', function () { pick = +b.getAttribute('data-s'); note = ''; noteOk = false; build(); }); });
    var bb = md.querySelector('button.bt-auc-bid'); if (bb) bb.addEventListener('click', bid);
    var rbn = md.querySelector('.bt-aucp-rem button'); if (rbn) rbn.addEventListener('click', function () { remind(a.id, !remOn(a.id)); });
    var shb = md.querySelector('.bt-auc-shb'); if (shb) shb.addEventListener('click', function () { share({ pos: a.pos, kind: a.st === 'done' ? (a.me ? 'won' : 'live') : a.st === 'soon' ? 'soon' : a.me ? 'lead' : 'live', sum: a.n ? a.sum : a.min, name: a.n ? a.leader : '', srv: a.n ? a.lsrv : '', map: lc.map || '' }); });
  }
  /* --- aylanuvchi raqamlar (narx va taymer) --- */
  var lastP = {};
  function rollStr(o, n) {
    if (o == null || o === n) return esc(n);
    o = String(o); n = String(n); while (o.length < n.length) o = ' ' + o; o = o.slice(-n.length);
    var h = ''; for (var i = 0; i < n.length; i++) { var c = n.charAt(i), p = o.charAt(i); h += c === p || c === ' ' ? esc(c) : '<span class="bt-roll"><span><i>' + esc(p === ' ' ? '0' : p) + '</i><i>' + esc(c) + '</i></span></span>'; }
    return h;
  }
  function rollP(id, txt) { var o = lastP[id]; lastP[id] = txt; return rollStr(o, txt); }
  function boxRoll(c, l) {
    var s0 = Math.max(0, Math.floor(l)), h = Math.floor(s0 / 3600), m = Math.floor(s0 % 3600 / 60), x = s0 % 60, parts = (h ? [String(h)] : []).concat([two(m), two(x)]), old = (c.getAttribute('data-v') || '').split(':');
    if (old.length !== parts.length) old = [];
    c.setAttribute('data-v', parts.join(':'));
    c.innerHTML = parts.map(function (p, i) { return '<i>' + rollStr(old[i], p) + '</i>'; }).join('<em>:</em>');
  }
  /* --- kuzatuvchilar --- */
  var WN = 0, WID = (function () { try { var v = sessionStorage.getItem('bt_auc_w'); if (!v) { v = Math.random().toString(36).slice(2, 12) + 'x'; sessionStorage.setItem('bt_auc_w', v); } return v; } catch (e) { return Math.random().toString(36).slice(2, 12) + 'x'; } })();
  function eyeH() {
    var dots = ''; for (var i = 0; i < Math.min(WN, 5); i++) dots += '<i class="c' + i + '"></i>';
    return '<span class="bt-auc-eyed">' + dots + '</span><b>👀 ' + esc(WN > 1 ? PG.eye.replace('{n}', WN) : PG.eye1) + '</b>';
  }
  function eyeUpd() { if (!md) return; var e = md.querySelector('.bt-auc-eye'); if (e) { e.hidden = !WN; e.innerHTML = eyeH(); } }
  /* --- oxirgi 10 soniya: katta sanoq, sahifa chekkalari, tebranish --- */
  var edge = null, lastBig = -1;
  function vib(p) { try { if (navigator.vibrate && (!navigator.userActivation || navigator.userActivation.hasBeenActive)) navigator.vibrate(p); } catch (e) {} }
  function fin10(a, l) {
    var on = !!(a && pgOpen() && a.st === 'live' && !a.wait && l > 0 && l < 11), n = Math.ceil(l);
    document.documentElement.classList.toggle('bt-auc-f10', on);
    if (on && !edge) { edge = document.createElement('div'); edge.className = 'bt-auc-edge'; edge.setAttribute('aria-hidden', 'true'); document.body.appendChild(edge); }
    if (!on && edge) { edge.remove(); edge = null; }
    var host = md && md.querySelector('.bt-auc-stage'), big = host && host.querySelector('.bt-auc-big');
    if (!on || !host) { if (big) big.remove(); lastBig = -1; return; }
    if (n !== lastBig) {
      if (big) big.remove(); big = document.createElement('div'); big.className = 'bt-auc-big'; big.textContent = n; host.appendChild(big);
      if (n === 10) vib(180); else if (n <= 3) vib(60);
      lastBig = n;
    }
  }
  /* --- jonli fon: uchqunlar (auksion qizigan sari ko'payadi va tezlashadi) --- */
  var bgc = null, bgRun = false, bgP = [];
  function heat() {
    var a = byId(cur); if (!a) return 0;
    if (a.st !== 'live') return .15; if (a.wait) return .25;
    var l = el(a); return Math.min(1, .35 + Math.min(a.n, 12) / 24 + (l < 120 ? .3 : 0) + (l < 30 ? .2 : 0));
  }
  function bgStart() {
    if (bgRun || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
    if (!bgc) { bgc = document.createElement('canvas'); bgc.className = 'bt-auc-bg'; bgc.setAttribute('aria-hidden', 'true'); }
    if (!bgc.isConnected) document.body.appendChild(bgc);
    bgRun = true; var g = bgc.getContext('2d'), last = 0;
    (function fr(ts) {
      if (!pgOpen() || !bgc.isConnected) { bgRun = false; if (bgc) bgc.remove(); bgP = []; return; }
      requestAnimationFrame(fr); if (document.hidden || ts - last < 33) return; last = ts;
      var dpr = Math.min(1.5, window.devicePixelRatio || 1), W = innerWidth, Hh = innerHeight;
      if (bgc.width !== Math.round(W * dpr) || bgc.height !== Math.round(Hh * dpr)) { bgc.width = Math.round(W * dpr); bgc.height = Math.round(Hh * dpr); }
      var ht = heat(), want = Math.round(18 + ht * 70);
      while (bgP.length < want) bgP.push({ x: Math.random() * W, y: Hh + Math.random() * Hh * .3, r: Math.random() * 2.2 + .6, v: Math.random() * .6 + .3, ph: Math.random() * 6.3, a: Math.random() * .5 + .3 });
      if (bgP.length > want) bgP.length = want;
      g.setTransform(dpr, 0, 0, dpr, 0, 0); g.clearRect(0, 0, W, Hh);
      var sp = .6 + ht * 2.4, hue = 40 - ht * 35;
      bgP.forEach(function (p) {
        p.y -= p.v * sp; p.ph += .04; p.x += Math.sin(p.ph) * .35 * sp;
        if (p.y < -10) { p.y = Hh + 10; p.x = Math.random() * W; }
        var al = p.a * Math.min(1, (Hh - p.y) / 120) * (p.y / Hh * .8 + .2);
        g.beginPath(); g.fillStyle = 'hsla(' + hue + ',100%,' + (55 + p.r * 6) + '%,' + al.toFixed(3) + ')'; g.shadowColor = 'hsla(' + hue + ',100%,55%,.9)'; g.shadowBlur = 6 * p.r;
        g.arc(p.x, p.y, p.r, 0, 6.283); g.fill();
      });
    })(0);
  }
  /* --- telefonda pastki yopishgan panel --- */
  var sbar = null, sbIO = null, cardVis = true;
  function sbInit() {
    if (sbar || !pg) return;
    sbar = document.createElement('div'); sbar.className = 'bt-auc-sbar'; sbar.hidden = true; document.body.appendChild(sbar);
    sbar.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b || !md) return;
      md.scrollIntoView({ behavior: 'smooth', block: 'start' });
      setTimeout(function () { var st = md.querySelector('.bt-auc-steps'); if (st) { st.classList.add('pulse'); setTimeout(function () { st.classList.remove('pulse'); }, 1600); } }, 600);
    });
    if ('IntersectionObserver' in window) { sbIO = new IntersectionObserver(function (es) { cardVis = es[0].isIntersecting; sbUpd(); }, { threshold: .05 }); sbIO.observe(md); }
  }
  function sbUpd() {
    if (!sbar) return; var a = byId(cur), mob = innerWidth <= 700;
    var show = !!(pgOpen() && mob && a && !cardVis && (a.st === 'live' || a.st === 'soon') && !(a.st === 'live' && !a.wait && el(a) <= 0));
    sbar.hidden = !show; document.documentElement.classList.toggle('bt-auc-sbon', show); if (!show) return;
    var tb = document.querySelector('.bt-tabbar'), tbh = tb && getComputedStyle(tb).display !== 'none' ? tb.getBoundingClientRect().height : 0;
    sbar.style.bottom = (tbh + 8) + 'px';
    var live = a.st === 'live', wt = live && a.wait, l = el(a);
    sbar.className = 'bt-auc-sbar' + (live && !wt && l < 120 ? ' hot' : '') + (live ? '' : ' soon');
    sbar.innerHTML = '<span class="bt-auc-sbp">TOP<b>' + a.pos + '</b></span><span class="bt-auc-sbi"><b>' + money(a.n ? a.sum : a.min) + ' ₽</b><small>' + (wt ? esc(TX.waitL) : '<span class="bt-auc-tm">' + box(l) + '</span>') + '</small></span>' +
      '<button type="button">' + esc(live && D.me && D.me.logged ? PG.sbBid : PG.sbTop) + '</button>';
  }
  /* --- aylana taymer --- */
  var RC = 2 * Math.PI * 92;
  function rfrac(a) { if (a.st === 'soon') return Math.max(0, Math.min(1, 1 - (a.start_in - (Date.now() / 1000 - got)) / 7200)); if (a.st === 'live' && a.wait) return 1; return pct(a) / 100; }
  function ring(a, done) {
    var f = done ? 0 : rfrac(a);
    return '<svg viewBox="0 0 200 200" aria-hidden="true"><defs><linearGradient id="btAucRg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fde047"/><stop offset=".55" stop-color="#f97316"/><stop offset="1" stop-color="#dc2626"/></linearGradient></defs>' +
      '<circle class="t" cx="100" cy="100" r="92"/><circle class="p" cx="100" cy="100" r="92" stroke-dasharray="' + RC.toFixed(1) + '" stroke-dashoffset="' + (RC * (1 - f)).toFixed(1) + '"/></svg>';
  }
  /* --- eslatma --- */
  var remMsg = '';
  function remOn(id) { return !!(D && D.me && D.me.rem && D.me.rem.indexOf(id) >= 0); }
  function remBox(a) {
    if (!D || !D.remind) return '';
    var me = D.me || {}, on = remOn(a.id);
    if (!me.logged) return '<div class="bt-aucp-rem"><a href="/account/auth/">' + esc(PG.remLogin) + '</a></div>';
    if (!me.tg) return '<div class="bt-aucp-rem"><small>' + esc(PG.remNoTg) + '</small></div>';
    return '<div class="bt-aucp-rem' + (on ? ' on' : '') + '"><button type="button"' + (busy ? ' disabled' : '') + '>' + esc(on ? PG.remOn : PG.rem) + (on ? ' <u>' + esc(PG.remOff) + '</u>' : '') + '</button><small>' + esc(remMsg || PG.remT) + '</small></div>';
  }
  function remind(id, on) {
    if (busy) return; busy = true; remMsg = ''; build();
    var x = new XMLHttpRequest(); x.open('POST', API, true); x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded'); x.timeout = 10000;
    x.onloadend = function () {
      busy = false; var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
      if (r && r.ok) { var ls = D.me.rem || (D.me.rem = []), i = ls.indexOf(id); if (r.on && i < 0) ls.push(id); if (!r.on && i >= 0) ls.splice(i, 1); }
      else remMsg = r && r.e === 'notg' ? PG.remNoTg : (r && TX.e[r.e]) || PG.remErr;
      build(); cal();
    };
    x.send('action=remind&auc=' + id + '&on=' + (on ? 1 : 0) + '&l=' + L + '&csrf=' + encodeURIComponent(D.me.csrf || ''));
  }
  /* --- mening takliflarim --- */
  var MY = null, myOpen = {};
  function loadMy() {
    if (!pg || !pg.parentNode || !D || !D.me || !D.me.logged) return;
    var x = new XMLHttpRequest(); x.open('GET', API + '?my=1', true); x.timeout = 10000;
    x.onload = function () { try { var d = JSON.parse(x.responseText); if (d && d.ok) { MY = d; my(); } } catch (e) {} };
    x.send();
  }
  function my() {
    if (!pg || !MY) return; var box0 = pg.querySelector('.bt-aucp-my'), t = MY.tot; box0.hidden = false;
    var v = [t.n, t.bids, t.wins, money(t.spent) + ' ₽', money(t.back) + ' ₽', money(t.held) + ' ₽'];
    box0.querySelector('.bt-aucp-myt').innerHTML = v.map(function (x, i) { return '<div class="bt-aucp-st m' + i + '"><b>' + x + '</b><span>' + esc(PG.myT[i]) + '</span></div>'; }).join('');
    box0.querySelector('.bt-aucp-myl').innerHTML = MY.list.length ? MY.list.map(function (a) {
      var rows = a.bids.map(function (b) { return '<tr><td>' + dts(b.t) + '</td><td><b>' + esc(b.name || b.srv) + '</b><small>' + esc(b.srv) + '</small></td><td class="n">' + money(b.sum) + ' ₽</td><td class="n">' + money(b.charged) + ' ₽</td><td><span class="bt-aucp-tag r' + b.r + '">' + esc(PG.myR[b.r] || '') + '</span></td></tr>'; }).join('');
      return '<details class="bt-aucp-row bt-aucp-myr ' + a.st + '" data-my="' + a.id + '"' + (myOpen[a.id] ? ' open' : '') + '><summary><span class="bt-aucp-pos">TOP-' + a.pos + '</span><span class="bt-aucp-dt">' + dts(a.start) + (a.test ? ' · TEST' : '') + '</span>' +
        '<span class="bt-aucp-wn"><b class="bt-aucp-ms">' + esc(PG.mySt[a.st] || a.st) + (a.st === 'won' || a.st === 'lead' ? ' <button type="button" class="bt-aucp-msh" data-sh="' + a.id + '">' + esc(PG.share) + '</button>' : '') + '</b><small>' + esc(PG.myMax) + ': ' + money(a.max) + ' ₽</small></span>' +
        '<span class="bt-aucp-nb">' + esc(PG.myKept) + ': <b>' + money(a.kept) + ' ₽</b><br>' + esc(PG.myBack) + ': <b>' + money(a.back) + ' ₽</b></span><span class="bt-aucp-pr">' + money(a.cur) + ' ₽</span><span class="bt-aucp-cv">›</span></summary>' +
        '<div class="bt-aucp-tw"><table><thead><tr>' + PG.myCols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>' + rows + '</tbody></table></div></details>';
    }).join('') : '<div class="bt-aucp-empty">' + esc(PG.myE) + '</div>';
    if (location.hash === '#auksion-my' && !my.done) { my.done = 1; setTimeout(function () { box0.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 200); }
  }
  function say(t, ok) { note = t; noteOk = !!ok; build(); }
  function bid() {
    var a = byId(cur); if (!a || busy) return;
    if (pick == null) return say(TX.pick);
    if (!md._ag) return say(TX.ag);
    var srv = String(md._srv != null ? md._srv : (D.me.srv || '')).trim();
    if (!/^(\d{1,3}\.){3}\d{1,3}:\d{2,5}$/.test(srv)) return say(TX.e.srv);
    busy = true; say('…');
    var x = new XMLHttpRequest(); x.open('POST', API, true); x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded'); x.timeout = 15000;
    x.onloadend = function () {
      busy = false; var r = null; try { r = JSON.parse(x.responseText); } catch (e) {}
      if (r && r.ok) { pick = null; md._srv = srv; say(TX.ok, true); load(); loadH(); }
      else say((r && TX.e[r.e]) || TX.e.err);
      if (r && r.e === 'step') { load(); loadH(); }
    };
    x.send('action=bid&auc=' + a.id + '&step=' + pick + '&base=' + (a.n ? a.sum : a.min) + '&srv=' + encodeURIComponent(srv) + '&csrf=' + encodeURIComponent(D.me.csrf || ''));
  }
  function pgOpen() { return !!(pg && pg.parentNode); }

  function load(bg) {
    if (document.hidden && !(bg && D && active().some(function (a) { return a.st === 'live'; }))) return;
    var x = new XMLHttpRequest(); x.open('GET', API + '?state=1' + (pgOpen() && !document.hidden ? '&w=' + WID : ''), true); x.timeout = 8000;
    x.onload = function () { try { var d = JSON.parse(x.responseText); if (d && d.ok) {
      if (d.watch != null) { WN = d.watch; eyeUpd(); }
      if (D) d.list.forEach(function (x) { var o = D.list.filter(function (q) { return q.id === x.id; })[0]; if (o && o.me && !x.me && x.st === 'live') vib([120, 60, 120]); });
      var o = cur && byId(cur), was = o && (o.st + o.n + (o.wait || 0)), prev = {};
      var pst = {}; if (D) D.list.forEach(function (x) { prev[x.id] = x.n; pst[x.id] = x.st; });
      var fst = !D; D = d; got = Date.now() / 1000; paintRb(); wg();
      d.list.forEach(function (x) { if (x.st === 'done' && x.n && ((pst[x.id] && pst[x.id] !== 'done') || (fst && onPage()))) celebrate(x); });
      var nb = d.list.filter(function (x) { return prev[x.id] != null && x.n > prev[x.id]; });
      if (nb.length) { flash([rb, pg && pg.querySelector('.bt-aucp-card .bt-auc-k1'), document.querySelector('.bt-auc-wg')]); beep(nb.some(function (x) { return !x.me; }) ? 2 : 1); }
      if (pgOpen()) {
        if (!cur || !byId(cur)) { var a0 = active()[0]; cur = a0 ? a0.id : 0; }
        var n = byId(cur), now = n && (n.st + n.n + (n.wait || 0)); tabs();
        if (!busy) { var f = document.activeElement; if (!(f && f.closest && f.closest('.bt-aucp') && f.tagName === 'INPUT' && f.type === 'text') || now !== was) build(); }
        if (now !== was) loadH();
      } } } catch (e) {} };
    x.send();
  }
  function tick() {
    if (!D) return; paintRb(); wgTick(); ttl(); sbUpd();
    var fa = pgOpen() && byId(cur); fin10(fa, fa ? el(fa) : 0);
    if (pgOpen() && md) {
      var a = byId(cur), c = md.querySelector('.bt-auc-clock'), bar = md.querySelector('.bt-auc-body .bt-auc-bar i');
      if (a && c && a.st !== 'done' && !(a.st === 'live' && a.wait)) { var l = el(a), rp = md.querySelector('.bt-auc-ring circle.p'); if (md.querySelector('.bt-auc-arena')) boxRoll(c, l); else c.innerHTML = box(l); if (bar) bar.style.width = pct(a).toFixed(2) + '%'; if (rp) rp.setAttribute('stroke-dashoffset', (RC * (1 - rfrac(a))).toFixed(1)); md.firstChild.classList.toggle('hot', a.st === 'live' && l < 120); md.firstChild.classList.toggle('fin', a.st === 'live' && l < 11); if (l <= 0) load(); }
    }
    if (rb) { var ra = byId(+rb.getAttribute('data-id')); rb.classList.toggle('fin', !!ra && ra.st === 'live' && !ra.wait && el(ra) < 11); }
  }
  /* --- bosh sahifa yon ustunidagi mini-auksion --- */
  var wgEl = null;
  function wg() {
    var col = document.getElementById('boostSideCol'); if (!col || !PG) return;
    var ls = active(), a = ls.filter(function (x) { return x.st === 'live'; })[0] || ls[0];
    if (!a) { if (wgEl) { wgEl.remove(); wgEl = null; } return; }
    if (!wgEl) { wgEl = document.createElement('a'); wgEl.className = 'bt-auc-wg'; wgEl.href = '#auksion'; col.insertBefore(wgEl, col.firstChild); }
    var live = a.st === 'live', wt = live && a.wait;
    wgEl.setAttribute('data-id', a.id); wgEl.classList.toggle('soon', !live);
    wgEl.innerHTML = '<span class="bt-auc-wh"><span class="bt-auc-live">' + (live ? '<b class="bt-auc-dot"></b>' : '') + esc(live ? TX.live : TX.soon) + '</span><span class="bt-auc-wp">TOP-' + a.pos + '</span></span>' +
      '<span class="bt-auc-wr"><span><small>' + esc(TX.cur) + '</small><b>' + money(a.n ? a.sum : a.min) + ' ₽</b></span><span><small>' + esc(wt ? TX.waitL : live ? TX.leftL : TX.soonL) + '</small><b class="bt-auc-wt">' + (wt ? '⏸ ' + fmt(a.dur || 900) : fmt(el(a))) + '</b></span></span>' +
      '<span class="bt-auc-wl">' + (a.n ? '👑 ' + esc(a.leader) : esc(TX.none)) + '</span><span class="bt-auc-go"><span>⚡ ' + esc(TX.go) + '</span></span>';
  }
  function wgTick() { if (!wgEl) return; var a = byId(+wgEl.getAttribute('data-id')), t = wgEl.querySelector('.bt-auc-wt'); if (a && t && !(a.st === 'live' && a.wait)) { var l = el(a); t.textContent = fmt(l); wgEl.classList.toggle('hot', a.st === 'live' && l < 120); } }
  /* --- server sahifasidagi auksion nishoni --- */
  function badge() {
    var m = location.pathname.match(/^\/servers\/((?:\d{1,3}\.){3}\d{1,3}:\d{2,5})\/info\/?$/), h1 = document.querySelector('h1[id^="name_"]');
    if (!m || !h1 || !PG) return;
    var x = new XMLHttpRequest(); x.open('GET', API + '?srv=' + encodeURIComponent(m[1]), true); x.timeout = 8000;
    x.onload = function () { try { var d = JSON.parse(x.responseText); if (!d || !d.ok || (!d.wins.length && !d.lead)) return;
      var b = document.createElement('a'); b.className = 'bt-auc-badge'; b.href = '/#auksion';
      var w = d.wins[0];
      b.innerHTML = d.lead ? '<span class="bt-auc-bi">👑</span><span><b>' + esc(PG.bLead.replace('{p}', d.lead.pos)) + '</b><small>' + money(d.lead.sum) + ' ₽</small></span>' :
        '<span class="bt-auc-bi">🏆</span><span><b>' + esc(PG.bWin.replace('{p}', w.pos).replace('{s}', money(w.sum))) + '</b><small>' + dts(w.t).slice(0, 10) + (d.wins.length > 1 ? ' · ' + esc(PG.bN.replace('{n}', d.wins.length)) : '') + '</small></span>';
      h1.parentNode.insertBefore(b, h1.nextSibling); } catch (e) {} };
    x.send();
  }
  function route() { if (onPage()) enterPage(); else if (pgOpen()) leavePage(); }
  /* --- kabinetda "Auksion: mening takliflarim" kartasi --- */
  function cabCard() {
    if (!/^\/cabinet\/?$/.test(location.pathname) || !PG) return;
    var x = new XMLHttpRequest(); x.open('GET', API + '?my=1', true); x.timeout = 10000;
    x.onload = function () { try { var d = JSON.parse(x.responseText); if (!d || !d.ok || !d.list.length) return;
      var tries = 0, iv = setInterval(function () {
        var host = document.querySelector('main.tm-content') || document.querySelector('.tm-content');
        if (!host && ++tries < 30) return; clearInterval(iv); if (!host || host.querySelector('.bt-auc-cab')) return;
        var t = d.tot, c = document.createElement('div'); c.className = 'bt-auc-cab';
        var last = d.list[0];
        c.innerHTML = '<div class="bt-auc-cabh"><span class="bt-auc-cabi">' + GAVEL + '</span><b>' + esc(PG.myCab) + '</b>' + (last ? '<span class="bt-auc-cabs ' + last.st + '">TOP-' + last.pos + ' · ' + esc(PG.mySt[last.st] || '') + '</span>' : '') + '</div>' +
          '<div class="bt-auc-cabg">' + [[t.n, PG.myT[0]], [t.wins, PG.myT[2]], [money(t.spent) + ' ₽', PG.myT[3]], [money(t.back) + ' ₽', PG.myT[4]]].map(function (v) { return '<span><b>' + v[0] + '</b><small>' + esc(v[1]) + '</small></span>'; }).join('') + '</div>' +
          '<a class="bt-auc-caba" href="/#auksion-my">' + esc(PG.myAll) + ' →</a>';
        var xl = host.querySelector('.xa-link'); if (xl) xl.parentNode.insertBefore(c, xl.nextSibling); else host.insertBefore(c, host.firstChild);
      }, 300); } catch (e) {} };
    x.send();
  }
  function init() {
    load();
    setInterval(function () { load(true); }, 20000);
    setInterval(function () { if (pgOpen()) load(); }, 4000);
    setInterval(function () { if (pgOpen()) loadH(); }, 10000);
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', function () { ttl(); if (!document.hidden) { load(); loadH(); } });
    window.addEventListener('hashchange', route);
    route(); badge(); cabCard();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* ===== kodni himoya qilish: F12 / Ctrl+Shift+I/J/C / Ctrl+U / Ctrl+S bosilsa va o'ng tugma bosilsa "Kod himoyalangan" oynasi.
   O'ng tugma menyusida "Nusxalash" bor (o'yinchilar IP manzilni nusxalaydi); havola va yozish maydonlarida oddiy menyu qoladi. ===== */
(function () {
  var T = { uz: { t: 'Kod himoyalangan', s: 'Bu sahifaning kodi mualliflik huquqi bilan himoyalangan.', c: 'Nusxalash', ok: 'Nusxalandi', x: 'Tushunarli', ch: 'Himoya yoqilgan' },
            ru: { t: 'Код защищён', s: 'Код этой страницы защищён авторским правом.', c: 'Копировать', ok: 'Скопировано', x: 'Понятно', ch: 'Защита включена' },
            en: { t: 'Code is protected', s: 'The code of this page is protected by copyright.', c: 'Copy', ok: 'Copied', x: 'Got it', ch: 'Protection on' } };
  var SH = '<svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><defs><linearGradient id="btLkG" x1="10" y1="4" x2="54" y2="60"><stop stop-color="#fde047"/><stop offset=".5" stop-color="#f97316"/><stop offset="1" stop-color="#e11d48"/></linearGradient></defs>' +
    '<path d="M32 4 9 13v17c0 14.5 9.8 26.6 23 30 13.2-3.4 23-15.5 23-30V13L32 4Z" fill="url(#btLkG)"/><path d="M32 4 9 13v17c0 14.5 9.8 26.6 23 30" fill="#fff" fill-opacity=".14"/>' +
    '<rect x="22" y="29" width="20" height="15" rx="3.5" fill="#fff"/><path d="M26 29v-4a6 6 0 0 1 12 0v4" stroke="#fff" stroke-width="3.4" stroke-linecap="round"/><circle cx="32" cy="35.5" r="2.4" fill="#e11d48"/><path d="M32 37.5v3" stroke="#e11d48" stroke-width="2.2" stroke-linecap="round"/></svg>';
  function tx() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] || T.ru; }
  function esc(v) { return String(v).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  var box = null, tmr = 0;
  function close() { if (box) { box.remove(); box = null; } clearTimeout(tmr); }
  function show(x, y, sel) {
    close(); var t = tx();
    box = document.createElement('div'); box.className = 'bt-lockw'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true');
    var dur = sel ? 10 : 6;
    box.innerHTML = '<div class="bt-lock"><span class="bt-lock-in"><span class="bt-lock-chip"><i></i>' + esc(t.ch) + '</span>' +
      '<span class="bt-lock-i"><span class="bt-lock-r"></span><span class="bt-lock-r r2"></span>' + SH + '</span><b class="bt-lock-t">' + esc(t.t) + '</b><p class="bt-lock-s">' + esc(t.s) + '</p>' +
      '<span class="bt-lock-b">' + (sel ? '<button type="button" class="bt-lock-c">📋 ' + esc(t.c) + '</button>' : '') + '<button type="button" class="bt-lock-x">' + esc(t.x) + '</button></span>' +
      '<small class="bt-lock-f">© ' + new Date().getFullYear() + ' boost-top.com</small><i class="bt-lock-bar" style="animation-duration:' + dur + 's"></i></span></div>';
    document.body.appendChild(box);
    box.addEventListener('click', function (e) {
      if (e.target.closest('.bt-lock-x') || e.target === box) close();
      else if (e.target.closest('.bt-lock-c')) {
        var b = e.target.closest('.bt-lock-c'), done = function () { b.textContent = '✓ ' + t.ok; tmr = setTimeout(close, 900); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(sel).then(done, function () { try { document.execCommand('copy'); done(); } catch (er) {} });
        else { try { document.execCommand('copy'); done(); } catch (er) {} }
      }
    });
    tmr = setTimeout(close, dur * 1000);
  }
  document.addEventListener('keydown', function (e) {
    var k = (e.key || '').toLowerCase(), c = e.ctrlKey || e.metaKey;
    if (k === 'escape') { close(); return; }
    if (e.key === 'F12' || (c && e.shiftKey && (k === 'i' || k === 'j' || k === 'c')) || (e.metaKey && e.altKey && (k === 'i' || k === 'j' || k === 'c' || k === 'u')) || (c && !e.shiftKey && (k === 'u' || k === 's'))) {
      e.preventDefault(); e.stopPropagation(); show(); return false;
    }
  }, true);
  document.addEventListener('contextmenu', function (e) {
    if (e.target.closest && e.target.closest('a[href],input,textarea,select,[contenteditable="true"],.bt-lockw')) return;
    e.preventDefault(); var sel = String(window.getSelection ? window.getSelection() : '').trim() || rSel;
    show(e.clientX, e.clientY, sel);
  }, true);
  var rSel = '';
  document.addEventListener('mousedown', function (e) { if (e.button === 2) rSel = String(window.getSelection ? window.getSelection() : '').trim(); }, true);
})();
