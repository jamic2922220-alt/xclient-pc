/* Xizmatlar jadvali: sarlavha qatori + band foizi (--pct) */
(function(){
  function run(){
    var box=document.querySelector('.btr-prices'); if(!box) return false;
    var L={ru:['Услуга','Цена','Занято','Места',''],uz:['Xizmat','Narx','Band',"O'rinlar",''],en:['Service','Price','Taken','Slots','']};
    var lang='ru'; try{lang=localStorage.getItem('boost_lang')||'ru'}catch(e){}
    var t=L[lang]||L.ru;
    if(!box.querySelector('.btx-jh')){
      var h=document.createElement('div'); h.className='btx-jh';
      t.forEach(function(s){var e=document.createElement('span');e.textContent=s;h.appendChild(e)});
      box.insertBefore(h,box.firstChild);
    }
    box.querySelectorAll('.btr-pc').forEach(function(c){
      var b=c.querySelector('.btr-sl b'); if(!b) return;
      var m=b.textContent.match(/(\d+)\s*\/\s*(\d+)/); if(!m) return;
      var a=+m[1], z=+m[2], p=z?Math.min(100,Math.round(a*100/z)):0;
      c.style.setProperty('--pct',p+'%'); c.style.setProperty('--pn',p);
      c.classList.toggle('btx-full',a>=z);
    });
    return true;
  }
  var k=0,iv=setInterval(function(){ run(); if(++k>20) clearInterval(iv); },500);
  if(document.readyState!=='loading') run(); else document.addEventListener('DOMContentLoaded',run);
})();
