/* bt-lower1.js — bosh sahifadagi serverlar jadvalini o'yinchilar soni bo'yicha (ko'pdan kamga) tartiblaydi. */
(function () {
  if (!document.documentElement.classList.contains('btr-home')) return;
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
