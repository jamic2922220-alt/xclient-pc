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

/* podium: xarita rasmi yo'q bo'lsa radar fon */
(function(){function chk(){document.querySelectorAll('.btx-pod:not([data-btnm])').forEach(function(p){p.setAttribute('data-btnm','1');
 var m=(p.getAttribute('style')||'').match(/url\(["']?([^"')]+)/);if(!m){p.classList.add('btn-nomap');return}
 var i=new Image();i.onerror=function(){p.classList.add('btn-nomap')};i.src=m[1]})}
 setInterval(chk,1500);document.addEventListener('DOMContentLoaded',chk)})();
