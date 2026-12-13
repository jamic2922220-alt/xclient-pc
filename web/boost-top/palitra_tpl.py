# main.tpl ga Palitra uchun 3 ta kichik o'zgartirish (bir necha marta ishga tushirsa ham xavfsiz)
import sys
p = sys.argv[1] if len(sys.argv) > 1 else 'main.tpl'
s = open(p, encoding='utf-8').read()
if 'bt_pal_css' in s and 'bt-skin.js?v=4' in s:
    print('ALLAQACHON QOYILGAN'); sys.exit(0)
A = "document.documentElement.setAttribute('data-theme', t); document.documentElement.setAttribute('data-palette', localStorage.getItem('boost_palette') || 'ocean'); document.documentElement.classList.add('bt-d');"
assert s.count(A) == 1, 'bosh skript topilmadi'
i = s.index(A); ls = s.rindex('\n', 0, i) + 1; ind = s[ls:i]
nl = '\r\n' if '\r\n' in s else '\n'
pre = "if (localStorage.getItem('boost_theme_mode') === 'system' && window.matchMedia) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';"
post = [
    "var pc = localStorage.getItem('bt_pal_css'); if (pc) { var ps = document.createElement('style'); ps.id = 'btPalEarly'; ps.textContent = pc; document.head.appendChild(ps); }",
    "try { document.documentElement.setAttribute('data-bt-r', JSON.parse(localStorage.getItem('bt_pal') || 'null').corner || 'round'); } catch (e2) {}",
]
if 'bt_pal_css' not in s:
    s = s[:ls] + ind + pre + nl + ind + A + nl + ind + (nl + ind).join(post) + s[i + len(A):]
for k in ('bt-skin.css?v=3', 'bt-skin.js?v=3'):
    assert s.count(k) == 1, k + ' topilmadi'
    s = s.replace(k, k[:-1] + '4')
open(p, 'w', encoding='utf-8', newline='').write(s)
print('OK')
