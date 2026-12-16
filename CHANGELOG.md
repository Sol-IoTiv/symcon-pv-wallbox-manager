# 🕘 Changelog – PVWallboxManager

Alle Änderungen, Features & Fixes des Moduls werden hier dokumentiert.  
**Repository:** https://github.com/Sol-IoTiv/symcon-pv-wallbox-manager

## [Unreleased]

### Experimental · 1.4.11b Build 4
- Bei aktiver Viertelstundenregelung kann bereits eingesparte Energie kurze Spitzen am Mindeststrom abdecken. Wechsel auf eine Phase nach 60 Sekunden, zurück nach 180 Sekunden mit mindestens 700 W dauerhaftem Vorteil.
- Die Statusanzeige nennt bei go-e-Pausen den Grund, den beobachteten Beginn und bei einer Mindestladepause die konfigurierte Dauer. Schutzzeiten der Wallbox bleiben unverändert.

### Experimental · 1.4.11b Build 3
- Optionale Viertelstundenbegrenzung in allen Lademodi. Ziel und Sicherheitsreserve sind einstellbar. Bei der Installation bleibt die Funktion aus.
- Der Manager berechnet das verfügbare Ladebudget aus dem archivierten Bezugszähler, der aktuellen Netzleistung und der gemessenen Ladeleistung. Er berücksichtigt weiterhin das Momentanlimit und zeigt das Restbudget im Status.

### 🔧 Konfiguration, 1.4.11b Build 2
- Die vier bestehenden Schwellen und Zähler stehen unter „Phasenumschaltung“ im aufklappbaren Unterbereich „PV-Phasenwahl – erweitert“. Mindestabstand, Bestätigungsfrist und Fehlerreset stehen direkt im Hauptabschnitt.

### Ladebetrieb, 1.4.11b Build 2
- Die aktuelle Phase bleibt bei Lastschwankungen aktiv, solange das Ladebudget reicht. Nach erstem Laden benötigt der Wechsel auf 3P mindestens 90 Sekunden mit mindestens 700 W Mehrleistung. Beim Wechsel auf 1P genügen zwei frische Messwerte. Sobald ein Wechsel bestätigt ist, prüft ein kurzer Folgezyklus den Wiederanlauf.
- Die Ladeende-Prüfung funktioniert in allen Modi ohne Fahrzeug-SoC. Bei durchgehender Freigabe und verfügbarem Ladebudget bestätigt das Modul ausbleibende Stromaufnahme in der aktuellen Phase. Abstecken oder ein bewusster Neustart hebt den Zustand für die nächste Ladung auf.

### 🐛 Stop vor Phasenwechsel und Fehlerreset
- Transport-Timeouts beim Stop vor oder während eines Phasenwechsels werden begrenzt nachgeprüft: höchstens drei Stop-/Statusprüfungen in 120 Sekunden mit mindestens 30 Sekunden Abstand. Bis zwei aufeinanderfolgende frische Stillstandsbestätigungen vorliegen, bleiben Phasenbefehle und Ladefreigabe gesperrt. Danach wird der alte Phasenplan verworfen und erst in einem späteren Zyklus neu geprüft. Echte Ablehnungen, Wallboxfehler und ausgeschöpfte Prüfungen bleiben quittierungspflichtig.
- Jeder Phasenfehler-Reset protokolliert Aufruf mit Instanz und bisherigem Fehler sowie Erfolg, Ablehnung mit Statuswerten oder nicht ausgeführte Aktion – auch bei ausgeschaltetem Debug-Logging.

### 🐛 PV-Hochregelung
- Stromrampe berücksichtigt nach Messwert-Wartezeiten die seit der letzten gesendeten Stromänderung verstrichenen Aktualisierungsintervalle. Dadurch schnelleres Hochregeln in Nur PV, PV-Anteil und Hybrid; zwei neue plausible Hausverbrauchsaktualisierungen sowie Strom-/Netzgrenzen bleiben erforderlich. Initialer Start und sofortige Reduzierungen bleiben erhalten.

## [1.4.11b] - 2026-11-04

### 🔧 Konfiguration
- Variablenauswahl für PV-Erzeugung, Hausverbrauch, Batterieladung und Netzleistung auf Integer und Float erweitert. Hausakku-SoC, Fahrzeug-SoC und Ziel-SoC auf dieselben numerischen Typen begrenzt. Erlaubte Datentypen und die Unterscheidung zwischen Variablen-ID und Messwerttyp dokumentiert.

### 🐛 Steuerung und Fehlerbehandlung
- Bei Transportausfall der Stop-Bestätigung nach fehlgeschlagener Ladefreigabe begrenzte Wiederherstellung: maximal drei Stop-/Statusprüfungen im Abstand von 30 Sekunden innerhalb von 120 Sekunden. Zwei aufeinanderfolgende Stillstandsbestätigungen erforderlich; erst ein späterer vollständig neu geprüfter Ladeplan darf wieder freigeben. Echte Wallbox-/Phasenfehler und API-Ablehnungen bleiben quittierungspflichtig; der Freigabezähler wird durch Wiederherstellung nicht zurückgesetzt. Zustand und Frist bleiben über Instanzaufrufe erhalten.
- Nach unbestätigter Ladefreigabe und ebenfalls unbestätigtem Stop einen frischen Wallboxstatus abrufen. Nur bestätigter Stillstand verhindert eine dauerhafte Fehlersperre; die verzögerten, maximal drei Freigabeversuche bleiben erhalten. Ein alter Status vor der Freigabe wird nicht als Stop-Bestätigung verwendet. Bereits gespeicherte Fehler werden nicht automatisch quittiert.

