#!/bin/sh
set -eu
cd "$(dirname "$0")"
base=/opt/ruuvi-symcon
unit=/etc/systemd/system/ruuvi-symcon.service
test "$(id -u)" = 0 || { echo "Bitte als root starten."; exit 1; }
systemctl is-active --quiet bluetooth || { echo "Bluetooth ist inaktiv."; exit 1; }
if [ -e "$unit" ] && ! grep -q '^# Ruuvi-Symcon$' "$unit"; then
    echo "Fremde Unit bleibt unverändert."; exit 1
fi
if [ ! -x "$base/bin/python" ]; then python3 -m venv "$base"; fi
"$base/bin/python" -m pip install --disable-pip-version-check 'bleak==1.1.1' 'paho-mqtt==2.1.0'
"$base/bin/python" -m py_compile ruuvi.py
if [ ! -f /etc/ruuvi-symcon.json ]; then "$base/bin/python" ruuvi.py setup; fi
account=ruuvi-symcon
if ! getent passwd "$account" >/dev/null; then
    useradd --system --user-group --no-create-home --home-dir /nonexistent \
        --shell /usr/sbin/nologin --groups bluetooth "$account"
fi
test "$(id -u "$account")" != 0
test "$(getent passwd "$account" | cut -d: -f7)" = /usr/sbin/nologin
chown root:ruuvi-symcon /etc/ruuvi-symcon.json
chmod 640 /etc/ruuvi-symcon.json
install -m 0644 ruuvi.py "$base/ruuvi.py"
cat > "$unit" <<'UNIT'
# Ruuvi-Symcon
[Unit]
Description=Ruuvi RAWv2 für IP-Symcon
After=bluetooth.service network.target
Wants=bluetooth.service

[Service]
User=ruuvi-symcon
SupplementaryGroups=bluetooth
ExecStart=/opt/ruuvi-symcon/bin/python -B /opt/ruuvi-symcon/ruuvi.py run
Restart=on-failure
RestartSec=10
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=yes
PrivateTmp=yes

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable ruuvi-symcon
systemctl restart ruuvi-symcon
sleep 5
journalctl -u ruuvi-symcon -n 8 --no-pager
systemctl is-active ruuvi-symcon
