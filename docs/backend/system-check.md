# Modul „Systemprüfung“

Modulname `system-check`. Endpunkte: [`../admin-api/system-check.md`](../admin-api/system-check.md). Das klassische Backend hat dafür nichts; die Systeminfo bleibt für die technischen Einzelheiten.

## Aufbau

| Klasse in `Nuevo5\AdminApi\SystemCheck` | Aufgabe |
|---|---|
| `SystemCheck`, `ListCheck`, `SqlCheck` | eine Prüfung: Schlüssel, Bereich, Rechte; Funde aus PHP oder aus einer Abfrage |
| `Check\*Checks` | die Prüfungen selbst, je Bereich ein `SystemCheckProvider` |
| `SystemCheckRegistry` | sammelt die Dienste mit dem Tag `nuevo5.system_check_provider` |
| `PluginChecks`, `PluginSystemCheck` | übersetzt Prüfungen von Plugins (`Nuevo5\PluginSdk\Check\PluginCheck`) und liefert ihre Texte |
| `SystemCheckRunner` | führt aus, sperrt je Prüfung (`ShopLock`), speichert in `s_nuevo5_system_check_results` |
| `Acknowledgements` | als gewollt gekennzeichnete Funde (`s_nuevo5_system_check_acknowledgements`) |
| `SystemCheckOverview` | Ampel, Rechte, Sicht des Benutzers |
| `Cron\CronWatch` | erkennt stehende Cronjobs, ohne Datenbankzugriff testbar (`find()`) |
| `Cron\CronAlert`, `CronAlertMailer`, `CronAlertSettings` | E-Mail-Warnung |

## Neue Prüfung

1. In der passenden Klasse unter `Check/` eine Prüfung liefern. Der Schlüssel besteht aus Kleinbuchstaben, Ziffern und Bindestrichen, weil er Teil einer Adresse ist.
2. Schwere wählen: `Error` nur, wenn Kunden etwas nicht können, Daten verloren gehen oder Fremde eindringen könnten; `Warning`, wenn es jemand ansehen sollte; `Hint` ist Geschmackssache und färbt die Ampel nicht.
3. `reason` eines Fundes so wählen, dass er sich ändert, wenn sich die Lage ändert. Eine Kennzeichnung gilt nur für genau diesen Grund.
4. In `params` stehen nur Zahlen, Namen von Einstellungen und kurze Codes, nie Pfade außerhalb des Shops oder Zugangsdaten.
5. Texte in `admin-app/src/features/system-check/i18n.ts`: Titel, Bedeutung, Rat und je Code ein Satz, in beiden Sprachen. Der Test `systemChecks.test.ts` vergleicht die Schlüssel mit dem Quelltext und beide Sprachen miteinander.
6. SQL: `entity_id` und `reason` zurückgeben, jedes Paar einmal. Mit `EXPLAIN` und großem Bestand messen; über 5 Sekunden nur mit `onDemand: true`.

`webOnly` gilt für Werte, die auf der Konsole andere sind (z. B. OPcache); der nächtliche Lauf lässt sie aus. Mit `onDemand` zusammen startet sie niemand von selbst; ohne Ergebnis zählt sie deshalb nicht für die Ampel.

## Probestart für Plugins