## [1.4.10b] - 2026-10-10

Beta-Kandidat zur Veröffentlichung vorbereitet; vollständige Hardwareabnahme ausstehend. 87 automatisierte Verhaltenstests sowie Syntax- und Metadatenprüfung bestanden. Simulation ersetzt keine Hardwareabnahme.

### 🐛 Steuerung und Fehlerbehandlung
- Nicht bestätigte Ladefreigaben erhalten maximal drei Versuche mit mindestens 30 Sekunden Abstand und erneuter Prüfung aller Ladebedingungen. Unbestätigte Stop-/Phasenbefehle bleiben dauerhaft gesperrt; erschöpfte Freigabeversuche erfordern Reset bei bestätigtem Stillstand. Diagnose um HTTP-, Transport- und JSON-Ergebnis ergänzt; Reset meldet Erfolg oder Ablehnung.
- Hausverbrauchsberechnung zentralisiert; bekannte alte Modulereignisse deaktiviert, Variablen und Historie erhalten. Verzögerte Hauswerte nach Wallbox-Leistungsänderungen sperren PV-Erhöhungen und überschussbedingte Phasenwechsel bis zu zwei neuen plausiblen Quellaktualisierungen; bei ausbleibender Bestätigung begrenzte Wartezeit mit Stop. Netz-/SoC-Schutz bleibt aktiv.
- PV-Ladestart wartet bei ausstehender Phasenwahl auf deren Hysterese und bestätigten Zielmodus; kein kurzes Anladen im bisherigen Modus während der Planung oder eines Cooldowns. Diagnose für Phasenentscheidung und zeitversetzte Haus-/Wallboxmesswerte ergänzt.
- Fehlenden Ladestart nicht mehr nach drei 0-W-Abfragen als Ladeende behandeln: Rückwechsel auf Standardmodus erst nach zuvor beobachteter Ladung und wiederholtem Wallbox-Endstatus. Wartezustand anzeigen und technische Debug-Rückmeldung ergänzen.
- PV-Anteil verwendet ab erreichtem Hausakku-Ziel automatisch 100 % des Überschusses; eingestellter Anteil bleibt gespeichert, Status erklärt die Anhebung. Ohne gültigen Hausakku-SoC bleibt der Anteil unverändert; 0 % bleibt Stop. Keine zusätzliche Einstellung.
- Nachprüfung aller Lademodi: PV-Anteil verwendet das anteilige Leistungsbudget auch zur Phasenwahl; 0 % stoppt unmittelbar.
- Nur PV respektiert die konfigurierte Stop-Hysterese auch bei null Überschuss; Netzlimit und SoC-Sperren bleiben vorrangig.
- Moduswechsel verwerfen alte Glättung, Phasenzähler und Hybrid-Endladezeiten. Hybrid überschreibt keine Sperrgründe mehr.
- Ungültige konfigurierte SoC-/Energievariablen abgefangen; Ladezeitberechnung und Strompreisprüfung gegen ungültige Werte abgesichert.
- Gemeinsame instanzbezogene Semaphore für Regelung und steuernde Bedienaktionen.
- Zentraler Phasenablauf: Stop anfordern, zwei zeitlich getrennte Stillstandsmessungen, Phasenbefehl, zwei Rücklesebestätigungen, erneute Regelentscheidung.
- Standardmäßig 180 s Mindestabstand; konfigurierbarer Timeout je Umschaltschritt. Hybrid und Manuell verwenden denselben Ablauf.
- API-Antworten pro Parameter werden ausgewertet. Fehler/Timeouts sperren die Wiederfreigabe bis zum bestätigten Stillstand und explizitem Reset.
- Netzbudget wird vor Phasenwechsel/Stromvorgabe/Freigabe berücksichtigt, auch bei Einspeisung und Nullbezug.
- Ungültige und veraltete Netzwerte sperren die Ladung bei aktivem Limit; Vorzeichen konfigurierbar.
- Deaktiviertes Modul kann über Bedienaktionen keine Ladung wieder starten.
- Nicht vorhandenen LogDebug-Aufruf ersetzt; widersprüchliche Min-/Maximalströme sperren die Freigabe.

### 🔄 Berechnung und Anzeige
- Automatische Erkennung der genutzten Fahrzeugphasen aus drei getrennten Messungen. Keine manuelle Fahrzeugauswahl; nach Unterbrechungen erneute Erkennung, bis dahin konservative Berechnung mit drei Phasen.
- Schieberegler „Maximale Netzbelastung“ auf 0–22.000 W in 100-W-Schritten begrenzt.
- Irreführende Netzlimit-Startwerte aus dem Formular entfernt; Bedienhinweis verweist auf die tatsächlich wirksamen Instanzvariablen. Vorhandene Grenzwerte bleiben erhalten.
- Einstellungen für Phasenumschaltung sowie Netzanschluss jeweils zusammengeführt; Cooldown und maximale Bestätigungsfrist verständlicher erläutert.
- Wallboxstatus innerhalb eines Zyklus wiederverwendet; Stromgrenzen zeit- und IP-gebunden zwischengespeichert.
- Gemessene Fahrzeugphasen bei Stillstand: 0; Regelung verwendet separat den zurückgelesenen Wallboxmodus.
- Dauerhafte Hauslastanstiege lösen den Spikefilter nach drei auffälligen Messungen.
- Start-Hysterese gilt für jeden Start; Stromreduzierungen werden nicht durch die Aufwärtsrampe verzögert.
- Hausverbrauchsereignisse berücksichtigen Invertierung und begrenzen die Anzeige auf mindestens 0 W.
- Leere/fehlerhafte Strompreisantworten abgesichert, aktuelles Preisintervall ausgewählt und Gültigkeitsanzeige ergänzt.
- InitialCheckInterval=0 deaktiviert die Abfrage ohne Fahrzeug; manuelle Phasenanzeige korrigiert.

