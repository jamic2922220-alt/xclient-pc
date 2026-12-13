/* BOOST-TOP — "Palitra": mavzu (tizim/kun/tun), burchaklar, tayyor to'plamlar,
   fon (chuqurlik, ton, shapka, kartochkalar) va aksent rangi + yorqinlik.
   Kun va tun mavzulari alohida sozlanadi. Hammasi brauzerda saqlanadi:
     boost_theme      - 'light' | 'dark' (main.tpl boshidagi skript o'qiydi)
     bt_pal           - JSON sozlamalar
     bt_pal_css       - tayyor CSS (main.tpl boshida darhol qo'yiladi -> sahifa "yaltillamaydi")
     boost_palette    - eski 5 rangli tanlov (orqaga moslik)  */
(function () {
  'use strict';
  var root = document.documentElement;
  var KEY = 'bt_pal', CSS_KEY = 'bt_pal_css';

  /* ---------- matnlar ---------- */
  var T = {
    ru: { title: 'Палитра', theme: 'Тема', sys: 'Как в системе', light: 'Светлая', dark: 'Тёмная', corners: 'Углы',
          sharp: 'Острые', soft: 'Мягкие', round: 'Круглые', presets: 'Наборы', bgL: 'Фон светлой темы', bgD: 'Фон тёмной темы',
          depth: 'Глубина', tone: 'Тон', head: 'Шапка', cards: 'Карточки', accent: 'Акцент', bright: 'Яркость',
          note: 'Светлая и тёмная темы настраиваются отдельно.', undo: 'Вернуть', reset: 'Сбросить', close: 'Закрыть', btn: 'Палитра' },
    uz: { title: 'Palitra', theme: 'Mavzu', sys: 'Tizimdagidek', light: 'Kunduzgi', dark: 'Tungi', corners: 'Burchaklar',
          sharp: "O'tkir", soft: 'Yumshoq', round: 'Dumaloq', presets: "To'plamlar", bgL: 'Kunduzgi fon', bgD: 'Tungi fon',
          depth: 'Chuqurlik', tone: 'Ton', head: 'Shapka', cards: 'Kartochkalar', accent: 'Aksent', bright: 'Yorqinlik',
          note: 'Kunduzgi va tungi mavzu alohida sozlanadi.', undo: 'Qaytarish', reset: 'Tiklash', close: 'Yopish', btn: 'Palitra' },
    en: { title: 'Palette', theme: 'Theme', sys: 'System', light: 'Light', dark: 'Dark', corners: 'Corners',
          sharp: 'Sharp', soft: 'Soft', round: 'Round', presets: 'Presets', bgL: 'Light theme background', bgD: 'Dark theme background',
          depth: 'Depth', tone: 'Tone', head: 'Header', cards: 'Cards', accent: 'Accent', bright: 'Brightness',
          note: 'Light and dark themes are set separately.', undo: 'Undo', reset: 'Reset', close: 'Close', btn: 'Palette' }
  };
  function lang() { try { var l = localStorage.getItem('boost_lang'); return T[l] ? l : 'ru'; } catch (e) { return 'ru'; } }
  function t(k) { return T[lang()][k] || T.ru[k]; }

  /* ---------- ranglar ---------- */
  var SWATCH = ['#a0522d', '#8b6914', '#0e7490', '#2b6cb0', '#1a7a6a',
                '#3b7a35', '#b03a3a', '#6b46c1', '#b8630a', '#6b6b1e',
                '#4a5568', '#c24a8a', '#4361ee', '#2f855a', '#8b7344',
                '#2563eb', '#059669', '#7c3aed', '#dc2626', '#ff6b00'];
  /* eski 5 ta palitra nomi -> rang */
  var OLD = { ocean: '#2563eb', emerald: '#059669', violet: '#7c3aed', crimson: '#dc2626', orange: '#ff6b00' };
  /* tayyor to'plamlar: fon (chuqurlik, ton, shapka, kartochka) + aksent */
  var PRESETS = [
    ['copper',  { ru: 'Медь', uz: 'Mis', en: 'Copper' },        { depth: 45, tone: 12, head: 40, card: 25, accent: '#a0522d', bright: 50 }],
    ['graphite',{ ru: 'Графит', uz: 'Grafit', en: 'Graphite' },  { depth: 40, tone: 88, head: 45, card: 20, accent: '#4a5568', bright: 50 }],
    ['classic', { ru: 'Классика', uz: 'Klassika', en: 'Classic' },{ depth: 30, tone: 80, head: 20, card: 0,  accent: '#0e7490', bright: 50 }],
    ['olive',   { ru: 'Олива', uz: 'Zaytun', en: 'Olive' },      { depth: 40, tone: 20, head: 35, card: 30, accent: '#b8630a', bright: 50 }],
    ['goldsrc', { ru: 'GoldSrc', uz: 'GoldSrc', en: 'GoldSrc' },  { depth: 70, tone: 30, head: 65, card: 50, accent: '#6b6b1e', bright: 50 }],
    ['retro',   { ru: 'Ретро', uz: 'Retro', en: 'Retro' },       { depth: 50, tone: 38, head: 50, card: 40, accent: '#8b7344', bright: 50 }]
  ];
  var DEF_BG = { depth: 50, tone: 75, head: 50, card: 50 };

  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function lerp(a, b, k) { return a + (b - a) * k; }
  function hex2rgb(h) { h = h.replace('#', ''); if (h.length === 3) h = h.replace(/./g, '$&$&'); var n = parseInt(h, 16); return [n >> 16 & 255, n >> 8 & 255, n & 255]; }
  function rgb2hsl(c) {
    var r = c[0] / 255, g = c[1] / 255, b = c[2] / 255, mx = Math.max(r, g, b), mn = Math.min(r, g, b), h = 0, s = 0, l = (mx + mn) / 2, d = mx - mn;
    if (d) { s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn); h = mx === r ? (g - b) / d + (g < b ? 6 : 0) : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h *= 60; }
    return [h, s * 100, l * 100];
  }
  function hsl2rgb(h, s, l) {
    s /= 100; l /= 100; h = ((h % 360) + 360) % 360;
    var k = function (n) { return (n + h / 30) % 12; }, a = s * Math.min(l, 1 - l);
    var f = function (n) { return Math.round(255 * (l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1))))); };
    return [f(0), f(8), f(4)];
  }
  function hex(c) { return '#' + c.map(function (x) { return ('0' + clamp(x, 0, 255).toString(16)).slice(-2); }).join(''); }
  function hsl(h, s, l) { return hex(hsl2rgb(h, clamp(s, 0, 100), clamp(l, 0, 100))); }
  function lum(c) { var a = c.map(function (v) { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * a[0] + .7152 * a[1] + .0722 * a[2]; }

  /* ---------- sozlamalar ---------- */
  function blank() { return { mode: 'dark', corner: 'round', light: {}, dark: {} }; }
  function load() {
    var s = null;
    try { s = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) {}
    if (!s || typeof s !== 'object') {
      s = blank();
      try { s.mode = localStorage.getItem('boost_theme') || 'dark'; } catch (e) {}
      var old = null; try { old = localStorage.getItem('boost_palette'); } catch (e) {}
      if (old && OLD[old] && old !== 'ocean') { s.light.accent = OLD[old]; s.dark.accent = OLD[old]; }
    }
    s.light = s.light || {}; s.dark = s.dark || {};
    if (['system', 'light', 'dark'].indexOf(s.mode) < 0) s.mode = 'dark';
    if (['sharp', 'soft', 'round'].indexOf(s.corner) < 0) s.corner = 'round';
    return s;
  }
  var S = load();
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  function effTheme() { return S.mode === 'system' ? (mq && mq.matches ? 'dark' : 'light') : S.mode; }

  /* ---------- CSS yasash ---------- */
  function accentVars(th, o) {
    if (!o.accent) return '';
    var b = o.bright == null ? 50 : o.bright, h = rgb2hsl(hex2rgb(o.accent));
    var L = clamp(h[2] + (b - 50) * 0.5 + (th === 'dark' ? 8 : 0), 18, 82), S_ = h[1];
    var acc = hsl2rgb(h[0], S_, L), dk = hsl2rgb(h[0], S_, L - 8), li = hsl2rgb(h[0], clamp(S_ + 5, 0, 100), clamp(L + 18, 0, 90));
    var on = lum(acc) > .42 ? '#10131a' : '#ffffff';
    var v = '--boost-accent:' + hex(acc) + ';--boost-accent-dark:' + hex(dk) + ';--boost-blue:' + hex(acc) +
      ';--bt-accent-light:' + hex(li) + ';--bt-accent-rgb:' + acc.join(',') + ';--bt-accent-light-rgb:' + li.join(',') + ';--bt-on-accent:' + on + ';';
    if (th === 'dark') v += '--bt-accent-soft:rgba(' + acc.join(',') + ',.15);--bt-accent-soft-border:rgba(' + acc.join(',') + ',.38);';
    else v += '--bt-accent-soft:' + hsl(h[0], Math.min(S_, 80), 96) + ';--bt-accent-soft-border:' + hsl(h[0], Math.min(S_, 70), 84) + ';';
    return v;
  }
  function bgVars(th, o) {
    if (o.depth == null) return { v: '', head: '' };
    var d = o.depth / 100, hue = lerp(68, 222, o.tone / 100), hk = o.head / 100, ck = o.card / 100, bg, sf, soft, line, text, muted, head, sat;
    if (th === 'light') {
      sat = lerp(14, 22, d);
      var bL = 99 - d * 12;
      bg = hsl(hue, sat, bL);
      sf = hsl(hue, sat * ck, lerp(100, bL + 2.5, ck));
      soft = hsl(hue, sat, bL - 2.5);
      line = hsl(hue, sat * .8, bL - 10);
      text = hsl(hue, 30, 11); muted = hsl(hue, 12, 38);
      head = hsl(hue, sat * hk, lerp(100, bL - 3, hk));
    } else {
      sat = lerp(30, 22, d);
      var dL = 14 - d * 10;
      bg = hsl(hue, sat, dL);
      sf = hsl(hue, sat, dL + lerp(2.5, 10, ck));
      soft = hsl(hue, sat, dL + lerp(1.5, 6, ck));
      line = hsl(hue, sat * .8, dL + 13);
      text = hsl(hue, 20, 95); muted = hsl(hue, 12, 70);
      head = hsl(hue, sat, dL + lerp(1.5, 11, hk));
    }
    return { v: '--boost-bg:' + bg + ';--boost-surface:' + sf + ';--boost-surface-soft:' + soft + ';--boost-line:' + line +
      ';--boost-text:' + text + ';--boost-muted:' + muted + ';--btp-head:' + head + ';', head: head };
  }
  function themeCss(th) {
    var o = S[th] || {}, a = accentVars(th, o), b = bgVars(th, o), sel = 'html:root[data-theme="' + th + '"]', out = '';
    if (a || b.v) out += sel + '{' + (a + b.v).replace(/;/g, ' !important;') + '}';
    if (b.v) {
      out += sel + ' body,' + sel + ' .tm-page-bg{background-color:var(--boost-bg) !important}';
      out += sel + ' .boost-sticky-header,' + sel + ' .tm-headerbar-top,' + sel + ' .tm-headerbar{background-color:color-mix(in srgb,var(--btp-head) 94%,transparent) !important}';
    }
    return out;
  }

  /* burchaklar: saytdagi har bir border-radius qoidasini kichraytirib nusxa olamiz */
  var radCache = { key: '', css: '' };
  /* qiymatni kichraytiramiz; doira/tabletka (>=40px, %) va mayda (<3px) qiymatlar o'zgarmaydi */
  function scaleR(val, mode) {
    return val.split(/\s+/).map(function (p) {
      var m = /^([\d.]+)px$/.exec(p);
      if (!m) return p;
      var n = parseFloat(m[1]);
      if (n >= 40 || n < 3) return p;
      return (mode === 'sharp' ? Math.min(n, 2) : Math.round(n * 0.5)) + 'px';
    }).join(' ');
  }
  var LONG = ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'];
  function prefix(sel, mode) {
    var a = 'html[data-bt-r="' + mode + '"]';
    return sel.split(',').map(function (s) {
      s = s.trim();
      if (!s) return '';
      if (/^(html|:root)\b/.test(s)) return s.replace(/^(html|:root)/, a);
      return a + ' ' + s;
    }).filter(Boolean).join(',');
  }
  function walk(rules, mode, out) {
    for (var i = 0; i < rules.length; i++) {
      var r = rules[i];
      if (r.cssRules && r.type !== 1) {
        var inner = []; walk(r.cssRules, mode, inner);
        if (inner.length && r.media) out.push('@media ' + r.media.mediaText + '{' + inner.join('') + '}');
        else if (inner.length && r.type === 12) out.push('@supports ' + r.conditionText + '{' + inner.join('') + '}');
        continue;
      }
      if (r.type !== 1 || !r.style) continue;
      var st = r.style, sel = r.selectorText || '';
      if (/btp|bt-palette|bt-curtain/.test(sel)) continue;
      /* har bir radius qoidasining nusxasi (o'zgarmaganlari ham) - qoidalar orasidagi tartib saqlanadi */
      var decl = '';
      LONG.forEach(function (p) {
        var v = st.getPropertyValue(p); if (!v || /var\(|calc\(|inherit|initial|unset/.test(v)) return;
        decl += p + ':' + scaleR(v.trim(), mode) + (st.getPropertyPriority(p) ? ' !important' : '') + ';';
      });
      if (decl && sel) { try { out.push(prefix(sel, mode) + '{' + decl + '}'); } catch (e) {} }
    }
  }
  function radiusCss(mode) {
    if (mode === 'round') return '';
    var sheets = document.styleSheets, key = mode + ':' + sheets.length;
    if (radCache.key === key) return radCache.css;
    var out = [];
    for (var i = 0; i < sheets.length; i++) {
      var rules = null;
      try { rules = sheets[i].cssRules; } catch (e) { continue; }
      if (rules) walk(rules, mode, out);
    }
    /* inline style="border-radius:..." bo'lgan yirik bloklar uchun umumiy qoida */
    radCache = { key: key, css: out.join('\n') };
    return radCache.css;
  }

  var styleEl = null;
  function apply(save) {
    var th = effTheme();
    root.setAttribute('data-theme', th);
    root.setAttribute('data-bt-r', S.corner);
    var cur = S[th] || {};
    /* eski CSS ([data-palette]) bilan to'qnashmasin */
    root.setAttribute('data-palette', cur.accent ? 'custom' : 'ocean');
    var css = themeCss('light') + themeCss('dark') + radiusCss(S.corner);
    if (!styleEl) {
      styleEl = document.getElementById('btPalEarly') || document.createElement('style');
      styleEl.id = 'btPalEarly';
    }
    styleEl.textContent = css;
    /* har doim eng oxirida tursin */
    if (styleEl.parentNode !== document.head || document.head.lastElementChild !== styleEl) document.head.appendChild(styleEl);
    if (save !== false) {
      try {
        localStorage.setItem(KEY, JSON.stringify(S));
        localStorage.setItem(CSS_KEY, css);
        localStorage.setItem('boost_theme', th);
        localStorage.setItem('boost_theme_mode', S.mode);
        localStorage.setItem('boost_palette', 'ocean');
      } catch (e) {}
    }
    document.querySelectorAll('.boost-theme-toggle .opt').forEach(function (el) { el.classList.toggle('on', el.classList.contains('opt-' + th)); });
    syncBtn();
    try { window.dispatchEvent(new CustomEvent('boost:palette', { detail: th })); } catch (e) {}
  }
  function animate() { root.classList.add('bt-anim'); clearTimeout(animate.t); animate.t = setTimeout(function () { root.classList.remove('bt-anim'); }, 350); }

  function curAccent() { return getComputedStyle(root).getPropertyValue('--boost-accent').trim() || '#2563eb'; }
  function syncBtn() {
    document.querySelectorAll('.bt-pal-cur').forEach(function (b) {
      var dot = b.querySelector('span'); if (dot) dot.style.background = curAccent();
      b.setAttribute('aria-label', t('btn')); b.title = t('btn');
    });
  }

  /* eski API: boostSetPalette('emerald') */
  window.boostSetPalette = function (p) {
    if (!OLD[p]) return;
    var th = effTheme(); animate();
    S[th].accent = p === 'ocean' ? undefined : OLD[p]; S[th].bright = 50;
    apply(); render();
  };
  /* kun/tun tugmasi (menu.tpl) bosilsa — rejim aniq tanlangan bo'ladi */
  function hookTheme() {
    var orig = window.boostSetTheme;
    if (typeof orig !== 'function' || orig.__btp) return;
    var w = function (th) { orig(th); if (th === 'light' || th === 'dark') { S.mode = th; apply(); render(); } };
    w.__btp = true; window.boostSetTheme = w;
  }

  /* ---------- oyna ---------- */
  var ov = null, snap = null;
  function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
  function seg(items, val, on) {
    var w = el('div', 'btp-seg'); w.setAttribute('role', 'group');
    items.forEach(function (it) {
      var b = el('button'); b.type = 'button'; b.textContent = t(it); b.setAttribute('aria-pressed', String(it === val));
      b.addEventListener('click', function () { on(it); });
      w.appendChild(b);
    });
    return w;
  }
  function slider(label, val, track, on) {
    var row = el('label', 'btp-sl'), s = el('span'), r = el('input');
    s.textContent = label; r.type = 'range'; r.min = 0; r.max = 100; r.value = val;
    if (track) r.style.setProperty('--tr', track);
    r.addEventListener('input', function () { on(+r.value); });
    row.appendChild(s); row.appendChild(r); return row;
  }
  function changed() { return JSON.stringify(S) !== snap; }
  function render() {
    if (!ov || ov.hidden) return;
    var th = effTheme(), o = S[th], box = ov.querySelector('.btp-body'), focus = document.activeElement, fi = -1;
    var all = ov.querySelectorAll('button,input'); for (var i = 0; i < all.length; i++) if (all[i] === focus) fi = i;
    box.innerHTML = '';
    var g = el('div', 'btp-grid'), c1 = el('div', 'btp-col'), c2 = el('div', 'btp-col');
    var L = function (k) { var x = el('div', 'btp-lb'); x.textContent = typeof k === 'string' && T.ru[k] ? t(k) : k; return x; };

    c1.appendChild(L('theme'));
    var modes = { system: 'sys', light: 'light', dark: 'dark' };
    var sm = seg(['sys', 'light', 'dark'], modes[S.mode], function (k) { animate(); S.mode = k === 'sys' ? 'system' : k; apply(); render(); });
    c1.appendChild(sm);
    c1.appendChild(L('corners'));
    c1.appendChild(seg(['sharp', 'soft', 'round'], S.corner, function (k) { S.corner = k; apply(); render(); }));
    c1.appendChild(L('presets'));
    var pre = el('div', 'btp-pre');
    PRESETS.forEach(function (p) {
      var cfg = p[2], b = el('button'); b.type = 'button';
      var prev = bgVars(th, cfg), bgc = /--boost-bg:([^;]+)/.exec(prev.v)[1];
      var acc = hex(hsl2rgb.apply(null, (function () { var h = rgb2hsl(hex2rgb(cfg.accent)); return [h[0], h[1], clamp(h[2] + (th === 'dark' ? 8 : 0), 18, 82)]; })()));
      b.innerHTML = '<i style="background:' + bgc + '"><b style="background:' + acc + '"></b></i><span></span>';
      b.querySelector('span').textContent = p[1][lang()] || p[1].ru;
      var on = o.depth === cfg.depth && o.tone === cfg.tone && o.accent === cfg.accent;
      b.setAttribute('aria-pressed', String(!!on));
      b.addEventListener('click', function () { animate(); S[th] = JSON.parse(JSON.stringify(cfg)); apply(); render(); });
      pre.appendChild(b);
    });
    c1.appendChild(pre);

    c2.appendChild(L(th === 'dark' ? 'bgD' : 'bgL'));
    var v = function (k) { return o[k] == null ? DEF_BG[k] : o[k]; };
    var setBg = function (k) { return function (x) { if (o.depth == null) { o.depth = DEF_BG.depth; o.tone = DEF_BG.tone; o.head = DEF_BG.head; o.card = DEF_BG.card; } o[k] = x; apply(); }; };
    var toneTrack = 'linear-gradient(90deg,' + hsl(68, 30, th === 'dark' ? 30 : 70) + ',' + hsl(145, 22, th === 'dark' ? 30 : 72) + ',' + hsl(222, 30, th === 'dark' ? 32 : 72) + ')';
    c2.appendChild(slider(t('depth'), v('depth'), null, setBg('depth')));
    c2.appendChild(slider(t('tone'), v('tone'), toneTrack, setBg('tone')));
    c2.appendChild(slider(t('head'), v('head'), null, setBg('head')));
    c2.appendChild(slider(t('cards'), v('card'), null, setBg('card')));
    c2.appendChild(L('accent'));
    var sw = el('div', 'btp-sw'), curA = (o.accent || '').toLowerCase();
    SWATCH.forEach(function (c) {
      var b = el('button'); b.type = 'button'; b.style.background = c; b.style.color = c; b.title = c;
      b.setAttribute('aria-label', t('accent') + ' ' + c);
      b.setAttribute('aria-pressed', String(curA === c || (!curA && c === '#2563eb')));
      b.addEventListener('click', function () { animate(); o.accent = c; if (o.bright == null) o.bright = 50; apply(); render(); });
      sw.appendChild(b);
    });
    c2.appendChild(sw);
    var baseH = rgb2hsl(hex2rgb(o.accent || '#2563eb'));
    c2.appendChild(slider(t('bright'), o.bright == null ? 50 : o.bright,
      'linear-gradient(90deg,' + hsl(baseH[0], baseH[1], 22) + ',' + hsl(baseH[0], baseH[1], 50) + ',' + hsl(baseH[0], baseH[1], 76) + ')',
      function (x) { if (!o.accent) o.accent = '#2563eb'; o.bright = x; apply(); }));

    g.appendChild(c1); g.appendChild(c2); box.appendChild(g);
    ov.querySelector('.btp-hd h3').textContent = t('title');
    ov.querySelector('.btp-x').setAttribute('aria-label', t('close'));
    ov.querySelector('.btp-ft small').textContent = t('note');
    var bu = ov.querySelector('.btp-undo'), br = ov.querySelector('.btp-reset');
    bu.textContent = t('undo'); br.textContent = t('reset'); bu.disabled = !changed();
    if (fi >= 0) { var n = ov.querySelectorAll('button,input')[fi]; if (n) try { n.focus({ preventScroll: true }); } catch (e) {} }
  }
  function build() {
    ov = el('div', 'btp-ov'); ov.hidden = true;
    var p = el('div', 'btp'); p.setAttribute('role', 'dialog'); p.setAttribute('aria-modal', 'true');
    p.innerHTML = '<div class="btp-hd"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22a10 10 0 1 1 10-10c0 2.8-2.2 4-4.5 4H16a2 2 0 0 0-1.5 3.3A1.6 1.6 0 0 1 12 22z"/><circle cx="7.5" cy="10.5" r="1.2" fill="currentColor"/><circle cx="11" cy="6.8" r="1.2" fill="currentColor"/><circle cx="16" cy="8" r="1.2" fill="currentColor"/></svg><h3></h3>' +
      '<button type="button" class="btp-x"><svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 3l10 10M13 3L3 13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div>' +
      '<div class="btp-body"></div><div class="btp-ft"><small></small><button type="button" class="btp-undo"></button><button type="button" class="btp-reset"></button></div>';
    ov.appendChild(p);
    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
    p.querySelector('.btp-x').addEventListener('click', close);
    p.querySelector('.btp-undo').addEventListener('click', function () { animate(); S = JSON.parse(snap); apply(); render(); });
    p.querySelector('.btp-reset').addEventListener('click', function () {
      animate(); var m = S.mode; S = blank(); S.mode = m; apply(); render();
    });
    document.body.appendChild(ov);
  }
  var lastBtn = null;
  function open(btn) {
    if (!ov) build();
    lastBtn = btn || null;
    snap = JSON.stringify(S);
    ov.hidden = false; render();
    var f = ov.querySelector('.btp-seg button[aria-pressed="true"]'); if (f) try { f.focus({ preventScroll: true }); } catch (e) {}
    document.querySelectorAll('.bt-pal-cur').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); });
  }
  function close() {
    if (!ov || ov.hidden) return;
    ov.hidden = true;
    document.querySelectorAll('.bt-pal-cur').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    if (lastBtn) try { lastBtn.focus(); } catch (e) {}
  }
  window.boostOpenPalette = open;

  function makeBtn() {
    var wrap = el('div', 'bt-palette'), cur = el('button', 'bt-pal-cur');
    cur.type = 'button'; cur.setAttribute('aria-haspopup', 'dialog'); cur.setAttribute('aria-expanded', 'false');
    cur.innerHTML = '<span></span><svg width="10" height="6" viewBox="0 0 10 6" aria-hidden="true"><path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    cur.addEventListener('click', function (e) { e.stopPropagation(); open(cur); });
    wrap.appendChild(cur); return wrap;
  }

  function init() {
    hookTheme();
    var toggles = document.querySelectorAll('.boost-theme-toggle-compact');
    if (!toggles.length) toggles = document.querySelectorAll('.boost-theme-toggle');
    toggles.forEach(function (tg) {
      if (tg.previousElementSibling && tg.previousElementSibling.classList.contains('bt-palette')) return;
      tg.parentNode.insertBefore(makeBtn(), tg);
    });
    apply(false);
    /* boshqa CSS fayllar keyinroq yuklansa, burchaklarni qayta hisoblaymiz va keshni yangilaymiz */
    window.addEventListener('load', function () { hookTheme(); radCache.key = ''; apply(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    document.addEventListener('click', function (e) {
      if (e.target && e.target.closest && e.target.closest('.boost-lang-option, .boost-lang-pill')) setTimeout(function () { syncBtn(); render(); }, 100);
    });
    if (mq) {
      var onMq = function () { if (S.mode === 'system') { animate(); apply(); render(); } };
      if (mq.addEventListener) mq.addEventListener('change', onMq); else if (mq.addListener) mq.addListener(onMq);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
