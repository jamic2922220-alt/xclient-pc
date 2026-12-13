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
    var l = lg(), box = hero.querySelector('.btl-about'), kp = hero.querySelector('.bt-kpis');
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

/* Lenta: fine-boost uslubidagi jonli statistika tasmasi. Ma'lumot faqat sahifadagi jadvaldan olinadi. */
(function () {
  var T = { ru: { sv: 'серверов', on: 'онлайн', fill: 'заполненность', most: 'Больше всего игроков', top: 'TOP' },
            uz: { sv: 'server', on: 'onlayn', fill: 'bandlik', most: "Eng ko'p o'yinchi", top: 'TOP' },
            en: { sv: 'servers', on: 'online', fill: 'filled', most: 'Most players', top: 'TOP' } };
  function lg() { var l = 'ru'; try { l = localStorage.getItem('boost_lang') || 'ru'; } catch (e) {} return T[l] ? l : 'ru'; }
  function el(t, c, txt) { var e = document.createElement(t); if (c) e.className = c; if (txt != null) e.textContent = txt; return e; }
  function fmt(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  var last = '';
  function render() {
    var tk = document.getElementById('boostServiceTicker'), rows = document.querySelectorAll('#all_servers tbody tr[data-boost-status]');
    if (!tk || !rows.length) return;
    var sv = 0, pl = 0, sl = 0, best = null;
    Array.prototype.forEach.call(rows, function (r) {
      var m = ((r.querySelector('.boost-server-players') || {}).textContent || '').match(/(\d+)\s*\/\s*(\d+)/); if (!m) return;
      var p = +m[1], mx = +m[2], on = r.getAttribute('data-boost-status') !== 'offline';
      if (on) { sv++; pl += p; sl += mx; }
      if (!best || p > best.p || (p === best.p && mx > best.mx)) {
        var a = r.querySelector('td.boost-server-name a');
        best = { p: p, mx: mx, n: a ? (a.getAttribute('data-btn') || a.textContent.replace(/\s+/g, ' ').trim()) : '', h: a ? a.getAttribute('href') : '#', map: r.getAttribute('data-boost-map') || '' };
      }
    });
    var t = T[lg()], key = [lg(), sv, pl, sl, best && best.n, best && best.p].join('|');
    var bar = tk.querySelector('.btl-strip'); if (bar && key === last) return; last = key;
    if (!bar) { bar = el('div', 'btl-strip'); tk.insertBefore(bar, tk.firstChild); document.documentElement.classList.add('btl-lenta'); }
    bar.textContent = '';
    bar.appendChild(el('span', 'btl-b-live', 'LIVE'));
    [[sv, t.sv], [fmt(pl), t.on], [(sl ? Math.round(pl / sl * 100) : 0) + '%', t.fill]].forEach(function (k, i) {
      var s = el('span', 'btl-b-k btl-b-k' + i); s.appendChild(el('b', null, String(k[0]))); s.appendChild(el('span', null, k[1])); bar.appendChild(s);
    });
    if (best && best.p > 0) {
      var tp = el('span', 'btl-b-top'); tp.appendChild(el('em', null, t.most));
      var a = el('a', 'btl-b-nm'); a.href = best.h;
      a.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#f5b301" d="M3 18h18l-1.5-9-4.5 4-3-7-3 7-4.5-4z"/></svg>';
      a.appendChild(el('span', null, best.n)); tp.appendChild(a);
      if (best.map) tp.appendChild(el('small', null, best.map));
      var b = el('b', 'btl-b-pl'); b.appendChild(document.createTextNode(String(best.p))); b.appendChild(el('i', null, '/' + best.mx)); tp.appendChild(b);
      bar.appendChild(tp);
    }
    if (!tk.querySelector('.btl-line')) { var ln = el('span', 'btl-line'); ln.setAttribute('aria-hidden', 'true'); ln.appendChild(el('i')); tk.appendChild(ln); }
    var trk = tk.querySelector('.boost-ticker-track');
    if (trk && trk.children.length && !tk.querySelector('.btl-b-tl')) tk.insertBefore(el('span', 'btl-b-tl', t.top), trk);
  }
  function start() { render(); var k = 0, iv = setInterval(function () { render(); if (++k > 30) clearInterval(iv); }, 500); setInterval(render, 30000); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
