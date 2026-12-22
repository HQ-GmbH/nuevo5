# Absturz des PHP-Webservers in der axe-Prüfung (OPcache-JIT)

## CHANGELOG: Behoben
- **CI: Barrierefreiheitsprüfung brach sporadisch mit `ERR_EMPTY_RESPONSE` und „Segmentation fault“ ab** (2026-12-22, `.github/scripts/accessibility-storefront.sh`, `accessibility-backend.sh`, neu `php-server-diagnosis.sh`, `tests/accessibility/router.php`). Ursache ist ein Fehler im Funktions-JIT von OPcache (`opcache.jit=1235`), den `shivammathur/setup-php` einschaltet; PHP selbst liefert den JIT ausgeschaltet aus. Werden die Proxy-Klassen in `var/cache` neu erzeugt, während der übersetzte Code im gemeinsamen Speicher bleibt, läuft `LazyGhostTrait::createLazyGhost` ohne Laufzeit-Cache (Nullzeiger, Kernel-Meldung „segfault at 8“). Danach stürzt jeder Prozess bei jeder Anfrage ab, bis PHP neu startet. Der Inhalt von `var/cache` ist in Ordnung. Ähnliche offene Meldungen bei PHP: php/php-src#26299 und #23050. Behebung: Beide Skripte starten den Webserver ohne JIT, wie seit 18.12.2026 `reference-smoke.sh`. Neu ist eine Diagnose: Bei einem Absturz nennt die Ausgabe Exit-Code, Prozesse, offene Anfragen und Kernel-Meldungen, und der Lauf schlägt auch dann fehl, wenn ein anderer Prozess geantwortet hat.
  *CI: the accessibility test crashed sporadically because of a bug in the OPcache function JIT; the web server now runs without JIT and crashes are reported.*

## HANDBUCH: Betreiberinnen und Betreiber
### OPcache-JIT ausgeschaltet lassen
- Was: Der JIT von OPcache muss für den Shop ausgeschaltet bleiben (`opcache.jit=off` oder `opcache.jit_buffer_size=0`). So liefert PHP ihn aus; OPcache selbst bleibt eingeschaltet.
- Grund: Mit dem Funktions-JIT (`opcache.jit=1235`) kann der ganze Shop nach dem Leeren des Caches ausfallen, bis PHP-FPM neu startet. Jeder PHP-Prozess stürzt dann ohne Eintrag im PHP-Fehlerlog ab, im Kernel-Log steht „segfault at 8“.
- Geprüft am 22.12.2026 (PHP-FPM 8.3.6, Demodaten, Cache im laufenden Betrieb geleert): mit `1235` fielen 6 von 6 FPM-Starts nach 1 bis 6 Leerungen aus; ohne JIT und mit `opcache.jit=tracing` kein Ausfall in je 5 Starts mit je 6 Leerungen. Der Modus `tracing` ist damit nicht als sicher belegt. PHP 8.4 und 8.5 sind mit JIT nicht geprüft.
- Abhilfe im Notfall: PHP-FPM neu starten, dann den JIT ausschalten.

## HANDBUCH: Entwicklung und Betrieb
### CI-Workflow
- Eingebauter Webserver der axe-Prüfungen (seit 22.12.2026): `accessibility-storefront.sh` und `accessibility-backend.sh` starten ihn ohne JIT. `php-server-diagnosis.sh` erkennt abgestürzte Prozesse; `tests/accessibility/router.php` schreibt dafür Beginn und Ende jeder Anfrage (nur Methode und Pfad) in die Datei aus `A11Y_REQUEST_LOG`. Die Frage, ob der JIT auch einen echten Shop trifft, ist geklärt: ja, mit dem Funktions-JIT (siehe „OPcache-JIT ausgeschaltet lassen“).