### 📝 Migration und Qualität
- Repository-Einstieg und Community-Pflege vervollständigt: offene Ideen nach Discussions übertragen, FEATURES.md durch Verweis ersetzt, Wiki-Navigation eingerichtet und Store-Stand dokumentiert. Freigabebranches mit PR-/CI-Pflicht geschützt; Modulcode und Versionsmetadaten bleiben durch diese Bereinigung unverändert.
- Dokumentation auf den Entwicklungsbranch dev ausgerichtet; PV-Anteil mit automatischer 100-%-Anhebung erklärt, offene Ideen von erledigten Funktionen getrennt und Pflegeablauf für Discussions, Issues und Wiki dokumentiert. Issue-Vorlagen an die tatsächlich verfügbaren Modi angepasst.
- Forenfall zu PV-Anteil durch Tests für Hausakku-SoC-Übergang und anteilige Stoppschwelle ergänzt; Anteilssemantik zunächst dokumentiert und anschließend um die automatische 100-%-Anhebung ab Hausakku-Ziel ergänzt.
- Bestehende Variablen und Historie bleiben erhalten; öffentliche Steuerfunktionen behalten ihre Namen, umgehen aber die gemeinsame Regelung nicht mehr. Siehe docs/MIGRATION-1.4.10b.md.
- README und Konfigurations-/Betriebsdokumentation an den tatsächlichen Funktionsumfang angepasst.
- Reproduzierbare PHP-Regressionstests mit simulierten Symcon-/Wallboxschnittstellen und CI-Workflow ergänzt.
- Historische Changelog-Einträge unverändert erhalten.

## [1.4.9b] - 2026-06-26
### ⚡ Verbesserungen
- Hybrid-Laden nutzt nun die normale Phasenumschaltung mit Hysterese und Cooldown.
- Phasenwechsel erfolgen im Hybrid-Modus deutlich ruhiger und nachvollziehbarer.
- Hybrid-Endladung kann optional mit Verzögerung aktiviert werden.

### ✨ Neu
- Konfigurierbare Hybrid-Endladung (deaktiviert, fix 1-phasig oder fix 3-phasig).
- Frei einstellbarer Ladestrom für die Hybrid-Endladung.
- Einstellbare Verzögerung bis zur Aktivierung der Hybrid-Endladung.
- Automatischer Wechsel in die Endladung bei dauerhaft zu geringem PV-Überschuss.
- Automatische Rückkehr zur normalen Hybrid-Regelung bei ausreichendem PV-Überschuss.

### 🧹 Intern
- Hybrid-Logik erweitert und überarbeitet.
- Zeitgesteuerte Aktivierung der Hybrid-Endladung integriert.
- Erweiterte Zustands- und Timerverwaltung für Hybrid-Laden.


## [1.4.7b] - 2026-05-18
### ✨ Neu
- HTML-Status um dynamische Ladehinweise erweitert
- Anzeige von Ladeblockierungsgründen direkt im WebFront
- Neue Hinweise für:
  - Ziel-SoC erreicht
  - Cooldown nach Phasenumschaltung aktiv
  - Start-Hysterese aktiv
  - Stop-Hysterese aktiv
  - Hausspeicher noch nicht voll
  - PV-Überschuss zu gering
  - Netzlimit aktiv
  - Phasenumschaltung aktiv
  - Wallbox nicht erreichbar
  - Kein Fahrzeug verbunden

### ⚡ Verbesserungen
- Ladehinweise werden nur bei verbundenem Fahrzeug angezeigt
- HTML-Status optisch überarbeitet und Ladehinweise hervorgehoben
- Doppelanzeigen bei „Kein Fahrzeug verbunden“ reduziert
- Verbesserte Transparenz der Ladeentscheidungen und Regelzustände

### 🐛 Fixes
- Fehlerstatus „Wallbox nicht erreichbar“ wird nach erfolgreicher HTTP-Kommunikation automatisch zurückgesetzt
- Stabilisierung der Phasenumschaltung (1P/3P)
- Saubere Trennung zwischen Wallbox-Sollmodus und tatsächlich genutzten Fahrzeugphasen
- Verhindert unerwünschte 1P↔3P Umschalt-Schleifen bei manchen Fahrzeugen/go-e Kombinationen
- Verbesserte Rückfall-Logik nach Phasenwechsel

## [1.4.6b] - 2026-05-13
### ✨ Neu
- Begrenzung der maximalen Netzbelastung (Peak-Shaving / Lastbegrenzung)
  - Eigene Smartmeter-/Netzleistungsvariable für den Hausanschluss integriert
  - Automatische Reduktion des Ladestroms bei überschrittenem Netzbezug
  - Globale Begrenzung unabhängig vom Lademodus
  - Erweiterte Debug-Logs bei aktiver Netzbegrenzung

