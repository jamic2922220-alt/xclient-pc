
/* TOP-5 sarlavha + podium "onlayn TOP-3" belgisi */
(function(){var T={ru:['ТОП-5 · Премиум места','Платные места — всегда первыми на главной','занято','Занять место →','ОНЛАЙН ТОП-3'],
 uz:['TOP-5 · Premium joylar',"Pullik joylar — bosh sahifada doim birinchi",'band',"Joyni olish →",'ONLAYN TOP-3'],
 en:['TOP-5 · Premium spots','Paid spots — always first on the home page','taken','Get a spot →','ONLINE TOP-3']};
 function L(){var l;try{l=localStorage.getItem('boost_lang')}catch(e){}return T[l]?l:'ru'}
 var CR='<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 7l4.5 4L12 4l4.5 7L21 7l-2 12H5z"/></svg>';
 function run(){var t=T[L()],s=document.querySelector('.tm-top-a');
  if(s&&!document.querySelector('.btt-head')){var n=0,all=s.querySelectorAll('.top-box');all.forEach(function(b){if(!b.classList.contains('bt-fix-promo-box')&&!b.querySelector('.top-free-hostname'))n++});
   var h=document.createElement('div');h.className='btt-head';h.innerHTML='<span class="btt-crown">'+CR+'</span><span class="btt-tt"><b>'+t[0]+'</b><small>'+t[1]+'</small></span><span class="btt-cnt"><span>'+n+'/5 '+t[2]+'</span><a href="/listing/">'+t[3]+'</a></span>';
   s.parentNode.insertBefore(h,s)}
  var ph=document.querySelector('.btx-podium-head h2');if(ph&&!ph.querySelector('.btt-live')){var b=document.createElement('span');b.className='btt-live';b.innerHTML='<i></i>'+t[4];ph.insertBefore(b,ph.firstChild)}}
 document.addEventListener('DOMContentLoaded',run);var k=0,iv=setInterval(function(){run();if(++k>10)clearInterval(iv)},1000)})();
