#!/bin/bash
# Menyu testlari: ./tests/menu/run.sh [--update]   (kerak: php, node + playwright, python3 + Pillow)
# Har chiqarishdan oldin: hamma oyna/bo'lim (JS xato, ko'rinish buzilishi, chat), o'yin ichi holati, skrinshotlar oldingisi bilan solishtiriladi.
set -u
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/../.." && pwd)
W=$(mktemp -d); PORT=8791; export XC_BASE=http://127.0.0.1:$PORT
cp -r "$ROOT/web/site/." "$W/"; rm -rf "$W/xc_data"; mkdir -p "$W/xc_data"
for f in xc.js xc.css xc_lang.js index.html ver.txt logo.png logo_big.png; do cp "$ROOT/theme/platform/xclient/$f" "$W/" 2>/dev/null; done
# XC_MIN=1: aynan saytga chiqariladigan paket (tools/build_menu.py: siqilgan JS/CSS, tillar alohida) bilan sinash
if [ "${XC_MIN:-0}" = 1 ]; then python3 "$ROOT/tools/build_menu.py" "$W/rel.zip" --root >/dev/null 2>&1 || { echo "FAIL build_menu"; exit 1; }
  (cd "$W" && python3 -m zipfile -e rel.zip . && rm -f rel.zip); echo "MIN: chiqariladigan paket (siqilgan, tillar alohida) bilan"; fi
cp "$ROOT/theme/platform/xclient/index.html" "$W/xc.html"; cp -r "$ROOT/theme/platform/xclient/av" "$W/" 2>/dev/null
(cd "$W" && exec php -S 127.0.0.1:$PORT >/dev/null 2>&1) & SRV=$!
for i in $(seq 1 30); do curl -s -o /dev/null "$XC_BASE/ver.txt" && break; sleep 0.3; done
A=$XC_BASE/xc_api.php
export NODE_PATH="${NODE_PATH:-}:$(npm root -g 2>/dev/null):/opt/node-tools/node_modules"
rc=0
node "$HERE/dupes.js" || rc=1
# o'yin brauzeri (CEF1) emoji ko'rsatmaydi - bo'sh kvadrat chiqadi: menyu matnlarida emoji bo'lmasin
python3 - "$ROOT/theme/platform/xclient" <<'PYE' || rc=1
import sys, re, os
d = sys.argv[1]; bad = []
for f in ('xc.js', 'xc_lang.js', 'index.html', 'offline.html'):
    t = open(os.path.join(d, f), encoding='utf-8').read()
    for m in re.finditer(r'[\U00010000-\U0010FFFF]|\\ud83[c-f]|&#(1[2-9][0-9]{4});', t): bad.append(f + ':' + str(t.count('\n', 0, m.start()) + 1))
print(('FAIL emoji (o\'yinda kvadrat bo\'lib chiqadi): ' + ', '.join(bad[:10])) if bad else 'PASS emoji (menyuda emoji yo\'q)'); sys.exit(1 if bad else 0)
PYE
node "$HERE/lite.js" || rc=1                                          # launcher hali ko'rinmagan holat - hello'dan oldin
curl -s -d 'a=hello&d=testpc0000001&v=1.0.64&lang=uz' $A >/dev/null   # launcher bor deb (to'liq menyu, "sodda" emas)
REG=$(curl -s -d "a=register&login=testa&pass=secret12&device=testdev0001" $A); echo "register: ${REG:0:80}"; export XC_TOKEN=$(echo "$REG" | grep -o "\"token\":\"[a-f0-9]*\"" | cut -d\" -f4)
curl -s -d 'a=register&login=testb&pass=secret12&device=testdev0002' $A >/dev/null
php "$HERE/seed.php" "$W/xc_data"
export XC_SHOTS="$W/shots"; mkdir -p "$XC_SHOTS"
node "$HERE/crawl.js" || rc=1
node "$HERE/ingame.js" || rc=1
node "$HERE/nosave.js" || rc=1                                       # o'yin paytida menyu diskka yozmaydi (qotish)
node "$HERE/aimnet.js" || rc=1
node "$HERE/firstask.js" || rc=1
node "$HERE/scorekills.js" || rc=1
node "$HERE/newfeat.js" || rc=1
node "$HERE/shots.js" || rc=1
node "$HERE/fbfix.js" || rc=1
node "$HERE/perfold.js" || rc=1
node "$HERE/gshare.js" || rc=1
node "$HERE/demoplay.js" || rc=1
node "$HERE/vdir.js" || rc=1
node "$HERE/res.js" || rc=1
node "$HERE/classic.js" || rc=1                                      # eski NextClient menyusi tugmasi
node "$HERE/tg.js" || rc=1
node "$HERE/offnade.js" || rc=1
node "$HERE/feat2.js" || rc=1
node "$HERE/upd.js" || rc=1
node "$HERE/winm.js" || rc=1
node "$HERE/keys.js" || rc=1
node "$HERE/fitzoom.js" || rc=1
node "$HERE/langsplit.js" || rc=1                                    # tillar alohida fayllarda (XC_MIN=1)
node "$HERE/netmon.js" || rc=1                                       # lag aniqlagich (launcher 1.0.230+)
node "$HERE/sfps.js" || rc=1                                         # barqaror FPS (kuchsiz/o'rtacha kompyuterda o'zi)
python3 "$HERE/visual.py" "$XC_SHOTS" ${1:-} || rc=1
echo "Skrinshotlar: $XC_SHOTS"
kill $SRV 2>/dev/null
[ $rc = 0 ] && echo "=== HAMMASI O'TDI ===" || echo "=== XATO BOR - CHIQARMANG ==="
exit $rc
