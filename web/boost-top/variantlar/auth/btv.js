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
    root.classList.add('btv-on', isReg ? 'btv-reg' : 'btv-auth');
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
