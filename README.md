# BWT Perla für IP-Symcon

**Version 1.0 · Inbetriebnahme** · [MIT-Lizenz](LICENSE)

Das Modul liest eine BWT AQA Perla per Bluetooth über einen Shelly oder einen Raspberry Pi im Heimnetz. Bestehende Instanzen verwenden weiterhin den Shelly. Symcon spricht den Shelly direkt über HTTP und WebSocket an. Die Perla braucht weder WLAN noch einen Cloud-Zugang. Auf dem Shelly läuft dafür kein zusätzliches Skript.

[![Mit PayPal unterstützen](https://img.shields.io/badge/PayPal-Spenden-0070BA?logo=paypal&logoColor=white)](https://paypal.me/mbstern)

## Welche Verbindung passt zu meiner Anlage?

Getestet wurde eine **BWT AQA Perla** mit Bluetooth-Namen **BWT Casa 22L**, Gerätename **PERLA BLUE** und Firmware **2.21**. Ein Treffer bei der Suche allein bestätigt noch keine Protokollkompatibilität. Für andere Geräte und Firmwarestände ist der Funktionsumfang offen.

| Gerät in Bluetooth-Reichweite | Einrichtung in Symcon | Funktionen und Grenzen |
|---|---|---|
| Raspberry Pi 3 B+ mit DietPi | [Dienst installieren](#einrichten), **Raspberry Pi** wählen, Host und Schlüssel eintragen | Status, Salzwerte und E1-Viertelstunden mit Wasserstatistik, Regenerationsauswertung und Prognosen. Die Formatprüfung für E2 ist unten beschrieben. |
| Anderer Pi oder Linux-Rechner mit BLE | Gleicher Dienst und dieselbe Auswahl, sofern Linux, BlueZ, Python und systemd passen | Andere Systeme sind ungetestet. Der Installer setzt eine Debian-kompatible Umgebung voraus. |
| Shelly mit BLE.Client, getestet mit Pro 1PM | **Shelly** wählen und [Geräte suchen](#installation-und-erster-abruf-mit-shelly). Kein Skript erforderlich. | Status, Salzwerte und lokale Salzverwaltung. Der Shelly-Zugriff im Modul liest keine E1-Viertelstunden. Wasserprognosen und die beiden neuen Warnungen entfallen. |
| ESP32 mit BLE | Kein direkter Anschluss über einen normalen [ESPHome Bluetooth Proxy](https://esphome.io/components/bluetooth_proxy/) | Eine eigene Firmware müsste die HTTP-Schnittstelle und die GATT-Abfragen des Pi-Dienstes nachbilden. Eine solche Firmware gehört bisher nicht zum Projekt. |
| WEMOS D1 mini mit ESP8266 | Kein eingebautes Bluetooth | Als alleinige BLE-Verbindung ungeeignet. |

Entscheidend für die Auswahl **Raspberry Pi** ist der Dienst. Symcon sendet HTTP-POST mit Bearer-Schlüssel an `/v1/scan` und `/v1/read` auf Port 8765. Ein kompatibler Ersatz müsste die JSON-Antworten einschliesslich Ringindex, neuen Intervallen und Rückblick wie in [perla.py](dietpi/perla.py) liefern. Die IP-Adresse eines Bluetooth-Proxys allein genügt dafür nicht.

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
2. **Pi-Hostname oder IPv4** ohne Protokoll oder Port und den **Pi-Zugangsschlüssel** eintragen.
3. Bei einer neuen Anlage **AQA über Pi suchen** drücken. Ein einzelner Treffer wird vorausgewählt. Bei mehreren Anlagen die passende Adresse auswählen. Eine laufende Bluetooth-Verbindung der BWT-App vorher trennen.
4. **Übernehmen** und **Jetzt aktualisieren**. Bei 15 Minuten Intervall erfolgt die Abfrage automatisch. Der Betrieb über Shelly bleibt wählbar. Beim Wechsel zurück bleiben die Pi-Variablen erhalten. Der Wasserzähler bleibt stehen und die weiteren Pi-Werte werden zurückgesetzt.

### Auswertung über Raspberry Pi

**Wenn der Status „Pi-Dienst aktualisieren“ meldet**, den Installationsblock oben erneut ausführen. Zeigt der Dienst bereits das vollständige Zeitfenster an, genügt für die neuen Prognosen ein Modulupdate. Die vorhandene Instanz, Bluetooth-Adresse und der Zugangsschlüssel bleiben nutzbar. Ein älterer Dienst liefert nur ein verkürztes Zeitfenster. In diesem Fall erscheint „Pi-Dienst aktualisieren“ in der Instanz. Die Shelly-Verbindung benötigt kein Update auf dem Shelly.

Der Dienst abonniert E1, liest E4 und E3, prüft das Geräteformat und fordert über E2 mit READ_BUFFER abgeschlossene Viertelstunden an. Er liest zusätzlich die verfügbaren JSON-Merkmale 0201, 0401 und 0402. Der JSON-Lesezeiger bleibt unverändert. Die Verbindung wird nach jedem Abruf getrennt. Eine HTTP-Funktion für Einstellungen oder den Start einer Regeneration gibt es nicht.

**Erster Abruf.** Symcon füllt pro Perla ein begrenztes Zeitfenster im Instanzattribut Ledger. Bis zu 2.880 Viertelstunden entsprechen 30 Tagen. Bei vollem Speicher braucht die Initialisierung sieben Abrufe mit je höchstens 450 Datensätzen. Bei aktiviertem Timer startet fünf Sekunden nach einem erfolgreichen Teilabruf der nächste. Bei Intervall 0 löst „Jetzt aktualisieren“ jeweils einen Abruf aus. Der Viertelstundenstatus zeigt den Fortschritt. Bei einem Tageswert ohne ausreichende Daten erscheint ein Strich.

**Laufender Betrieb.** Nach der Initialisierung fordert das Modul nur neue Intervalle an. Ohne Indexänderung erfolgt keine E2-Abfrage. Die Grenze des Ringspeichers wird berücksichtigt. Eine unvollständige E1-Antwort verwirft den Abruf. Die nächste Abfrage setzt am letzten erfolgreichen Stand an. Nach einer längeren Unterbrechung von mehr als 24 Stunden wird das Fenster erneut aufgebaut. Bei Verlust des Anschlusses an den Ring bleibt der Zählerstand erhalten und eine Messlücke wird angezeigt.

**Keine Archivübernahme.** Das Zeitfenster dient nur den Berechnungen. Es gibt keine rückwirkenden Einträge und keine automatischen Änderungen an Archive Control. Für eine Zeitreihe des fortlaufenden Verbrauchs in Symcon bei Bedarf selbst die Variable **Wasserzähler fortlaufend** als Zähler aufzeichnen. Der Startwert basiert auf dem bisherigen Beobachtungsstand oder den letzten maximal neun Viertelstunden. Das Laden älterer Werte vor Beginn der Beobachtung erhöht ihn nicht.

| Ident | Bedeutung |
|---|---|
| WaterMeter | Fortlaufender Wasserzähler in Litern je Anlage, auch nach einem Neustart |
| WaterToday, WaterYesterday | Wasser seit Mitternacht bzw. am vorherigen Kalendertag |
| WaterWeek | Sieben vollständig abgeschlossene Kalendertage bis einschliesslich gestern |
| DailyMean | Liter je 24 Stunden für das verfügbare Zeitfenster ab 96 Intervallen |
| QuarterWater, QuarterRegen | Liter und Regenerationsbit im letzten abgeschlossenen Intervall |
| Regenerating | Dasselbe Bit als Boolean für InfoCenter. Bei der Überwachung zusätzlich Offline prüfen |
| CyclesToday, PowerCutsToday | Heute beobachtete Beginnmarkierungen für Regenerationen und Stromausfälle |
| LastRegenAt, CycleQuarter | Geschätzter Beginn der letzten Regeneration und Index im Ringspeicher |
| ObservedWater, ObservedCycles | Beobachtete Liter und Starts seit Beginn der regulären Abfrage |
| CycleWindow | Im aktuell verfügbaren Fenster erkannte Starts |
| WaterSinceCycle | Liter seit der letzten erkannten Regeneration inklusive Startintervall |
| CycleAverage | Mittlere Literzahl zwischen zwei Starts, ab zwei erkannten Starts |
| RemainingSoftWater | Geschätzte Restmenge in Litern bis zum mittleren Zyklusverbrauch |
| NextRegenAt | Geschätzter Zeitpunkt der nächsten Regeneration |
| SaltPerM3 | Rechnerischer Salzbedarf in kg/m³ bei voller Dosis |
| FrequentRegen | Letzter Abstand zwischen zwei Starts ungewöhnlich kurz |
| NightWater, NightMedian | Liter der letzten abgeschlossenen Nacht und Median der vorherigen Nächte |
| HighNightWater | Auffälliger nächtlicher Wasserverbrauch |
| LastCycleSalt | Beobachtete Salzabnahme rund um die letzte abgeschlossene Markierung in kg |
| Days, Weeks, RefillAt | Geschätzte Resttage, ganze Wochen und voraussichtlicher Tag des leeren Vorrats |
| QuarterPhase, DayRollover | Geschätzte Schreibminute im Intervall und Uhrzeit des Gerätetageswechsels |
| SampleCount, PeriodStatus | Umfang und Zustand des Viertelstundenfensters |

**Zeitbezug.** Die BWT liefert Indizes ohne Uhrzeit. Anfangs dient die letzte volle Viertelstunde in Symcon als Bezugspunkt. Aus Indexwechseln grenzt das Modul die Schreibphase ein. Bei zu ungenauen Beobachtungen bleibt die Phase unbekannt. Der Wechsel des Geräte-Tagesindex dient nur zur Diagnose. Kalenderwerte folgen der lokalen Symcon-Zeitzone einschliesslich Sommerzeit.

**Regeneration.** Ein Übergang von 0 auf 1 bei Bit 0x0800 zählt als Start. Bleibt das Bit über mehrere Intervalle gesetzt, zählt es einmal. Dasselbe Verfahren gilt für Stromunterbrechungen mit 0x0400. Beginnt das Zeitfenster mitten in einer Markierung, fehlt der Beginn. Der Wert des letzten abgeschlossenen Intervalls kann von der aktuellen Displayanzeige abweichen.

**Salz.** E1 enthält keine Salzmenge. CycleSalt vergleicht die Rohwerte vor und nach der Markierung mit der eingestellten Dosis. Die Abnahme ist eine Differenz aus Statusabfragen, keine physische Messung. Für einen rein historischen Zyklus, bei erkannten Korrekturen, Nachfüllungen oder fehlendem Ausgangswert bleibt der Verbrauch unbekannt. Ein unveränderter Vorrat bei durchgängiger Beobachtung ergibt 0 kg. SaltEvent kennzeichnet eine Zunahme als mögliche Nachfüllung oder Korrektur.

Die Schätzung der Reichweite folgt dem Prinzip des [Referenzprojekts](https://github.com/Micka41/bwt-aqa-perla-ble). Aus den erkannten Starts je Tag und der Dosis pro voller Regeneration ergibt sich der geschätzte Tagesbedarf. Grundlage sind die E1-Intervalle im begrenzten Zeitfenster. Es werden keine Gerätetage aus dem Langzeitspeicher geladen. Mindestens zwei Tage und ein Start sind erforderlich. Die Schätzung kann bei Teilregenerationen abweichen. Das Nachfülldatum bleibt nach der Initialisierung bis zur nächsten relevanten Änderung stabil.

### Wie zuverlässig sind die Prognosen?

Ab zwei erkannten Starts zieht das Modul vom mittleren Verbrauch zwischen Starts die Liter seit dem letzten Start ab. Bei 1 472 l im Mittel und 885 l seit dem Start bleiben rechnerisch **587 l**. Bei 211,8 l pro Tag wären das rund **2,8 Tage** ab Ende des letzten Intervalls. Der Zeitpunkt wird auf die nächste volle Stunde aufgerundet. Die Restmenge ist ein Erfahrungswert. Die tatsächliche Harzkapazität und den programmierten Startzeitpunkt liest das Modul nicht aus.

Während einer markierten Regeneration oder ohne brauchbaren Zyklusmittelwert bleiben beide Prognosen offen. Ist der Mittelwert bereits erreicht, zeigt die Restmenge 0 l. Ohne positive Restmenge oder positiven Tagesverbrauch bleibt der Termin offen. Manuelle Starts, zeitgesteuerte Regenerationen und geänderte Wasserhärte können die Schätzung verschieben. Eine am Display laufende Regeneration wird erst nach der entsprechenden E1-Markierung berücksichtigt.

Für den Salzbedarf teilt das Modul die eingestellte volle Dosis durch den mittleren Zyklusverbrauch in m³. Bei 1,98 kg und 1,472 m³ ergeben sich rund 1,345 kg/m³. Der Schätzwert verändert weder den Jahresverbrauch noch den Salzvorrat.

### Hinweise für InfoCenter

- **FrequentRegen** wird aktiv, wenn der letzte Abstand zwischen zwei Starts weniger als die Hälfte des Medians der vorherigen Abstände beträgt. Mindestens vier Starts sind erforderlich. Ein manueller Start kann den Hinweis auslösen.
- **HighNightWater** wird aktiv, wenn von 00 bis 05 Uhr mindestens 20 l und mehr als das Doppelte des Medians der drei bis sieben vorherigen vollständigen Nächte verbraucht wurden. Es zählt die letzte abgeschlossene Nacht in Symcon-Ortszeit. Auch regulärer Verbrauch kann die Warnung auslösen.

Bei zu wenigen Daten bleiben die Warnungen aus. Die Kachel zeigt dann einen Strich. Beide Vergleiche beziehen sich auf das verfügbare Zeitfenster und können sich während des Aufbaus ändern. Für InfoCenter zusätzlich **Offline** und **Updated** prüfen.

### Betrieb und Fehlerdiagnose

```sh
systemctl status bwt-perla --no-pager
journalctl -u bwt-perla -n 30 --no-pager
```

Bei Zugriffsfehlern Bluetooth-Status und die Leserechte der Python-Umgebung für den Dienst prüfen. Bei HTTP 401 den Schlüssel kontrollieren. Mit `systemctl disable --now bwt-perla` lässt sich der Dienst abschalten. Vorher auf Shelly umschalten. Das Installationsskript ändert weder Zigbee2MQTT noch die Bluetooth-Konfiguration.

## Was muss auf den Shelly?

Kein Skript und kein zusätzliches Paket. Benötigt wird eine Firmware mit dem GATT-Client BLE.Client. Die Gerätesuche prüft die verfügbaren Methoden automatisch. Bestehende Skripte können aktiv bleiben. Der Abschnitt [Diagnose](#diagnose) enthält einen optionalen Test für die Symcon-Konsole.

## Mehrere Shellys oder Anlagen

Pro AQA eine eigene Symcon-Instanz anlegen. Bei mehreren passenden Shellys zuerst den gewünschten auswählen. Nur dieser Shelly scannt nach AQA-Geräten. Die Liste zeigt Bluetooth-Name, Signalstärke in dBm und Adresse. Je näher der Wert an null liegt, desto stärker war das empfangene Signal. Bei gleichen Namen anhand der Adresse unterscheiden.

Zwei Anlagen können denselben Shelly verwenden. Automatische Abrufe über dieselbe Shelly-Auswahl werden bei Überschneidungen um 20 bis 30 Sekunden versetzt. Pro Instanz bleibt eine feste Zuordnung gespeichert. Es gibt keine automatische Umschaltung auf einen anderen Shelly.

## Voraussetzungen und Teststand für Shelly

- IP-Symcon ab 8.1 mit HTML-SDK. Der Symcon-Server muss den Shelly auf Port 80 erreichen und dessen Namen auflösen können. Alternativ eine IPv4-Adresse angeben.
- Shelly mit BLE-GATT-Client in Bluetooth-Reichweite. Getestet mit einem Pro 1PM unter 2.3.0-beta1 und einer AQA Perla mit Firmware 2.21. Bluetooth allein garantiert keine GATT-Unterstützung.
- Derzeit nur lokales HTTP ohne Authentifizierung in einem vertrauenswürdigen Netz. Bei HTTP 401 den Zugriffsschutz beibehalten. Die aktuelle Version unterstützt diesen Anschluss noch nicht.
- Der PHP-Abruf einschließlich Scan, Verbindungsaufbau, GATT-Erkennung, Messwerten und Trennung wurde an echter Hardware geprüft. Der erste automatische Abruf in Symcon 10.0 war erfolgreich.

## Installation und erster Abruf mit Shelly

1. In der Symcon-Modulverwaltung die Git-Adresse `https://github.com/mb-stern/BWT-Perla.git` hinzufügen. Für die laufende Entwicklung den Branch `development` auswählen.
2. Im Objektbaum eine Instanz **BWT Perla** anlegen. Pro Anlage eine Instanz verwenden.
3. **Geräte suchen** anklicken. Symcon prüft die ermittelten Shelly-Hosts parallel per cURL, bei kurzen Shelly-Namen auch mit der Endung `.local`. Bei einem erreichbaren Shelly mit allen sechs GATT-Methoden startet die Bluetooth-Suche sofort. Bei mehreren Treffern den passenden Shelly wählen. Ein Eintrag unter **Manuelle Shelly-Adresse** hat Vorrang. Für die automatische Suche das Feld leeren und erneut **Geräte suchen** drücken. Der Abschnitt bleibt beim Öffnen der Instanz eingeklappt.
4. Ein eindeutiger AQA-Treffer erscheint direkt mit Namen und Signalstärke. Nur bei mehreren Treffern muss ein Gerät aus der Liste ausgewählt werden. Beim erneuten Suchen die vorgeschlagene Zuordnung vor dem Speichern prüfen.
5. Ein Scan dauert etwa 3,5 Sekunden. Bei einem leeren Scan oder einer vorübergehenden Störung versucht das Modul es bis zu zweimal erneut. Die Einzelversuche stehen im Debug der Instanz. Bei mehreren Geräten wird nach Signalstärke sortiert. Die endgültige Protokollprüfung folgt beim ersten Abruf.
6. **Übernehmen**. Der erste automatische Abruf startet nach etwa fünf Sekunden. Danach gilt das Intervall in Minuten (Standard 15, 0 deaktiviert automatische Abrufe und Wiederholungen). **Jetzt aktualisieren** funktioniert auch im manuellen Modus.
7. Die Instanz in der Kachelvisualisierung anzeigen. Die Kachel nutzt die Farben und Schriftgrößen der Visualisierung. Details und Nachfüllprotokoll lassen sich ausklappen.

## Update und Archiv

Die früheren Variablen aus dem Tagesspeicher werden nicht mehr aktualisiert. Die neuen Pi-Werte basieren auf Viertelstunden und haben eigene Identifikatoren.

Bestehende Variablen bleiben im Objektbaum und können veraltete Werte zeigen. Nicht mehr benötigte Variablen wie „Füllstand laut BWT-App“ bei Bedarf nach dem Update manuell entfernen. Vorher Verknüpfungen und Archivdaten prüfen. Das Modul löscht keine Variablen und ändert keine Archivdaten oder Aufzeichnungseinstellungen.

Für künftige Zeitreihen die Aufzeichnung der gewünschten aktuellen Variablen in Symcon aktivieren, beispielsweise für „Salzvorrat Gerät“. Die Berechnung des Jahresverbrauchs funktioniert unabhängig davon.

## Variablen auswählen

Unter **Instanzkonfiguration → Variablen** lässt sich die Liste nach Namen und Verbindung filtern. In der Spalte **Aktiv** die gewünschten Werte auswählen und **Übernehmen** drücken. „Beide“ gilt für Shelly und Raspberry Pi. „Nur Pi“ wird beim Shelly übersprungen. Beim Wechsel bleibt die Auswahl gespeichert.

| Neue Instanz | Standardmässig aktiviert |
|---|---|
| Beide Verbindungen | Salzvorrat, Füllstand, Reichweite in Tagen, Salzalarm, Salzmangel, geringe Reichweite, Kommunikationsstörung und letzter Erfolg |
| Zusätzlich beim Raspberry Pi | Wasser heute, letzte und nächste Regeneration sowie verbleibende Weichwassermenge |

Neue Instanzen erstellen damit **8 Variablen beim Shelly und 12 beim Pi**. Nach einem Update bleiben bisher angelegte Variablen zunächst aktiv. **Standardauswahl** setzt die Häkchen im Formular zurück. Vor dem Übernehmen weitere benötigte Werte ergänzen, etwa den fortlaufenden Wasserzähler für das Archiv oder Warnungen für InfoCenter.

**Abwählen stoppt die Aktualisierung der betreffenden Symcon-Variable.** Bereits angelegte Objekte bleiben mit ihrem letzten Wert im Objektbaum. Beim erneuten Aktivieren verwendet das Modul dieselbe ID, sofern das Objekt noch existiert. Wer den Objektbaum aufräumen möchte, kann abgewählte Variablen nach Prüfung von Verknüpfungen und Archivdaten manuell entfernen. Solange sie abgewählt sind, legt das Modul sie nicht wieder an.

Das Modul liest die Gerätedaten weiterhin vollständig und hält die letzten Werte der abgewählten Ausgaben intern im Instanzattribut `InternalValues`. So funktionieren Kachel, Warnberechnungen und lokale Salzverwaltung unabhängig von der Auswahl. Die Auswahl ändert keine Archiveinstellungen.

## Messwerte und InfoCenter

Die folgenden Identifikatoren gehören zu den Variablen unterhalb der Instanz. Im [InfoCenter](https://github.com/mb-stern/InfoCenter) für jede gewünschte Warnung eine boolesche Bedingung **Ein** wählen. Die Verknüpfung erfolgt über die jeweilige Variablen-ID in der eigenen Installation.

| Ident | Bedeutung und Quelle |
| --- | --- |
| Alarm | Salzalarm der BWT, Bit 0 im Status |
| Low | Berechneter Füllstand höchstens am Grenzwert, standardmäßig 20 % |
| Short | Geschätzte Reichweite höchstens am Grenzwert, standardmäßig 14 Tage. Unbekannte Reichweite löst keine Warnung aus. |
| Offline | Vor dem ersten Erfolg oder nach einer fehlgeschlagenen Abfrage aktiv |
| Status, Updated | Letztes Ergebnis und Unix-Zeitpunkt des letzten erfolgreichen Abrufs |
| Salt, Capacity, Dose | Gerätebestand, Kapazität und Salz je Regeneration in kg |
| Level | Berechneter Gerätefüllstand in Prozent |
| CycleSalt | Letzter möglicher Regenerationszeitraum aus dem Salzverlauf |
| RawSalt, SaltChanges, LastDrop, LastRise, MinSalt | E3-Rohwert, Verlauf, letzte Abnahme und Zunahme sowie beobachteter Mindestbestand in kg |
| Local, History | Lokaler Bestand und JSON-Protokoll der manuellen Buchungen |
| Annual, Years | Beobachteter Verbrauch im laufenden Kalenderjahr und JSON nach Jahren |
| Days | Beim Shelly ab 24 Stunden mit beobachtetem Verbrauch, beim Pi anhand der Regenerationshäufigkeit |
| Firmware, Radio, RSSI | Anlagen- und Funkfirmware, letzte gemessene Signalstärke in dBm |
| DayIndex, QuarterIndex, Details | Ringpufferpositionen und direkt gelesene JSON-Merkmale |

Das Modul verwendet die nativen Symcon-Darstellungen für Werte und Zeitpunkte ohne Variablenprofile. Einheiten wie kg, %, l, Tage und dBm erscheinen direkt am Messwert. Bei einem Update bleiben die Variablen-IDs und individuell vergebene Namen erhalten. Die JSON-Jahresübersicht enthält Zahlen in kg.

Unbekannte Messwerte stehen auf −1, fehlende Zeitpunkte und ein unbekanntes RSSI auf 0. Die Wertedarstellung und die Kachel zeigen fehlende Messwerte als Strich. Bei Kommunikationsfehlern bleiben letzte Messwerte erhalten. Für die Überwachung daher auch **Offline** und den Zeitstempel **Updated** beachten. Ein ausgefallener Scan verhindert keine direkte Verbindung zur gespeicherten Adresse.

## Salzstand und Verbrauch

Unter **Salzverlauf der BWT** erscheinen bis zu 100 lokal beobachtete Änderungen aus regulären Statusabfragen.

Bei der Casa 22L mit Firmware 2.21 und 52 kg Nennkapazität entsprechen die 30 Eingabestufen laut [Kalibrierung](https://github.com/Micka41/bwt-aqa-perla-ble/issues/4) je 7.000 Rohwerteinheiten bzw. 1,75 kg. Stufe 3 ergibt 5,25 kg und 10,1 %. Sinkt der Vorrat exakt auf eine dieser Stufen, wertet das Modul dies als Korrektur. Der neue Stand dient als Ausgangspunkt. Jahresverbrauch, Verbrauch für die Reichweite und lokaler Vorrat werden dadurch nicht belastet.

**Regenerationen über Shelly** werden ohne direkten Nachweis höchstens als möglicher Zeitraum angezeigt. Die Abnahme zwischen zwei Messungen innerhalb von 30 Minuten muss genau zur unveränderten Dosis passen. Bei Firmware 2.x werden beide möglichen Skalierungen geprüft (bei 1,98 kg also 1.980 oder 7.920 Rohwerteinheiten). Welche Skalierung die Anlage beim Verbrauch verwendet, ist offen. Gleichbleibender Vorrat, manuelle Eingabestufen und längere Messlücken erzeugen keinen Hinweis. Es gibt keine automatische Zählung aufgrund dieser Vermutung.

Diese Zuordnung ist eine Schätzung. Eine echte Abnahme auf genau eine Eingabestufe kann übergangen werden. Andere Abnahmen zählen zum geschätzten Verbrauch. Mehrere Änderungen zwischen zwei Abfragen lassen sich nicht trennen.

Beim Update werden solche Fehlbuchungen im noch vorhandenen Salzverlauf einmalig aus dem betroffenen Jahreswert und Gesamtverbrauch herausgerechnet. Spätere lokale Buchungen bleiben erhalten. Der interne Zwischenspeicher der Gerätetage entfällt.

## Interne Speicherung

Symcon speichert den Rechenstand im Instanzattribut **Ledger**. Dazu gehören der letzte Salzstand, der Beobachtungsbeginn, Verbrauchssummen, der begrenzte Salzverlauf und das lokale Buchungsprotokoll. **Device** und **Saved** trennen die Daten beim Wechsel der Anlage. **Names** speichert Bluetooth-Namen, **Failures** zählt aufeinanderfolgende Kommunikationsfehler.

## Lokale Salzverwaltung

Die Option ist standardmäßig aus. Nach Aktivierung übernimmt Symcon beim ersten Abruf den Gerätebestand als Ausgangspunkt. Falls dieser vom tatsächlichen Vorrat abweicht, über **Salz nachfüllen → Korrigieren** den absoluten Bestand in kg setzen. Danach sind 10, 20, 25 kg, eine eigene Menge oder **Voll** wählbar. **Prüfen** zeigt den neuen Bestand. Erst **Lokal buchen** bestätigt die Änderung. Werte oberhalb der Kapazität werden abgelehnt.

Eine Buchung protokolliert Datum, Aktion, Differenz und neuen Bestand. Der lokale Bestand sinkt mit den als Verbrauch gewerteten Abnahmen. Zunahmen am Gerät werden nicht zusätzlich lokal gutgeschrieben. Bei aktivierter Verwaltung verwenden Kachel, Low, Short und Days den lokalen Bestand. Salt, Level und Alarm beziehen sich immer auf die Anlage. Das Protokoll bleibt je Bluetooth-Adresse in der Instanz gespeichert.

## Bluetooth-Protokoll

Grundlage ist die [Protokollanalyse von Micka41](https://github.com/Micka41/bwt-aqa-perla-ble/blob/8f81653/custom_components/bwt_aqa_perla_ble/coordinator.py) und die Prüfung am realen Gerät. Der Client ermittelt die Handles bei jeder Verbindung neu. Er liest E4 und danach E3 aus dem Dienst `D973F2E0-B19E-11E2-9E96-0800200C9A66`. Alle Mehrbyte-Felder sind Little Endian.

| Byte ab 0 | Inhalt |
| --- | --- |
| 0–3 | Salzrohwert in g, bei Firmware 2.x durch vier teilen |
| 4–7 | Viertelstunden- und Tagesindex mit je zwei Byte |
| 8–11 | Dosis in g und Kapazität in kg mit je zwei Byte |
| 12–14 | Flags, Haupt- und Nebenversion |

Beispiel für 2.21 mit Rohwert 153220 und Kapazität 52 kg ergibt 38,305 kg und 73,7 %. Das direkt gemeldete JSON-Prozentfeld zeigte gleichzeitig 100 %. Das Modul berechnet deshalb den Füllstand selbst.

Die JSON-Merkmale 0201, 0401 und 0402 enthalten Firmware- und Kapazitätsangaben. Das unveränderte Prozentfeld bleibt im Diagnosewert Bluetooth-JSON sichtbar.

## Diagnose

Bei Fehlern folgt nach einer, drei und anschließend 15 Minuten ein neuer Versuch, spätestens zum regulären Intervall. Bei belegter Verbindung die BWT-App schließen. Falls die Suche leer bleibt, die Reichweite prüfen und die Suche wiederholen. Bei Problemen mit Namensauflösung eine reservierte IPv4-Adresse verwenden.

Dieses PHP-Skript lässt sich zur Diagnose in Symcon einfügen. Den Platzhalter durch den lokalen Hostnamen ersetzen. Es liest nur die verfügbaren Methoden und muss nicht auf dem Shelly installiert werden.

```php
<?php
$host = 'SHELLY-HOSTNAME';
$ctx = stream_context_create(['http' => ['timeout' => 5]]);
$json = file_get_contents("http://$host/rpc/Shelly.ListMethods", false, $ctx);
if ($json !== false) {
    foreach (json_decode($json, true)['methods'] as $method) {
        if (str_starts_with($method, 'BLE.Client.')) echo $method . PHP_EOL;
    }
}
```

Benötigt werden Scan, ListConnections, Connect, Discover, Read und Disconnect. Für einen manuellen Abruf aus einem Symcon-Skript steht `BWTP_Refresh($instanzID);` zur Verfügung.

## Entwicklung

Der Offline-Test `php tests/test.php` prüft Dekodierung, Buchungen, Kapazitätsgrenze und Verbrauch mit simulierten Symcon-Funktionen. Der optionale Aufruf mit `--live` liest über die Umgebungsvariablen Host und Address eine reale Anlage. Er führt keine Nachfüllbefehle am Gerät aus.

Weitere Offline-Tests sind `php tests/statistics.php`, `php tests/lifecycle.php`, `node tests/tile.js` und `python3 tests/bridge.py`. Mit `PHP_BIN=$(command -v php) python3 tests/bridge.py` prüft der letzte Test auch den HTTP-Zugriff des PHP-Moduls auf einen lokalen Testdienst mit simuliertem Bluetooth und aufgezeichneten Messwerten. Port 8765 muss auf dem Testrechner frei sein.

Die laufende Entwicklung findet ausschließlich auf `development` statt.
