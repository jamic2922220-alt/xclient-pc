/* D6 — bo'limlarni akkordeonga aylantirish */
(function(){
  if(!/^\/listing\/?/.test(location.pathname)) return;
  function build(){
    var ss=[].slice.call(document.querySelectorAll('section.boost-listing-section.bts')); if(!ss.length) return false;
    if(ss[0].querySelector('.btx-acc-ch')) return true;
    var opened=false;
    ss.forEach(function(s){
      var t=s.querySelector('.boost-service-title'); if(!t) return;
      var c=s.querySelector('.bts-card'), sum=document.createElement('span'); sum.className='btx-acc-sum';
      if(c){ var n=c.querySelector('.bts-name'), l=c.querySelector('.bts-lbl b'), m=c.getAttribute('data-mx');
        var sp=document.createElement('span'); sp.textContent='#1'; var b=document.createElement('b'); b.textContent=n?n.textContent.trim():''; var i=document.createElement('i'); i.textContent=(l?l.textContent:'')+(m?'/'+m:'');
        sum.appendChild(sp); sum.appendChild(b); sum.appendChild(i); }
      var st=t.querySelector('.boost-service-state'); t.insertBefore(sum,st||null);
      var ch=document.createElement('span'); ch.className='btx-acc-ch'; t.appendChild(ch);
      if(c&&!opened){ s.classList.add('btx-open'); opened=true; }
      t.addEventListener('click',function(e){ if(e.target.closest('a,button')) return; s.classList.toggle('btx-open'); });
    });
    return true;
  }
  var n=0,iv=setInterval(function(){ if(build()||++n>40) clearInterval(iv); },400);
})();