### 🔄 Konfiguration
- Neuer Bereich „Netzanschluss / Netzbezug“
  - Unterstützung für Smartmeter-/Hausanschluss-Leistungswerte
  - Unterstützung für W/kW
  - `0 W` = Funktion deaktiviert

### 🧹 Intern
- Neue Hilfsfunktion `applyMaxGridLoadLimit()` integriert
- Ladefreigabe-Logik um Netzlimit-Prüfung erweitert

### 🐛 Fixes
- Rückschaltung von 3-phasig auf 1-phasig entschärft
  - kurze PV-Einbrüche führen nicht mehr sofort zur Phasenumschaltung
  - 3-phasiges Laden wird bei wechselhaftem Wetter länger gehalten
  - reduziert Cooldown-Zeiten und unnötige Umschaltungen

- Manuellen Lademodus stabilisiert
  - manueller Modus vom automatischen Ladeende-Fallback entkoppelt
  - verhindert vorzeitiges Ladeende bei verzögerter Leistungsrückmeldung
  - robusteres Verhalten nach Ladefreigabe und Phasenwechsel

## [1.4.5b] - 2026-04-27
### 🐛 Fixes
- Verzögerter Ladestart nach Modul-Update behoben
  - Initialer `UpdateStatus('startup')` Run beim Modulstart hinzugefügt
  - Interne Zähler und Statuswerte werden sauber zurückgesetzt
  - Schnellere Reaktion beim ersten Anstecken nach Update
- Falsche Ladeleistung nach Phasenwechsel behoben
  - Ampere werden nach Umschaltung (1↔3-phasig) neu berechnet
  - Verhindert kurzfristige Überladung (z. B. ~11 kW bei 3-phasigem Start)
  - Stabileres Regelverhalten direkt nach Phasenwechsel
- Startup-Regelung nach Modulstart stabilisiert
  - Erster Startup-Run wird übersprungen, wenn Energiewerte noch nicht valide sind
  - Verhindert falsche Startberechnung direkt nach Modulupdate/-neustart
  - Reduziert fehlerhafte Phasen-/Ampere-Entscheidungen beim ersten Ladestart
- Ladeende-Logik stabilisiert
  - Regelzyklus wird nach erreichtem Ziel-SOC sofort beendet
  - Verhindert direkten Neustart durch PVonly-Schnellstart
  - Fallback-Ladeende bricht den Zyklus nun ebenfalls sauber ab
- Statusanzeige nach Ladeende aktualisiert
  - Anzeige wird jetzt auch nach erreichtem Ziel-SOC korrekt aktualisiert
  - verhindert veraltete Statusinfos im WebFront
- Batterieleistung in PV-only korrekt berücksichtigt
  - Vorzeichenprobleme bei der Batterieladung behoben
  - Speicherladung wird nun zuverlässig vom PV-Überschuss abgezogen
  - Laden erfolgt nur noch bei echtem PV-Überschuss
  
### ✨ Neu
- Schnellstart für `PVonly` und `PV2Car`
  - sofortiger Ladebeginn bei ausreichendem Überschuss
  - Start-Hysterese wird beim ersten Start übersprungen
  - automatische initiale Phasenwahl

### 🔄 Änderungen
- `PV2Car`: direkter Start ohne Ramp-Up → schnellere Reaktion auf PV-Überschuss
- `PVonly` startet jetzt erst, wenn der konfigurierte Hausakku-SoC erreicht wurde
  - Sperre greift direkt vor der PV-Überschussberechnung und verhindert ungewollte Ladestarts

### ⚡ Optimierung
- API-Schreibzugriffe reduziert
  - Ladestrom nur bei Änderung
  - Tracking über `LastSentChargingCurrent`

### 📝 Logging
- Einheitliches Format (`Kurztext | Detail`)
- Neue Log-Typen: `start`, `stop`
- Weniger Log-Spam durch konsequentes `debug`

### 🧹 Refactoring
- Ladeende-Logik zentralisiert und vereinfacht
- Hysterese- und Fallback-Handling gebündelt

### 🧹 Bereinigung
- Ungenutzten Button „Lock zurücksetzen“ aus der Modulsteuerung entfernt
  - `ResetLock` war im Modul nicht mehr angebunden
  - Modulsteuerung im Formular vereinfacht

### 🔄 UI
- Status-Info übersichtlicher strukturiert (Icons, Gruppierung, kompakter)

## [1.4.4b] - 2026-04-24
### 🧹 Refactoring
- Methodenstruktur in `module.php` neu sortiert und thematisch gruppiert
- Bereichs-Kommentare zur besseren Übersicht eingeführt
- Zentralen Konstantenblock für Lademodi, Phasenmodi, Cooldowns und Ladeende-Schwellwerte ergänzt
- Magic Numbers in zentralen Logikbereichen durch Konstanten ersetzt
- Mapping-Funktionen für Lademodi auf Konstanten umgestellt

### 🐛 Fixes
- Spike-Filter verbessert: starke Lastabfälle (z. B. nach Abschalten der Wärmepumpe) werden nicht mehr blockiert → verhindert „festhängenden“ Hausverbrauch und ermöglicht korrektes Wiederanlaufen der PV-Ladung

### 🧹 Wartbarkeit
- Lesbarkeit und Orientierung im Code verbessert
- Grundlage für weitere Code-Verschlankung geschaffen
- Keine funktionalen Änderungen an der Lade- oder Phasenlogik

## [1.4.3b] - 2026-04-22
### ✨ Neu
- Konfigurierbarer Lademodus nach Fahrzeug-Abstecken (`ModeAfterUnplug`)

