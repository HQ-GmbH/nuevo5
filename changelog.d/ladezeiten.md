# Ladezeiten

## CHANGELOG: Behoben
- **Storefront: Eingabeschutz bremst die Seiten nicht mehr** (2026-12-25; `engine/Shopware/Plugins/Default/Frontend/InputFilter/Bootstrap.php`): Der Schutz gegen eingeschleusten Code (XSS) baute seinen Filter für jeden einzelnen Wert einer Anfrage neu auf, rund hundertmal je Seite. Mit der aktuellen Version der Bibliothek kostete das deutlich mehr als in Shopware 5.7.20. Jetzt entsteht der Filter einmal je Aufruf; geprüft wird derselbe Inhalt mit demselben Ergebnis.
  *Storefront: the XSS input filter is built once per request instead of for every single value; its results are unchanged.*
- **Seiten aus dem HTTP-Cache kommen wieder schneller** (2026-12-25; `engine/Shopware/Components/HttpCache/AppCache.php`): Die Kennung der Seite (`ETag`), mit der der Browser eine unveränderte Seite nicht noch einmal lädt, wurde mit SHA-256 berechnet. Das kostete je nach Größe der Seite 6 bis 30 % der Rechenzeit einer Seite aus dem Cache. Jetzt wird das viel schnellere xxHash verwendet. Außerdem wird nur noch für die Seite geprüft, welche Cookies erlaubt sind, nicht mehr zusätzlich für jeden ihrer Blöcke (ESI). Nach dem Update lädt der Browser jede Seite einmal neu.
  *Pages from the HTTP cache: their entity tag is built with xxHash instead of SHA-256, which took 6 to 30 % of the time of such a page, and cookies are checked once for the page instead of for every block.*

## CHANGELOG: Hinzugefügt
- **Messung von Ladezeiten zweier Testshops** (2026-12-25; neu `build/performance/times.py`, `build/performance/browser.py`): Antwort- und CPU-Zeiten im Wechsel mit Kontrolle des Rauschens, dazu Laborwerte des Browsers (LCP, CLS, TBT, übertragene Daten).
  *Comparison of response and CPU times of test shops with a noise control, and lab values in the browser.*
