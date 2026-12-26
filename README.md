# BWT Perla für IP-Symcon

**Version 1.0 · Inbetriebnahme** · [MIT-Lizenz](LICENSE)

Das Modul liest eine BWT AQA Perla per Bluetooth über einen Shelly oder einen Raspberry Pi im Heimnetz. Bestehende Instanzen verwenden weiterhin den Shelly. Symcon spricht den Shelly direkt über HTTP und WebSocket an. Die Perla braucht weder WLAN noch einen Cloud-Zugang. Auf dem Shelly läuft dafür kein zusätzliches Skript.

[![Mit PayPal unterstützen](https://img.shields.io/badge/PayPal-Spenden-0070BA?logo=paypal&logoColor=white)](https://paypal.me/mbstern)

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

1. In der bestehenden Instanz unter **Bluetooth-Verbindung** den **Raspberry Pi (DietPi)** auswählen. Die gespeicherte Bluetooth-Adresse und der Salzverlauf bleiben bei derselben Anlage erhalten.
2. **Pi-Hostname oder IPv4** ohne Protokoll oder Port und den **Pi-Zugangsschlüssel** eintragen.
3. Bei einer neuen Anlage **AQA über Pi suchen** drücken. Ein einzelner Treffer wird vorausgewählt. Bei mehreren Anlagen die passende Adresse auswählen. Eine laufende Bluetooth-Verbindung der BWT-App vorher trennen.
4. **Übernehmen** und **Jetzt aktualisieren**. Bei 15 Minuten Intervall erfolgt die Abfrage automatisch. Der Betrieb über Shelly bleibt wählbar. Beim Wechsel zurück bleiben die Pi-Variablen erhalten und werden auf unbekannt gesetzt.

### Auswertung

Der Pi liest E4, E3 und verfügbare JSON-Merkmale. Er abonniert E1 und sendet nur den Befehl READ_BUFFER an E2, sofern neue Daten vorliegen. Der JSON-Lesezeiger bleibt unverändert. Das Abo endet nach dem Abruf. Die Verbindung wird getrennt. Es gibt keine HTTP-Funktion zum Schreiben von Einstellungen oder zum Starten einer Regeneration.

Symcon führt pro Anlage den nächsten Index und die Summen im Attribut Ledger. Beim ersten Abruf werden bis zu neun abgeschlossene Viertelstunden berücksichtigt. Danach folgen nur neue Intervalle. Bei einer Lücke von mehr als 24 Stunden oder mehr als 96 fehlenden Intervallen beginnt ein neuer Beobachtungszeitraum mit höchstens neun Intervallen. Fehlerhafte Daten verschieben den Index nicht. Der Dienst selbst speichert keine Zeitreihen.

| Ident | Bedeutung |
|---|---|
| QuarterWater | Liter im letzten abgeschlossenen Intervall |
| QuarterRegen | Regenerationsbit 0 oder 1 im letzten abgeschlossenen Intervall |
| ObservedWater | Summe in Litern im Beobachtungszeitraum |
| ObservedCycles | Übergänge von 0 auf 1 im Beobachtungszeitraum |
| CycleQuarter | Ringindex des letzten beobachteten Beginns |
| WaterSinceCycle | Liter seit Beginn der zuletzt erkannten Regeneration inklusive Startintervall |

Mehrere aufeinanderfolgende Markierungen zählen als ein Start. Beginnt die erste Messreihe bereits mit einer Markierung, ist der Beginn unbekannt. Der Index liefert keine exakte Uhrzeit. Das zuletzt abgeschlossene Intervall kann vom aktuellen Betriebszustand am Display abweichen. Der Vergleich **CycleSalt** zeigt beim Pi die Rohwerte zu den Abfragen rund um die Markierung. Andere Änderungen in diesem Zeitraum können den Vergleich beeinflussen.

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
3. **Geräte suchen** anklicken. Symcon prüft die ermittelten Shelly-Hosts parallel per cURL, bei kurzen Shelly-Namen auch mit der Endung `.local`. Bei einem erreichbaren Shelly mit allen sechs GATT-Methoden startet die Bluetooth-Suche sofort. Bei mehreren Treffern den passenden Shelly wählen. Ein manueller Host unter **Erweitert** hat Vorrang.
4. Ein eindeutiger AQA-Treffer erscheint direkt mit Namen und Signalstärke. Nur bei mehreren Treffern muss ein Gerät aus der Liste ausgewählt werden. Beim erneuten Suchen die vorgeschlagene Zuordnung vor dem Speichern prüfen.
5. Ein Scan dauert etwa 3,5 Sekunden. Bei einem leeren Scan oder einer vorübergehenden Störung versucht das Modul es bis zu zweimal erneut. Die Einzelversuche stehen im Debug der Instanz. Bei mehreren Geräten wird nach Signalstärke sortiert. Die endgültige Protokollprüfung folgt beim ersten Abruf.
6. **Übernehmen**. Der erste automatische Abruf startet nach etwa fünf Sekunden. Danach gilt das Intervall in Minuten (Standard 15, 0 deaktiviert automatische Abrufe und Wiederholungen). **Jetzt aktualisieren** funktioniert auch im manuellen Modus.
7. Die Instanz in der Kachelvisualisierung anzeigen. Die Kachel nutzt die Farben und Schriftgrößen der Visualisierung. Details und Nachfüllprotokoll lassen sich ausklappen.

## Update und Archiv

Der zusätzliche Abruf von Gerätetagen, die Bedienung des Lesezeigers und der Archivimport entfallen. Damit werden Wasserverbrauch, Regenerationen und Stromunterbrechungen aus dem Tagesspeicher sowie die daraus abgeleiteten Auswertungen nicht mehr aktualisiert.

Bestehende Variablen bleiben im Objektbaum und können veraltete Werte zeigen. Nicht mehr benötigte Variablen wie „Füllstand laut BWT-App“ bei Bedarf nach dem Update manuell entfernen. Vorher Verknüpfungen und Archivdaten prüfen. Das Modul löscht keine Variablen und ändert keine Archivdaten oder Aufzeichnungseinstellungen.

Für künftige Zeitreihen die Aufzeichnung der gewünschten aktuellen Variablen in Symcon aktivieren, beispielsweise für „Salzvorrat Gerät“. Die Berechnung des Jahresverbrauchs funktioniert unabhängig davon.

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
| Days | Geschätzte Resttage ab 24 Stunden Beobachtung mit messbarem Verbrauch |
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

Die laufende Entwicklung findet ausschließlich auf `development` statt.
