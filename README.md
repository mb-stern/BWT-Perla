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
- Der automatische Abruf der Tageshistorie ist für die geprüfte Firmware 2.21 mit dem JSON-Dienst 0600 freigeschaltet. Die Tagesdaten haben keine Uhrzeit. Der Shelly liefert keine Viertelstundenpakete über den getesteten RPC-Zugang.

## Installation und erster Abruf

1. In der Symcon-Modulverwaltung die Git-Adresse `https://github.com/mb-stern/BWT-Perla.git` hinzufügen. Für die laufende Entwicklung den Branch `development` auswählen.
2. Im Objektbaum eine Instanz **BWT Perla** anlegen. Pro Anlage eine Instanz verwenden.
3. **Geräte suchen** anklicken. Symcon prüft die ermittelten Shelly-Hosts parallel per cURL, bei kurzen Shelly-Namen auch mit der Endung `.local`. Bei einem erreichbaren Shelly mit allen sieben GATT-Methoden startet die Bluetooth-Suche sofort. Bei mehreren Treffern den passenden Shelly wählen. Ein manueller Host unter **Erweitert** hat Vorrang.
4. Ein eindeutiger AQA-Treffer erscheint direkt mit Namen und Signalstärke. Nur bei mehreren Treffern muss ein Gerät aus der Liste ausgewählt werden. Beim erneuten Suchen die vorgeschlagene Zuordnung vor dem Speichern prüfen.
5. Ein Scan dauert etwa 3,5 Sekunden. Bei einem leeren Scan oder einer vorübergehenden Störung versucht das Modul es bis zu zweimal erneut. Die Einzelversuche stehen im Debug der Instanz. Bei mehreren Geräten wird nach Signalstärke sortiert. Die endgültige Protokollprüfung folgt beim ersten Abruf.
6. **Übernehmen**. Der erste automatische Abruf startet nach etwa fünf Sekunden. Danach gilt das Intervall in Minuten (Standard 15, 0 deaktiviert automatische Abrufe und Wiederholungen). **Jetzt aktualisieren** funktioniert auch im manuellen Modus.
7. Die Instanz in der Kachelvisualisierung anzeigen. Die Kachel nutzt die Farben und Schriftgrößen der Visualisierung. Details und Nachfüllprotokoll lassen sich ausklappen.

## Gerätehistorie automatisch lesen und nachladen

**Ein Update der bestehenden Instanz genügt.** Beim ersten erfolgreichen Abruf holt das Modul die letzten 14 Gerätetage, soweit vorhanden. Beim nächsten Abruf wird nur der offene Gerätetag erneut gelesen. Wenn der Tagesindex weiterrückt, werden der bisher offene Tag abgeschlossen und die neuen Einträge geholt. Lücken nach einer Unterbrechung werden blockweise geschlossen.

Über **Ältere Historie nachladen** in der Instanzkonfiguration liest Symcon die noch fehlenden älteren Einträge direkt über den konfigurierten Shelly. In der Konsole steht der Fortschritt unter **Historienstatus**. Das Fenster kann geschlossen werden. **Nachladen anhalten** beendet die Folgeabfragen nach dem laufenden Block. Dieselbe Schaltfläche zum Nachladen setzt den Vorgang später fort. Der manuell gestartete Auftrag nutzt auch bei Intervall 0 vorübergehend den Timer. Bei rund 1 500 Einträgen kann der Vorgang mehrere Minuten dauern. Währenddessen die BWT-App getrennt lassen.

Die Kachel zeigt unter **Gerätehistorie** bis zu 30 Gerätetage als Balken. Orange markiert Regenerationen. Ein Klick zeigt die Tagesdaten. Die vollständige Gerätehistorie bleibt pro Bluetooth-Adresse im Instanzattribut gespeichert, auch nach einem Neustart. Über `BWTP_GetDailyHistory($instanzID)` lässt sie sich als JSON abrufen, beginnend mit dem neuesten Gerätetag.

### Verlauf im Symcon-Archiv

Für die komplette Zeitreihe genügt **Historie laden und archivieren**. Den Dialog einmal mit **Ja** bestätigen. Die Schaltfläche startet auch das Nachladen fehlender Gerätetage. Wer nur **Ältere Historie nachladen** wählt, erhält die Daten lokal in der Instanz, ohne das Archiv zu verändern.

