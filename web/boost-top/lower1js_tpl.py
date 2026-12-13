# main.tpl ga bt-lower1.js ni ulaydi (bt-redesign.js dan keyin). Qayta ishga tushirsa ham xavfsiz.
import sys, re
p = sys.argv[1] if len(sys.argv) > 1 else 'main.tpl'
s = open(p, encoding='utf-8').read()
if 'bt-lower1.js' in s:
    print('ALLAQACHON QOYILGAN'); sys.exit(0)
m = re.search(r'[ \t]*<script src="[^"]*/js/bt-redesign\.js\?v=\d+"[^>]*></script>\r?\n', s)
assert m, 'bt-redesign.js qatori topilmadi'
new = re.sub(r'\?v=\d+', '?v=1', m.group(0).replace('bt-redesign.js', 'bt-lower1.js'))
s = s[:m.end()] + new + s[m.end():]
open(p, 'w', encoding='utf-8', newline='').write(s)
print('OK')
