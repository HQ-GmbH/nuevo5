# Ladezeiten

## CHANGELOG: Behoben
- **Storefront: Eingabeschutz bremst die Seiten nicht mehr** (2026-12-25; `engine/Shopware/Plugins/Default/Frontend/InputFilter/Bootstrap.php`): Der Schutz gegen eingeschleusten Code (XSS) baute seinen Filter für jeden einzelnen Wert einer Anfrage neu auf, rund hundertmal je Seite. Mit der aktuellen Version der Bibliothek kostete das deutlich mehr als in Shopware 5.7.20. Jetzt entsteht der Filter einmal je Aufruf; geprüft wird derselbe Inhalt mit demselben Ergebnis.
  *Storefront: the XSS input filter is built once per request instead of for every single value; its results are unchanged.*
