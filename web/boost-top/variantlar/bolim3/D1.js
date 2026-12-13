/* D1 — sichqoncha bilan qiyshayish */
(function(){
  if(!/^\/listing\/?/.test(location.pathname)||matchMedia('(hover:none)').matches) return;
  document.addEventListener('mousemove',function(e){
    var c=e.target.closest&&e.target.closest('.bts .bts-card'); if(!c) return;
    var r=c.getBoundingClientRect(), x=(e.clientX-r.left)/r.width-.5, y=(e.clientY-r.top)/r.height-.5;
    c.style.setProperty('--ry',(x*8).toFixed(2)+'deg'); c.style.setProperty('--rx',(-y*6).toFixed(2)+'deg'); c.style.setProperty('--gx',(50+x*60).toFixed(0)+'%');
  });
  document.addEventListener('mouseout',function(e){var c=e.target.closest&&e.target.closest('.bts .bts-card'); if(c&&!c.contains(e.relatedTarget)){c.style.removeProperty('--rx');c.style.removeProperty('--ry')}});
})();
