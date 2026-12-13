/* Sahifa foni: chetdagi bo'sh joy kengligini o'lchab, --sw ga yozadi */
(function () {
  var h = document.documentElement;
  function m() { var c = document.querySelector('.tm-container') || document.querySelector('.uk-container'); if (!c) return; var l = c.getBoundingClientRect().left; h.style.setProperty('--sw', Math.max(0, Math.round(l)) + 'px'); h.classList.toggle('btf-on', l >= 110); }
  m(); window.addEventListener('resize', m); document.addEventListener('DOMContentLoaded', m); setTimeout(m, 1500);
})();
