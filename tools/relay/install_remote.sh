#!/bin/bash
# X CLIENT relay'ni ALOHIDA serverga (sayt yo'q joyga, masalan Toshkentdagi VPS) o'rnatish. Ishlatish: bash install_remote.sh <git-commit>
# Kalit faylini oldin sayt serveridan nusxalash kerak (scp) - /root/relay.php yoki /opt/xc_relay/relay.php ga.
# Kalit git'da yo'q va chatga yozilmaydi. Boshqa xizmatlarga (o'yin serverlari va h.k.) tegilmaydi.
set -e
C="$1"
[ -n "$C" ] || { echo "commit kerak"; exit 1; }
D=/opt/xc_relay; KEY=$D/relay.php
mkdir -p $D
if [ ! -s "$KEY" ] && [ -s /root/relay.php ]; then mv /root/relay.php "$KEY"; fi
[ -s "$KEY" ] || { echo "kalit yo'q: $KEY (avval sayt serveridan scp qiling)"; exit 1; }
command -v python3 >/dev/null || { apt-get update -qq && apt-get install -y -qq python3; }
U=/etc/systemd/system/xc-room.service
if [ -e "$U" ] && ! grep -q xc_relay.py "$U"; then echo "xc-room.service boshqa dasturniki - to'xtadim"; exit 1; fi
if ss -ulpn 2>/dev/null | grep -q ':27100 '; then
  systemctl is-active --quiet xc-room || { echo "27100 UDP port band:"; ss -ulpn | grep ':27100 '; exit 1; }
fi
id xcroom >/dev/null 2>&1 || useradd -r -M -s /usr/sbin/nologin xcroom
wget -q -O $D/xc_relay.py.new "https://raw.githubusercontent.com/jamic2922220-alt/xclient-pc/$C/tools/relay/xc_relay.py"
python3 -m py_compile $D/xc_relay.py.new
mv $D/xc_relay.py.new $D/xc_relay.py
chown root:xcroom "$KEY"; chmod 640 "$KEY"
cat > "$U" <<EOF
[Unit]
Description=X CLIENT relay (o'yinchi serverlari internetga)
After=network-online.target

[Service]
ExecStart=/usr/bin/env python3 $D/xc_relay.py --key $KEY
Restart=always
RestartSec=3
User=xcroom
Group=xcroom
NoNewPrivileges=true
# o'yin serverlari ustun: relay past ustuvorlikda, CPU ning yarmidan, 200 MB xotiradan oshmaydi
Nice=10
CPUQuota=50%
MemoryMax=200M

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable xc-room >/dev/null 2>&1
systemctl restart xc-room
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then ufw allow 27100:27160/udp >/dev/null && echo "ufw: 27100-27160/udp ochildi"; fi
iptables -S INPUT 2>/dev/null | grep -q '^-P INPUT DROP' && echo "DIQQAT: iptables INPUT DROP - 27100-27160/udp ochilishi kerak"
sleep 2
systemctl is-active xc-room && ss -ulpn | grep -c ':27100 ' | sed 's/^/27100 tinglanmoqda: /'
journalctl -u xc-room -n 3 --no-pager
