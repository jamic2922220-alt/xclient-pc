
/* === Karta rasmi yo'q serverlar: o'zimiz chizgan CS uslubidagi rasm === */
(function(){
 var M=[[/^(zm|zombie|zp)_/,'ZM','#22c55e'],[/^awp_/,'AWP','#ef4444'],[/^aim_/,'AIM','#ec4899'],[/^fy_/,'FY','#a855f7'],[/^(jail|jb|ba_jail)/,'JAIL','#f97316'],
  [/^surf_/,'SURF','#06b6d4'],[/^(kz|bkz|bhop|xc)_/,'KZ','#14b8a6'],[/^(dm|gg|35hp|he)_/,'DM','#e11d48'],[/^(deathrun|dr)_/,'DR','#8b5cf6'],
  [/^css_/,'CSS','#0ea5e9'],[/^de_/,'DE','#f59e0b'],[/^cs_/,'CS','#3b82f6'],[/^as_/,'AS','#84cc16'],[/^(hns|hs)_/,'HNS','#d946ef']];
 var cache={};
 function ph(name){name=(name||'').toLowerCase().trim();if(cache[name])return cache[name];var m=['CS 1.6','#64748b'];
  for(var i=0;i<M.length;i++)if(M[i][0].test(name)){m=[M[i][1],M[i][2]];break}
  var c=m[1],t=m[0],fs=t.length>3?17:23;
  var s='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 90" preserveAspectRatio="xMidYMid slice">'+
   '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'+c+'" stop-opacity=".55"/><stop offset=".55" stop-color="#101827"/><stop offset="1" stop-color="#070b14"/></linearGradient>'+
   '<radialGradient id="r" cx=".74" cy=".42" r=".55"><stop offset="0" stop-color="'+c+'" stop-opacity=".5"/><stop offset="1" stop-color="'+c+'" stop-opacity="0"/></radialGradient>'+
   '<pattern id="p" width="10" height="10" patternUnits="userSpaceOnUse"><path d="M10 0H0V10" fill="none" stroke="#fff" stroke-opacity=".07"/></pattern></defs>'+
   '<rect width="160" height="90" fill="#0b1020"/><rect width="160" height="90" fill="url(#g)"/><rect width="160" height="90" fill="url(#p)"/><rect width="160" height="90" fill="url(#r)"/>'+
   '<g transform="translate(120 38)" fill="none" stroke="'+c+'"><circle r="9" stroke-opacity=".95" stroke-width="1.6"/><circle r="19" stroke-opacity=".6"/><circle r="29" stroke-opacity=".35"/>'+
   '<path d="M-38 0H-12M12 0H38M0-38V-12M0 12V38" stroke-opacity=".7" stroke-width="1.4"/><path d="M0 0L27-12A29 29 0 0 1 29 4Z" fill="'+c+'" fill-opacity=".3" stroke="none"/><circle r="2" fill="'+c+'" stroke="none"/>'+
   '<circle cx="-14" cy="-16" r="2" fill="#fff" stroke="none" fill-opacity=".8"/><circle cx="17" cy="11" r="2" fill="'+c+'" stroke="none"/></g>'+
   '<text x="11" y="34" font-family="Arial Black,Arial,sans-serif" font-weight="900" font-size="'+fs+'" fill="#fff" fill-opacity=".95" letter-spacing="1">'+t+'</text>'+
   '<rect x="11" y="41" width="26" height="3" rx="1.5" fill="'+c+'"/></svg>';
  return cache[name]='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(s)}
 window.btMapPh=ph;
 var bad={};
 function isNo(src){return !src||/noimage/i.test(src)||bad[src]}
 function test(src){if(!src||src in bad)return;bad[src]=false;var i=new Image();i.onerror=function(){bad[src]=true;run()};i.src=src}
 function run(){
  var AM={};[].forEach.call(document.querySelectorAll('tr[data-boost-map]'),function(tr){var a=tr.querySelector('.boost-server-address span');if(a)AM[a.textContent.trim()]=tr.getAttribute('data-boost-map')});
  [].forEach.call(document.querySelectorAll('tr[data-map-image]'),function(tr){var td=tr.querySelector('td.boost-server-map');if(!td)return;
   var src=tr.getAttribute('data-map-image');if(src&&!/noimage/i.test(src))test('/'+src.replace(/^\//,''));
   if(!isNo(src&&'/'+src.replace(/^\//,''))&&!/noimage/i.test(src||''))return;
   var u=ph(tr.getAttribute('data-boost-map')||td.textContent);if(td.getAttribute('data-btph')===u)return;
   td.classList.add('btx-map','btph');td.style.setProperty('--btx-map','url("'+u+'")');td.style.backgroundImage='url("'+u+'")';td.setAttribute('data-btph',u)});
  [].forEach.call(document.querySelectorAll('img.btn-th, .tm-top-a .top-image, img.top-image'),function(im){var s=im.getAttribute('src')||'';
   if(im.closest('.bt-fix-promo-box'))return;if(s.indexOf('data:')===0)return;
   var nm='';var box=im.closest('.top-box');if(box){var mn=box.querySelector('.map-name');nm=mn?mn.textContent:''}
   if(/noimage/i.test(s)||(im.complete&&im.naturalWidth===0&&s)){if(!nm){var it=im.closest('.boost-side-item'),ad=it&&it.querySelector('.boost-side-item-address');nm=ad&&AM[ad.textContent.trim()]||''}
    im.src=ph(nm)}});
 }
 document.addEventListener('DOMContentLoaded',run);window.addEventListener('load',run);setInterval(run,2000);
})();
