# RuuviTag Pro am Raspberry Pi

Der eigenständige Dienst empfängt RAWv2-Werbepakete mit BlueZ und veröffentlicht die Werte eines ausgewählten Sensors per MQTT. Er benötigt weder einen BWT-Dienst noch Zigbee2MQTT. Voraussetzung sind Debian mit systemd, Python 3.11 mit venv, ein eingeschalteter BLE-Adapter und ein erreichbarer MQTT-Broker im vertrauenswürdigen LAN. Der MQTT-Transport verwendet kein TLS.

## Installation als root

Im Verzeichnis `dietpi` des Repositorys `sh install-ruuvi.sh` starten. Die Installation verwendet eine eigene Python-Umgebung und ein eigenes Systemkonto. Die Suche dauert 30 Sekunden. Die angezeigte Adresse und Temperatur mit dem Sensor vergleichen und die passende Adresse eintragen. Bei fehlendem Treffer den Sensorstandort und das [RAWv2-Format](https://docs.ruuvi.com/communication/bluetooth-advertisements/data-format-5-rawv2) prüfen. Danach Server, Port und bei Bedarf den MQTT-Benutzer eingeben. Das Passwort wird verdeckt abgefragt.

Die Auswahl liegt in `/etc/ruuvi-symcon.json`. Nach einer Änderung `systemctl restart ruuvi-symcon` ausführen. Updates mit demselben Installationsskript lassen die Einstellungen bestehen. Eine reine Suche ist mit `/opt/ruuvi-symcon/bin/python /opt/ruuvi-symcon/ruuvi.py scan` möglich.

## Kontrolle

- `journalctl -u ruuvi-symcon -n 20 --no-pager` zeigt den Dienststatus. Eine MQTT-Bestätigung allein belegt keinen gültigen Messwert.
- Unter `ruuvi/gefrierschrank/` auf `temperatur` (°C), `rssi` (dBm), `batterie_mv` (mV) und `gueltig` (0 oder 1) achten. Nur bei gültiger Temperatur wird ein neuer Temperaturwert gesendet. Fehlende Batteriespannung bleibt aus.
- Der Dienst sendet etwa alle 30 Sekunden ohne Retain. Nach zwei Minuten ohne Empfang meldet er ungültig. Bei Verbindungsabbruch dient ein MQTT-Will als zusätzliche Meldung. Auch den Zeitpunkt der letzten Aktualisierung überwachen.
- Vor dem Entfernen eines bisherigen Empfängers den Eingang neuer Werte und die richtige Sensorzuordnung in Symcon prüfen. Keine zwei Sender gleichzeitig auf dasselbe Thema schreiben lassen. Zum Anhalten `systemctl disable --now ruuvi-symcon` verwenden.