### ⚡ Verbesserung
- Einheitliches Verhalten bei Fahrzeug-Abstecken und Ladeende
- Lademodus wird nur noch bei tatsächlichem Statuswechsel geändert (kein zyklisches Zurücksetzen mehr)

### 🔄 Logik
- Zentrale Fallback-Logik für Lademodus eingeführt (`ApplyModeAfterDisconnectOrChargeEnd`)
- Ladeende verwendet nun die gleiche Logik wie Fahrzeug-Abstecken

### 🧹 Refactoring
- Entferntes hartes Zurücksetzen auf „Nur PV“
- Bereinigung der Lademodus-Logik in den Modus-Funktionen


## [1.4.2b] - 2026-04-21
### 🔄 Update
- Clamp charging current to wallbox limits (16/32A)

### 🐛 Fixes
- clampAmpere(): verhindert, dass MinAmpere über dem effektiven Wallbox-Maximalstrom liegt

## [1.4.1b] - 2026-04-20
### 🧹 Refactor
- Legacy-Code und veraltete Hilfsfunktionen entfernt (`FahrzeugVerbunden`, `GetFrcText`, ungenutzte Methoden)
- Ladelogik überarbeitet und Lademodi vereinheitlicht (`pvonly`, `pv2car`, `manuell`)
- Saubere Trennung von Zustandsprüfung und Aktionen:
  - `isCarConnected()` → Statusprüfung
  - `handleNoCarConnected()` → Handling / Fallback
- `routeChargingMode()` neu aufgebaut → keine doppelte Logik mehr, klarer Ablauf
- Timer-Handling und Statusfluss vereinfacht und konsolidiert
- Kommentare bereinigt und Code insgesamt lesbarer gemacht

### 🐛 Fixes
- Börsenpreis-Vorschau korrigiert → aktuelle Stunde wird jetzt korrekt angezeigt
- Fixed Phasenumschaltung (`Phasenmodus`) korrigiert (thx @brownson) https://github.com/brownson/symcon-pv-wallbox-manager/commit/b4c744119a09afd9a6d508878c35d885efda791c#diff-30c80afda9db4a50bf1f908b20eca6a8c7242c6db1b302cd1fcb9b8839035ca4L76
- Verwendung von `HausakkuSOCID` in der Überschussberechnung korrigiert (thx @brownson) https://github.com/brownson/symcon-pv-wallbox-manager/commit/602f479dc5597e4eef5def64677816b5ce254c29


## [1.4b] - 2025-08-06
- Börsenpreis: Grundpreis, Aufschlag und Steuersatz in den Properties hinzugefügt
- Börsenpreis wird anhand der Werte berechnet
- Börsenpreis-Vorscha (HTML) angepasst
- Ladezeit und Uhrzeit Ladeende wird berechnen und im WF in der Variable "⏳ Ladezeit" angezeigen (z.b.: 04h 22min -> 16:24 Uhr)
- Exponentialle Glättung: Der berechnete PV-Überschuss wird nun mit einem einstellbaren α-Wert (SmoothingAlpha) geglättet, um plötzliche Schwankungen zu dämpfen und eine stabilere Lade­strom­steuerung zu ermöglichen.
- Ramp-Rate-Limiting: Die Änderung des Lade­stroms pro Zyklus wird auf einen konfigurierbaren Maximalwert (MaxRampDeltaAmp derzeit 2A fix) begrenzt, sodass der Strom sanft von Minimum bis Maximum ansteigt und abrupte Sprünge vermieden werden.

## [1.3b] - 2025-07-29
### ✨ Hinzugefügt
- SOC-Werte (IST/ZIEL) werden jetzt in allen Lademodi berücksichtigt  
- Manuelles Vollladen startet sofort mit konfigurierter Stromstärke und Phasen (Hysterese nicht angewendet)

### 🔄 Geändert
- Status-Anzeige komplett neu gestaltet  
- „Warte auf Fahrzeug“ umbenannt in „Fahrzeug verbunden / Bereit zum Laden“  
- Modul-deaktiviert-Zustand wird jetzt angezeigt  
- SOC IST/ZIEL vom Fahrzeug in der Status-Info angezeigt

### 🐛 Behoben
- Anzeige- und Berechnungsfehler in der Status-Info korrigiert  
- Doppelte Berechnungen und redundante Logs entfernt  
- API-Befehle werden nur gesendet, wenn sich ein Wert tatsächlich ändert  
- Hysterese für Phasenumschaltung und Start/Stop vollständig implementiert
- PV-Überschuss < 250 W wird als 0 W angezeigt
- NoPowerCounter nach 3 aufeinanderfolgenden fehlenden Leistungswerten (unter 100 W) wir Ladeende angenommen

### 🧹 Bereinigt
- Modulstruktur bereinigt und neu organisiert

## [1.2b] - 2025-07-28
- Bugfix "🏠 Hausverbrauch abzügl. Wallbox (W)" 0 Werte
- Modul über Visiu aktivieren / deaktivieren neuer Boolean Variable
- PV-Überschuss (W) und (A) wird jetzt immer berechnen
- Lademodi "Manuell Vollladen": Die Ladeleistung richtet sich nun nach den manuell eingestellten Phasen- und Ampere-Werten. 🔀 Phasen (manuell) & 🔌 Ampere (manuell)

