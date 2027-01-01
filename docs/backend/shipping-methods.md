# Versandarten und Feiertage

Modul `shipping-methods` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/shipping-methods.md`](../admin-api/shipping-methods.md).

Seiten: `/shipping-methods` (Liste), `/shipping-methods/new`, `/shipping-methods/{id}` und `/holidays`. Der Menüeintrag „Versandkosten“ öffnet die neue Liste, „Feiertage“ steht darunter; das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Felder sind vorhanden: Name, Beschreibung und Link zur Sendungsverfolgung mit Übersetzungen, Kommentar, Position, Status, die fünf Arten, Berechnung mit Kostenstaffel, kostenfrei ab, Steuersatz, Aufschlag der Zahlungsart, Shop, Kundengruppe, Länder, Zahlungsarten, gesperrte Kategorien, Feiertage, Uhrzeit, Wochentage, Gewicht, Preis, Lagerbestand, Abverkauf, versandkostenfreie Artikel, eigenes SQL und Freitextfelder.
- Neu: Filter, Export, Reihenfolge durch Verschieben, Beispielrechnung zur Staffel, die Tage, an denen eine Versandart wirklich gilt, eine Zusammenfassung in Sätzen, ein Hinweis auf Länder und Zahlungsarten ohne Versandart, Schutz gegen gleichzeitiges Bearbeiten, die Prüfung der Verwendungen vor dem Löschen und das Pflegen von Feiertagen.
- Ist ein Steuersatz fest gewählt, warnt die Seite: Er gilt auch bei Artikeln mit anderen Steuersätzen und entspricht möglicherweise nicht dem deutschen Steuerrecht. Dieselbe Warnung steht in der Systemprüfung (`shipping-fixed-tax`).
- Auf- und Abschläge zeigen keine Beschreibung, keinen Link, keinen Steuersatz und keinen Aufschlag der Zahlungsart, weil der Shop sie dort nicht verwendet. Bei der Ausweich-Versandart fehlen Länder, Zahlungsarten und Bedingungen aus demselben Grund. Gespeicherte Werte bleiben erhalten.
- Eine Kopie übernimmt auch Übersetzungen und eigenes SQL und ist zunächst inaktiv.
- Versandarten gelöschter Shops oder Kundengruppen bleiben erhalten und sind gekennzeichnet. Beim Lesen löscht das neue Backend nichts.
- Das eigene SQL ist nur mit dem Recht `sql_rule` zu sehen und zu ändern. Ohne das Recht sagt die Seite nur, dass es hinterlegt ist, und der gespeicherte Text bleibt beim Speichern unverändert. Das klassische Modul zeigt es nach derselben Regel; Auswahllisten und Bestellungen im klassischen Backend enthalten es nie (`EntityAccess`). Die REST-API liefert es in den Bestelldetails nur mit diesem Recht, sonst sind `bindSql` und `calculationSql` leer (`null`).

## Was der Shop daraus macht

| Zuordnung | leer bedeutet |
|---|---|
| Länder, Zahlungsarten | gilt **nirgends** |
| Shop, Kundengruppe | gilt für alle |
| Kategorien, Feiertage | nichts ist gesperrt |
| Zeit, Gewicht, Warenwert | keine Grenze |

- Der Shop vergleicht mit dem Hauptshop. Eine Versandart für einen Sprachshop würde nie passen, deshalb ist nur ein Hauptshop wählbar.
- Ein einziger Artikel aus einer gesperrten Kategorie oder darunter sperrt die Versandart für den ganzen Warenkorb.
- Die Ausweich-Versandart gilt, wenn keine Standard-Versandart passt, und zwar ohne Rücksicht auf Länder, Zahlungsarten und Bedingungen. Von mehreren zählt die erste nach Position und Name.
- Passen zwei Versandarten mit demselben Namen, zeigt der Bestellabschluss nur die erste.
- Auf- und Abschläge gelten bei versandkostenfreien Artikeln im Warenkorb nur mit „Gilt trotzdem“.
- Wochentage: Liegt der erste Tag nach dem letzten, lässt der Shop beide aus. „Freitag bis Montag“ gilt nur am Samstag und Sonntag, „Sonntag bis Montag“ nie. Die Seite nennt die Tage und warnt. Uhrzeiten über Mitternacht gelten dagegen wie erwartet.
- Fallen zwei Feiertage auf einen Tag, gilt die Versandart trotz Sperre, solange einer davon nicht gewählt ist. Beide wählen; die Liste der Feiertage weist auf gleiche Tage hin.
- Versandarten erscheinen nur auf Seiten, die der HTTP-Cache nicht speichert. Speichern leert deshalb keinen Cache.

## Kostenstaffel

Gespeichert ist je Zeile nur der Anfang (`from`). Eine Zeile endet, wo die nächste beginnt, Lücken und Überschneidungen kann es damit nicht geben. Die Seite zeigt das Ende an und lässt nur den Anfang eingeben. `CostScale` prüft, dass die erste Zeile früh genug beginnt, kein Anfang doppelt vorkommt und mitgeschickte Enden passen. Ändert sich die Einheit (Gewicht, Preis …), beginnt die Tabelle nach einer Rückfrage neu, weil aus Kilogramm keine Euro werden.

## Eigenes SQL

Ein Fehler im eigenen SQL einer einzigen Versandart lässt die Abfrage aller Versandarten scheitern; dann kann niemand mehr bestellen. Deshalb:

- `SqlGuard` lässt nur einen einzelnen, lesenden Ausdruck zu: keine Semikolons, Kommentare, Platzhalter, Variablen, Schreibbefehle, wartenden oder sperrenden Funktionen, keine Dateien.
- Gesperrt sind auch Tabellen und Spalten mit Passwörtern, Schlüsseln, Bankdaten und Sitzungen, außerdem jeder Name mit `password`, `secret`, `token` oder `api_key`. `s_user`, `s_order`, `s_order_basket` und `s_order_notes` bleiben nutzbar, nur nicht mit `*`; erlaubt sind `COUNT(*)` und `EXISTS (SELECT * FROM …)`. Die `sessionID` eines Warenkorbs lässt sich nur mit der einer anderen Zeile vergleichen, etwa `ob.sessionID = b.sessionID`. Ganz gesperrt sind `temporaryID` (`s_order`) und `sUniqueID` (`s_order_notes`) und die Tabelle `s_order_basket_signatures`. Tabellen von Plugins erkennt die Prüfung nur an solchen Namen.
- `SqlProbe` führt ihn in derselben Umgebung aus wie der Shop, für einen Gast und eine angemeldete Person, in einer nur lesenden Verbindung mit einer Zeitgrenze von zwei Sekunden. Gespeichert wird dabei nichts.
- Ausprobiert wird beim Speichern von neuem SQL und beim Einschalten einer Versandart mit gespeichertem SQL. Bei der Ausweich-Versandart wertet der Shop die Bedingung nicht aus, deshalb wird eine gespeicherte dort erst beim Wechsel der Art geprüft. Unverändertes SQL einer bereits aktiven Versandart wird nicht neu geprüft, damit man andere Felder speichern kann. Diese Regel steht in `OwnSql` und gilt für beide Backends.
- Produktexporte mit Versandkosten kennen weniger Felder des Warenkorbs. Scheitert der Text nur dort, warnt „Ausprobieren“, verhindert das Speichern aber nicht.

## Länder ohne Versandart

`Coverage` prüft je aktivem Lieferland, Hauptshop und Kundengruppe, ob es eine aktive Standard-Versandart mit mindestens einer aktiven Zahlungsart gibt. Geht eine Abdeckung durch Speichern oder Löschen verloren, kommt `confirm_changes`, getrennt nach „nirgends mehr“ und „nur in einzelnen Shops oder für einzelne Kundengruppen“; die Liste zeigt bestehende Lücken. Bedingungen wie Gewicht oder SQL und Länder, die nur an der Zahlungsart eingeschränkt sind, zählen nicht mit.

## Feiertage

`s_premium_holidays.calculation` enthält eine Formel, aus der der Shop das nächste Datum berechnet. `HolidayRule` übersetzt die beiden üblichen Formen (fester Tag, Abstand zu Ostern) in Felder; andere Formeln, etwa die des Buß- und Bettags, bleiben erhalten und heißen „Eigene Berechnung“. Das gespeicherte Datum schreibt der Shop erst fort, wenn jemand die Kasse öffnet; die Übersicht rechnet den nächsten Termin deshalb selbst aus, bei eigenen Berechnungen mit `HolidayTableUpdater::getNextDate()`.

## Prüfen von Hand

1. Neue Versandart anlegen, Länder und Zahlungsarten wählen, zwei Zeilen Kosten eintragen: Beispielrechnung und Kasse im Shop müssen übereinstimmen.
2. Bei der einzigen Versandart eines Landes das Land entfernen: Die Rückfrage muss das Land nennen.
3. Mit dem Recht `sql_rule` einen fehlerhaften SQL-Text eintragen: „Ausprobieren“ nennt die Stelle, „Speichern“ wird abgelehnt, die Kasse funktioniert weiter.
4. Ohne das Recht `sql_rule` dieselbe Versandart öffnen: nur der Hinweis erscheint; nach dem Speichern eines anderen Feldes ist das SQL unverändert.