Nach Abschluss aktiviert das Modul die Aufzeichnung für genau drei Tagesvariablen. Im Archiv der jeweiligen Variable lässt sich der Zeitraum frei wählen.

| Variable | Inhalt |
| --- | --- |
| Today | Wasser des Gerätetags in Litern, Archivtyp Zähler mit berücksichtigten Nullständen |
| EntryCycles | Anzahl Regenerationen am Gerätetag |
| EntryCut | Stromausfallkennzeichen des Gerätetags, 0 oder 1 |

Importiert werden abgeschlossene Tage ab der ersten erkennbaren Nutzung. Führende Leereinträge mit Stromausfallkennzeichen bleiben im lokalen Rohverlauf. Für den noch offenen Tag und künftige Änderungen übernimmt die normale Symcon-Aufzeichnung. Die Originaldaten enthalten keine Zeitstempel. Die Tageswerte erhalten 00:00 Uhr lokaler Symcon-Zeit als geschätzte Datumsmarke. Regenerationen und Stromausfallkennzeichen verwenden die Standardaggregation. Der Import löscht keine vorhandenen Werte.

**Wasserzähler.** Nach Bestätigung wird nur die Variable **Wasser aktueller Gerätetag** auf Zähler umgestellt, die Einstellung zum Ignorieren von Nullständen wird ausgeschaltet. Bei Live-Abfragen erkennt das Modul den neuen Gerätetag am Tagesindex. Ist beim ersten Abruf bereits Wasser geflossen und der vorherige Wert positiv, meldet es zuerst den Nullstand.

Für historische Wasserwerte braucht Symcon vor jedem Tagesstand einen Nullpunkt, sonst zählt es nur die Differenz zum Vortag. Der Import setzt den rechnerischen Nullpunkt eine Sekunde vor der jeweiligen Tagesmarke. Bei einem früheren Import mit einzelnen Tagesständen genügt nach dem Update einmal **Historie laden und archivieren**. Bereits vorhandene Tageswerte bleiben erhalten. Nullpunkte werden nur vor passenden einzelnen Tagesständen oder neu eingefügten Tagen ergänzt. Fremde Messreihen und belegte Zeitpunkte werden geschützt. Wiederholungen ergänzen nur fehlende Daten. Nach dem Einfügen startet die Neuaggregation. Aufzeichnung und Aufbewahrungsdauer lassen sich im Archiv verwalten. Für eine andere Anlage immer eine eigene Instanz verwenden, weil Archivwerte an der Variablen-ID hängen.

