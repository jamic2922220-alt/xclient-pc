#!/bin/bash
# Tuzatish (bir marta): relay/install.sh birinchi versiyasi brauzer o'yinining WebSocket ko'prigi xizmatini (xc-relay.service,
# ws_relay.py, 27080) o'z xizmati bilan almashtirib yuborgan edi. Bu skript:
#  1) yangi relay'ni xc-room nomi bilan qayta o'rnatadi (relay/install.sh)
#  2) xc-relay.service ni web_install.sh dagidek qayta yozadi (ws_relay.py /opt/xc_relay da o'zgarmagan, sertifikat nginx'dan)
set -e
C="$1"; [ -n "$C" ] || { echo "commit kerak"; exit 1; }
HOST=mmb.boost-top.com; PORT=27080
[ -f /opt/xc_relay/ws_relay.py ] || { echo "XATO: /opt/xc_relay/ws_relay.py yo'q"; exit 1; }
systemctl stop xc-relay 2>/dev/null || true
wget -q -O /tmp/xc_room_install.sh "https://raw.githubusercontent.com/jamic2922220-alt/xclient-pc/$C/tools/relay/install.sh"
bash /tmp/xc_room_install.sh "$C"
CERT=""; KEY=""
for CONF in $(grep -rls "$HOST" /etc/nginx/ 2>/dev/null); do
  Cc=$(grep -hE "^\s*ssl_certificate\s" "$CONF" | head -1 | sed -E 's/^\s*ssl_certificate\s+//; s/[";]//g; s/\s+$//')
  K=$(grep -hE "^\s*ssl_certificate_key\s" "$CONF" | head -1 | sed -E 's/^\s*ssl_certificate_key\s+//; s/[";]//g; s/\s+$//')
  if [ -f "$Cc" ] && [ -f "$K" ]; then CERT=$Cc; KEY=$K; break; fi
done
if [ -z "$CERT" ]; then
  for Cc in /var/www/httpd-cert/*/$HOST*.crt /var/www/httpd-cert/$HOST*.crt /etc/letsencrypt/live/$HOST/fullchain.pem; do
    [ -f "$Cc" ] || continue
    K=${Cc%.crt}.key; [ "${Cc##*.}" = "pem" ] && K=$(dirname "$Cc")/privkey.pem
    [ -f "$K" ] && CERT=$Cc && KEY=$K && break
  done
fi
[ -f "$CERT" ] && [ -f "$KEY" ] || { echo "XATO: $HOST uchun SSL sertifikat topilmadi"; exit 1; }
cat > /etc/systemd/system/xc-relay.service <<UNIT
[Unit]
Description=X CLIENT Web relay (WebSocket <-> CS 1.6 UDP)
After=network.target

[Service]
ExecStart=/usr/bin/python3 /opt/xc_relay/ws_relay.py --port $PORT --cert $CERT --key $KEY
Restart=always
RestartSec=3
DynamicUser=no
User=root
LimitNOFILE=8192

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload && systemctl enable -q xc-relay && systemctl restart xc-relay
sleep 2
echo "--- natija"
systemctl is-active xc-relay | sed 's/^/brauzer ko'"'"'prigi (xc-relay, 27080 TCP): /'
systemctl is-active xc-room | sed 's/^/o'"'"'yinchi serverlari (xc-room, 27100 UDP): /'
ss -tlpn | grep -c ':27080 ' | sed 's/^/27080 tinglanmoqda: /'
ss -ulpn | grep -c ':27100 ' | sed 's/^/27100 tinglanmoqda: /'
