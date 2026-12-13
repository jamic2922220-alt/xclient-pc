
/* server sahifasi: banner balandligi va xarita rasmi */
(function(){function run(){var m=document.querySelector('.boost-server-page .boost-server-main');if(!m)return;var h=m.querySelector(':scope>h1'),r=m.querySelector(':scope>.boost-server-meta-row');if(!h||!r)return;
 var hero=m.closest('.boost-server-hero'),st=hero&&hero.getAttribute('style')||'',u=st.match(/url\(["']?([^"')]+)/);
 if(u&&!/noimage/i.test(u[1]))m.style.setProperty('--bth-map','url("'+u[1]+'")');else if(window.btMapPh){var mp=document.querySelector('.boost-server-map-card .boost-server-map-name, .boost-server-map-card [class*=map-name]');m.style.setProperty('--bth-map','url("'+window.btMapPh(mp?mp.textContent:'')+'")')}
 var hh=r.getBoundingClientRect().bottom-m.getBoundingClientRect().top;if(hh>40)m.style.setProperty('--bth-h',Math.round(hh)+'px')}
 document.addEventListener('DOMContentLoaded',run);window.addEventListener('load',run);window.addEventListener('resize',run);var k=0,iv=setInterval(function(){run();if(++k>8)clearInterval(iv)},800)})();