Symcon verlangt die explizite Bestätigung für Änderungen am Logging ([Einreichungsregeln](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/store/einreichen/)). Für den Rückimport nutzt das Modul [AC_AddLoggedValues](https://www.symcon.de/en/service/documentation/module-reference/core-instances/archive-control/ac-addloggedvalues/) und [AC_ReAggregateVariable](https://www.symcon.de/en/service/documentation/module-reference/core-instances/archive-control/ac-reaggregatevariable/).

**Zeit und Zähler.** Der Tageswechsel erfolgt nach Geräteuhr und kann vom Kalendertag abweichen. Beim ersten Lesen und nach einem Indexwechsel nimmt das Modul für den offenen Eintrag das lokale Tagesdatum an. Mitternacht in den Regenerationsvariablen steht für das geschätzte Datum, nicht für die Startzeit. Cons wird in Litern mit Zehnerschritten interpretiert. Die Wochenwerte beziehen sich auf die sieben abgeschlossenen Gerätetage vor dem offenen Eintrag. Ältere, noch nicht abgerufene Tage fehlen in den Summen. Bei vollem Speicher werden überschriebene Positionen im 1 825-Tage-Ring ersetzt.

PwCut kennzeichnet einen Tag mit Stromunterbrechung. Die Summe zählt nur markierte Tage ab der ersten gespeicherten Wasserentnahme oder Regeneration, weil vor der Inbetriebnahme leere Einträge dieses Kennzeichen tragen können. Einzelne Ausfälle am gleichen Tag lassen sich nicht unterscheiden.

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
| RawSalt, SaltChanges, LastDrop, LastRise, MinSalt | E3-Rohwert, Verlauf, letzte Abnahme und Zunahme sowie beobachteter Mindestbestand in kg |
| CycleSalt | Vergleich bei neu erkannter Regeneration, einschliesslich unverändertem Salzstand |
| Entries, EntryOffset, EntryCycles, EntryCut, EntryCons | Anzahl gespeicherter Einträge sowie Offset, NbReg, PwCut und Cons des undatierten Eintrags |
| Local, History | Lokaler Bestand und JSON-Protokoll der manuellen Buchungen |
| Annual, Years | Beobachteter Verbrauch im laufenden Kalenderjahr und JSON nach Jahren |
| Days | Geschätzte Resttage ab 24 Stunden Beobachtung mit messbarem Verbrauch |
| Cycles, LastCycle | Summe der gespeicherten Regenerationen und geschätzter letzter Gerätetag bei verfügbarer Historie |
| Today, Yesterday, Week, Average, Cuts | Aktueller und vorheriger Gerätetag, Woche, Tagesmittel und Anzahl markierter Gerätetage |
| HistoryAt, HistoryCycles, HistoryLast | Stand, Regenerationen und geschätzter letzter Regenerationstag im gespeicherten Verlauf |
| Loaded, TotalWater, HistoryStatus | Geladene Gerätetage, Summe Cons in Litern und Fortschritt |
| Firmware, Radio, RSSI | Anlagen- und Funkfirmware, letzte gemessene Signalstärke in dBm |
| DayIndex, QuarterIndex, Details | Ringpufferpositionen und direkt gelesene JSON-Merkmale |

Das Modul verwendet die nativen Symcon-Darstellungen für Werte und Zeitpunkte ohne Variablenprofile. Einheiten wie kg, %, l, Tage und dBm erscheinen direkt am Messwert. Bei einem Update bleiben die Variablen-IDs und individuell vergebene Namen erhalten. Die JSON-Jahresübersicht enthält Zahlen in kg.

Unbekannte Messwerte stehen auf −1, fehlende Zeitpunkte und ein unbekanntes RSSI auf 0. Die Wertedarstellung und die Kachel zeigen fehlende Messwerte als Strich. Bei Kommunikationsfehlern bleiben letzte Messwerte erhalten. Für die Überwachung daher auch **Offline** und den Zeitstempel **Updated** beachten. Ein ausgefallener Scan verhindert keine direkte Verbindung zur gespeicherten Adresse.

## Salzverlauf ohne Import

Die Kachel zeigt unter **Salzverlauf der BWT** die letzte Messung vor und die erste nach einer Rohwertänderung. Die Instanz speichert pro Bluetooth-Adresse bis zu 100 Einträge einschließlich Startwert, unabhängig von der lokalen Salzverwaltung. Die Beobachtungszeiten sind Unix-Zeitstempel. Eine Abnahme erscheint mit negativem Vorzeichen, LastDrop zeigt ihren Betrag. Bei einer neu erkannten Regeneration wird auch ein unveränderter Rohwert protokolliert. Historisch nachgeladene Regenerationen erzeugen keine fiktiven Salzmessungen.

**Vergleich bei einer Regeneration.** Vorher einmal aktualisieren und unter Gerätehistorie prüfen, dass die ersten Tage vorliegen. Nach Ende der Regeneration erneut aktualisieren. Der Vergleich nutzt die letzte Abfrage vor und die erste mit erhöhtem NbReg, auch beim Übergang zum direkt folgenden Gerätetag. Die BWT kann das Ereignis zeitversetzt eintragen. Die Zeit im Protokoll ist die Beobachtungszeit. Ändert sich nur der Rohwert, steht die Differenz im Salzverlauf. Ein unveränderter Wert beweist weder eine funktionierende noch eine fehlende Füllstandsmessung.

Ein Beispiel aus dem Testgerät mit Firmware 2.21 ergibt aus 153220 geteilt durch vier und nochmals durch 1000 einen Bestand von 38,305 kg. Bei 52 kg Kapazität sind das 73,7 %. Die Kachel zeigt nur den berechneten Füllstand. Beim Update entfällt die Variable „Füllstand laut BWT-App“. Der unveränderte Gerätewert bleibt im Bluetooth-JSON für die Diagnose erhalten. Der berechnete Vorrat belegt keine physische Wägung. Eine [Kalibrierung an einer Casa 22L mit 2.21](https://github.com/Micka41/bwt-aqa-perla-ble/issues/4) ergab bei voller Einstellung 52,5 kg. Der Decoder akzeptiert diesen Wert trotz ganzzahliger Kapazitätsangabe und begrenzt die Anzeige auf 100 %. Die lokale Buchungsgrenze bleibt die gemeldete Kapazität. Auch die Dosis ist kein Messnachweis. Das Modul interpretiert das Dosisfeld wie das Referenzprojekt in Gramm. Ob das Gerät pro Zyklus 1980 oder 7920 Rohwerteinheiten abzieht, muss durch Beobachtung geklärt werden. Eine Änderung um eine Dosis wird als solche gekennzeichnet. Nachfüllen, Korrekturen und mehrere Ereignisse zwischen Abfragen können den Verlauf verfälschen.

## Optionaler Viertelstunden-Import

Dieser bisherige Weg steht nur zur Verfügung, solange keine automatische Tageshistorie in der Instanz vorhanden ist. Für die getestete AQA Perla 2.21 wird er nicht benötigt.

1. Die Datei [Historie.html](Historie.html) herunterladen und lokal in einem Browser mit Web Bluetooth öffnen, etwa Chrome oder Edge auf einem Bluetooth-fähigen Rechner in Reichweite.
2. App trennen, **AQA auswählen und lesen** und die richtige Anlage auswählen. Die Datei aktiviert E1-Benachrichtigungen für die Sitzung und nutzt ausschließlich die Lesesequenz READ_BUFFER und BREAK des Referenzprojekts. Keine Nachfüllung oder Regeneration wird ausgelöst.
3. Binnen einer Stunde am selben Tag in der zugehörigen Instanz **Bluetooth-Historie importieren** öffnen, die kopierten Daten einfügen und übernehmen. Vorher die Instanz aktualisieren. Der Browser liefert keine verlässliche MAC-Adresse. Name, soweit bekannt, und Zeitindex helfen beim Abgleich. Bei mehreren Anlagen die Zuordnung selbst prüfen.

Die Auswertung verankert 810 abgeschlossene Viertelstunden an der letzten vollen Viertelstunde der Browserzeit. Geräteuhr und Stromausfälle können die Zuordnung verschieben. Die sieben vollständigen Vortage bilden Woche und Tagesmittel. Heute umfasst die abgeschlossenen Intervalle seit Mitternacht. Der nächste erfolgreiche Abruf an einem neuen Tag setzt die Wasserwerte auf unbekannt. Ereignisse zählen ab Beginn der sieben Vortage bis zum Importstand, zusammenhängende Markierungen einmal. Bei genau einem überlappenden Regenerationsbeginn in einem Abfrageabstand von höchstens einer Stunde wird die Abnahme als wahrscheinlicher Zusammenhang markiert. Frühere Salzstände sind im Viertelstundenpuffer nicht enthalten. Der Browserabruf wurde mit simulierten Paketen geprüft, ein erfolgreicher Echtabruf steht aus.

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

Für den Tagesspeicher nutzt das Modul ausschließlich den bestätigten Lesezeiger 0603. Es sichert Offset und autoIncrement vor dem ersten Schreibzugriff, liest höchstens 48 Einträge pro Block über 0604 und kontrolliert die Rückstellung vor dem Trennen. Bei einer Störung bleibt die ausstehende Rückstellung pro Gerät gespeichert und wird bei der nächsten Verbindung zuerst versucht. Das Modul prüft die vollständige Position in 0603 und das niedrige Byte in 0604, das nach 255 erneut bei 0 beginnt. Die Bluetooth-Verbindung wird nach jedem Block getrennt. Es gibt keine Befehle zum Nachfüllen, zum Start einer Regeneration oder zum Schalten des Shelly-Relais.

Tests ohne Hardware laufen mit `php tests/daily.php` und `php tests/archive.php`. Sie prüfen unter anderem die Erstabfrage, das Nachladen, den Ringüberlauf, die Wiederherstellung bei Lesefehlern und den Salzvergleich.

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

Benötigt werden Scan, ListConnections, Connect, Discover, Read, Write und Disconnect. Für einen manuellen Abruf aus einem Symcon-Skript steht `BWTP_Refresh($instanzID);` zur Verfügung.

## Entwicklung

Der Offline-Test `php tests/test.php` prüft Dekodierung, Buchungen, Kapazitätsgrenze und Verbrauch mit simulierten Symcon-Funktionen. Der optionale Aufruf mit `--live` liest über die Umgebungsvariablen Host und Address eine reale Anlage. Er führt keine Nachfüllbefehle am Gerät aus.

Die laufende Entwicklung findet ausschließlich auf `development` statt.
