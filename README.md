# BWT Perla für IP-Symcon

**Version 1.0 · Inbetriebnahme** · [MIT-Lizenz](LICENSE)

Das Modul liest eine BWT AQA Perla per Bluetooth über einen Shelly im Heimnetz. Symcon spricht den Shelly direkt über HTTP und WebSocket an. Die Perla braucht weder WLAN noch einen Cloud-Zugang. Auf dem Shelly läuft dafür kein zusätzliches Skript.

[![Mit PayPal unterstützen](https://img.shields.io/badge/PayPal-Spenden-0070BA?logo=paypal&logoColor=white)](https://paypal.me/mbstern)

## Was muss auf den Shelly?

Kein Skript und kein zusätzliches Paket. Benötigt wird eine Firmware mit dem GATT-Client BLE.Client. Die Gerätesuche prüft die verfügbaren Methoden automatisch. Bestehende Skripte können aktiv bleiben. Der Abschnitt [Diagnose](#diagnose) enthält einen optionalen Test für die Symcon-Konsole.

## Mehrere Shellys oder Anlagen

Pro AQA eine eigene Symcon-Instanz anlegen. Bei mehreren passenden Shellys zuerst den gewünschten auswählen. Nur dieser Shelly scannt nach AQA-Geräten. Die Liste zeigt Bluetooth-Name, Signalstärke in dBm und Adresse. Je näher der Wert an null liegt, desto stärker war das empfangene Signal. Bei gleichen Namen anhand der Adresse unterscheiden.

Zwei Anlagen können denselben Shelly verwenden. Automatische Abrufe über dieselbe Shelly-Auswahl werden bei Überschneidungen um 20 bis 30 Sekunden versetzt. Pro Instanz bleibt eine feste Zuordnung gespeichert. Es gibt keine automatische Umschaltung auf einen anderen Shelly.

## Voraussetzungen und Teststand

- IP-Symcon ab 8.1 mit HTML-SDK. Der Symcon-Server muss den Shelly auf Port 80 erreichen und dessen Namen auflösen können. Alternativ eine IPv4-Adresse angeben.
- Shelly mit BLE-GATT-Client in Bluetooth-Reichweite. Getestet mit einem Pro 1PM unter 2.3.0-beta1 und einer AQA Perla mit Firmware 2.21. Bluetooth allein garantiert keine GATT-Unterstützung.
- Derzeit nur lokales HTTP ohne Authentifizierung in einem vertrauenswürdigen Netz. Bei HTTP 401 den Zugriffsschutz beibehalten. Die aktuelle Version unterstützt diesen Anschluss noch nicht.
- Der PHP-Abruf einschließlich Scan, Verbindungsaufbau, GATT-Erkennung, Messwerten und Trennung wurde an echter Hardware geprüft. Der erste automatische Abruf in Symcon 10.0 war erfolgreich.
- **Grenzen** – Wasserverbrauch und Stromunterbrechungen sind noch nicht datierbar. Regenerationen und Reichweite werden aus beobachteten Änderungen geschätzt. Die lokale Salzverwaltung ändert keine Geräteeinstellungen.

## Installation und erster Abruf

1. In der Symcon-Modulverwaltung die Git-Adresse `https://github.com/mb-stern/BWT-Perla.git` hinzufügen. Für die laufende Entwicklung den Branch `development` auswählen.
2. Im Objektbaum eine Instanz **BWT Perla** anlegen. Pro Anlage eine Instanz verwenden.
3. **Geräte suchen** anklicken. Symcon prüft die ermittelten Shelly-Hosts parallel per cURL. Bei einem erreichbaren Shelly mit allen sechs GATT-Methoden startet die Bluetooth-Suche sofort. Bei mehreren Treffern den passenden Shelly wählen. Ein manueller Host unter **Erweitert** hat Vorrang.
4. Ein eindeutiger AQA-Treffer erscheint direkt mit Namen und Signalstärke. Nur bei mehreren Treffern muss ein Gerät aus der Liste ausgewählt werden. Beim erneuten Suchen die vorgeschlagene Zuordnung vor dem Speichern prüfen.
5. Ein Scan dauert etwa 3,5 Sekunden. Bei einem leeren Scan oder einer vorübergehenden Störung versucht das Modul es bis zu zweimal erneut. Die Einzelversuche stehen im Debug der Instanz. Bei mehreren Geräten wird nach Signalstärke sortiert. Die endgültige Protokollprüfung folgt beim ersten Abruf.
6. **Übernehmen**. Der erste automatische Abruf startet nach etwa fünf Sekunden. Danach gilt das Intervall in Minuten (Standard 15, 0 deaktiviert automatische Abrufe und Wiederholungen). **Jetzt aktualisieren** funktioniert auch im manuellen Modus.
7. Die Instanz in der Kachelvisualisierung anzeigen. Die Kachel nutzt die Farben und Schriftgrößen der Visualisierung. Details und Nachfüllprotokoll lassen sich ausklappen.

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
| Local, History | Lokaler Bestand und JSON-Protokoll der manuellen Buchungen |
| Annual, Years | Beobachteter Verbrauch im laufenden Kalenderjahr und JSON nach Jahren |
| Days | Geschätzte Resttage ab 24 Stunden Beobachtung mit messbarem Verbrauch |
| Cycles, LastCycle | Geschätzte Zyklen seit Einrichtung und Zeitpunkt der letzten Erkennung |
| Today, Yesterday, Week, Average, Cuts | Reserviert für Wasser in Litern und Stromunterbrechungen, aktuell unbekannt |
| Firmware, Radio, RSSI | Anlagen- und Funkfirmware, letzte gemessene Signalstärke in dBm |
| DayIndex, QuarterIndex, Details | Ringpufferpositionen und direkt gelesene JSON-Merkmale |

Das Modul verwendet die nativen Symcon-Darstellungen für Werte und Zeitpunkte ohne Variablenprofile. Einheiten wie kg, %, l, Tage und dBm erscheinen direkt am Messwert. Bei einem Update bleiben die Variablen-IDs und individuell vergebene Namen erhalten. Die JSON-Jahresübersicht enthält Zahlen in kg.

Unbekannte Messwerte stehen auf −1, fehlende Zeitpunkte und ein unbekanntes RSSI auf 0. Die Wertedarstellung und die Kachel zeigen fehlende Messwerte als Strich. Bei Kommunikationsfehlern bleiben letzte Messwerte erhalten. Für die Überwachung daher auch **Offline** und den Zeitstempel **Updated** beachten. Ein ausgefallener Scan verhindert keine direkte Verbindung zur gespeicherten Adresse.

## Lokale Salzverwaltung

Die Option ist standardmäßig aus. Nach Aktivierung übernimmt Symcon beim ersten Abruf den Gerätebestand als Ausgangspunkt. Falls dieser vom tatsächlichen Vorrat abweicht, über **Salz nachfüllen → Korrigieren** den absoluten Bestand in kg setzen. Danach sind 10, 20, 25 kg, eine eigene Menge oder **Voll** wählbar. **Prüfen** zeigt den neuen Bestand. Erst **Lokal buchen** bestätigt die Änderung. Werte oberhalb der Kapazität werden abgelehnt.

Eine Buchung protokolliert Datum, Aktion, Differenz und neuen Bestand. Der lokale Bestand sinkt mit beobachteten Abnahmen des Gerätebestands. Zunahmen am Gerät werden nicht zusätzlich lokal gutgeschrieben. Bei aktivierter Verwaltung verwenden Kachel, Low, Short und Days den lokalen Bestand. Salt, Level und Alarm beziehen sich immer auf die Anlage. Das Protokoll bleibt je Bluetooth-Adresse in der Instanz gespeichert.

Der Jahresverbrauch summiert positive Differenzen zwischen altem und neuem Gerätebestand im Jahr der Erkennung. Manuelle lokale Korrekturen zählen nicht als Verbrauch. Ein Rückgang um ein Vielfaches der Regenerationsdosis mit weniger als 20 g Abweichung gilt als geschätzte Regeneration. Die Reichweite entspricht Bestand geteilt durch den mittleren Tagesverbrauch seit Beginn der Beobachtung. Bei längeren Ausfällen, Korrekturen am Gerät, leerem Gerätezähler oder einer Nachfüllung zwischen zwei Messungen können diese Schätzungen abweichen.

## Bluetooth-Protokoll

Grundlage ist die [Protokollanalyse von Micka41](https://github.com/Micka41/bwt-aqa-perla-ble/blob/8f81653/custom_components/bwt_aqa_perla_ble/coordinator.py) und die Prüfung am realen Gerät. Der Client ermittelt die Handles bei jeder Verbindung neu. Er liest E4 und danach E3 aus dem Dienst `D973F2E0-B19E-11E2-9E96-0800200C9A66`. Alle Mehrbyte-Felder sind Little Endian.

| Byte ab 0 | Inhalt |
| --- | --- |
| 0–3 | Salzrohwert in g, bei Firmware 2.x durch vier teilen |
| 4–7 | Viertelstunden- und Tagesindex mit je zwei Byte |
| 8–11 | Dosis in g und Kapazität in kg mit je zwei Byte |
| 12–14 | Flags, Haupt- und Nebenversion |

Beispiel für 2.21 mit Rohwert 153220 und Kapazität 52 kg ergibt 38,305 kg und 73,7 %. Das direkt gemeldete JSON-Prozentfeld zeigte gleichzeitig 100 %. Das Modul berechnet deshalb den Füllstand selbst.

Zusätzlich werden verfügbare Merkmale der Familie `2724xxxx-677e-44da-8438-233d35c42735` gelesen. 0201 enthält die Firmwarestände, 0401 und 0402 die Kapazitätswerte, 0601 und 0602 die Größe und Belegung der Historie. 0603 liefert den Cursor, 0604 einen Eintrag mit NbReg, PwCut und Cons. Der beobachtete Eintrag an Offset 0 enthält kein Datum. Er lässt sich weder als heutiger Verbrauch noch als Gesamtzähler ausgeben.

Der Referenzablauf für die Historie benötigt Befehle über E2 und Benachrichtigungen über E1. Die getestete [Shelly-Schnittstelle](https://shelly-api-docs.shelly.cloud/gen2/ComponentsAndServices/BLE/) bot keine eigenständige Methode zum Abonnieren dieser Meldungen an. Das Modul setzt keinen Cursor, sendet keine GATT-Schreibbefehle und verändert weder Relais noch Bluetooth-Einstellungen. Ein verifizierter Befehl zum Nachfüllen ist bisher unbekannt.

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

Während der Inbetriebnahme erhalten main, beta und development denselben Stand. Nach Abschluss erfolgt die weitere Entwicklung auf development.
