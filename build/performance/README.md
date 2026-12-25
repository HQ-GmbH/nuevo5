<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Messung von Seiten eines Testshops

| Werkzeug | Misst |
|---|---|
| `measure.py` | Abfragen, Speicher und Größen je Seite, unabhängig von der Last des Servers |
| `times.py` | Zeit bis zum ersten Byte und CPU-Zeit mehrerer Testshops im Wechsel, mit Kontrolle des Rauschens |
| `browser.py` | Laborwerte in Chrome: LCP, CLS, TBT, übertragene Daten |

`measure.py` ruft feste Seiten eines Testshops auf (Storefront, Admin-API, REST-API, klassisches Backend) und zählt je Seite, was nicht von der Last des Servers abhängt. So lassen sich zwei Stände mit denselben Daten vergleichen, zum Beispiel nuevo5 und Shopware 5.7.20.

| Wert | Bedeutung |
|---|---|
| Abfragen | alle Datenbankabfragen der Seite |
| gleiche | Wiederholungen mit demselben Text und denselben Werten |
| ähnliche | Wiederholungen mit anderen Werten, zum Beispiel eine Abfrage je Artikel |
| Zeilen gelesen | `rows_examined` der Datenbank |
| Speicher | größter Speicherbedarf von PHP, kleinster Wert der Durchläufe |
| HTML, CSS, JS, Bilder | Zahl und Größe, unkomprimiert und wie übertragen; Bilder getrennt nach sofort und spät geladen |
| `cache`, `sets_cookie` | Kopfzeilen für den HTTP-Cache |

**Nur für Testshops ohne echte Daten.** Das Skript meldet einen Kunden und einen Backend-Benutzer an, füllt Warenkörbe und schaltet das Slow-Query-Log des Datenbankservers für alle Datenbanken ein. Am Ende stellt es die Einstellungen wieder her und leert `mysql.slow_log`. Die Ergebnisdatei enthält die Abfragen mit ihren Werten, also auch Kundendaten: nicht weitergeben.

Der Ordner `build/` ist nicht Teil des Release-Archivs.

## Voraussetzungen

- Python 3.9 oder neuer, nur die Standardbibliothek; `measure.py` läuft auf dem Rechner des Testshops.
- MariaDB oder MySQL mit einem Zugang, der globale Einstellungen setzen und `mysql.slow_log` leeren darf. Am besten hat der Testshop einen eigenen Datenbankserver.
- PHP des Testshops mit `auto_prepend_file=/…/build/performance/prepend.php` und der Umgebungsvariablen `NUEVO5_MEASURE_LOG` (Datei, in die PHP schreiben darf). Danach wieder entfernen.
- Gleiche Daten, gleiche Einstellungen, Produktivmodus in beiden Shops. HTTP-Cache aus, um die Seiten selbst zu messen; ein zweiter Lauf mit HTTP-Cache zeigt, welche Seiten daraus kommen.

## Aufruf

```bash
cp build/performance/shop.example.json shop.json   # anpassen
build/performance/measure.py run shop.json --out vorher.json < zugang.txt
build/performance/measure.py run shop.json --out nachher.json < zugang.txt
build/performance/measure.py compare vorher.json nachher.json
build/performance/measure.py queries nachher.json product
```

- **Zugänge** kommen nur über die Standardeingabe: Passwort des Kunden, Passwort des Backend-Benutzers, Schlüssel der REST-API, je eine Zeile.
- `--group storefront` und `--page product` beschränken den Lauf, `--repeat 5` ändert die Zahl der Durchläufe. Vorher ruft das Skript jede Seite fünfmal ungezählt auf (`--warm-up`), damit OPcache und Zwischenspeicher gefüllt sind; hat PHP viele Arbeitsprozesse, den Wert erhöhen.
- `--times` nimmt auch Antwortzeiten auf (Median), nur als Anhaltspunkt. Shops vergleichen: `times.py`.
- `queries` zeigt wiederholte Abfragen einer Seite, mit `--all` alle. Mit `trace.php` (siehe Kommentar in der Datei) zeigt `--callers` auch die aufrufenden Stellen; die Zahlen eines solchen Laufs nicht vergleichen.
- Seiten stehen in `pages.json`, die Werte in geschweiften Klammern kommen aus `values`.

Nicht enthalten: Schriften und Hintergrundbilder aus dem CSS, Dateien von fremden Servern.

## Zeiten vergleichen: `times.py`

