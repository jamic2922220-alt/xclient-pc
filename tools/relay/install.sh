#!/bin/bash
# X CLIENT relay'ni VPS'ga o'rnatish (bir marta). Ishlatish: bash install.sh <git-commit>
# - /opt/xc_relay/xc_relay.py ni GitHub'dan oladi
# - kalit: sayt papkasidagi xc_data/relay.php (yo'q bo'lsa yaratadi; git'da yo'q, faqat serverda)
# - systemd xizmati xc-room (qayta yuklanishda o'zi ishga tushadi). DIQQAT: "xc-relay" nomi band - u brauzer versiyasining
#   WebSocket ko'prigi (tools/web_install.sh), unga tegilmaydi
# - UDP 27100-27160 portlarini ochadi (ufw bo'lsa)
set -e
C="$1"
[ -n "$C" ] || { echo "commit kerak"; exit 1; }
SITE=/var/www/boost_top_co_usr/data/www/boost-top.com/mmb
KEY="$SITE/xc_data/relay.php"
command -v python3 >/dev/null || { echo "python3 yo'q"; exit 1; }
if ss -ulpn 2>/dev/null | grep -q ':27100 '; then
  systemctl is-active --quiet xc-room || { echo "27100 UDP port band:"; ss -ulpn | grep ':27100 '; exit 1; }
fi
id xcroom >/dev/null 2>&1 || useradd -r -M -s /usr/sbin/nologin xcroom
mkdir -p /opt/xc_relay
wget -q -O /opt/xc_relay/xc_relay.py.new "https://raw.githubusercontent.com/jamic2922220-alt/xclient-pc/$C/tools/relay/xc_relay.py"
python3 -m py_compile /opt/xc_relay/xc_relay.py.new
mv /opt/xc_relay/xc_relay.py.new /opt/xc_relay/xc_relay.py
if [ ! -s "$KEY" ]; then
  IP=$(wget -q -O - https://api.ipify.org || true)
  echo "$IP" | grep -Eq '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' || { echo "tashqi IP aniqlanmadi"; exit 1; }
  python3 - "$KEY" "$IP" <<'EOF'
import json, secrets, sys
open(sys.argv[1], 'w').write('<?php exit; ?>\n' + json.dumps({'key': secrets.token_hex(32), 'host': sys.argv[2], 'port': 27100}))
EOF
  chown --reference="$SITE" "$KEY"; chmod 640 "$KEY"
  echo "kalit yaratildi, tashqi IP: $IP"
fi
cat > /etc/systemd/system/xc-room.service <<EOF
[Unit]
Description=X CLIENT relay (o'yinchi serverlari internetga)
After=network-online.target

[Service]
ExecStart=/usr/bin/env python3 /opt/xc_relay/xc_relay.py --key $KEY
Restart=always
RestartSec=3
User=xcroom
Group=$(stat -c %G "$SITE")
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable xc-room >/dev/null 2>&1
systemctl restart xc-room
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then ufw allow 27100:27160/udp >/dev/null && echo "ufw: 27100-27160/udp ochildi"; fi
sleep 2
systemctl is-active xc-room && ss -ulpn | grep -c ':27100 ' | sed 's/^/27100 tinglanmoqda: /'
journalctl -u xc-room -n 3 --no-pager
