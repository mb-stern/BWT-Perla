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
mode=${1:-local}
groups=bluetooth
if [ "$mode" = esp32 ]; then
    test -s /etc/bwt-esp32.env || { echo "/etc/bwt-esp32.env fehlt"; exit 1; }
    chmod 600 /etc/bwt-esp32.env
    "$base/bin/python" -m pip install --disable-pip-version-check 'aioesphomeapi==46.35.1'
    if ! getent group bluetooth >/dev/null; then groups=; fi
elif [ "$mode" = local ]; then
    systemctl is-active --quiet bluetooth || { echo "Bluetooth ist inaktiv."; exit 1; }
    getent group bluetooth >/dev/null || { echo "Gruppe bluetooth fehlt."; exit 1; }
else
    echo "Aufruf: sh install.sh [local|esp32]"; exit 1
fi
if [ -e "$unit" ] && ! grep -q '^# BWT-Perla Symcon$' "$unit"; then
    echo "Vorhandene fremde Unit bleibt unverändert."; exit 1
fi
# BlueZ und der Systembus müssen den Benutzer auch über NSS auflösen können.
account=bwt-perla-ble
if ! getent passwd "$account" >/dev/null; then
    useradd --system --user-group --no-create-home --home-dir /nonexistent \
        --shell /usr/sbin/nologin "$account"
elif [ "$(id -u "$account")" = 0 ] || [ "$(getent passwd "$account" | cut -d: -f7)" != /usr/sbin/nologin ]; then
    echo "Unerwartetes vorhandenes Konto $account. Abbruch."; exit 1
fi
if [ ! -e /etc/bwt-perla.env ]; then
    ( umask 077; "$base/bin/python" -c 'import secrets; print("BWT_TOKEN="+secrets.token_hex(32))' > /etc/bwt-perla.env )
fi
grep -Eq '^BWT_TOKEN=[0-9a-f]{64}$' /etc/bwt-perla.env
chmod 600 /etc/bwt-perla.env
install -m 0644 perla.py "$base/bridge.py"
cat > "$unit" <<UNIT
# BWT-Perla Symcon
[Unit]
Description=BWT Perla Bluetooth für IP-Symcon
After=bluetooth.service network.target
Wants=bluetooth.service

[Service]
User=bwt-perla-ble
SupplementaryGroups=$groups
EnvironmentFile=/etc/bwt-perla.env
EnvironmentFile=-/etc/bwt-esp32.env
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
echo "BWT Perla aktiv auf Port 8765. Teste Bluetooth-Suche über den Dienst ..."
"$base/bin/python" - "$mode" <<'PY'
import sys
import json
from pathlib import Path
from urllib.request import Request, urlopen
from urllib.error import HTTPError

token = Path("/etc/bwt-perla.env").read_text().strip().split("=", 1)[1]
path = "esp32/scan" if sys.argv[1] == "esp32" else "scan"
req = Request("http://127.0.0.1:8765/v1/" + path, data=b"{}",
              headers={"Authorization": "Bearer " + token})
try:
    with urlopen(req, timeout=30) as response:
        print("Bluetooth-Suche erfolgreich. Gefundene Anlagen:", len(json.load(response)["devices"]))
except HTTPError as exc:
    raise SystemExit("Bluetooth-Test fehlgeschlagen: " + json.load(exc)["error"])
PY
echo "Zugangsschlüssel für Symcon privat anzeigen mit: cut -d= -f2 /etc/bwt-perla.env"
