# main.tpl ga bt-lower1.css ni ulaydi (bt-home11.css dan keyin). Qayta ishga tushirsa ham xavfsiz.
import sys, re
p = sys.argv[1] if len(sys.argv) > 1 else 'main.tpl'
s = open(p, encoding='utf-8').read()
if 'bt-lower1.css' in s:
    print('ALLAQACHON QOYILGAN'); sys.exit(0)
m = re.search(r'[ \t]*<link rel="stylesheet" href="templates/user/\{\{ settings_main\.site_template \}\}/css/bt-home11\.css\?v=\d+">\r?\n', s)
assert m, 'bt-home11.css qatori topilmadi'
new = re.sub(r'\?v=\d+', '?v=1', m.group(0).replace('bt-home11.css', 'bt-lower1.css'))
s = s[:m.end()] + new + s[m.end():]
open(p, 'w', encoding='utf-8', newline='').write(s)
print('OK')
