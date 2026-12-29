# BWT Perla für IP-Symcon

**Version 1.0 · Beta** · [MIT-Lizenz](LICENSE)

Das Modul liest die BWT AQA Perla lokal über einen Raspberry Pi oder einen ESP32 mit ESPHome aus. Symcon spricht den ESP32 direkt an. Nur der Raspberry Pi benötigt den BWT-Dienst. Die Anlage benötigt weder WLAN noch eine Cloud.

[![Mit PayPal unterstützen](https://img.shields.io/badge/PayPal-Spenden-0070BA?logo=paypal&logoColor=white)](https://paypal.me/mbstern)

## Zwei Kommunikationswege zur Perla

**Läuft bereits ein Raspberry Pi in Bluetooth-Reichweite der Perla?** Dann kannst du ihn weiterverwenden, sofern er die Voraussetzungen unten erfüllt. Ein am USB-Anschluss betriebener Zigbee-Stick kann angeschlossen bleiben. Läuft der BWT-Dienst bereits, sind für die neue ESP32-Option keine Änderungen nötig.

**Du möchtest einen eigenen Bluetooth-Empfänger neben der Perla?** Dafür eignet sich der M5Stack ATOM Lite. Er braucht im Betrieb nur Strom und WLAN. Symcon spricht ihn direkt an. Ein Raspberry Pi oder ein zusätzlicher Linux-Rechner ist dafür nicht erforderlich.

| | [A · Vorhandener Raspberry Pi](#a-raspberry-pi-vorbereiten) | [B · ESP32 mit ESPHome](#b-esp32-vorbereiten) |
| --- | --- | --- |
| Verbindung | Symcon → BWT-Dienst auf dem Pi → Bluetooth LE → Perla | Symcon → ESP32 → Bluetooth LE → Perla |
| Voraussetzungen | Bluetooth LE, Linux mit systemd und BlueZ, Python ab 3.11 mit venv und Bleak. Getestet mit Pi 3 B+ und DietPi. | ATOM Lite mit klassischem ESP32, 2,4-GHz-WLAN und USB-Stromversorgung. Symcon benötigt 64-Bit-PHP mit Sodium. |
| Lokales Netzwerk | Pi per LAN oder WLAN, HTTP über TCP 8765 im vertrauenswürdigen Heimnetz | Verschlüsselte ESPHome-API über TCP 6053 |
| Einmalige Einrichtung | [Dienst per SSH installieren](#a-raspberry-pi-vorbereiten) | [Firmware per USB installieren](#atom-lite-per-usb-installieren) |
| Auswahl in Symcon | **Raspberry Pi** | **ESP32 (ESPHome)** |

Wähle **einen** Weg pro Anlage und [richte anschliessend die Instanz ein](#symcon-einrichten). Nur der Bluetooth-Empfänger muss in Funkreichweite der Perla stehen. Der Symcon-Server kann auf einem anderen Rechner im Netzwerk laufen. Beide Wege verwenden dieselben Berechnungen und benötigen weder Home Assistant noch MQTT oder eine Cloud. Die genannten Ports nur im lokalen Netzwerk verwenden.

**Kompatibilität.** Der Empfang mit Raspberry Pi 3 B+, DietPi und einer BWT AQA Perla mit Bluetooth-Namen **BWT Casa 22L**, Gerätename **PERLA BLUE** und Firmware **2.21** wurde an einer realen Anlage geprüft. Das Modul gibt den E2-Abruf nur für Firmware 2.21 mit 52 kg gemeldeter Kapazität und einem Salzrohwert bis 210000 frei. Ein Treffer bei der Suche allein bestätigt die Kompatibilität noch nicht. Auch der direkte Empfang über den M5Stack ATOM Lite mit ESPHome 2026.12.2 wurde an dieser Anlage erfolgreich getestet. Symcon aktualisierte beim Abruf alle 22 Standardvariablen und meldete 2’880 von 2’880 Intervallen.

## A Raspberry Pi vorbereiten

**Verbindung** · Symcon → BWT-Dienst auf dem Raspberry Pi → Bluetooth LE → Perla

### Welche Raspberry-Pi-Modelle eignen sich?

Wenn bereits ein Pi in Bluetooth-Reichweite läuft, prüfe zuerst, ob er die Perla beim [Empfangstest](#bluetooth-und-empfang-prüfen) findet. Für den BWT-Dienst brauchst du Linux mit systemd, BlueZ ab 5.55 und Python ab 3.11 mit venv und Bleak. Die folgenden Installationsbefehle verwenden `apt`.

| Modell | Bluetooth LE | Praxistest mit der Perla |
| --- | --- | --- |
| [Raspberry Pi 3 Model B+](https://www.raspberrypi.com/products/raspberry-pi-3-model-b-plus/) | Eingebaut | Erfolgreich mit DietPi |
| [Pi 3 Model A+](https://www.raspberrypi.com/products/raspberry-pi-3-model-a-plus/), [Pi 3 Model B](https://www.raspberrypi.com/products/raspberry-pi-3-model-b/) | Eingebaut | Ausstehend |
| [Pi 4 Model B](https://www.raspberrypi.com/products/raspberry-pi-4-model-b/), [Pi 5](https://www.raspberrypi.com/products/raspberry-pi-5/) | Eingebaut | Ausstehend |
| [Pi Zero W](https://www.raspberrypi.com/products/raspberry-pi-zero-w/), [Pi Zero 2 W](https://www.raspberrypi.com/products/raspberry-pi-zero-2-w/) | Eingebaut | Ausstehend |
| Pi 1, Pi 2 und Pi Zero ohne W | Externer USB-Bluetooth-LE-Adapter mit BlueZ-Unterstützung erforderlich | Ausstehend |

Bei weiteren Modellen gelten dieselben Voraussetzungen. Ein USB-Zigbee-Stick ersetzt keinen Bluetooth-Adapter. Ein Pi mit integriertem Bluetooth kann den Zigbee-Stick weiterhin über USB nutzen.

### Bluetooth und Empfang prüfen

1. Den Raspberry Pi ins lokale Netzwerk aufnehmen und in der Nähe der Perla aufstellen. Die folgenden Befehle in einer SSH-Sitzung als `root` ausführen.
2. Das integrierte Bluetooth aktivieren. Bei einem bereits genutzten Pi einen eventuell nötigen Neustart einplanen.
3. Die Bluetooth-Werkzeuge installieren und den Adapter prüfen.

```sh
apt update
apt install -y bluez rfkill
rfkill list bluetooth
rfkill unblock bluetooth
systemctl enable --now bluetooth
systemctl is-active bluetooth
bluetoothctl power on
bluetoothctl show
```

Der Dienst sollte `active` und der Controller `Powered: yes` melden. Bei `No default controller available` zuerst `bluetoothctl list` prüfen. Bleibt die Liste leer, die Bluetooth-Einstellungen des Systems und die für das Pi-Modell benötigte Firmware prüfen. Erst fortfahren, wenn ein Controller vorhanden ist.

**Empfang testen.** Eine bestehende Verbindung der BWT-App zur Perla trennen. Anschliessend 20 Sekunden suchen.

```sh
bluetoothctl --timeout 20 scan on
```

Ein möglicher Treffer ist `[NEW] Device … BWT Casa 22L …`. Bei einem bekannten Gerät kann auch `[CHG]` erscheinen. Die Suche dient nur der Funkprüfung. Pairing, eine fest eingetragene Bluetooth-Adresse oder ein dauerhaft laufender Scan sind nicht erforderlich.

Weiter mit [BWT-Dienst installieren](#bwt-dienst-installieren).

## BWT-Dienst installieren

Nur für Variante A auf dem Raspberry Pi mit systemd als `root` ausführen. Die Installationsbefehle verwenden `apt` und sind für Debian-basierte Systeme wie Raspberry Pi OS ausgelegt. Benötigt werden Python ab 3.11 und für den direkten Empfang über den Pi BlueZ ab 5.55.

### Python und Dienstdateien vorbereiten

```sh
apt update
apt install -y python3 python3-venv curl ca-certificates
python3 --version
```

Bei einer älteren Python-Version zuerst ein geeignetes System bereitstellen. Bei der Erstinstallation die eigene Python-Umgebung anlegen. Eine vorhandene Umgebung unter `/opt/bwt-perla` mit Bleak kann weiterverwendet werden.

```sh
python3 -m venv /opt/bwt-perla &&
/opt/bwt-perla/bin/python -m pip install bleak
```

Für die Erstinstallation und für Dienstupdates beide Dateien aus dem Ordner [raspberrypi](libs/raspberrypi) auf `beta` laden und vor dem Ausführen prüfen. Der Installationspfad auf dem Pi bleibt `/opt/bwt-perla`. Bestehende Installationen benötigen wegen der Umbenennung kein Update.

```sh
mkdir -p /opt/bwt-perla/source && cd /opt/bwt-perla/source &&
base=https://raw.githubusercontent.com/mb-stern/BWT-Perla/beta/libs/raspberrypi &&
curl -fsS "$base/perla.py" -o perla.py &&
curl -fsS "$base/install.sh" -o install.sh
```

### Dienst starten und Empfang prüfen

Die BWT-App vorher von der Anlage trennen.

**A · Raspberry Pi mit lokalem Bluetooth**

```sh
cd /opt/bwt-perla/source && sh install.sh local
```

Der Installer kopiert den Dienst nach `/opt/bwt-perla/bridge.py`, richtet das Systemkonto `bwt-perla-ble` ein, aktiviert den Autostart und testet die Suche über den gewählten Empfänger. Bei einer erkannten Anlage erscheint `Bluetooth-Suche erfolgreich. Gefundene Anlagen: 1`. Bei `0` war die Suche technisch erfolgreich, aber die Perla wurde nicht empfangen. Abstand verkleinern und andere Bluetooth-Verbindungen zur Perla trennen.

Den vom Installer erzeugten **Zugangsschlüssel des BWT-Dienstes** nur für die Eingabe in Symcon anzeigen. Er bleibt bei Dienstupdates erhalten.

```sh
cut -d= -f2 /etc/bwt-perla.env
```

**Zugriff schützen.** Der BWT-Dienst verwendet HTTP mit einem unverschlüsselt übertragenen Bearer-Schlüssel. Nur in einem vertrauenswürdigen Netz betreiben. TCP 8765 vom Symcon-Server zum Dienst zulassen und keinen Port ins Internet weiterleiten. Schlüssel weder veröffentlichen noch in Screenshots zeigen.

Weiter mit [Symcon einrichten](#symcon-einrichten).

## B ESP32 vorbereiten

**Verbindung** · IP-Symcon → WLAN/LAN über TCP 6053 → ESP32 → Bluetooth LE → Perla

Der PHP-Client im Modul steuert den [ESPHome Bluetooth Proxy](https://esphome.io/components/bluetooth_proxy/) direkt über die [verschlüsselte Native API](https://esphome.io/components/api/). Ein zusätzlicher Linux-Rechner, der BWT-Dienst und eine Python-Installation im Betrieb entfallen. Das Modul benötigt 64-Bit-PHP mit **Sodium** und ausgehenden TCP-Verbindungen in der **Symcon-Laufzeit**. Ein auf demselben Rechner separat installiertes PHP ist dafür nicht massgeblich. Der Pi-Weg funktioniert weiterhin ohne Sodium in Symcon.

**Vor dem Kauf prüfen.** In der Instanz vorübergehend **ESP32 (ESPHome)** auswählen, ohne die Änderung zu übernehmen. Fehlt die benötigte PHP-Unterstützung, erscheint ein Hinweis im Formular. Anschliessend wieder Raspberry Pi wählen oder die Änderung verwerfen. Dieser Test prüft die PHP-Voraussetzungen, die Funkverbindung lässt sich erst mit dem ESP32 testen.

### Welchen ESP32 kaufen?

| Empfehlung | Was wird benötigt? | Firmware |
| --- | --- | --- |
| **[M5Stack ATOM Lite ESP32](https://www.digitec.ch/de/s1/product/m5stack-atom-lite-esp32-entwicklungsboard-kit-13520491)** | Kompaktes Gerät mit Gehäuse, USB-C-Datenkabel, USB-Stromversorgung und 2,4-GHz-WLAN. Erste Wahl für einen eigenen Proxy neben der Perla. | [USB-Installation für Symcon](#atom-lite-per-usb-installieren) |
| **ESP32-DevKit mit ESP32-WROOM-32** | Alternative als offene Platine. Je nach Board passendes USB-Datenkabel, Stromversorgung und Gehäuse einplanen. | [Offizielle Konfiguration für Generic ESP32](https://github.com/esphome/bluetooth-proxies/blob/main/esp32-generic/esp32-generic.yaml) |

Der ATOM Lite wurde mit der Perla getestet. Beim ESP32-WROOM-32 DevKit steht der Praxistest noch aus. Ein WEMOS D1 mini mit ESP8266 hat kein Bluetooth LE. Bei anderen Boards die [ESP32-Variante](https://esphome.io/components/esp32/) prüfen.

### ATOM Lite per USB installieren

Für den **M5Stack ATOM Lite (C008, ESP32-PICO-D4)** gibt es eine [fertige USB-Firmware](https://raw.githubusercontent.com/mb-stern/BWT-Perla/beta/libs/esp32/atom-lite.factory.bin) auf Basis von ESPHome. Die [Konfiguration](libs/esp32/atom-lite.yaml) enthält einen aktiven Bluetooth-Proxy und die Einrichtung per USB. Der ESP32 erzeugt beim ersten Start einen eigenen API-Schlüssel und speichert ihn im Flash. Die öffentliche Datei enthält weder einen gemeinsamen Schlüssel noch WLAN-Zugangsdaten. Für die Installation genügen ein Computer mit Chrome oder Edge, ein USB-C-Datenkabel und ein 2,4-GHz-WLAN.

> **Modell beachten.** Diese Datei ist ausschliesslich für den klassischen ATOM Lite vorgesehen. ATOM S3, ATOM Echo und andere Boards haben eine andere Ausstattung.

1. **Datei herunterladen.** Die oben verlinkte USB-Firmware lokal speichern. Die Datei heisst `atom-lite.factory.bin`. Die [SHA-256-Prüfsumme](libs/esp32/SHA256SUMS) steht zum Vergleich bereit. Unter Windows zeigt `Get-FileHash .\atom-lite.factory.bin` in PowerShell im Downloadordner den Hash der Datei an.
2. **Verbinden.** ATOM Lite über USB anschliessen. [ESPHome Web](https://web.esphome.io/) am Computer öffnen, **Connect** anklicken und den seriellen Anschluss des ATOM Lite auswählen. Falls kein Anschluss erscheint, zuerst ein anderes Datenkabel versuchen und den USB-Treiber prüfen.
3. **Installieren.** **Install** wählen, die heruntergeladene `.bin` öffnen und die Installation bestätigen. Die bisherige Firmware wird ersetzt. Bei einer Erstinstallation auf einem neuen Gerät den Flash vollständig löschen, falls diese Option angeboten wird. Dabei gehen gespeicherte Einstellungen und frühere Schlüssel verloren. USB bis zum Abschluss angeschlossen lassen.
4. **WLAN einrichten.** Nach dem Neustart bei Bedarf erneut **Connect** wählen. Unter **Connect to Wi-Fi** das 2,4-GHz-Netz auswählen und das WLAN-Passwort eingeben. Die IPv4-Adresse im Router beim Gerät `bwt-atom-lite-…` nachsehen und möglichst reservieren.
5. **Schlüssel auslesen.** In ESPHome Web die Protokollansicht **Logs & Console** öffnen. Die grosse Taste auf der Oberseite mindestens zwei Sekunden gedrückt halten. Den Wert hinter `Symcon API-Key:` vollständig kopieren, einschliesslich des letzten `=`. Bei Bedarf die Taste loslassen und erneut drücken. Der Schlüssel bleibt nach einem Neustart erhalten. Wer das Gerät per USB anschliesst und die Taste drückt, kann ihn auslesen. Konsolenprotokolle mit dem Schlüssel privat halten.
6. **In Symcon testen.** Den ATOM Lite neben der Perla mit Strom versorgen. In der BWT-Instanz **ESP32 (ESPHome)** wählen, IPv4-Adresse und API-Schlüssel eintragen. Bei einer bereits gespeicherten Perla die Änderungen übernehmen und **Jetzt aktualisieren** wählen. Bei einer neuen Anlage zuerst **AQA suchen** und die Anlage auswählen. Für den Rückwechsel bleiben die Raspberry-Pi-Einstellungen gespeichert.

**Updates und Eigenbau.** Die Firmware wird über USB aktualisiert. Wer sie selbst erstellen möchte, kann mit ESPHome 2026.12.2 im Projektordner `esphome compile libs/esp32/atom-lite.yaml` ausführen. Die bereitgestellte Datei stammt aus [diesem geprüften Build](https://github.com/mb-stern/BWT-Perla/actions/runs/52094700353). Der [GitHub-Build](.github/workflows/atom-lite.yml) erzeugt die USB-Datei und die Prüfsumme als Artefakt. Nach vollständigem Löschen des Flash müssen WLAN und der neu erzeugte Schlüssel erneut eingerichtet werden.

### Alternative für andere klassische ESP32-Boards

Für das **ESP32-WROOM-32 DevKit** passt die Variante **Generic ESP32**. Für die oben beschriebene Tastenfunktion ist die ATOM-Lite-Projektfirmware erforderlich. Die folgenden Links gelten nur für den klassischen ESP32. Für den ATOM S3 oder ESP32-C3 eine passende andere Variante wählen.

- **[Aktuelle Firmware im Browser installieren](https://esphome.io/projects/?type=bluetooth)** – Chrome oder Edge öffnen, das Board per USB-Datenkabel anschliessen und **Bluetooth proxy → Generic ESP32** wählen. Anschliessend das WLAN einrichten. Das Flashen ersetzt die vorhandene Firmware.
- **[Fertige Firmware direkt herunterladen (.factory.bin, Version 26.10.1)](https://firmware.esphome.io/bluetooth-proxy/esp32-generic/26.10.1/esp32-bluetooth-proxy-esp32.factory.bin)** – für die Erstinstallation per USB ab Adresse `0x0`. Die Datei ist im [offiziellen Firmware-Manifest](https://firmware.esphome.io/bluetooth-proxy/esp32-generic/manifest.json) für `chipFamily: ESP32` aufgeführt. Der Browser-Installer benötigt keinen separaten Download.

**Für Symcon ist ein persönlicher ESPHome-API-Schlüssel erforderlich.** Die fertige Standardfirmware enthält keinen persönlichen Schlüssel. Wer den Proxy neu für Symcon einrichtet, kann direkt mit [ESPHome mit eigenem Schlüssel einrichten](#esphome-mit-eigenem-schlüssel-einrichten) beginnen und spart sich das vorherige Flashen der Standardfirmware. Ist die API bereits verschlüsselt und der Schlüssel bekannt, direkt mit [Symcon einrichten](#symcon-einrichten) fortfahren.

Auf einem bereits in Home Assistant verwendeten Proxy kann die Symcon-Abfrage das bestehende Bluetooth-Abonnement verdrängen. Für die Perla möglichst einen eigenen Proxy verwenden.

### ESPHome mit eigenem Schlüssel einrichten

Das Beispiel gilt für die beiden oben genannten klassischen ESP32-Boards. Bei bestehender Konfiguration die Datei zuerst sichern. WLAN, API und Bluetooth-Abschnitte zusammenführen und den vorhandenen Schlüssel beibehalten. Bei einem neuen Gerät kann dieses Beispiel direkt anstelle der vorgefertigten Firmware verwendet werden.

1. Auf dem Computer für die USB-Installation die [ESPHome-Kommandozeile](https://esphome.io/guides/getting_started_command_line/) einrichten oder den ESPHome Device Builder verwenden. Für einen bereits genutzten ESP32 zuerst die vorhandene Konfiguration sichern und die Abschnitte zusammenführen. Das Flashen ersetzt die bisherige Firmware.
2. Einen eigenen [ESPHome-API-Schlüssel](https://esphome.io/components/api/) erzeugen. Der folgende Befehl gibt 32 zufällige Bytes in Base64 aus. Bei vorhandener API-Verschlüsselung den bisherigen Schlüssel weiterverwenden.

```sh
python3 -c "import base64, secrets; print(base64.b64encode(secrets.token_bytes(32)).decode())"
```

3. Im ESPHome-Konfigurationsordner die Datei `secrets.yaml` anlegen oder ergänzen. Alle drei Platzhalter ersetzen. Den Schlüssel einschliesslich des abschliessenden Gleichheitszeichens übernehmen. Diese Datei privat halten.

```yaml
wifi_ssid: "WLAN-NAME"
wifi_password: "WLAN-PASSWORT"
bwt_api_key: "EIGENER-BASE64-SCHLUESSEL"
```

4. Daneben die Datei `bwt-proxy.yaml` anlegen.

```yaml
esphome:
  name: bwt-proxy

esp32:
  variant: esp32
  framework:
    type: esp-idf

logger:

wifi:
  ssid: !secret wifi_ssid
  password: !secret wifi_password

api:
  encryption:
    key: !secret bwt_api_key
  reboot_timeout: 0s

esp32_ble_tracker:

bluetooth_proxy:
  active: true
  cache_services: true
```

Der [Bluetooth-Proxy](https://esphome.io/components/bluetooth_proxy/) muss aktive GATT-Verbindungen und das Zwischenspeichern der Bluetooth-Dienste unterstützen. Ein reiner Empfang von Funkmeldungen genügt nicht. Mindestens einen aktiven Verbindungsplatz freihalten. `reboot_timeout: 0s` verhindert Neustarts während längerer Pausen zwischen den API-Abfragen.

5. Den ESP32 per USB verbinden. Im Ordner der beiden Dateien die Konfiguration prüfen und die Firmware übertragen. Bei der Geräteauswahl den USB-Anschluss des ESP32 wählen. Im Device Builder entsprechen dem die Schritte **Validate** und **Install**.

```sh
esphome config bwt-proxy.yaml
esphome run bwt-proxy.yaml
```

6. Im seriellen Protokoll die WLAN-Verbindung und die IP-Adresse prüfen. Nach erfolgreichem Start die Logausgabe mit `Strg+C` beenden. Den ESP32 neben der Perla mit Strom versorgen und für stabilen WLAN-Empfang sorgen. Die Adresse im Router reservieren oder einen vom Symcon-Server auflösbaren Hostnamen verwenden.

## Symcon einrichten

1. In IP-Symcon ab 8.1 die Bibliothek `https://github.com/mb-stern/BWT-Perla.git` mit Branch `beta` hinzufügen. Pro Anlage eine Instanz **BWT Perla** anlegen. Beim Empfängerwechsel für dieselbe Perla die vorhandene Instanz weiterverwenden.
2. Unter **Bluetooth-Verbindung** den Empfänger auswählen. Nur die zugehörigen Felder werden eingeblendet. Hostname oder IPv4 jeweils ohne Protokoll und Port eingeben.

| Einstellung | A · Raspberry Pi | B · ESP32 |
| --- | --- | --- |
| Bluetooth-Verbindung | Raspberry Pi | ESP32 (ESPHome) |
| Hostname oder IPv4 | Adresse des Pi | Adresse des ESP32 |
| Schlüssel | BWT-Dienstschlüssel aus `/etc/bwt-perla.env` | ATOM Lite mit Projektfirmware → Taste zwei Sekunden halten und `Symcon API-Key` über USB auslesen. Eigene ESPHome-Konfiguration → `api.encryption.key` |
| Verbindung | HTTP, TCP 8765 | ESPHome Native API mit Noise, TCP 6053 |

3. Eine bestehende BWT-App-Verbindung trennen und **AQA suchen** drücken. Ein einzelner Treffer wird vorausgewählt. Bei mehreren Treffern die passende Anlage anhand des Namens und der Bluetooth-Adresse auswählen.
4. **Übernehmen** und **Jetzt aktualisieren** drücken. Die erfolgreiche Abfrage, der Zeitstempel **Letzte erfolgreiche Aktualisierung** und der Salzvorrat bestätigen den Datenabruf. Das Standardintervall beträgt 15 Minuten. Bei 0 erfolgt der Abruf manuell.

**Bestehende Installationen.** Wer den Raspberry Pi als Bluetooth-Empfänger nutzt, lässt die Konfiguration unverändert. Ein Dienstupdate ist für diese Änderung nicht nötig. Wer bisher über den Linux-Dienst einen ESP32 angesprochen hat, trägt einmalig die bisher in `/etc/bwt-esp32.env` gespeicherten Werte `BWT_ESP_HOST` und `BWT_ESP_KEY` in die neuen ESP32-Felder ein. Der Pi-Zugang bleibt separat gespeichert. Das Modul wechselt den Empfänger nie automatisch.

### Häufige Probleme beim ersten Abruf

| Meldung oder Beobachtung | Was prüfen? |
| --- | --- |
| Kein Controller auf dem Pi | Bluetooth auf dem Pi aktivieren und `rfkill list bluetooth` sowie `bluetoothctl show` prüfen. |
| ESP32 nicht erreichbar | WLAN, ESP32-Adresse und TCP 6053 vom Symcon-Server zum ESP32 prüfen. Bei Problemen mit `.local` die IPv4-Adresse verwenden. |
| Verschlüsselte Verbindung fehlgeschlagen | ESPHome-API-Schlüssel und aktive Verschlüsselung prüfen. Das WLAN-Passwort und der Pi-Dienstschlüssel sind dafür ungeeignet. |
| Sodium fehlt | Verfügbarkeit in der PHP-Laufzeit von Symcon prüfen. Bis dahin den Raspberry Pi als Empfänger verwenden. |
| Aktiver Proxy erforderlich | ESPHome aktualisieren und `active: true` sowie `cache_services: true` prüfen. Firmware erneut übertragen. |
| HTTP 401 beim Pi | In Symcon den Dienstschlüssel aus `/etc/bwt-perla.env` eintragen. |
| Zeitüberschreitung beim Pi | Adresse, TCP 8765 und [Dienstprotokoll](#betrieb-und-fehlerdiagnose) prüfen. |
| Suche erfolgreich, Lesen schlägt fehl | BWT-App trennen, freien BLE-Verbindungsplatz, Funkreichweite und Kompatibilität der Perla prüfen. |

## Auswertung für beide Empfänger

Nur beim Raspberry Pi kann die Meldung „BWT-Dienst aktualisieren“ erscheinen. In diesem Fall die [Dienstdateien neu laden](#python-und-dienstdateien-vorbereiten) und den [Installationsbefehl](#dienst-starten-und-empfang-prüfen) erneut ausführen.

Beide Wege abonnieren E1, lesen E4 und E3, prüfen das Geräteformat und fordern über E2 mit READ_BUFFER abgeschlossene Viertelstunden an. Zusätzlich lesen sie die verfügbaren JSON-Merkmale 0201, 0401 und 0402. Der JSON-Lesezeiger bleibt unverändert. Nach jedem Abruf wird die Bluetooth-Verbindung getrennt. Das Modul ändert keine Einstellungen und startet keine Regeneration.

**Erster Abruf.** Symcon füllt pro Perla ein begrenztes Zeitfenster im Instanzattribut Ledger. Bis zu 2.880 Viertelstunden entsprechen 30 Tagen. Bei vollem Speicher braucht die Initialisierung sieben Abrufe mit je höchstens 450 Datensätzen. Bei aktiviertem Timer startet fünf Sekunden nach einem erfolgreichen Teilabruf der nächste. Bei Intervall 0 löst „Jetzt aktualisieren“ jeweils einen Abruf aus. Der Viertelstundenstatus zeigt den Fortschritt. Bei einem Tageswert ohne ausreichende Daten erscheint ein Strich.

**Laufender Betrieb.** Nach der Initialisierung fordert das Modul nur neue Intervalle an. Ohne Indexänderung erfolgt keine E2-Abfrage. Die Grenze des Ringspeichers wird berücksichtigt. Eine unvollständige E1-Antwort verwirft den Abruf. Die nächste Abfrage setzt am letzten erfolgreichen Stand an. Nach einer längeren Unterbrechung von mehr als 24 Stunden wird das Fenster erneut aufgebaut. Bei Verlust des Anschlusses an den Ring bleibt der Zählerstand erhalten und eine Messlücke wird angezeigt.

**Keine Archivübernahme.** Das Zeitfenster dient nur den Berechnungen. Es gibt keine rückwirkenden Einträge und keine automatischen Änderungen an Archive Control. Für eine Zeitreihe des fortlaufenden Verbrauchs in Symcon bei Bedarf selbst die Variable **Wasserzähler fortlaufend** als Zähler aufzeichnen. Der Startwert basiert auf dem bisherigen Beobachtungsstand oder den letzten maximal neun Viertelstunden. Das Laden älterer Werte vor Beginn der Beobachtung erhöht ihn nicht.

Die Tabelle erklärt auch interne Werte der Kachel. Welche Werte als Symcon-Variable verfügbar sind, steht unter [Variablen auswählen](#variablen-auswählen).

| Ident | Bedeutung |
|---|---|
| WaterMeter | Fortlaufender Wasserzähler in Litern je Anlage, auch nach einem Neustart |
| WaterToday, WaterYesterday | Wasser seit Mitternacht bzw. am vorherigen Kalendertag |
| WaterWeek | Sieben vollständig abgeschlossene Kalendertage bis einschliesslich gestern |
| DailyMean | Liter je 24 Stunden für das verfügbare Zeitfenster ab 96 Intervallen |
| QuarterWater, QuarterRegen | Liter und Regenerationsbit im letzten abgeschlossenen Intervall |
| QuarterPower | Stromunterbrechung in der letzten abgeschlossenen Viertelstunde (Bit 0x0400) |
| Regenerating | Regenerationsbit als Boolean für InfoCenter. Bei der Überwachung zusätzlich Offline prüfen |
| CyclesToday, PowerCutsToday | Heute erkannte Regenerationsmarkierungen und Stromunterbrechungen |
| LastRegenAt, CycleQuarter | Geschätzter Beginn des markierten Intervalls und Index im Ringspeicher |
| CycleWindow | Im verfügbaren Fenster erkannte Regenerationen |
| WaterSinceCycle | Wasser seit letzter Regeneration einschliesslich der Viertelstunde, in der die Perla sie gemeldet hat |
| CycleAverage | Mittlere Literzahl zwischen zwei Regenerationsmarkierungen |
| SaltPerM3 | Rechnerischer Salzbedarf in kg/m³ bei voller Dosis |
| FrequentRegen | Letzter Abstand zwischen zwei Markierungen ungewöhnlich kurz |
| NightWater, NightMedian | Liter der letzten abgeschlossenen Nacht und Median der vorherigen Nächte |
| HighNightWater | Auffälliger nächtlicher Wasserverbrauch |
| LastCycleSalt | Geschätzte Dosis der letzten eindeutig zugeordneten Regeneration in kg |
| Days, Weeks, RefillAt | Geschätzte Resttage, ganze Wochen und voraussichtlicher Tag des leeren Vorrats |
| QuarterPhase, DayRollover | Geschätzte Schreibminute im Intervall und Uhrzeit des Gerätetageswechsels |
| SampleCount, PeriodStatus | Umfang und Zustand des Viertelstundenfensters |

**Zeitbezug.** Die BWT liefert Indizes ohne Uhrzeit. Anfangs dient die letzte volle Viertelstunde in Symcon als Bezugspunkt. Aus Indexwechseln grenzt das Modul die Schreibphase ein. Bei zu ungenauen Beobachtungen bleibt die Phase unbekannt. Der Wechsel des Geräte-Tagesindex dient nur zur Diagnose. Kalenderwerte folgen der lokalen Symcon-Zeitzone einschliesslich Sommerzeit.

**Regeneration.** Ein Wechsel des Bits 0x0800 von 0 auf 1 zählt als Regenerationsmarkierung. Zusammenhängende Markierungen zählen einmal. Bei einer manuellen Regeneration an der Casa 22L erschien das Bit erst im Intervall des Abschlusses. LastRegenAt bezeichnet daher den geschätzten Anfang der markierten Viertelstunde. Der tatsächliche Beginn, das genaue Ende und die Dauer sind unbekannt. WaterSinceCycle schliesst diese Viertelstunde ein und kann auch Spülwasser und Haushaltsverbrauch enthalten. Für Unterbrechungen gilt dieselbe Flankenerkennung bei 0x0400.

**Salz.** E1 liefert die Markierung, E3 den Vorrat und die Solldosis. Das Modul vergleicht den gespeicherten Salzverlauf mit dem letzten markierten Intervall. Der Messzeitraum muss dieses Intervall berühren, darf höchstens 30 Minuten lang sein und spätestens 30 Minuten nach Intervallbeginn enden. Auch eine vor der Übertragung von E1 erkannte Abnahme bleibt damit zuordenbar. Bei fehlenden, mehrdeutigen oder als Korrektur erkannten Änderungen bleibt LastCycleSalt unbekannt.

Für die Casa 22L mit Firmware 2.21 gilt die [Kalibrierung des Vorrats](https://github.com/Micka41/bwt-aqa-perla-ble/issues/4#issuecomment-4308176099). Der [Referenzcode](https://github.com/Micka41/bwt-aqa-perla-ble/blob/main/custom_components/bwt_aqa_perla_ble/coordinator.py) liest die Dosis separat in Gramm. Beispiel für eine manuelle Regeneration

| Grösse | Rechnung | Wert |
|---|---|---|
| Vorrat vor und nach der Regeneration | 21 000 bzw. 19 020 geteilt durch 4 000 | 5,250 bzw. 4,755 kg |
| LastDrop, Abnahme der Vorratsanzeige | 5,250 − 4,755 | 0,495 kg |
| LastCycleSalt, geschätzter Verbrauch | Vorratsabnahme mit passender E1-Markierung | 0,495 kg |
| Dose, Solldosis bei voller Regeneration | 1 980 g geteilt durch 1 000 | 1,980 kg |

Die tatsächliche Salzmenge wird nicht gewogen. Bei Firmware 2.21 ordnet das Modul eindeutige Vorratsabnahmen bis zur vollen Solldosis einer passenden E1-Markierung zu. So lassen sich auch Teilmengen berücksichtigen. Die Jahresbilanz erfasst Vorratsabnahmen bereits beim Auslesen, ausgenommen erkannte manuelle Korrekturen. Eine spätere E1-Markierung ändert die Summe nicht.

Beim Update verrechnet das Modul frühere Aufschläge auf die volle Solldosis einmalig im jeweiligen Verbrauchsjahr, soweit sie im internen Salzverlauf noch belegt sind. Im Beispiel sinkt die Buchung um 1,485 kg auf 0,495 kg. Archivwerte bleiben unverändert.

Die Schätzung der Reichweite folgt dem Prinzip des [Referenzprojekts](https://github.com/Micka41/bwt-aqa-perla-ble). Aus den erkannten Regenerationen je Tag und der Dosis pro voller Regeneration ergibt sich der geschätzte Tagesbedarf. Grundlage sind die E1-Intervalle im begrenzten Zeitfenster. Es werden keine Gerätetage aus dem Langzeitspeicher geladen. Mindestens zwei Tage und ein Start sind erforderlich. Die Schätzung kann bei Teilregenerationen abweichen. Das Nachfülldatum bleibt nach der Initialisierung bis zur nächsten relevanten Änderung stabil.

### Wasser seit letzter Regeneration

Die Kachel summiert die gemeldeten Liter ab der letzten E1-Markierung einschliesslich der markierten Viertelstunde. Ohne Markierung bleibt die Angabe offen. Die Bluetooth-Daten liefern weder die Restkapazität des Harzes noch den nächsten Regenerationstermin. Aus dem mittleren Verbrauch zwischen Regenerationen lassen sich diese Werte nicht zuverlässig ableiten. Die bisherigen Variablen RemainingSoftWater und NextRegenAt werden nicht mehr aktualisiert. Bereits angelegte Objekte bleiben erhalten.

Für den Salzbedarf teilt das Modul die eingestellte volle Dosis durch den mittleren Zyklusverbrauch in m³. Bei 1,98 kg und 1,472 m³ ergeben sich rund 1,345 kg/m³. Der Schätzwert verändert weder den Jahresverbrauch noch den Salzvorrat.

### Hinweise in der Kachel

- **FrequentRegen** wird aktiv, wenn der letzte Abstand zwischen zwei Markierungen weniger als die Hälfte des Medians der vorherigen Abstände beträgt. Mindestens vier Markierungen sind erforderlich. Ein manueller Start kann den Hinweis auslösen.
- **HighNightWater** wird aktiv, wenn von 00 bis 05 Uhr mindestens 20 l und mehr als das Doppelte des Medians der drei bis sieben vorherigen vollständigen Nächte verbraucht wurden. Es zählt die letzte abgeschlossene Nacht in Symcon-Ortszeit. Auch regulärer Verbrauch kann die Warnung auslösen.

Bei zu wenigen Daten bleiben die Warnungen aus. Die Kachel zeigt dann einen Strich. Beide Vergleiche beziehen sich auf das verfügbare Zeitfenster und können sich während des Aufbaus ändern. Beide Hinweise werden ausschliesslich in der Kachel angezeigt.

### Betrieb und Fehlerdiagnose

Die folgenden Befehle gelten nur für den Raspberry Pi.

```sh
systemctl status bwt-perla --no-pager
journalctl -u bwt-perla -n 30 --no-pager
```

Bei Zugriffsfehlern Bluetooth-Status und die Leserechte der Python-Umgebung für den Dienst prüfen. Bei HTTP 401 den Schlüssel kontrollieren. Mit `systemctl disable --now bwt-perla` lässt sich der Dienst abschalten. Das Installationsskript ändert weder Zigbee2MQTT noch die Bluetooth-Konfiguration.

## Update und Archiv

Die früheren Variablen aus dem Tagesspeicher werden nicht mehr aktualisiert. Die neuen Wasserwerte basieren auf Viertelstunden und haben eigene Identifikatoren.

Bestehende Variablen bleiben im Objektbaum und können veraltete Werte zeigen. Nicht mehr benötigte Variablen wie „Füllstand laut BWT-App“ bei Bedarf nach dem Update manuell entfernen. Vorher Verknüpfungen und Archivdaten prüfen. Das Modul löscht keine Variablen und ändert keine Archivdaten oder Aufzeichnungseinstellungen.

Für künftige Zeitreihen die Aufzeichnung der gewünschten aktuellen Variablen in Symcon aktivieren, beispielsweise für „Salzvorrat laut Gerät“. Die Berechnung des Jahresverbrauchs funktioniert unabhängig davon.

## Variablen auswählen

Unter **Instanzkonfiguration → Variablen** die Liste nach Namen filtern, in der Spalte **Aktiv** die gewünschten Werte auswählen und **Übernehmen** drücken. Die Auswahl gilt für beide Empfänger.

| Neue Instanz | Standardmässig aktiviert |
|---|---|
| Raspberry Pi und ESP32 | Salzvorrat, Füllstand, Salzmangel, Salzalarm der Perla, geschätzter Salzverbrauch im laufenden Jahr und bei der letzten Regeneration, Wasser heute und gestern, letzte Regeneration, Wasser seit letzter Regeneration, Kommunikationsstörung und letzter Erfolg |

Zu diesen zwölf Basiswerten kommen **zehn weitere Gerätewerte**. Der Status liefert Salzrohwert, Kapazität, Solldosis, Firmware, Tagesindex und Viertelstundenindex. Die Bluetooth-Firmware kommt aus dem JSON der Perla. Die letzte abgeschlossene Viertelstunde liefert die Wassermenge sowie die Kennzeichen für Regeneration und Stromunterbrechung. Der Salzalarm ist bereits in den Basiswerten enthalten. Das Regenerationsbit wird im Standard nur einmal als Ja/Nein-Wert ausgegeben.

Ohne gespeicherte Auswahl sind auch nach einem Update **22 Variablen** aktiv. Für die **28 auswählbaren Variablen** bleibt eine gespeicherte Auswahl erhalten. Am Ende der Liste stehen sechs optionale Werte.

| Optional | Ident |
| --- | --- |
| Geschätzte Salzreichweite in Tagen | Days |
| Warnung bei geringer Reichweite | Short |
| Fortlaufender Wasserzähler | WaterMeter |
| Wasserverbrauch der letzten sieben abgeschlossenen Tage | WaterWeek |
| Durchschnittlicher Tagesverbrauch | DailyMean |
| Bluetooth-Signalstärke | RSSI |

**Beim Update** verarbeitet das Modul die übrigen 26 Werte intern. Falls dazu bereits Variablen existieren, behalten sie ihre ID, ihren Namen und ihren letzten Wert. Sie erhalten keine weiteren Aktualisierungen. Bestehende Automationen und Archivaufzeichnungen für diese Werte erhalten daher keine neuen Messwerte. Die Kachel zeigt weitere Werte unter **Wasser und Regeneration**, **Details und Protokoll** und **Salzverlauf der BWT**. **Standardauswahl** setzt die Häkchen im Formular zurück. Vor dem Übernehmen weitere benötigte Werte ergänzen, etwa den fortlaufenden Wasserzähler für das Archiv oder Warnungen für InfoCenter.

**Abwählen stoppt die Aktualisierung der betreffenden Symcon-Variable.** Bereits angelegte Objekte bleiben mit ihrem letzten Wert im Objektbaum. Beim erneuten Aktivieren verwendet das Modul dieselbe ID, sofern das Objekt noch existiert. Wer den Objektbaum aufräumen möchte, kann abgewählte Variablen nach Prüfung von Verknüpfungen und Archivdaten manuell entfernen. Solange sie abgewählt sind, legt das Modul sie nicht wieder an.

Bestehende Variablen behalten ihren Namen und ihre ID. Neue Standardnamen gelten nur bei der Neuanlage. Das Modul benennt keine Variablen um und löscht keine. Ist ein Ident durch einen anderen Variablentyp oder ein anderes Objekt belegt, bleibt das Objekt unverändert. Das Modul verarbeitet den Wert intern und meldet den Konflikt im Debug-Fenster. Bei Bedarf die Zuordnung direkt in Symcon prüfen und anschliessend die Konfiguration erneut übernehmen.

Das Modul liest die Gerätedaten weiterhin vollständig und hält die letzten Werte der abgewählten Ausgaben intern im Instanzattribut `InternalValues`. So funktionieren Kachel und Warnberechnungen unabhängig von der Auswahl. Die Auswahl ändert keine Archiveinstellungen. Für ein Archiv oder eine InfoCenter-Regel muss die zugehörige Variable aktiv bleiben. Das gilt auch für die optionale Reichweitenwarnung (Short).

## Messwerte und InfoCenter

Die folgenden Identifikatoren gehören zu den Variablen unterhalb der Instanz. Im [InfoCenter](https://github.com/mb-stern/InfoCenter) für jede gewünschte Warnung eine boolesche Bedingung **Ein** wählen. Die Verknüpfung erfolgt über die jeweilige Variablen-ID in der eigenen Installation.

| Ident | Bedeutung und Quelle |
| --- | --- |
| Alarm | Salzalarm der BWT, Bit 0 im Status |
| Low | Berechneter Füllstand höchstens am Grenzwert, standardmäßig 10 % (bei der Casa 22L bis einschliesslich 5,25 kg). In der Instanz von 0 bis 100 % einstellbar. |
| Short | Geschätzte Reichweite höchstens am Grenzwert, standardmäßig 14 Tage. Unbekannte Reichweite löst keine Warnung aus. |
| Offline | Vor dem ersten Erfolg oder nach einer fehlgeschlagenen Abfrage aktiv |
| Updated | Unix-Zeitpunkt des letzten erfolgreichen Abrufs |
| Salt, Capacity, Dose | Gerätebestand, Kapazität und Salz je Regeneration in kg |
| Level | Berechneter Gerätefüllstand in Prozent |
| RawSalt | E3-Rohwert des Salzvorrats |
| Annual | Beobachteter Verbrauch im laufenden Kalenderjahr |
| Days | Geschätzte Salzreichweite anhand der Regenerationshäufigkeit |
| Firmware, Radio, RSSI | Anlagen- und Funkfirmware, letzte gemessene Signalstärke in dBm |
| DayIndex, QuarterIndex | Ringpufferpositionen der Tages- und Viertelstundenwerte |

Das Modul verwendet die nativen Symcon-Darstellungen für Werte und Zeitpunkte ohne Variablenprofile. Einheiten wie kg, %, l, Tage und dBm erscheinen direkt am Messwert. Bei einem Update bleiben die Variablen-IDs und individuell vergebene Namen erhalten. Die JSON-Jahresübersicht enthält Zahlen in kg.

Unbekannte Messwerte stehen auf −1, fehlende Zeitpunkte und ein unbekanntes RSSI auf 0. Die Wertedarstellung und die Kachel zeigen fehlende Messwerte als Strich. Bei Kommunikationsfehlern bleiben letzte Messwerte erhalten. Für die Überwachung daher auch **Offline** und den Zeitstempel **Updated** beachten. Ein ausgefallener Scan verhindert keine direkte Verbindung zur gespeicherten Adresse.

## Salzstand und Verbrauch

Die Grafik in der Kachel zeigt den berechneten Füllstand. Der rote Pfeil markiert die in der Instanz eingestellte Warngrenze (Standard 10 %). Oberhalb der Grenze ist das Salz grün. Bei Erreichen oder Unterschreiten der Grenze wechselt es auf Rot. Der Salzalarm der Perla wird separat ausgewertet.

Unter **Salzverlauf der BWT** erscheinen bis zu 100 lokal beobachtete Änderungen aus regulären Statusabfragen.

Bei der Casa 22L mit Firmware 2.21 und 52 kg Nennkapazität entsprechen die 30 Eingabestufen laut [Kalibrierung](https://github.com/Micka41/bwt-aqa-perla-ble/issues/4) je 7.000 Rohwerteinheiten bzw. 1,75 kg. Stufe 3 ergibt 5,25 kg und 10 %. Sinkt der Vorrat exakt auf eine dieser Stufen, wertet das Modul dies als Korrektur. Der neue Stand dient als Ausgangspunkt. Jahresverbrauch und Verbrauch für die Reichweite werden dadurch nicht belastet.

Diese Zuordnung ist eine Schätzung. Eine echte Abnahme auf genau eine Eingabestufe kann übergangen werden. Andere Abnahmen zählen zum geschätzten Verbrauch. Mehrere Änderungen zwischen zwei Abfragen lassen sich nicht trennen.

Beim Update werden solche Fehlbuchungen im noch vorhandenen Salzverlauf einmalig aus dem betroffenen Jahreswert und Gesamtverbrauch herausgerechnet. Der interne Zwischenspeicher der Gerätetage entfällt.

## Interne Speicherung

Symcon speichert den Rechenstand im Instanzattribut **Ledger**. Dazu gehören der letzte Salzstand, der Beobachtungsbeginn, Verbrauchssummen und der begrenzte automatische Salzverlauf. **Device** und **Saved** trennen die Daten beim Wechsel der Anlage. **Names** speichert Bluetooth-Namen, **Failures** zählt aufeinanderfolgende Kommunikationsfehler.

## Einstellwert beim Nachfüllen

Unter **Salz nachfüllen** zeigt die Kachel eine Tabelle mit Gesamtvorrat und Einstellstufe. Rest und Sackgewicht selbst addieren. Zwischenwerte lassen sich in **Eigener Gesamtvorrat in kg** eingeben. Die Anzeige löst keine Buchung aus und sendet keine Änderung an die Perla.

**Casa 22L** erkennt das Modul am gespeicherten Bluetooth-Namen der ausgewählten Anlage (z. B. „BWT Casa 22L …“). Bei fehlendem Namen die AQA-Suche wiederholen. Das Modul verwendet automatisch **30 Stufen und 52,5 kg**. Die bestehende Ganzzahlvariable **Capacity** zeigt weiterhin die vom Gerät gemeldeten 52 kg. Die Kachel, der berechnete Füllstand und die Warnschwelle verwenden die kalibrierte Kapazität. Stufe 15 entspricht 26,25 kg oder 50 %. Eine abweichende positive Kapazitätsmeldung verhindert die automatische Zuordnung.

**Innenhöhe** unter **Salzskala für die Kachel** in cm eintragen. Bei der Casa 22L verwendet das Modul bei Eingabe 0 den Richtwert **60 cm** aus einer einzelnen Messung der Vorderkante. Die Höhe bis zur höchsten Stufe kann abweichen. Die Kachel rechnet linear und rundet auf die nächste ganze Stufe. Bei 60 cm und 30 Stufen ergeben 30 cm Stufe 15 und 35 cm ungefähr Stufe 18. Die Höhe ist eine Schätzung und keine Füllvorgabe. Sie beeinflusst die Warnung nicht.

**Andere Modelle** erhalten keine automatischen Casa-Werte. Die höchste Stufe am Gerät und optional die Innenhöhe sowie die Salzkapazität in kg (z. B. 32,5) eintragen. Ohne Kapazitätsangabe gilt der Gerätewert. Die Kapazität beeinflusst auch die Prozentanzeige und die Salzwarnung. Bei unbekannter Höchststufe den Wert 0 lassen. Dann entfällt die Umrechnung. Die Skalenkonfiguration erweitert die Geräteunterstützung des Bluetooth-Dienstes nicht.

**Nach dem Update** ist der von der Perla gemeldete Salzvorrat die einzige Grundlage für Füllstand, Salzwarnung und Reichweite. Den neuen Stand nach dem Nachfüllen an der Perla einstellen. Die Nachfüllhilfe dient nur zum Umrechnen. Beim nächsten Abruf erscheint eine erkannte Änderung automatisch im Salzverlauf. Eine Erhöhung zählt nicht als Verbrauch.

Die lokale Salzverwaltung entfällt. Frühere manuelle Buchungen werden nicht mehr ausgewertet. Falls noch Variablen für den lokalen Bestand oder das Buchungsprotokoll vorhanden sind, behalten sie ihren Namen, ihre ID und ihren letzten Wert. Der automatische Salzverlauf und die Jahreswerte bleiben erhalten.

## Bluetooth-Protokoll

Grundlage ist die [Protokollanalyse von Micka41](https://github.com/Micka41/bwt-aqa-perla-ble/blob/8f81653/custom_components/bwt_aqa_perla_ble/coordinator.py) und die Prüfung am realen Gerät. Der Client ermittelt die Handles bei jeder Verbindung neu. Er liest E4 und danach E3 aus dem Dienst `D973F2E0-B19E-11E2-9E96-0800200C9A66`. Alle Mehrbyte-Felder sind Little Endian.

| Byte ab 0 | Inhalt |
| --- | --- |
| 0–3 | Vorratsrohwert, bei Firmware 2.21 durch vier teilen für Gramm |
| 4–7 | Viertelstunden- und Tagesindex mit je zwei Byte |
| 8–11 | Dosis in g und Kapazität in kg mit je zwei Byte |
| 12–14 | Flags, Haupt- und Nebenversion |

Beispiel für 2.21 mit Rohwert 153220 und gemeldeter Kapazität 52 kg ergibt bei der Casa 22L 38,305 kg und 73,0 % (bezogen auf 52,5 kg). Das direkt gemeldete JSON-Prozentfeld zeigte gleichzeitig 100 %. Das Modul berechnet deshalb den Füllstand selbst.

Die JSON-Merkmale 0201, 0401 und 0402 enthalten Firmware- und Kapazitätsangaben. Das unveränderte Prozentfeld bleibt im Diagnosewert Bluetooth-JSON sichtbar.

## Entwicklung

Der Offline-Test `php tests/test.php` prüft Dekodierung, Salzverlauf, Kapazitätsgrenze und Verbrauch mit simulierten Symcon-Funktionen. Der optionale Aufruf mit `--live` liest über die Umgebungsvariablen PiHost, PiToken und Address eine reale Anlage. Er führt keine Nachfüllbefehle am Gerät aus.

Weitere Offline-Tests sind `php tests/statistics.php`, `php tests/lifecycle.php`, `node tests/tile.js` und `python3 tests/bridge.py`. Mit `PHP_BIN=$(command -v php) python3 tests/bridge.py` prüft der letzte Test auch den HTTP-Zugriff des PHP-Moduls auf einen lokalen Testdienst mit simuliertem Bluetooth und aufgezeichneten Messwerten. Port 8765 muss auf dem Testrechner frei sein.

Die laufende Entwicklung findet ausschließlich auf `development` statt.

Der direkte ESP32-Test mit `python3 tests/direct.py` startet einen simulierten ESPHome-Proxy auf 127.0.0.1:6053. Er benötigt PHP mit Sodium sowie für den Testserver Python mit `aioesphomeapi==46.35.1` und `noiseprotocol`. Er prüft das verschlüsselte Protokoll, die Suche, den vollständigen Aufbau, inkrementelle Abrufe und Fehlerfälle. `python3 tests/esp32.py` testet die frühere Python-Proxy-Schnittstelle für ältere Modulversionen.
