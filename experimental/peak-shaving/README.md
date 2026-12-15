# Experimental · Viertelstundenvergleich

Dieser Versuch läuft unabhängig vom PVWallboxManager in einer eigenen Dummy-Instanz unter Symcon 9.1. Die Dateien in diesem Ordner werden vom produktiven Modul nicht geladen. Zum parallelen Test bleibt die bisherige Modulinstallation unverändert. Der Beobachter schreibt nur seine eigenen Rechenwerte. Er schickt keine Befehle an Wallbox oder Wechselrichter.

## Einrichtung

1. Eine leere Dummy-Instanz mit Ident `PVWMExperimental` in der Testumgebung anlegen. Ein verborgenes PHP-Skript darunter anlegen und den Inhalt aus `observer.php` übernehmen.
2. In der privaten Kopie die IDs für die Dummy-Instanz, das Archiv und die vier Quellen eintragen. Private IDs gehören nicht ins Repository.
3. Einmal mit dem Skriptparameter `SETUP=init` starten. Dies legt die lokalen Variablen an. Aktualität und Vorzeichen der Messwerte prüfen. Danach den Skripttimer auf fünf Sekunden setzen. Zum Pausieren den Timer auf null stellen.
4. Zum Ändern des Ziels in der Konsole den Wert der neuen Variable **Monatsziel je Viertelstunde (kW)** bearbeiten. Vorgabe 8 kW. Das Ziel bleibt bis zur nächsten Änderung bestehen. Nach Wechsel des Ziels beginnt der nächste vollständige Vergleich an einer Viertelstundengrenze.

| Quelle | Erwartung |
| --- | --- |
| importWh | OBIS 1.8.0, fortlaufender Bezug in Wh, als Zähler archiviert |
| gridW | OBIS 16.7.0 in W, Bezug positiv, Einspeisung negativ, mit Archiv |
| sofarKW | SOFAR Netzleistung in kW, Bezug negativ |
| evW | go-e Istleistung des Fahrzeugs in W, laufend aktualisiert |

## Auswertung

Bei 8 kW entspricht das Ziel 2.000 Wh Bezug je fester Viertelstunde. Vom Budget wird der Anstieg des Bezugszählers seit der Intervallgrenze abgezogen. Einspeisung erzeugt keine Gutschrift. Die Restenergie geteilt durch die Restzeit ergibt den rechnerisch möglichen mittleren Bezug. Gegen Ende des Intervalls kann er sehr hoch werden. Er ist kein zulässiger Gerätesollwert. Der Hausanschluss und die technischen Grenzen gelten unabhängig davon.

Der Bezug am Zähler enthält die laufende Autoladung bereits. Das angezeigte Budget für das Auto zieht daher nur die übrige Last ab. Die Simulation verringert ausschließlich beobachtete Autolast, wenn die verbleibende mittlere Leistung überschritten wird. Sie berücksichtigt weder Mindeststrom, Phasenumschaltung, Stellverzögerungen noch späteres Nachladen oder eine geänderte Batteriereaktion. Sie schätzt ein theoretisches Potenzial. Es gibt keine Garantie für das Erreichen des Ziels.

Das Archiv wird ab Monatsbeginn tageweise mit Aggregationsstufe 8 gelesen. Die Archivspitze ist der höchste vollständige 900-Sekunden-Wert im verfügbaren Zeitraum. Der zweite Vergleich verwendet nur während des Tests vollständig beobachtete Intervalle. Lücken, Zählerrückgänge, veraltete go-e-Werte und Änderungen am Ziel können ein Intervall ausschließen. Die Berechnung verwendet die Symcon-Zeit. Verzögerungen der Schnittstelle und eine Abweichung zur Zähleruhr sind möglich. Vor einer aktiven Regelung gegen die Viertelstunden des Netzbetreibers prüfen.

Der Gerätevergleich dreht das SOFAR-Vorzeichen um und verwendet den nächsten Smart-Meter-Archiveintrag mit höchstens zwei Sekunden Abstand zum Symcon-Zeitstempel. Das ist keine Messung der Geräteuhr. Fehlt ein Wertepaar, bleibt die Differenz offen.

Bei einer Datenlücke kann das Archiv den gesamten Zuwachs dem ersten Intervall nach der Lücke zuordnen. Deshalb prüft der Versuch bei sekündlicher Wh-Erfassung den größten einzelnen Zählersprung pro Intervall. Über 100 Wh oder bei fehlendem Maximum wird das Intervall aus der Schätzung genommen. Der größte auffällige Rohwert und die Anzahl solcher Intervalle erscheinen im Abdeckungstext. Diese Heuristik erkennt nicht alle Lücken. Ein unvollständiger Monat liefert keine gesicherte Abrechnungsspitze. Die Quelldaten bleiben unverändert.

## Lokaler Test

`php experimental/peak-shaving/test.php` prüft Berechnungen und Ausfälle ohne Symcon oder Hardware.
