# BWT Perla für IP-Symcon

**Version 1.0 · Inbetriebnahme** · [MIT-Lizenz](LICENSE)

Das Modul liest die BWT AQA Perla lokal über einen Raspberry Pi oder einen ESP32 mit ESPHome aus. Beide nutzen den BWT-Dienst auf einem Linux-Rechner. Die Anlage benötigt weder WLAN noch eine Cloud.

[![Mit PayPal unterstützen](https://img.shields.io/badge/PayPal-Spenden-0070BA?logo=paypal&logoColor=white)](https://paypal.me/mbstern)

## Welche Verbindung passt zu meiner Anlage?

Getestet wurde eine **BWT AQA Perla** mit Bluetooth-Namen **BWT Casa 22L**, Gerätename **PERLA BLUE** und Firmware **2.21**. Ein Treffer bei der Suche allein bestätigt noch keine Protokollkompatibilität. Für andere Geräte und Firmwarestände ist der Funktionsumfang offen.

| Bluetooth-Empfänger | Einrichtung | Grenzen |
|---|---|---|
| Raspberry Pi mit Bluetooth LE | [BWT-Dienst installieren](#einrichten) und Raspberry Pi wählen | An einem Pi 3 B+ mit DietPi und einer Casa 22L getestet. Der Pi muss in Funkreichweite sein. |
| ESP32 mit ESPHome | [Aktiven Proxy konfigurieren](#esp32-mit-esphome) und ESP32 wählen | Der ESP32 muss die BWT erreichen. Der BWT-Dienst benötigt Netzwerkzugriff auf den Proxy. |
| WEMOS D1 mini ESP8266 | Kein integriertes BLE | Als Bluetooth-Empfänger ungeeignet. |

Beide unterstützten Wege bieten dieselben Berechnungen. Die frühere Shelly-Anbindung entfällt. Für eine frühere Shelly-Instanz den BWT-Dienst einrichten und die Verbindung neu auswählen. Bestehende Pi-Installationen mit vollständigem Zeitfenster benötigen für den lokalen Adapter kein Dienstupdate.

In IP-Symcon ab 8.1 die Bibliothek über `https://github.com/mb-stern/BWT-Perla.git` hinzufügen, Branch `development` auswählen und pro Anlage eine Instanz **BWT Perla** anlegen.

## Raspberry Pi mit DietPi

Der Pi benötigt Bluetooth LE und Netzwerkkontakt zum Symcon-Server. Beide dürfen an unterschiedlichen Orten stehen. Der kleine Python-Dienst verwendet BlueZ und Bleak. Er läuft unabhängig von Zigbee2MQTT. Er benötigt weder Home Assistant noch einen MQTT-Broker. Nur Symcon löst die Abfrage aus. Ohne Anfrage bleibt Bluetooth für andere Anwendungen frei.

**Voraussetzungen** sind Linux mit systemd, Python ab 3.11, BlueZ ab 5.55, ein eingeschalteter Bluetooth-Adapter und eine Perla in Reichweite. Der E2-Abruf ist auf das getestete Format der Casa 22L mit Firmware 2.21 und 52 kg Kapazitätsangabe beschränkt. Ein Pi 3 B+ mit DietPi konnte den Geräteblock über E1 empfangen. Die Kombination aus HTTP-Dienst und Modul wurde lokal mit aufgezeichneten Bluetooth-Daten getestet.

### Einrichten

Auf dem Pi als root ausführen. Vorhandene Python-Umgebungen mit Bleak unter `/opt/bwt-perla` können direkt weiterverwendet werden. In diesem Fall den ersten Block überspringen.

```sh
apt install -y python3-venv
python3 -m venv /opt/bwt-perla
/opt/bwt-perla/bin/python -m pip install bleak
```

Für die Installation oder ein Update im Verzeichnis `dietpi` dieses Repositorys `sh install.sh` aufrufen. Alternativ beide Dateien aus dem Branch development laden und vor der Installation prüfen.

```sh
mkdir -p /opt/bwt-perla/source && cd /opt/bwt-perla/source &&
base=https://raw.githubusercontent.com/mb-stern/BWT-Perla/development/dietpi &&
curl -fsS "$base/perla.py" -o perla.py &&
curl -fsS "$base/install.sh" -o install.sh
```

```sh
cd /opt/bwt-perla/source && sh install.sh
```

Der Installer kopiert den Dienst nach `/opt/bwt-perla/bridge.py`, erzeugt einmalig einen Schlüssel in `/etc/bwt-perla.env` und startet `bwt-perla.service` mit Autostart unter dem eigenen Systemkonto `bwt-perla-ble` ohne Login in der Gruppe bluetooth. Danach wird eine Bluetooth-Suche über die lokale HTTP-Schnittstelle getestet. Der Schlüssel bleibt bei Updates erhalten. Den Schlüssel bei Bedarf mit `cut -d= -f2 /etc/bwt-perla.env` als root privat anzeigen. **Nicht in Screenshots, Chats oder Logs weitergeben.** Der Zugriff erfolgt über unverschlüsseltes HTTP mit Bearer-Schlüssel. Nur im vertrauenswürdigen lokalen Netz verwenden und TCP 8765 nur für den Symcon-Server freigeben. Keine Portweiterleitung ins Internet einrichten.

1. In der bestehenden Instanz unter **Bluetooth-Verbindung** den **Raspberry Pi** auswählen. Die gespeicherte Bluetooth-Adresse und der Salzverlauf bleiben bei derselben Anlage erhalten.
2. **BWT-Dienst · Hostname oder IPv4** ohne Protokoll oder Port und den **Zugangsschlüssel des BWT-Dienstes** eintragen.
3. Bei einer neuen Anlage **AQA suchen** drücken. Ein einzelner Treffer wird vorausgewählt. Bei mehreren Anlagen die passende Adresse auswählen. Eine laufende Bluetooth-Verbindung der BWT-App vorher trennen.
4. **Übernehmen** und **Jetzt aktualisieren**. Standardintervall 15 Minuten. Bei 0 erfolgt die Abfrage manuell.

## ESP32 mit ESPHome

Der ESP32 ersetzt den lokalen Bluetooth-Adapter für die BWT. Der BWT-Dienst bleibt als Vermittler zwischen Symcon und dem ESP32 erforderlich. Ein Linux-Rechner mit Python 3.11 oder neuer, systemd und Netzwerkzugriff reicht dafür aus. Pro Dienst lässt sich ein Proxy konfigurieren. Für eine zweite Anlage eine weitere Symcon-Instanz mit eigener Bluetooth-Adresse anlegen.

1. Auf einem BLE-fähigen ESP32 den [ESPHome Bluetooth Proxy](https://esphome.io/components/bluetooth_proxy/) einrichten. Die Vorgehensweise orientiert sich am [Referenzprojekt](https://github.com/Micka41/bwt-aqa-perla-ble#esphome-bluetooth-proxy). Beispiel als Ergänzung zur passenden Board- und WLAN-Konfiguration, vorhandene Abschnitte zusammenführen.

```yaml
api:
  encryption:
    key: !secret api_encryption_key
  reboot_timeout: 0s
esp32_ble_tracker:
bluetooth_proxy:
  active: true
```

2. Den [ESPHome-API-Schlüssel](https://esphome.io/components/api/) auf dem Dienstrechner als root in einer geschützten Datei eintragen. Den tatsächlichen Schlüssel weder in Symcon noch im Repository hinterlegen. Der Dienst verbindet sich für die Dauer der Abfrage über TCP 6053. Einen freien aktiven BLE-Verbindungsplatz vorsehen. Parallele Nutzung desselben Proxys mit Home Assistant ist ungetestet.

```sh
umask 077
touch /etc/bwt-esp32.env
chmod 600 /etc/bwt-esp32.env
nano /etc/bwt-esp32.env
```

Beispiel für den Dateiinhalt mit Platzhaltern

```ini
BWT_ESP_HOST=mein-proxy.local
BWT_ESP_KEY=BASE64_SCHLUESSEL_AUS_ESPHOME
```

3. Die Python-Umgebung und beide Dateien wie unter [Einrichten](#einrichten) vorbereiten. Für den Proxy den folgenden Installationsaufruf verwenden. Er installiert zusätzlich `aioesphomeapi` und testet die Suche über den ESP32. Die beiden Dateien müssen aus derselben aktuellen Version stammen.

```sh
cd /opt/bwt-perla/source && sh install.sh esp32
```

4. In Symcon **ESP32 (ESPHome)** wählen. Bei **BWT-Dienst** den Host des Linux-Rechners und den bisherigen Dienstschlüssel verwenden. Die ESP32-Adresse gehört ausschliesslich in die Datei auf dem Dienstrechner. **AQA suchen**, bei mehreren Treffern die Anlage auswählen und übernehmen. Beim Wechsel derselben Anlage bleiben Zähler und Viertelstunden erhalten.

Die getrennten Pfade `/v1/esp32/scan` und `/v1/esp32/read` verhindern, dass ein älterer Dienst unbemerkt den lokalen Adapter nutzt. Bei fehlender Proxy-Konfiguration gibt es keinen automatischen Wechsel. Der ESP32-Zugriff wurde mit der Python-API und simulierten GATT-Antworten getestet. Der Test an einem realen ESP32 steht aus.

### Auswertung für beide Empfänger

**Wenn der Status „BWT-Dienst aktualisieren“ meldet**, den Installationsblock oben erneut ausführen. Zeigt der Dienst bereits das vollständige Zeitfenster an, genügt für die Auswertung ein Modulupdate. Die vorhandene Instanz, Bluetooth-Adresse und der Zugangsschlüssel bleiben nutzbar. Ein älterer Dienst liefert nur ein verkürztes Zeitfenster. In diesem Fall erscheint „BWT-Dienst aktualisieren“ in der Instanz.

Der Dienst abonniert E1, liest E4 und E3, prüft das Geräteformat und fordert über E2 mit READ_BUFFER abgeschlossene Viertelstunden an. Er liest zusätzlich die verfügbaren JSON-Merkmale 0201, 0401 und 0402. Der JSON-Lesezeiger bleibt unverändert. Die Verbindung wird nach jedem Abruf getrennt. Eine HTTP-Funktion für Einstellungen oder den Start einer Regeneration gibt es nicht.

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

Beim Update verrechnet das Modul frühere Aufschläge auf die volle Solldosis einmalig im jeweiligen Verbrauchsjahr, soweit sie im internen Salzverlauf noch belegt sind. Im Beispiel sinkt die Buchung um 1,485 kg auf 0,495 kg. Eine spätere lokale Buchung hat Vorrang. Archivwerte bleiben unverändert.

Die Schätzung der Reichweite folgt dem Prinzip des [Referenzprojekts](https://github.com/Micka41/bwt-aqa-perla-ble). Aus den erkannten Regenerationen je Tag und der Dosis pro voller Regeneration ergibt sich der geschätzte Tagesbedarf. Grundlage sind die E1-Intervalle im begrenzten Zeitfenster. Es werden keine Gerätetage aus dem Langzeitspeicher geladen. Mindestens zwei Tage und ein Start sind erforderlich. Die Schätzung kann bei Teilregenerationen abweichen. Das Nachfülldatum bleibt nach der Initialisierung bis zur nächsten relevanten Änderung stabil.

### Wasser seit letzter Regeneration

Die Kachel summiert die gemeldeten Liter ab der letzten E1-Markierung einschliesslich der markierten Viertelstunde. Ohne Markierung bleibt die Angabe offen. Die Bluetooth-Daten liefern weder die Restkapazität des Harzes noch den nächsten Regenerationstermin. Aus dem mittleren Verbrauch zwischen Regenerationen lassen sich diese Werte nicht zuverlässig ableiten. Die bisherigen Variablen RemainingSoftWater und NextRegenAt werden nicht mehr aktualisiert. Bereits angelegte Objekte bleiben erhalten.

Für den Salzbedarf teilt das Modul die eingestellte volle Dosis durch den mittleren Zyklusverbrauch in m³. Bei 1,98 kg und 1,472 m³ ergeben sich rund 1,345 kg/m³. Der Schätzwert verändert weder den Jahresverbrauch noch den Salzvorrat.

### Hinweise in der Kachel

- **FrequentRegen** wird aktiv, wenn der letzte Abstand zwischen zwei Markierungen weniger als die Hälfte des Medians der vorherigen Abstände beträgt. Mindestens vier Markierungen sind erforderlich. Ein manueller Start kann den Hinweis auslösen.
- **HighNightWater** wird aktiv, wenn von 00 bis 05 Uhr mindestens 20 l und mehr als das Doppelte des Medians der drei bis sieben vorherigen vollständigen Nächte verbraucht wurden. Es zählt die letzte abgeschlossene Nacht in Symcon-Ortszeit. Auch regulärer Verbrauch kann die Warnung auslösen.

Bei zu wenigen Daten bleiben die Warnungen aus. Die Kachel zeigt dann einen Strich. Beide Vergleiche beziehen sich auf das verfügbare Zeitfenster und können sich während des Aufbaus ändern. Beide Hinweise werden ausschliesslich in der Kachel angezeigt.

### Betrieb und Fehlerdiagnose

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

**Beim Update** verarbeitet das Modul die übrigen 28 Werte intern. Falls dazu bereits Variablen existieren, behalten sie ihre ID, ihren Namen und ihren letzten Wert. Sie erhalten keine weiteren Aktualisierungen. Bestehende Automationen und Archivaufzeichnungen für diese Werte erhalten daher keine neuen Messwerte. Die Kachel zeigt weitere Werte unter **Wasser und Regeneration**, **Details und Protokoll** und **Salzverlauf der BWT**. **Standardauswahl** setzt die Häkchen im Formular zurück. Vor dem Übernehmen weitere benötigte Werte ergänzen, etwa den fortlaufenden Wasserzähler für das Archiv oder Warnungen für InfoCenter.

**Abwählen stoppt die Aktualisierung der betreffenden Symcon-Variable.** Bereits angelegte Objekte bleiben mit ihrem letzten Wert im Objektbaum. Beim erneuten Aktivieren verwendet das Modul dieselbe ID, sofern das Objekt noch existiert. Wer den Objektbaum aufräumen möchte, kann abgewählte Variablen nach Prüfung von Verknüpfungen und Archivdaten manuell entfernen. Solange sie abgewählt sind, legt das Modul sie nicht wieder an.

Bestehende Variablen behalten ihren Namen und ihre ID. Neue Standardnamen gelten nur bei der Neuanlage. Das Modul benennt keine Variablen um und löscht keine. Ist ein Ident durch einen anderen Variablentyp oder ein anderes Objekt belegt, bleibt das Objekt unverändert. Das Modul verarbeitet den Wert intern und meldet den Konflikt im Debug-Fenster. Bei Bedarf die Zuordnung direkt in Symcon prüfen und anschliessend die Konfiguration erneut übernehmen.

Das Modul liest die Gerätedaten weiterhin vollständig und hält die letzten Werte der abgewählten Ausgaben intern im Instanzattribut `InternalValues`. So funktionieren Kachel, Warnberechnungen und lokale Salzverwaltung unabhängig von der Auswahl. Die Auswahl ändert keine Archiveinstellungen. Für ein Archiv oder eine InfoCenter-Regel muss die zugehörige Variable aktiv bleiben. Das gilt auch für die optionale Reichweitenwarnung (Short).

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

Unter **Salzverlauf der BWT** erscheinen bis zu 100 lokal beobachtete Änderungen aus regulären Statusabfragen.

Bei der Casa 22L mit Firmware 2.21 und 52 kg Nennkapazität entsprechen die 30 Eingabestufen laut [Kalibrierung](https://github.com/Micka41/bwt-aqa-perla-ble/issues/4) je 7.000 Rohwerteinheiten bzw. 1,75 kg. Stufe 3 ergibt 5,25 kg und 10 %. Sinkt der Vorrat exakt auf eine dieser Stufen, wertet das Modul dies als Korrektur. Der neue Stand dient als Ausgangspunkt. Jahresverbrauch, Verbrauch für die Reichweite und lokaler Vorrat werden dadurch nicht belastet.

Diese Zuordnung ist eine Schätzung. Eine echte Abnahme auf genau eine Eingabestufe kann übergangen werden. Andere Abnahmen zählen zum geschätzten Verbrauch. Mehrere Änderungen zwischen zwei Abfragen lassen sich nicht trennen.

Beim Update werden solche Fehlbuchungen im noch vorhandenen Salzverlauf einmalig aus dem betroffenen Jahreswert und Gesamtverbrauch herausgerechnet. Spätere lokale Buchungen bleiben erhalten. Der interne Zwischenspeicher der Gerätetage entfällt.

## Interne Speicherung

Symcon speichert den Rechenstand im Instanzattribut **Ledger**. Dazu gehören der letzte Salzstand, der Beobachtungsbeginn, Verbrauchssummen, der begrenzte Salzverlauf und das lokale Buchungsprotokoll. **Device** und **Saved** trennen die Daten beim Wechsel der Anlage. **Names** speichert Bluetooth-Namen, **Failures** zählt aufeinanderfolgende Kommunikationsfehler.

## Einstellwert beim Nachfüllen

Unter **Salz nachfüllen** zeigt die Kachel auch ohne lokale Salzverwaltung eine Tabelle mit Gesamtvorrat und Einstellstufe. Rest und Sackgewicht selbst addieren. Zwischenwerte lassen sich in **Eigener Gesamtvorrat in kg** eingeben. Die Anzeige löst keine Buchung aus und sendet keine Änderung an die Perla.

**Casa 22L** erkennt das Modul am gespeicherten Bluetooth-Namen der ausgewählten Anlage (z. B. „BWT Casa 22L …“). Bei fehlendem Namen die AQA-Suche wiederholen. Das Modul verwendet automatisch **30 Stufen und 52,5 kg**. Die bestehende Ganzzahlvariable **Capacity** zeigt weiterhin die vom Gerät gemeldeten 52 kg. Die Kachel, der berechnete Füllstand, die Warnschwelle und die lokale Salzverwaltung verwenden die kalibrierte Kapazität. Stufe 15 entspricht 26,25 kg oder 50 %. Eine abweichende positive Kapazitätsmeldung verhindert die automatische Zuordnung.

**Innenhöhe** unter **Salzskala für die Kachel** in cm eintragen. Bei der Casa 22L verwendet das Modul bei Eingabe 0 den Richtwert **60 cm** aus einer einzelnen Messung der Vorderkante. Die Höhe bis zur höchsten Stufe kann abweichen. Die Kachel rechnet linear und rundet auf die nächste ganze Stufe. Bei 60 cm und 30 Stufen ergeben 30 cm Stufe 15 und 35 cm ungefähr Stufe 18. Die Höhe ist eine Schätzung und keine Füllvorgabe. Sie beeinflusst die Warnung nicht.

**Andere Modelle** erhalten keine automatischen Casa-Werte. Die höchste Stufe am Gerät und optional die Innenhöhe sowie die Salzkapazität in kg (z. B. 32,5) eintragen. Ohne Kapazitätsangabe gilt der Gerätewert. Die Kapazität beeinflusst auch die Prozentanzeige, die Salzwarnung und die lokale Verwaltung. Bei unbekannter Höchststufe den Wert 0 lassen. Dann entfällt die Umrechnung. Die Skalenkonfiguration erweitert die Geräteunterstützung des Bluetooth-Dienstes nicht.

## Lokale Salzverwaltung

Die Option ist standardmäßig aus. Nach Aktivierung übernimmt Symcon beim ersten Abruf den Gerätebestand als Ausgangspunkt. Falls dieser vom tatsächlichen Vorrat abweicht, über **Salz nachfüllen → Korrigieren** den absoluten Bestand in kg setzen. Danach sind 10, 20, 25 kg, eine eigene Menge oder **Voll** wählbar. **Prüfen** zeigt den neuen Bestand. Erst **Lokal buchen** bestätigt die Änderung. Werte oberhalb der Kapazität werden abgelehnt.

Eine Buchung protokolliert Datum, Aktion, Differenz und neuen Bestand. Der lokale Bestand sinkt mit den als Verbrauch gewerteten Abnahmen. Zunahmen am Gerät werden nicht zusätzlich lokal gutgeschrieben. Bei aktivierter Verwaltung verwenden Kachel, Low, Short und Days den lokalen Bestand. Salt, Level und Alarm beziehen sich immer auf die Anlage. Das Protokoll bleibt je Bluetooth-Adresse in der Instanz gespeichert.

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

Der Offline-Test `php tests/test.php` prüft Dekodierung, Buchungen, Kapazitätsgrenze und Verbrauch mit simulierten Symcon-Funktionen. Der optionale Aufruf mit `--live` liest über die Umgebungsvariablen PiHost, PiToken und Address eine reale Anlage. Er führt keine Nachfüllbefehle am Gerät aus.

Weitere Offline-Tests sind `php tests/statistics.php`, `php tests/lifecycle.php`, `node tests/tile.js` und `python3 tests/bridge.py`. Mit `PHP_BIN=$(command -v php) python3 tests/bridge.py` prüft der letzte Test auch den HTTP-Zugriff des PHP-Moduls auf einen lokalen Testdienst mit simuliertem Bluetooth und aufgezeichneten Messwerten. Port 8765 muss auf dem Testrechner frei sein.

Die laufende Entwicklung findet ausschließlich auf `development` statt.

Die Tests für den ESPHome-Adapter benötigen `aioesphomeapi==46.35.1`. Aufruf mit `python3 tests/esp32.py`.
