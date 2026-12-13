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
  function loop() {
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
