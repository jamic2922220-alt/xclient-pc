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