## [1.1b] - 2025-07-25
- Börsenpreise wird zur vollen Stunde aktualisiert
- Börsenpreis-Vorschau +24h erweitert
- Hausansschluss (W) aktueller Wert wird im WF immer aktualisert angezeigt
- Wenn Auto SOC erreicht hat wird nach 6 Intervallen der Ladenodus auch beendet. Ist in der Instanzkonfig das Property Aktueller SOC und Ziel SOC gesetzt wird der Lademodus anhand der Werte beendet.
- Phasenmodus wird immer aktualisiert
- Stauts-Info Anzeige ~HTML Box für Webfront hinzugefügt (Lademodi, Phasensstatus, Status, Modus, PV2Car (%) werden angezeigt)
- 🏠 Hausverbrauch (W) und 🏠 Hausverbrauch abzügl. Wallbox (W) werden per Ereignis immer aktualisiert
- NEU: ☀️ und ⚡️ Icons für „PV-Überschuss (W/A)“ im WebFront
- NEU: 0A-Logik für Ladestrom (zeigt 0A, solange kein Überschuss)
- FIX: Hausverbrauch abzüglich Wallbox kann nicht mehr negativ werden
- OPTIMIERUNG: Glättung & Buffer für Hausverbrauch abzüglich Wallbox verbessert
- OPTIMIERUNG: Alle Werte im WebFront jetzt gerundet (keine Nachkommastellen-Flut)
- Diverse Berechnungen überarbeitet und WebFront-Anzeige bereinigt

## [1.0b] – 2025-07-13

### ✨ Wichtige Neuerungen

- **KEIN IPSCoyote/GO-eCharger Modul mehr erforderlich!**
  - Direkte, native Anbindung an die GO-eCharger API (V3 & V4).
- **Komplette PV-Bilanz- und Hausverbrauchsberechnung jetzt direkt im Modul** (keine Hilfsskripte mehr nötig).
- **Intelligente Phasenerkennung:**  
  - Automatische Erkennung der tatsächlich genutzten Phasen (1/2/3), z. B. für Fahrzeuge, die nur zweiphasig laden können.
- **Vorbereitung Strompreis-Forecast-HTML-Box:**  
  - Moderne, vorbereitete Visualisierung für zukünftige Strompreisprognosen im WebFront integriert.
- **Exklusive Lademodi-Schaltung:**  
  - Es kann immer nur ein Modus gleichzeitig aktiv sein (Manuell, PV2Car, Nur PV).  
  - Alle Modi werden automatisch deaktiviert, wenn das Fahrzeug abgesteckt wird.
- **Status- und Diagnosevariablen für WebFront:**  
  - Bessere Übersicht, Logging und Fehlerdiagnose.
- **Logging & Robustheit verbessert:**  
  - Fehlerhandling, Initialisierung von Attributen, Self-Healing und präzise Protokollierung.

### ⚠️ Noch nicht enthalten/geplant (Roadmap):

- ⏰ Intelligente Zielzeitladung (PV-optimiert)
- 💶 Preisoptimiertes Laden (Beta)
- 🖼️ Strompreis-Forecast-HTML-Box als aktive Preissteuerung
- Automatische Testladung zur Erkennung der maximalen Fahrzeug-Ladeleistung
- Erweiterte Auswertung von externen Fahrzeugdaten (z. B. via MQTT/WeConnect)
- Geplantes Ladefenster-Logging
- Weitere Wallbox-Unterstützung

---

## 🐛 Bugfix und Update seit Version 0.9b

- 🔄 **Update:**
  - alte Variablen „Zielzeitladung PV-optimiert“ und „Strompreis-Modus aktiv“ löschen !!!
  - Zielzeitladung komplett überarbeitet:
    - Anbindung der Awattar-API (AT/DE) zur automatischen Abfrage der aktuellen und zukünftigen Marktstrompreise.
    - Strompreis-basierte Ladeplanung und Visualisierung im WebFront integriert.
    - Unterstützung für Awattar Österreich (`api.awattar.at`) und Awattar Deutschland (`api.awattar.de`).
  - logging noch weiter ausgebaut
    - Im PV2Car-Modus wird jetzt im Log immer der eingestellte Prozentanteil und die daraus berechnete Ladeleistung fürs Auto angezeigt.
  - Beim Aktivieren des Moduls erfolgt jetzt sofort ein Initialdurchlauf der Ladelogik – das System reagiert damit sofort und wartet nicht mehr auf das nächste Intervall.
  - Bei Deaktivierung alles sauber stoppen, zurücksetzen, Timer aus.
  - Manueller Volllademodus nutzt jetzt konsequent die Property MaxAutoWatt (falls gesetzt). Ist kein Wert hinterlegt, wird die Ladeleistung automatisch anhand Phasen und Ampere berechnet.
  - Hausverbrach wird ab der Version 0.9.1b im Modul berechnet
  - Beim Modewechsel zu Fahrzeug Verbunden soll auch initial das Modul durchlaufen
  - KEINE Berechnung PV-Überschuss bei getrenntem Fahrzeug