Alle Shops laufen auf demselben Linux-Rechner mit denselben Prozessorkernen, Daten und Einstellungen (OPcache, APCu, JIT, Datenbank, Webserver, Produktivmodus). Von jedem Stand gibt es am besten **zwei Kopien** mit demselben `name` in der `shop.json`: Der Unterschied zwischen den Kopien ist das Rauschen. Ohne Kopie lautet das Ergebnis „unbekannt“.

Zusätzlich zu `shop.example.json` braucht jede Datei `php_pid` (PID-Datei des PHP-FPM-Hauptprozesses) und `database_pid` (PID-Datei des eigenen Datenbankservers). Das Skript muss unter dem Benutzer dieser Prozesse laufen. `prepend.php` und das Slow-Query-Log bleiben aus.

```bash
build/performance/times.py run a1.json a2.json b1.json b2.json --out werte.jsonl --rounds 50 --seconds 400 --lock /pfad/messung-laeuft < zugang.txt
build/performance/times.py report werte.jsonl "Shopware 5.7.20" "nuevo5"
```

- **Ablauf:** Je Runde kommen die Seiten in zufälliger Reihenfolge, und jede Seite geht nacheinander an alle Shops, ebenfalls zufällig. `--warm-up` (4) ungezählte Aufrufe je Seite füllen vorher die Zwischenspeicher.
- **Fenster:** `--seconds` begrenzt das ganze Fenster, also auch `--settle` und das Aufwärmen; eine angefangene Seite läuft noch durch alle Shops. Dauert das Aufwärmen länger als das Fenster, wird nichts gezählt: dann weniger Seiten (`--page`) oder weniger `--warm-up`. Weitere Aufrufe mit derselben Datei ergänzen, was bis `--rounds` fehlt. `--lock` legt für diese Zeit eine Datei an, die andere Arbeit auf dem Rechner beachten kann, und entfernt sie auch nach einem Fehler.
- **Fremde Last:** Je Runde wird erfasst, wie viele Kerne andere Prozesse belegen. Über `--foreign` (1,5) zählt die Runde nicht und wird wiederholt; ist es schon am Anfang zu unruhig, bricht das Skript ab.
- **CPU-Zeit** enthält auch Arbeit nach der Antwort und den Aufbau des Aufrufs, auf Mikrosekunden genau.
- **Ergebnis:** Median und 95. Perzentil. „schneller“ oder „langsamer“ steht nur da, wenn der Unterschied größer ist als das Rauschen (Abstand der Kopien auf dieser Seite, mindestens der auf 90 % aller Seiten) und der 95-%-Bereich der Differenz die Null nicht enthält. Sonst „gleich“.
- Klassisches Backend und Admin-API getrennt messen (`--group`), wenn beide denselben Benutzer verwenden: Eine Anmeldung beendet die andere.

## Laborwerte im Browser: `browser.py`

```bash
build/performance/browser.py run a1.json a2.json b1.json b2.json --out browser.jsonl --runs 9 --cookie cookieDeclined=1 < zugang.txt
build/performance/browser.py report browser.jsonl "Shopware 5.7.20" "nuevo5"
```

- Startet ein eigenes Chrome ohne Fenster mit leerem Profil (`--chrome` für den Pfad). Der Shop kann über einen SSH-Tunnel erreicht werden; der Port muss auf beiden Seiten gleich sein.
- **Drosselung** für alle Shops gleich: mobil 1,5 MBit/s, 562 ms je Anfrage, CPU 4-fach langsamer; Desktop 10 MBit/s, 40 ms. Jeder Aufruf mit leerem Browser-Cache. Hört Chrome auf zu zeichnen, weil der Bildschirm des Rechners an- oder ausgeht, startet das Werkzeug Chrome neu und wiederholt den Aufruf.
- **HTTP/2** und HTTP/1.1 getrennt messen: Über HTTP/1.1 warten Anfragen auf eine der sechs Verbindungen, dadurch kann dieselbe Seite einen anderen LCP haben.
- `--cookie cookieDeclined=1` blendet die Cookie-Leiste aus. Ohne diese Angabe ist auf vielen Seiten die Leiste selbst das größte Element (LCP).
- **TBT** ist die Summe der Zeit über 50 ms aller langen Aufgaben nach dem ersten Inhalt. INP lässt sich so nicht messen, es braucht echte Eingaben.
- Es sind Laborwerte eines Rechners, keine Werte echter Besucher. Vergleichbar sind nur Läufe derselben Messung.
