#!/bin/sh
set -eu
cd "$(dirname "$0")"
base=/opt/bwt-perla
unit=/etc/systemd/system/bwt-perla.service
if [ "$(id -u)" -ne 0 ]; then echo "Bitte als root starten."; exit 1; fi
if [ ! -x "$base/bin/python" ]; then
    echo "Python-Umgebung fehlt. Zuerst die Schritte in der README ausführen."
    exit 1
fi
"$base/bin/python" -c 'import sys, bleak; assert sys.version_info >= (3,11)'
"$base/bin/python" -m py_compile perla.py
systemctl is-active --quiet bluetooth || { echo "Bluetooth ist inaktiv."; exit 1; }
getent group bluetooth >/dev/null || { echo "Gruppe bluetooth fehlt."; exit 1; }
if [ -e "$unit" ] && ! grep -q '^# BWT-Perla Symcon$' "$unit"; then
    echo "Vorhandene fremde Unit bleibt unverändert."; exit 1
fi
if [ ! -e /etc/bwt-perla.env ]; then
    ( umask 077; "$base/bin/python" -c 'import secrets; print("BWT_TOKEN="+secrets.token_hex(32))' > /etc/bwt-perla.env )
fi
grep -Eq '^BWT_TOKEN=[0-9a-f]{64}$' /etc/bwt-perla.env
chmod 600 /etc/bwt-perla.env
install -m 0644 perla.py "$base/bridge.py"
cat > "$unit" <<'UNIT'
# BWT-Perla Symcon
[Unit]
Description=BWT Perla Bluetooth für IP-Symcon
After=bluetooth.service network.target
Wants=bluetooth.service

[Service]
DynamicUser=yes
SupplementaryGroups=bluetooth
EnvironmentFile=/etc/bwt-perla.env
ExecStart=/opt/bwt-perla/bin/python -B /opt/bwt-perla/bridge.py
Restart=on-failure
RestartSec=5
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=yes
PrivateTmp=yes

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable bwt-perla.service
systemctl restart bwt-perla.service
sleep 2
systemctl is-active --quiet bwt-perla.service || { journalctl -u bwt-perla -n 12 --no-pager; exit 1; }
echo "BWT Perla aktiv auf Port 8765. Schlüssel privat in Symcon eintragen."
cut -d= -f2 /etc/bwt-perla.env
