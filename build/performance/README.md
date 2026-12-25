<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Messung von Seiten eines Testshops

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
- `--times` nimmt auch Antwortzeiten auf (Median). Nur auf einem ruhigen Server sinnvoll.
- `queries` zeigt wiederholte Abfragen einer Seite, mit `--all` alle. Mit `trace.php` (siehe Kommentar in der Datei) zeigt `--callers` auch die aufrufenden Stellen; die Zahlen eines solchen Laufs nicht vergleichen.
- Seiten stehen in `pages.json`, die Werte in geschweiften Klammern kommen aus `values`.

Nicht enthalten: Schriften und Hintergrundbilder aus dem CSS, Dateien von fremden Servern, Messwerte des Browsers (LCP, INP, CLS).
