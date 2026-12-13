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
    document.querySelectorAll('td.boost-server-name a[href*="/servers/"], a.btx-pod-name, a.boost-side-item[href*="/servers/"] .boost-side-item-name').forEach(function (a) {
      var link = a.closest('a[href*="/servers/"]') || a, n = ORIG[ipOf(link)];
      if (!n || a.getAttribute('data-btn') === n) return;
      if (a.querySelector('[data-btn]')) return;
      var fs = getComputedStyle(a).fontSize;
      a.style.setProperty('--btn-fs', fs);
      a.setAttribute('data-btn', n);
      a.title = n;
    });
  }
  grab();
  function run() { grab(); apply(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  var k = 0, iv = setInterval(function () { run(); if (++k > 25) clearInterval(iv); }, 400);
})();

/* Bosh sahifa: hero ostidagi bo'sh joyga "Сейчас в топе" — eng ko'p o'yinchili 3 server (jadvaldan olinadi). */
(function () {
  if (!/^\/(index\.php)?$/.test(location.pathname)) return;
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt != null) e.textContent = txt; return e; }
  var last = '';
  function render() {
    var hero = document.querySelector('.bt-hero'), tb = document.querySelector('#all_servers tbody');
    if (!hero || !tb) return;
    var rows = Array.prototype.filter.call(tb.children, function (r) { return r.tagName === 'TR' && r.id !== 'empty'; });
    var data = rows.map(function (r) {
      var a = r.querySelector('td.boost-server-name a'), pl = (r.querySelector('.boost-server-players') || {}).textContent || '';
      var m = pl.match(/(\d+)\s*\/\s*(\d+)/), c = r.querySelector('a.btx-connect'), x = r.querySelector('a.bt-xc');
      return { n: a ? (a.getAttribute('data-btn') || a.textContent.replace(/\s+/g, ' ').trim()) : '', h: a ? a.getAttribute('href') : '#',
        p: m ? +m[1] : 0, mx: m ? +m[2] : 0, c: c ? c.getAttribute('href') : '', x: x ? x.getAttribute('href') : '',
        map: (r.getAttribute('data-boost-map') || '') };
    }).filter(function (d) { return d.n && d.p > 0; }).sort(function (a, b) { return b.p - a.p || b.mx - a.mx; }).slice(0, 3);
    if (!data.length) return;
    var key = JSON.stringify(data); var ex = hero.querySelector('.btl-now'), kp0 = hero.querySelector('.bt-kpis'); if (key === last && ex && (!kp0 || kp0.nextSibling === ex)) return; last = key;
    var box = hero.querySelector('.btl-now');
    if (!box) box = el('div', 'btl-now');
    var kp = hero.querySelector('.bt-kpis');
    if (kp && kp.nextSibling !== box) hero.insertBefore(box, kp.nextSibling); else if (!kp && box.parentNode !== hero) hero.appendChild(box);
    box.textContent = '';
    var head = el('div', 'btl-now-h'); head.appendChild(el('b', null, 'Сейчас в топе')); head.appendChild(el('span', 'btl-live', 'LIVE'));
    box.appendChild(head);
    var list = el('div', 'btl-now-l');
    data.forEach(function (d, i) {
      var it = el('div', 'btl-now-i btl-m' + (i + 1));
      it.appendChild(el('span', 'btl-rk', String(i + 1)));
      var tx = el('a', 'btl-tx'); tx.href = d.h;
      tx.appendChild(el('span', 'btl-nm', d.n));
      tx.appendChild(el('small', 'btl-mp', d.map));
      it.appendChild(tx);
      var pc = Math.min(100, d.mx ? Math.round(d.p / d.mx * 100) : 0);
      var pl = el('span', 'btl-pl'); pl.appendChild(el('strong', null, d.p + '/' + d.mx));
      var bar = el('i', 'btl-bar'); var f = el('i'); f.style.width = pc + '%'; bar.appendChild(f); pl.appendChild(bar);
      it.appendChild(pl);
      if (d.c) { var go = el('a', 'btl-go', 'Играть'); go.href = d.c; go.title = 'Подключиться'; it.appendChild(go); }
      list.appendChild(it);
    });
    box.appendChild(list);
  }
  function start() { render(); var k = 0, iv = setInterval(function () { render(); if (++k > 30) clearInterval(iv); }, 500); setInterval(render, 30000); }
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
