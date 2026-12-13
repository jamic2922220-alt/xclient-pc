import urllib.parse, random
# 24x24 kontur belgilar (stroke)
IC={
'gift':"<rect x='3' y='9' width='18' height='12' rx='1.5'/><rect x='2' y='6' width='20' height='4' rx='1'/><path d='M12 6v15M12 6C10 2 6 2 6.5 4.5S10 6 12 6zM12 6c2-4 6-4 5.5-1.5S14 6 12 6z'/>",
'ball':"<circle cx='12' cy='14' r='8'/><rect x='9.5' y='3' width='5' height='3' rx='1'/><path d='M4.5 12c3 2 12 2 15 0M5 16.5c3 1.5 11 1.5 14 0'/>",
'flake':"<path d='M12 2v20M3.3 7l17.4 10M3.3 17L20.7 7M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5'/>",
'spark':"<path d='M12 2c1 6 4 9 10 10-6 1-9 4-10 10-1-6-4-9-10-10 6-1 9-4 10-10z'/>",
'x':"<path d='M6 6l12 12M18 6L6 18'/>",
'plus':"<path d='M12 5v14M5 12h14'/>",
'cane':"<path d='M9 22V8a4 4 0 0 1 8 0v1'/><path d='M9 12l3-2M9 16l3-2M9 20l3-2'/>",
'tree':"<path d='M12 2l6 8h-3l5 7H4l5-7H6z'/><path d='M12 17v5'/>",
'bell':"<path d='M6 17V11a6 6 0 0 1 12 0v6l2 2H4z'/><path d='M10 21a2 2 0 0 0 4 0'/>",
'star':"<path d='M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z'/>",
'cross':"<circle cx='12' cy='12' r='7'/><path d='M12 2v6M12 16v6M2 12h6M16 12h6'/>",
'nade':"<ellipse cx='12' cy='15' rx='6' ry='7'/><path d='M9 8h6v-2H9zM15 6l4 5M7 5a2 2 0 1 0 2-2'/><path d='M8 13h8M8 17h8'/>",
'bullet':"<path d='M10 9h4v11h-4zM10 9c0-4 1-6 2-7 1 1 2 3 2 7M9 20h6v2H9z'/>",
'c4':"<rect x='3' y='8' width='18' height='12' rx='1.5'/><rect x='6' y='11' width='7' height='3'/><path d='M15 11h3M15 14h3M15 17h3M6 17h7M8 8V5h8v3'/>",
'knife':"<path d='M3 15L16 4c3-1 5 0 5 2L9 16z'/><path d='M3 15l6 1-3 4-4-1z'/>",
'helmet':"<path d='M3 15a9 9 0 0 1 18 0v2H3z'/><path d='M3 17h18M12 6v4M16 9l-1 2'/>",
'target':"<circle cx='12' cy='12' r='9'/><circle cx='12' cy='12' r='5'/><circle cx='12' cy='12' r='1.5'/>",
'flag':"<path d='M5 22V3M5 4h12l-3 4 3 4H5'/>",
}
def tile(names, seed, W=340, H=420, n=11):
  random.seed(seed); out=[]; pts=[]
  tries=0
  while len(out)<n and tries<2000:
    tries+=1
    x=random.uniform(20,W-20); y=random.uniform(20,H-20)
    if any((x-a)**2+(y-b)**2<85**2 for a,b in pts): continue
    pts.append((x,y)); nm=names[len(out)%len(names)]
    s=random.choice([1.5,1.8,2.1]) if nm not in('x','plus') else 0.9
    if nm in('spark',): s=random.choice([1.2,1.6])
    r=random.randint(-25,25)
    out.append(f"<g transform='translate({x:.0f} {y:.0f}) rotate({r}) scale({s}) translate(-12 -12)'>{IC[nm]}</g>")
  svg=f"<svg xmlns='http://www.w3.org/2000/svg' width='{W}' height='{H}' viewBox='0 0 {W} {H}'><g fill='none' stroke='black' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'>"+"".join(out)+"</g></svg>"
  return 'url("data:image/svg+xml,'+urllib.parse.quote(svg,safe=" =:/'(),.-")+'")'
R='html:is(#f1,html):is(#f2,html):is(#f3,html)'
H=R+'.btf-on'
side="linear-gradient(90deg,#000 0,#000 var(--sw,0px),transparent calc(var(--sw,0px) + 1px),transparent calc(100% - var(--sw,0px) - 1px),#000 calc(100% - var(--sw,0px)),#000 100%)"
base=f"""/* Sahifa foni: ikki chetda xira kontur belgilar naqshi. --sw (JS) chetdagi bo'sh joy kengligi */
{R}{{--nq:rgba(15,23,42,.10);--nq2:color-mix(in srgb,var(--boost-accent,#3b82f6) 22%,transparent)}}
{R}[data-theme=dark]{{--nq:rgba(255,255,255,.085);--nq2:color-mix(in srgb,var(--boost-accent,#3b82f6) 30%,transparent)}}
{H} body::before{{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:var(--nq)}}
"""
open('_naqsh.css','w').write(base)
def mk(tl,pos="0 0"):
  return f"-webkit-mask-image:{tl},{side};mask-image:{tl},{side};-webkit-mask-repeat:repeat,no-repeat;mask-repeat:repeat,no-repeat;-webkit-mask-position:{pos},0 0;mask-position:{pos},0 0;-webkit-mask-composite:source-in;mask-composite:intersect"
ny=['gift','flake','ball','spark','x','cane','plus','tree','bell','star','spark']
cs=['cross','nade','bullet','c4','x','knife','plus','helmet','target','flag','spark']
mix=['gift','cross','flake','nade','spark','ball','bullet','x','c4','tree','plus']
snow=f"""{H} body::after{{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;
 background:radial-gradient(circle,var(--nq2) 1.6px,transparent 2.2px) 0 0/90px 110px,radial-gradient(circle,var(--nq) 1.2px,transparent 1.8px) 40px 50px/130px 140px;
 -webkit-mask:{side};mask:{side};animation:nqSnow 14s linear infinite}}
@keyframes nqSnow{{to{{background-position:20px 110px,10px 190px}}}}"""
V={
'N1':("Yangi yil (rasmdagidek)",f"{H} body::before{{{mk(tile(ny,1))}}}"),
'N2':("Yangi yil + qor yog'adi",f"{H} body::before{{{mk(tile(ny,2))}}}\n"+snow),
'N3':("CS 1.6 belgilari",f"{H} body::before{{{mk(tile(cs,3))}}}"),
'N4':("CS 1.6 + yangi yil aralash",f"{H} body::before{{{mk(tile(mix,4))}}}\n"+snow),
'N5':("Yangi yil, palitra rangida",f"{H} body::before{{background:var(--nq2);{mk(tile(ny,5))}}}"),
'N6':("CS 1.6, palitra rangida, harakatlanadi",f"{H} body::before{{background:var(--nq2);{mk(tile(cs,6))};animation:nqMove 40s linear infinite}}\n@keyframes nqMove{{to{{-webkit-mask-position:0 420px,0 0;mask-position:0 420px,0 0}}}}"),
}
for k,(n,c) in V.items(): open(k+'.css','w').write(f"/* {k} {n} */\n"+c+"\n")
