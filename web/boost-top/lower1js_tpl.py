# main.tpl da bt-lower1.js ni bt-redesign.js dan OLDIN ulaydi (server nomidagi belgilar saqlanishi uchun).
# Agar avval bt-redesign.js dan keyin qo'yilgan bo'lsa, uni oldinga ko'chiradi. Qayta ishga tushirsa ham xavfsiz.
import sys, re
p = sys.argv[1] if len(sys.argv) > 1 else 'main.tpl'
s = open(p, encoding='utf-8').read()
s = re.sub(r'[ \t]*<script src="[^"]*/js/bt-lower1\.js\?v=\d+"[^>]*></script>\r?\n', '', s)
m = re.search(r'[ \t]*<script src="[^"]*/js/bt-redesign\.js\?v=\d+"[^>]*></script>\r?\n', s)
assert m, 'bt-redesign.js qatori topilmadi'
new = re.sub(r'\?v=\d+', '?v=2', m.group(0).replace('bt-redesign.js', 'bt-lower1.js'))
s = s[:m.start()] + new + s[m.start():]
open(p, 'w', encoding='utf-8', newline='').write(s)
print('OK')
