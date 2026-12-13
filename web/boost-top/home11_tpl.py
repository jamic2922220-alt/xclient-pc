# main.tpl ga bt-home11.css ni ulaydi (bt-redesign.css dan keyin). Qayta ishga tushirsa ham xavfsiz.
import sys, re
p = sys.argv[1] if len(sys.argv) > 1 else 'main.tpl'
s = open(p, encoding='utf-8').read()
if 'bt-home11.css' in s:
    print('ALLAQACHON QOYILGAN'); sys.exit(0)
m = re.search(r'[ \t]*<link rel="stylesheet" href="templates/user/\{\{ settings_main\.site_template \}\}/css/bt-redesign\.css\?v=\d+">\r?\n', s)
assert m, 'bt-redesign.css qatori topilmadi'
line = m.group(0)
new = line.replace('bt-redesign.css', 'bt-home11.css')
new = re.sub(r'\?v=\d+', '?v=1', new)
s = s[:m.end()] + new + s[m.end():]
open(p, 'w', encoding='utf-8', newline='').write(s)
print('OK')