- 🐛 **Bugfix:**
  - StrompreisModus Boolean wurde nicht angelegt
  - Der aktuelle Lademodus („standard“, „manuell“, „pv2car“ oder „zielzeit“) wird nun als Variable gespeichert und bei jedem Moduswechsel korrekt gesetzt bzw. zurückgesetzt und berechnet.
  - Die Property für den PV2Car-Anteil (PVAnteilAuto) wird nun durchgehend verwendet, Namenskonflikte behoben.
  - Unnötige Fallback-Werte entfernt, konsistente Verwendung der Hilfsfunktion GetMaxLadeleistung() für maximale Ladeleistung implementiert.
  - Variablen-Initialisierung in der Hystereselogik. Alle Zustände sind jetzt robust gegen „Undefined variable“-Fehler, insbesondere beim Batterie-Prioritäts-Return.
  - Die Prio-Logik für PV-Batterie im Standardmodus setzt die Ladeleistung jetzt immer auf 0, ohne die Hystereselogik zu verlassen. Dadurch bleiben alle Status- und Lademodusmeldungen konsistent und Fehler werden vermieden.
  - Codebereinigung: Doppelten Prüf- und Abbruch-Block für „Kein Fahrzeug verbunden“ entfernt, damit Status und Steuerung immer eindeutig sind.
  - Wallbox wird nun bei fehlendem Fahrzeug immer zuverlässig auf Modus „Bereit“ (Standby) gestellt.
  - Statusanzeige: Lademodus-Status wird auch bei abgestecktem Fahrzeug korrekt aktualisiert.

---

## [0.9] – 2025-06-30

### ✨ Neue Funktionen & Verbesserungen

- **PV-Batterieentladung:**
  -  Über die Instanzkonfiguration steuerbar (Boolean, Standard: aktiviert).
  -  Neu: Statusvariable **PV-Batterieentladung erlaubt**
  -  Im WebFront als Status sichtbar (nur lesbar, nicht schaltbar).
  - Synchronisation:  
    - Die Variable spiegelt stets den aktuellen Property-Status wider.
  - Hinweis:  
    → Die Freigabe der Batterieentladung kann so z. B. per Skript für einen Passivmodus automatisiert werden, bleibt aber ausschließlich über die Konfiguration änderbar.

- **Start- und Stop-Hysterese:**  
  Einstellbare Hysterese-Zyklen für das Starten und Stoppen der PV-Überschussladung. Erhöht die Stabilität bei schwankender PV-Leistung (z. B. Wolkendurchzug, Hausverbrauch).
  - Einstellungen komfortabel im WebFront mit Icons, kurzen Erklärungen, RowLayout.
  - Hysterese-Zähler und -Zustände werden für Nachvollziehbarkeit ins Debug-Log geschrieben.

- **Wallbox-Konfig-Panel:**  
  Komplettes Redesign des Konfigurationsbereichs für die Wallbox im WebFront:  
  - Klar strukturierte Darstellung per RowLayout, einheitliche Icons, praxisnahe Erklärungen.
  - Start-/Stop-Hysterese mit deutlicher Trennung und Kurzbeschreibungen.

- **Ladelogik & Statushandling:**  
  - Wallbox wird jetzt immer explizit auf „Bereit“ gesetzt, wenn kein PV-Überschuss vorhanden ist (verhindert Fehlermeldungen im Fahrzeug).
  - Lademodus, Fahrzeugstatus und Wallbox-Status werden nur noch bei Änderungen neu geschrieben.
  - Alle Aktionen (Modus/Leistung) werden nur bei echten Änderungen ausgeführt (keine unnötigen Schreibzugriffe, weniger Log-Spam).
 
