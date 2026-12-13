/* R6 — xizmat bo'limlarini tablarga aylantirish */
(function(){
  if(!/^\/listing\/?/.test(location.pathname)) return;
  function build(){
    var ss=[].slice.call(document.querySelectorAll('section.boost-listing-section.bts')); if(ss.length<2) return false;
    if(document.querySelector('.btx-svtabs')) return true;
    var bar=document.createElement('div'); bar.className='btx-svtabs';
    var cur=null; try{cur=localStorage.getItem('btx_svtab')}catch(e){}
    if(!ss.some(function(s){return s.getAttribute('data-service')===cur})){
      var withS=ss.filter(function(s){return s.querySelector('.bts-card')}); cur=(withS[0]||ss[0]).getAttribute('data-service');
    }
    ss.forEach(function(s){
      var k=s.getAttribute('data-service'), h=s.querySelector('.boost-service-title h4');
      var b=document.createElement('button'); b.type='button'; b.setAttribute('data-s',k);
      var name=h?h.textContent.replace(/\s+/g,' ').trim():k; var parts=name.split(' '); name=parts[parts.length-1]||name;
      b.appendChild(document.createTextNode(name));
      var i=document.createElement('i'); i.textContent=s.querySelectorAll('.bts-card').length; b.appendChild(i);
      b.addEventListener('click',function(){show(k)}); bar.appendChild(b);
    });
    ss[0].parentNode.insertBefore(bar,ss[0]);
    function show(k){ ss.forEach(function(s){s.classList.toggle('btx-off',s.getAttribute('data-service')!==k)});
      [].forEach.call(bar.children,function(b){b.classList.toggle('on',b.getAttribute('data-s')===k)});
      try{localStorage.setItem('btx_svtab',k)}catch(e){} }
    show(cur); return true;
  }
  var n=0,iv=setInterval(function(){ if(build()||++n>40) clearInterval(iv); },400);
})();
