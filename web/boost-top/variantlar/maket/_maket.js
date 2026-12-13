/* Maket: aylana to'lishi (--rp) o'yinchilar soni/maksimumdan */
(function(){
  if(!/^\/listing\/?/.test(location.pathname)) return;
  function run(){ [].forEach.call(document.querySelectorAll('.bts .bts-ring'),function(r){
    var b=r.querySelector('.bts-lbl b'), m=+r.getAttribute('data-mx')||+(r.closest('.bts-card')||r).getAttribute('data-mx')||0, p=b?parseInt(b.textContent,10):+r.getAttribute('data-pl');
    if(m>0&&!isNaN(p)) r.style.setProperty('--rp',Math.min(100,Math.round(p*100/m))+'%');
  }); }
  run(); setInterval(run,3000); document.addEventListener('DOMContentLoaded',run);
})();