- **Preisoptimiertes Laden (in Vorbereitung)**
  - Vorbereitung zur Integration mit dem Symcon-Strompreis-Modul ([Awattar, Tibber, …](https://github.com/symcon/Strompreis)) für automatisierte, zeit- und preisbasierte Ladeplanung (z.B. Laden bei günstigen Börsenstrompreisen).  
  - Interne Platzhalter und Properties für die kommende Preislogik angelegt.

- 📝 **Logging & Debug:**
  - Debug-Logging in der Instanzkonfig Modulsteuerung eingebaut
  - Modul aktivieren/deaktivieren in der Instanzkonfig Modulsteuerung eingebaut
  - PV-Überschussberechnung mit detailreichem Logging (PV, Hausverbrauch, Batterie, Netz, Ladeleistung, Puffer).
  - Hysterese-Zustände, Phasenumschaltung und Ladestatus werden jetzt nachvollziehbar mitprotokolliert.
  - Reduktion unnötiger/wiederholter Logeinträge.

- 🐛 **Diverse Bugfixes & Cleanups:**  
  - Optimierte Fehlerbehandlung, robusteres Status- und Hysterese-Handling.
  - Properties, die nicht mehr benötigt werden entfernt.

---

⚠️ **Hinweis:**  
Nach dem Update sollten die Modul-Properties (insbesondere IDs und Schwellenwerte) sowie die Wallbox-Konfiguration überprüft werden!

---

## [0.8] – 2025-06-25

🧹 **Großes Refactoring & Aufräumen**
- Entfernen von alten und doppelten Funktionen ("Altlasten"), komplette Konsolidierung des Codes.
- Klare Trennung und Vereinfachung der Hauptfunktionen: PV-Überschussberechnung, Modus-Weiche, Zielzeitladung, Phasenumschaltung, Button-Logik, etc.
- Code vollständig modularisiert und für künftige Feature-Erweiterungen vorbereitet.

⚡ **Verbesserte Logik & UX**
- Buttons im WebFront ("Manuell Vollladen", "PV2Car", "Zielzeitladung PV-optimiert") schließen sich jetzt zuverlässig gegenseitig aus.
- Reset-Logik der Buttons bei Trennung des Fahrzeugs optimiert.
- Buttons funktionieren nur, wenn ein Fahrzeug angeschlossen ist **oder** die Option "Nur laden, wenn Fahrzeug verbunden" deaktiviert ist (sichtbarer Hinweis empfohlen).
- Meldungen zu allen Status- und Umschaltaktionen verbessert.

🔄 **PV-Überschuss-Formel überarbeitet**
- Formel im Modul und in der README vereinheitlicht:  
  `PV-Überschuss = PV-Erzeugung – Hausverbrauch – Batterieladung`
- Logging und Debug-Ausgaben bei Anwendung des dynamischen Puffers deutlich verbessert (inkl. Puffer-Faktor und berechnetem Wert).

🐛 **Bugfixes**
- Fehlerbehebung: "Modus 1/2 springt hin und her", wenn kein Fahrzeug angeschlossen ist.
- Diverse kleinere Korrekturen an Statusmeldungen und der Steuerlogik.

---

⚠️ **Hinweis:**  
Nach Update bitte einmal alle Modul-Properties kontrollieren (vor allem Variable-IDs) und die Werte im WebFront prüfen!

---

## [0.7] – 2025-06-24
### ✨ Highlights
- Zielzeitladung (PV-optimiert) ist jetzt verfügbar (Beta): Tagsüber PV-Überschuss, 4h vor Zielzeit Umschalten auf Vollladung.
- Vollständige Überarbeitung der PV-Überschussberechnung:  
  - Es werden keine negativen Werte mehr als PV-Überschuss geschrieben.
  - Logik: PV + Wallbox-Leistung – Hausverbrauch – (nur positive) Batterie-Leistung ± Netzeinspeisung.
- Phasenumschaltung über stabile Umschaltzähler (Hysterese) verfeinert.
- Dynamischer Pufferfaktor ersetzt statischen Puffer. Staffelung:  
  - <2000 W → 80 %  
  - <4000 W → 85 %  
  - <6000 W → 90 %  
  - ab 6000 W → 93 %
- Neu: Statusvariable und WebFront-Anzeige für aktuellen Lademodus.
- Alle Buttons (Manuell, PV2Car, Zielzeitladung) schließen sich jetzt gegenseitig aus.
- Modus-Status und PV-Überschuss werden bei Inaktivität zurückgesetzt.
- Unterstützung für PV2Car: Prozentsatz des Überschusses als Ladeleistung konfigurierbar.
- Automatische Deaktivierung aller Modi, wenn Fahrzeug getrennt.

### 🐛 Fixes & interne Änderungen
- 🐛 **Bugfix:** Negative Überschusswerte werden nicht mehr als Ladeleistung verwendet.
- 🐛 **Bugfix:** PV-Überschuss-Variable zeigt immer >= 0 W.
- Fehlerhafte/unnötige Properties entfernt (z. B. MinAktivierungsWatt).
- PV-Überschuss wird jetzt ausschließlich über den aktuellen Betriebsmodus berechnet (keine doppelten Berechnungen).
- Modul-URL und Doku-Links auf `github.com/Sol-IoTiv` aktualisiert.
- Verbesserte Loggingausgaben für Debug & Nachvollziehbarkeit.
- Code-Optimierung und Cleanups (u. a. bessere Trennung von Modus/Status).
- Default-Werte und form.json-Beschreibungen für Start/Stop und Phasenumschaltung überarbeitet.

---

## [0.6] – 2025-06-18
### ✨ Zielzeitladung (Beta)
- Einführung Zielzeitladung (SoC-basiert, Vorlaufzeit 4 h, nur PV oder mit Netz).
- Fahrzeug-SOC-Integration.
- Archiv-Variablen und Zielzeit-Vergleich.
- Fehlerbehandlung, wenn keine Zielwerte verfügbar.

---

## [0.5] – 2025-06-14
### ✨ Fahrzeugdaten, Modus-Buttons & Logging
- SOC-basierte Ladeentscheidung (aktiver vs. Ziel-SoC).
- Buttons: Manuell, PV2Car, Zielzeitladung – gegenseitig exklusiv, mit Modus-Statusanzeige.
- Erweiterung Logging (Phasenumschaltung, Lademodus, SoC).
- Fehlerhafte Timer-Registrierung gefixt.

---

## [0.4] – 2025-06-10
### ✨ Phasenumschaltung & Pufferlogik
- Dynamische Phasenumschaltung (Hysterese 3x unter/über Schwelle).
- Neuer „Dynamischer Puffer“ für stabilere Ladeleistungsregelung.
- Neue Properties für Phasenschwellen und Limit.
- Verbesserte Fehler- und Statuslogs.

---

## [0.3] – 2025-06-07
### ✨ Start/Stop Schwellen, Logging
- Separate Properties für Start/Stopp-Leistung (Watt).
- Überschussberechnung mit Wallbox-Eigenverbrauch.
- Erweiterte Logik für Batterie (nur positive Werte).
- Erste Beta-Version an Tester verteilt.

---

## [0.2] – 2025-06-01
- Basisskript für PV-Überschussladung auf GO-eCharger portiert.
- Basis-Berechnung für Überschuss, Start/Stopp, Logging, Ladeleistungsregelung.
- WebFront-Integration, Variablen & Actions angelegt.

---

## [0.1] – 2025-05-27
- Initialer Import und Start der Entwicklung.
- Grundfunktionen für PV-Überschussberechnung und Ladeleistungssteuerung.
- Dokumentation und Roadmap angelegt.

---

© 2025 [Siegfried Pesendorfer](https://github.com/Sol-IoTiv) – Open Source für die Symcon-Community