`plugin-trial` und `plugin-trial-start` fragen den Kern (`PluginLoadCheck`, [`plugin-management.md`](./plugin-management.md#probestart)). Beide sind `webOnly`: Die Konsole darf oft Prozesse starten, der Webserver nicht; ein nächtlicher Lauf würde fälschlich „in Ordnung“ melden.

| Schlüssel | Fund |
|---|---|
| `plugin-trial` | ohne Prozess: abgeschaltet, Funktionen gesperrt (Hinweis), kein PHP gefunden (Warnung); dazu, was der letzte Probestart des Webservers gezeigt hat |
| `plugin-trial-start` | nur auf Wunsch, startet den Shop einmal: Prozess startet nicht, andere PHP-Version, Shop startet nicht (Warnung), Erweiterungen fehlen (Hinweis) |

## Gespeicherte Kennwörter

`stored-secrets` liest den Stand aus `SecretConversion::status()` ([Anleitung](../handbuch/gespeicherte-kennwoerter.md)) und ist `webOnly`, weil der Webserver die Schlüsseldatei lesen muss. Funde nennen die Einstellung, nie den Wert.

| Code | Schwere |
|---|---|
| `unreadable` (je Wert), `config_invalid`, `file_unreadable`, `file_invalid` | Fehler |
| `no_key`, `plain` | Warnung |
| `old_key`, `off` | Hinweis |

`config-permissions` nennt die Schlüsseldatei mit dem Code `shared` (Hinweis), wenn andere Benutzer des Servers sie lesen können und sich das ohne gemeinsame Gruppe von Webserver und Konsole nicht ändern lässt, sonst mit `readable`.

## Vorgeschaltete Server

`trusted-headers` warnt mit dem Code `all`, wenn `trustedproxies` gesetzt ist und `trustedheaderset` neben `Forwarded` auch `X-Forwarded-…` nennt (z. B. `-1`), und mit `host`, wenn ein Server in `X-Forwarded-Host` einen anderen Host nennt als in `Host` und der Shop ihn nicht auswertet (Server fehlt in `trustedproxies` oder die Kopfzeile in `trustedheaderset`). `no_entry` meldet eine Anfrage mit `Forwarded` oder `X-Forwarded-…`, wenn `trustedproxies` leer ist; nicht aber, wenn der Webserver die Angaben schon übernommen hat (`REMOTE_ADDR` ist die erste Adresse in `X-Forwarded-For`, Host und HTTPS stimmen). Die Prüfung ist `webOnly`, weil `REMOTE_ADDR` in `trustedproxies` nur bei einer Anfrage einen Wert hat.

`https-backend` unterscheidet nach der Kopfzeile, die `https` meldet: `proxy` bei `X-Forwarded-Proto`, `proxy_forwarded` bei `Forwarded`; dann braucht es zusätzlich `trustedheaderset`. Beide Prüfungen lesen die Kopfzeilen, wie sie ankamen (`Nuevo5\Components\Http\ProxyHeaders`), weil der HTTP-Cache nicht vertrauenswürdige entfernt.

## Anschluss für Plugins

Plugins nutzen `Nuevo5\PluginSdk\Check\PluginCheck` mit dem Tag `nuevo5.plugin_sdk.system_check`: [`../plugins/systempruefung.md`](../plugins/systempruefung.md). `SystemCheckProvider` und `SystemCheck` bleiben intern, weil die Texte der Kernprüfungen in der Oberfläche liegen.

- `SystemCheckRegistry` nimmt erst die Kernprüfungen, dann `PluginChecks`. Doppelte Schlüssel lassen nur die Prüfung des Plugins weg.
- Bereich `plugins`. Die Texte stehen im Eintrag (`plugin`), in der Sprache des Benutzers. Die Seite ergänzt die Anzahl.
- Zeitgrenze je Datenbankabfrage: 5 Sekunden (`QueryTimeLimit`), unter MySQL nur für lesende `SELECT`; dort gelten die 5 Sekunden nachträglich auch für die ganze Prüfung. PHP selbst begrenzt niemand.

Eigene Prüfungen des Kerns in diesem Bereich (`Check\ExtensionChecks`), beide brauchen zusätzlich `pluginmanager` / `read`:

| Schlüssel | Fund |
|---|---|
| `extensions-off` | Erweiterungen aktiver Plugins, die der Shop weglässt, je Grund aus `ExtensionRegistry`; `all_off` als Hinweis, wenn die `config.php` alle abschaltet |
| `plugin-controllers` | Controller aktiver Plugins im klassischen Backend ohne vorhandene Ressource (`backend`, Warnung) und in der REST-API ohne Rechteprüfung (`api`, Hinweis). `Check\PluginControllers` liest nur den Code (`Scanner\BackendControllers`), im Zweifel wird nichts gemeldet. Das Verhalten der Plugins bleibt gleich |

## Rechte

| Recht | Erlaubt |
|---|---|
| `systeminfo` / `read` | Ampel, Server, Shopdaten (dazu das Leserecht des Bereichs, z. B. `article` / `read`) |
| `systeminfo` / `security` | Einzelheiten der Sicherheitsprüfungen |
| `systeminfo` / `update` | Funde als gewollt kennzeichnen |
| `systeminfo` / `heartbeat` | nur der Endpunkt für Überwachungsdienste |
| `config` / `read`, `update` | Cronjobs und E-Mail-Warnung |

Rollen mit Vollzugriff haben die neuen Rechte sofort, andere Rollen müssen sie bekommen. Der Test der gesperrten Pfade in der Systeminfo (altes und neues Backend) verlangt weiter nur `read`.

## Regeln der Datenprüfungen

Geprüft werden nur aktive Artikel und Varianten.

| Schlüssel | Fund |
|---|---|
| `article-main-variant` | Hauptvariante fehlt, gehört einem anderen Artikel, hat keine Attribute (alles Fehler: Der Shop liest beides mit `INNER JOIN`) oder ist inaktiv |
| `article-tax` | Steuersatz gibt es nicht |
| `article-price` | kein Preis über 0 ab Menge 1 für `EK`; andere Gruppen nur, wenn dort 0 steht, weil sie ohne eigenen Preis den von `EK` bekommen |
| `article-price-steps` | Lücke, Überschneidung oder kein offenes Ende |
| `article-price-group-steps` | Artikel mit eigenen Staffelpreisen und eingeschalteter Preisgruppe mit Mengenrabatt: Der Shop zieht den Rabatt zusätzlich vom Staffelpreis ab (Hinweis), siehe [`taxes-customer-groups.md`](./taxes-customer-groups.md#preisgruppen) |
| `article-not-in-shop` | in keiner Kategorie eines aktiven Shops |
| `article-image-missing`, `article-image-broken` | kein Bild; Bild ohne Medium; kein Vorschaubild |
| `article-variant-image` | Variante ohne eigenes Bild, obwohl andere des Artikels eines haben (Hinweis), siehe [`missing-images.md`](./missing-images.md) |
| `article-image-file` | Datei fehlte beim letzten Wartungslauf `image-files`, oder er lief noch nie |
| `article-base-price` | Inhalt ohne Bezugsmenge oder ohne Einheit. Inhalt 1 zählt nicht, das ist der Vorgabewert |
| `article-purchase-limits` | Höchstmenge unter der Mindestmenge |
| `article-gpsr` | Zahl aus der GPSR-Übersicht, nur wenn die Anzeige eingeschaltet ist |
| `category-index` | `CategoryCheck` der Wartungsläufe |
| `category-empty` | aktiv, ohne Artikel und ohne eigenen Inhalt |
| `stream-references` | Product Streams, deren Regeln auf Gelöschtes zeigen |
| `tax-division` | Hinweis, wenn aktive Artikel verschiedene Steuersätze haben und `proportionalTaxCalculation` in einem aktiven Shop aus ist. Neue Shops haben es ab Werk an (Migration 3386), bestehende behalten ihren Stand |
| `shipping-fixed-tax` | aktive Versandarten (auch die Ausweich-Versandart) mit fest gewähltem Steuersatz: Er gilt auch bei Artikeln mit anderen Steuersätzen und schaltet die anteilige Berechnung ab. Nur eine Warnung, keine steuerliche Bewertung |
| `shipping-incomplete`, `country-without-shipping`, `payment-unusable` | was an der Kasse nie erscheint. Auf- und Abschläge zählen nicht als Versandart; die Länderliste zählt sie mit |
| `shop-setup` | Kategorie, Währung, Sprache oder Kundengruppe fehlt; Umrechnungskurs 0 oder 1 |
| `mail-template-commands` | E-Mail-Vorlage, Übersetzung oder Text für Kopf und Fuß mit einem Befehl, der nicht erlaubt ist (Fehler: Der Shop verschickt die Mail nicht), siehe [`mail-templates.md`](./mail-templates.md#erlaubte-befehle) |
| `mail-template-values` | E-Mail-Vorlage oder Übersetzung, die Angaben von Kunden im HTML-Teil ohne `escape` ausgibt (Warnung), siehe [`mail-templates.md`](./mail-templates.md#angaben-von-kunden) |
| `stored-template-commands` | dasselbe für Textbausteine der Dokumente, Newsletter (ohne verschickte), aktive Produktexporte und Vorlagen für SEO-Adressen (auch die der Inhaltstypen), samt Übersetzungen (Fehler: Der Shop erstellt sie nicht). Braucht `config`, `newslettermanager` und `productfeed` / `read` |
| `page-text-commands` | dasselbe für Hinweise zu Ländern, Beschreibungen von Zahlungsarten, Code-Elemente der Einkaufswelten, Vorlagen von Shopseiten, die Einstellung `mainFeatures` und Textbausteine, samt Übersetzungen (Warnung: Die Seite erscheint ohne den Befehl), siehe [`mail-templates.md`](./mail-templates.md#texte-auf-shopseiten). Braucht `config`, `payment`, `emotion`, `site` und `snippet` / `read` |
| `customer-records` | Kundengruppe oder Standardadresse fehlt |
| `order-incomplete` | Bestellung ohne Positionen oder ohne Rechnungsadresse: Das Speichern wurde abgebrochen. Geprüft werden die neuesten 20.000 ohne abgebrochene (`-1`) und stornierte (`4`). Dieselbe Abfrage zeigt die Systeminfo des klassischen Backends (`Nuevo5\Components\Order\IncompleteOrders`) |

Gemessen auf MariaDB 10.11 mit 100.000 Artikeln, 300.000 Varianten, 900.000 Preisen, 300.000 Kunden und 5.000 Kategorien:

| Abfrage | Sekunden |
|---|---|
| `article-price-steps` (nur nachts und einzeln) | 5,8 |
| `category-index` (nur nachts und einzeln) | 5,7 |
| `article-price-group-steps`, wenn alle 100.000 Artikel beides haben (bei 1.000 davon 0,1) | 3,7 |
| `article-price` | 2,8 |
| `customer-records` | 1,5 |
| `article-image-broken` | 1,4 |
| alle übrigen | unter 1 |

`STRAIGHT_JOIN` in zwei Preisabfragen ist Absicht: Der Optimierer beginnt sonst mit den Artikeln und braucht für die Preise länger.

## Server: Supportende und Plugins

- `support-php`, `support-database`: Ende der Sicherheitsupdates laut mitgelieferten Angaben mit Stand, siehe [`system-info.md`](./system-info.md#bibliotheken-und-supportende). Beendet ist eine Warnung, kein Fehler: Hoster und Linux-Systeme liefern oft länger. Ab 180 Tagen vorher ein Hinweis.
- `plugins`: Dateien fehlen, benötigte Plugins fehlen, sind aus oder haben eine unpassende Version, Update nicht ausgeführt, abgesicherter Modus. Gelesen werden Datenbank und `plugin.xml`, kein Code des Plugins läuft. Als benötigtes Plugin zählt auch eines, das zum Shop selbst gehört. Braucht zusätzlich `pluginmanager` / `read`.

## Server: Komprimierung

`text-compression` ruft eine CSS- und eine JavaScript-Datei des Shops ab (`Nuevo5\Components\Webserver\CompressionCheck`) und liest `Content-Encoding`. Beide liefert der Webserver ohne PHP aus.

| Fund | Schwere |
|---|---|
| `uncompressed`, `partly` (`type`: `CSS` oder `JavaScript`) | Warnung |
| `no_brotli` | Hinweis |
| `password`, `not_checked` | nicht prüfbar |

- Nur die Adresse des Hauptshops; Weiterleitungen folgt die Prüfung nicht. So fragt sie nie einen fremden Server.
- Höchstens 2 Sekunden je Datei. Kommt keine Verbindung zustande, entfällt die zweite.
- Eine Antwort mit einem anderen `Content-Type` (Anmeldeseite, Wartungsseite) zählt als nicht prüfbar.

## E-Mail-Warnung

Ab Werk aus. Ein Lauf vergleicht die Cronjobs mit den gemerkten Problemen (`s_nuevo5_cron_alert_problems`).

| Problem | Bedeutung | Gemeldet |
|---|---|---|
| `cron` | nichts startet mehr, obwohl Cronjobs länger als die Schwelle fällig sind | nach 10 Minuten Bestätigung |
| `not_set_up` | noch nie ist ein Cronjob gestartet, der Server ruft sie nicht auf (neuer Shop). Nur ein Hinweis in Blau, mit Weg zur Anleitung | nach der Schwelle |
| `long` | ein Cronjob arbeitet seit mehr als 6 Stunden | sofort |
| `starving` | andere starten, einige nie | nach der Schwelle |
| `stuck`, `disabled`, `failed` | abgebrochen, vom Shop abgeschaltet, mit Fehler beendet | nach der Schwelle |
| `background` | Hintergrundverarbeitung fehlt oder läuft nicht | nach der Schwelle |

- Eine E-Mail für alle Probleme zusammen, höchstens eine pro Stunde. Danach bis zu drei Erinnerungen im Abstand von 24 Stunden und eine Entwarnung, wenn alles wieder läuft.
- Was beim Einschalten schon besteht, wird erst nach 24 Stunden als Erinnerung gemeldet.
- Als gewollt gekennzeichnete Cronjobs ändern die Ampel und den Endpunkt `heartbeat`, nicht die E-Mail-Warnung.
- Kopien: Beim Speichern merkt sich der Shop die Domain des Hauptshops. Weicht sie ab, verschickt er nichts.
- Lehnt der Mailserver ab, folgen Versuche nach 15 Minuten, einer und je sechs Stunden.
- Die E-Mail nennt Namen der Cronjobs, nie Fehlertexte: Darin können personenbezogene Daten stehen.

`bin/console nuevo5:cron:check` prüft einmal, mit `--notify` samt Warnung. Rückgabe: 0 in Ordnung, 1 Probleme, 2 Prüfung nicht möglich.

## Cronjobs

| Aktion | Zeit | Aufgabe |
|---|---|---|
| `Shopware_CronJob_Nuevo5CronWatch` | alle 15 Minuten | Aufsicht und E-Mail-Warnung |
| `Shopware_CronJob_Nuevo5SystemChecks` | täglich 3:30 Uhr | alle Prüfungen außer `webOnly` und `live` |

Steht der Aufruf der Cronjobs, kann der erste nichts melden. Dafür gibt es den Konsolenbefehl und den Endpunkt `heartbeat`.
