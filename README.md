# PVWallboxManager

IP-Symcon-Modul zur Regelung eines go-eChargers über die lokale HTTP-API v2: PV-Überschussladen, PV-Anteil, Manuell, Hybrid und Begrenzung des gesamten Netzbezugs.

**Beta-Version 1.4.11b.** Die Hardwareabnahme mit konkretem Modell, Firmware und Fahrzeug steht aus. 1.5.0 Stable folgt erst nach erfolgreicher Abnahme.

## Viertelstundenbegrenzung

Im Branch `experimental/peak-shaving` enthält Build 4 die optionale Viertelstundenregelung für die go-e. Bei neuen Instanzen ist sie **aus**. Beim Update bleibt die bisherige Einstellung erhalten. Der [separate Beobachter](experimental/peak-shaving/README.md) kann unabhängig weiterlaufen.

1. In der Instanz **Viertelstundenbegrenzung · Experimental** öffnen. Zwei Messwerte desselben Netzanschlusses wählen, die auch bei unverändertem Wert regelmäßig aktualisiert werden.
   - **1.8.0** ist der fortlaufende Bezug in **Wh**, als Zähler im Archiv. Bei einer Quelle in kWh zuerst eine passende Wh-Variable einrichten.
   - **16.7.0** ist die aktuelle Netzleistung in **W**. Bezug positiv, Einspeisung negativ. Numerische MQTT-Strings sind erlaubt.
2. Ziel und Sicherheitsreserve in Watt einstellen. Die Reserve muss kleiner als das Ziel sein. Bei 10.000 W und 200 W Reserve plant das Modul mit 2.450 Wh pro festem 15-Minuten-Fenster.
3. **Netzbezug je Viertelstunde begrenzen** einschalten und übernehmen. Bei angeschlossenem Fahrzeug prüft der Manager alle fünf Sekunden. Zum Abschalten das Häkchen entfernen und übernehmen.

Der Manager nimmt den letzten Zählerstand vor Minute 00, 15, 30 oder 45 der Symcon-Uhr. So zählt bei einem Ladestart um 22:25 auch der Bezug seit 22:15. Bei bisher 333 Wh bleiben 2.117 Wh für fünf Minuten. Rechnerisch wären das 25.404 W mittlerer Gesamtbezug in der Restzeit. Davon zieht der Manager die übrige Netzlast ab. Er berücksichtigt dabei die bereits im Zähler enthaltene Autoladung genau einmal. Aktuelle Einspeisung hilft beim Laden, frühere Einspeisung erhöht das Wh-Budget nicht.

Die Begrenzung senkt den Sollwert des gewählten Lademodus bei Bedarf. Das Momentanlimit, die Strom- und Phasengrenzen gelten zusätzlich. In den letzten fünf Sekunden gilt vorsorglich höchstens der Zielwert abzüglich Reserve als mittlerer Gesamtbezug. Unter dem Mindestladestrom oder bei erschöpftem Budget fordert das Modul eine Pause an. Bei einer Ladeentscheidung erscheinen Bezug und Restbudget im Status.

### Phasenwechsel bei aktiver Viertelstundenbegrenzung

Nach der ersten Leistungsaufnahme wartet der Manager bei knappem Budget 60 Sekunden mit frischen Messwerten, bevor er von mehreren Phasen auf eine wechselt. Bei einer kurzen Lastspitze kann er am Mindeststrom weiterladen. Dazu muss bereits eingesparte Energie aus dem laufenden Fenster die Mehrleistung für mindestens 60 Sekunden plus Abfrageintervall und Messalter decken. Das Momentanlimit und die Reserve bleiben erhalten. Reicht das Budget dafür nicht aus, pausiert die Ladung sofort. Eine neue Ladung startet nur mit regulärem Budget.

Für den Rückwechsel müssen mindestens 180 Sekunden lang wenigstens 700 W mehr Ladeleistung möglich sein. Der Vorteil muss auch ohne angespartes Budget bei gleicher Hauslast bestehen. Solange die go-e eine interne Pause meldet, wird kein weiterer Wechsel geplant. Beim ersten Ladestart und bei deaktivierter Viertelstundenbegrenzung gilt die bisherige Phasenwahl.

Die Statusanzeige unterscheidet bei entsprechendem [go-e-Status](https://github.com/goecharger/go-eCharger-API-v2/blob/main/API_KEYS_FIRMWARE/apikeys-en.md) zwischen simuliertem Abstecken (22), Phasenwechsel (23), Mindestladepause (24) und Wartezeit vor Wiederverbindung (29). Sie zeigt den ersten beobachteten Pausenzeitpunkt und bei Status 24 die eingestellte Mindestdauer, falls verfügbar. Weitere Wartezustände können folgen. Der Manager ändert diese Geräteeinstellungen nicht.

Fehlende, ungültige oder mehr als zehn Sekunden alte Messwerte sowie ein fehlender Startwert verhindern die Freigabe. Ein erkannter Zählerrückgang sperrt das laufende Fenster. Nach dem Einschalten die Messwerte und die zeitliche Übereinstimmung mit dem Netzportal kontrollieren. Die Berechnung verwendet die Empfangszeit in Symcon. Andere Hauslasten, Mess- und Stellverzögerungen oder ein Ausfall der Steuerung können zu Überschreitungen führen. Das Modul steuert nur die Wallbox.

## Entwicklungsstand und Mitarbeit

Der Freigabeweg ist `dev` → `beta-staging` → `main`:

| Branch | Zweck |
|---|---|
| `dev` | Laufende Entwicklung und Tests; aktueller Stand 1.4.11b |
| `beta-staging` | Zur Beta-Veröffentlichung im Symcon Store vorgesehener Teststand |
| `main` | Für freigegebene Produktionsversionen vorgesehen; derzeit noch keine Stable-Freigabe |

`main` ist aktuell der GitHub-Standardbranch. Diese Einstellung ist keine Produktionsfreigabe. Alle bisherigen [GitHub Releases](https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager/releases) sind als Pre-release gekennzeichnet. Die Einreichung für einen Symcon-Store-Kanal erfolgt separat im Entwicklerbereich; ein Push oder GitHub Release veröffentlicht das Modul nicht automatisch im Store. Details: [Versionierung und Releases](docs/RELEASING.md).

[Discussions](https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager/discussions) dienen Ideen, Fragen und Erfahrungsaustausch. Reproduzierbare Fehler und konkret geplante Umsetzung gehören in [Issues](https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager/issues). Offene Ideen werden in Discussions gepflegt; [FEATURES.md](FEATURES.md) verweist auf die offene Ideenansicht. Erledigte Funktionen stehen im Changelog. Der [Wiki-Einstieg](https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager/wiki) bündelt die Dokumentationslinks.

## Voraussetzungen

- Bibliotheksmetadaten deklarieren weiterhin Symcon ab 7.1. Diese Mindestversion benötigt Integrationstests; lokale Prüfungen verwenden PHP 8.3 mit simuliertem Symcon.
- go-eCharger mit lokaler HTTP-API v2 und Unterstützung für psm, frc, amp, alw und nrg. API v2 in der App aktivieren.
- Laut bisheriger Projektdokumentation wurde V4 verwendet, V3 war theoretisch kompatibel. Für diesen Entwurf liegt noch keine neue Hardwarefreigabe vor.
- Erreichbare Wallbox-IP über HTTP/Port 80; kein zusätzliches IPSCoyote-Modul erforderlich.
- Numerische PV-Erzeugung und gesamter Hausverbrauch **inklusive Wallbox**, optional Speicherleistung/SoC.
- Für aktives Netzlimit: regelmäßig aktualisierte Gesamt-Netzleistung inklusive Wallbox.

## Einstieg

1. Repository über die Symcon-Modulverwaltung einbinden: https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager.
2. Für die Beta-Version den Branch `beta-staging` wählen. `dev` enthält die laufende Entwicklung.
3. Instanz PVWallboxManager anlegen; Wallbox-IP, Energiewerte, Einheiten und Vorzeichen konfigurieren.
4. Hausverbrauch inklusive Wallbox eintragen. Die Wallboxleistung zieht das Modul selbst ab.
5. Stromgrenzen prüfen und Lademodus auswählen. Bei Netzlimit Messwertalter und Vorzeichen prüfen.
6. Für das Update von 1.4.10b siehe [Update auf 1.4.11b](docs/MIGRATION-1.4.11b.md). Ältere Instanzen gemäß [Migration](docs/MIGRATION-1.4.10b.md) aktualisieren, nicht neu anlegen.

## Funktionen

| Modus | Verhalten |
|---|---|
| Nur PV | Überschussladen mit optionaler Hausakku-Startbedingung und Hysterese |
| PV-Anteil | Eingestellter Anteil des Überschusses; ab erreichtem Hausakku-Ziel automatisch 100 %, 0 % bleibt Stop |
| Manuell | Benutzerdefinierte Ampere und Phasen innerhalb gemeinsamer Grenzen |
| Hybrid | PV-Regelung, Mindestladung bei abnehmendem Überschuss, optionale Endladung |

Netzbudget, Ziel-SoC, Aktivzustand und Fehlerzustände haben Vorrang. Details: [Lademodi](docs/CHARGING_MODES.md).

Ein zentraler Phasenablauf bestätigt erst den Ladestop, dann den gesetzten Phasenmodus. Standard: 180 s Mindestabstand, 60 s Timeout pro Schritt. Unbestätigte Wechsel sperren die Wiederfreigabe. Reset ist nur bei zurückgelesenem Stillstand möglich. Gemessene Fahrzeugphasen und eingestellter Modus bleiben getrennt; im Stillstand werden 0 genutzte Phasen angezeigt.

Strompreise von aWATTar AT/DE oder kompatibler Custom-API werden angezeigt. **Preisoptimierte Ladeplanung und Zielzeitladung sind nicht implementiert.** TargetTime bleibt ein Legacy-Platzhalter. Eine Restzeitschätzung anhand von SoC, Kapazität und aktueller Leistung ist vorhanden.

Die Netzbegrenzung verwendet Gesamtleistung und 230 V Rechenspannung je Phase. Sie ersetzt keine Sicherungen und keine Überwachung einzelner Außenleiter; Mess-/Kommunikationsverzögerungen bleiben möglich.

## Dokumentation

- [Konfiguration](docs/CONFIGURATION.md) und [vollständige Property-Referenz](docs/PROPERTY-REFERENCE.md)
- [Lademodi](docs/CHARGING_MODES.md), [Phasensteuerung](docs/PHASE_SWITCHING.md)
- [Fehlerdiagnose](docs/TROUBLESHOOTING.md), [Migration](docs/MIGRATION-1.4.10b.md)
- [Tests und Hardwareabnahme](docs/TESTING.md), [Versionierung](docs/RELEASING.md)
- [Changelog](CHANGELOG.md), [Ideen](FEATURES.md)

Tests: `php tests/regression.php`, `php tests/charging.php`, `php tests/metadata.php`. Keine reale Wallbox wird angesprochen.

Projekt von [Sol-IoTiv](https://github.com/Sol-IoTiv), [MIT-Lizenz](LICENSE.md).
