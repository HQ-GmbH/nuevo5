<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Varnish vor dem Shop

Stand: 23.12.2026 · Für Betreiber mit eigenem Server (Root-Zugriff). Die Konfiguration liegt als [`varnish.vcl.dist`](../../varnish.vcl.dist) im Hauptverzeichnis. Getestet mit Varnish 7.1.1; mit 6.0 LTS nicht ausgeführt.

*English summary at the end.*

## Inhalt

1. [Wann es sich lohnt](#1-wann-es-sich-lohnt)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Einrichten](#3-einrichten)
4. [Prüfen](#4-prüfen)
5. [Leeren](#5-leeren)
6. [Wenn der Shop ausfällt](#6-wenn-der-shop-ausfällt)
7. [Fehlersuche](#7-fehlersuche)
8. [Grenzen](#8-grenzen)
9. [Regeln im Einzelnen](#9-regeln-im-einzelnen)

## 1. Wann es sich lohnt

Varnish liefert fertige Seiten aus dem Arbeitsspeicher, ohne PHP zu starten. Der eingebaute Cache des Shops liefert dieselben Seiten, startet dafür aber jedes Mal PHP. Für die meisten Shops reicht der eingebaute Cache.

Varnish lohnt sich, wenn

- viele Besucher gleichzeitig kommen, die nur stöbern (Werbung, Newsletter, Fernsehen), oder
- der Shop bei einer Störung von PHP oder Datenbank bereits gespeicherte Seiten weiter zeigen soll.

Er bringt wenig, wenn der Warenkorb, das Kundenkonto oder die Suche langsam sind: Diese Teile kommen immer aus dem Shop.

Messung vom 23.12.2026:

| Seite, Besucher ohne Warenkorb | ohne Cache | eingebauter Cache | Varnish |
|---|---|---|---|
| Startseite, Anfragen/s | 20 | 222 | 2.728 – 3.143 |
| Kategorie, Anfragen/s | 11 | 192 | 2.478 – 2.568 |
| Artikel, Anfragen/s | 15 | 185 | 2.273 – 2.548 |
| Startseite, erstes Byte (Median) | 145 ms | 13,7 ms | 0,3 ms |
| Kategorie, erstes Byte (Median) | 253 ms | 15,6 ms | 0,3 ms |
| Artikel, erstes Byte (Median) | 201 ms | 17,1 ms | 0,3 ms |

| Besucher mit einem Artikel im Warenkorb | ohne Cache | eingebauter Cache | Varnish |
|---|---|---|---|
| Startseite, erstes Byte / ganze Seite (Median) | 137 / 137 ms | 102 / 102 ms | 0,5 / 90 – 92 ms |
| Kategorie, erstes Byte / ganze Seite (Median) | 245 / 245 ms | 101 / 101 ms | 0,5 / 95 – 98 ms |
| Artikel, erstes Byte / ganze Seite (Median) | 189 / 189 ms | 100 / 100 ms | 0,5 / 91 – 92 ms |

Mit Warenkorb ist die Seite mit Varnish also kaum früher vollständig als mit dem eingebauten Cache, weil der Shop den Block mit dem Warenkorb für jeden Besucher neu erzeugt. Nur der Anfang der Seite kommt sofort.

Bedingungen: ein Server mit Intel Xeon Silver 4210R, auf dem gleichzeitig andere Programme liefen (Last 8 bis 16 bei 16 Kernen), PHP 8.3 mit 6 Prozessen, Apache, Demodaten, Abruf vom selben Server ohne HTTPS. Durchsatz mit `ab`, drei Anfragen gleichzeitig, 150 (ohne Cache), 1.200 (eingebaut) und 15.000 Anfragen (Varnish, zwei Durchgänge); Antwortzeit aus je 40 Einzelabrufen. Die Zahlen für Varnish entstanden vor der Ergänzung von `ETag` und `304`. Ein Vergleich danach, bei höherer Last des Servers, ergab mit und ohne diesen Teil ähnliche Werte (1.470 – 2.230 und 1.440 – 2.330 Anfragen/s). Es sind kurze Läufe zum Vergleich der drei Betriebsarten, keine Zusage für andere Server.

## 2. Voraussetzungen

- Varnish 7 auf dem Server des Shops oder in demselben internen Netz. Zusätzliche Module (vmods) sind nicht nötig.
- Ein Webserver davor, der HTTPS beendet (nginx, Apache, HAProxy). Varnish selbst spricht kein HTTPS.
- Der Webserver des Shops auf einem internen Port, z. B. 8080. Dieser Port und der von Varnish dürfen von außen **nicht** erreichbar sein.
- Arbeitsspeicher: 256 MB für kleine, 1 GB und mehr für große Shops.

```text
Besucher ── HTTPS ──> nginx :443 ── HTTP ──> Varnish 127.0.0.1:6081 ── HTTP ──> Shop 127.0.0.1:8080
```

## 3. Einrichten

Probiere die Schritte zuerst in einer Testkopie aus. Die Reihenfolge ist so gewählt, dass der Shop durchgehend erreichbar bleibt.

**1. Webserver des Shops** auf den internen Port legen, z. B. `127.0.0.1:8080`.

**2. Konfiguration übernehmen und anpassen.** Kopiere `varnish.vcl.dist` nach `/etc/varnish/nuevo5.vcl`. Alle Stellen zum Anpassen sind mit `ADJUST` markiert:

- `backend default`: Adresse und Port des Webservers; in `.probe` hinter `Host:` der Name des Shops.
- `purgers`: Adressen aller Server, auf denen der Shop läuft. Nur sie dürfen Seiten leeren.
- `https_proxies`: Adresse des Webservers, der HTTPS beendet.

Prüfe die Datei mit `varnishd -C -f /etc/varnish/nuevo5.vcl > /dev/null`.

**3. Varnish starten**, zum Beispiel mit:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
varnishd -a 127.0.0.1:6081 -T 127.0.0.1:6082 -f /etc/varnish/nuevo5.vcl \
  -s malloc,1g -s Transient=malloc,256m \
  -p feature=+esi_disable_xml_check \
  -p http_resp_hdr_len=32k -p http_resp_size=64k
```

- `esi_disable_xml_check`: Ohne diese Angabe setzt Varnish in Blöcken, die mit Text statt mit `<` beginnen, keine weiteren Blöcke ein. Die mitgelieferten Themes brauchen das nicht, eigene Themes und Plugins vielleicht.
- `http_resp_hdr_len`, `http_resp_size`: Der Shop nennt je Seite die Nummern aller gezeigten Artikel in einem Header. Bei sehr langen Seiten kann er größer als die üblichen 8 kB sein.
- `Transient`: begrenzt den Speicher für Antworten, die nicht gespeichert werden.

**4. HTTPS-Server davor einrichten.** Beispiel für nginx im `server`-Block für Port 443:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```nginx
location / {
    proxy_pass http://127.0.0.1:6081;
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto https;
    proxy_read_timeout 600s;
    client_max_body_size 100m;
}
```

Schalte noch keine Besucher auf Varnish um.

**5. `config.php` des Shops ergänzen:**

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
// Zwei Caches hintereinander funktionieren nicht: Der eingebaute muss aus sein
'httpcache' => ['enabled' => false],
// Adressen von Varnish und dem HTTPS-Server, wie der Shop sie sieht
'trustedproxies' => ['127.0.0.1'],
```

Ohne `trustedproxies` erkennt der Shop HTTPS nicht. Die Folge sind Links mit `http://`, und als Adresse aller Besucher gilt die von Varnish.

Der Shop liest von diesen Adressen nur `X-Forwarded-For`, `-Host`, `-Proto` und `-Port`. Für die Einrichtung hier reicht das, `trustedheaderset` bleibt weg. Sendet ein anderer Proxy vor dem Shop nur `Forwarded`, gehört dazu `'trustedheaderset' => \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED`.

**6. Im Backend** unter *Einstellungen > System > Performance*:

- Produktivmodus einschalten (Plugin „HttpCache“). Ohne ihn erlaubt der Shop kein Speichern.
- „Adresse eines vorgeschalteten Cache-Servers“: die Adresse von Varnish selbst, z. B. `http://127.0.0.1:6081`, **nicht** die öffentliche Adresse des Shops. Mehrere Adressen trennst Du mit Komma.
- Danach alle Caches leeren.

**7. Prüfen** (Abschnitt 4), dann die Besucher auf Varnish umschalten.

## 4. Prüfen

- **Systemprüfung:** Der Eintrag „Cache-Server vor dem Shop“ zeigt, ob jede eingetragene Adresse antwortet, ob sie das Leeren erlaubt und ob der eingebaute Cache noch eingeschaltet ist.
- **Von Hand auf dem Server:** Der zweite Aufruf muss `X-Nuevo5-Cache: hit` zeigen, wie beim eingebauten Cache (Bedeutung: [`http-cache.md`](../backend/http-cache.md)).

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -s -o /dev/null -D - -H 'Host: shop.example' -H 'X-Forwarded-Proto: https' http://127.0.0.1:6081/ | grep -i x-nuevo5-cache
```

- **Skript für Testshops:** [`build/varnish/check.py`](../../build/varnish/README.md) prüft Treffer, Warenkorb, Anmeldung, Kundengruppe, Währung, Sprache, Formulare und das Leeren nach dem Speichern. Es ist nur für Testshops gedacht und nicht Teil des Release-Archivs.

## 5. Leeren

| Was | Wie |
|---|---|
| Geänderte Artikel, Kategorien, Einkaufswelten, Blogbeiträge, Formulare | von selbst beim Speichern, wenn „Geänderte Seiten automatisch erneuern“ eingeschaltet ist |
| Alles | *Caches leeren* im Backend, `DELETE /api/caches/http` oder `php bin/console sw:cache:clear` |
| Alles, wenn der Shop nicht läuft | `curl -X BAN http://127.0.0.1:6081/` auf dem Server des Shops |
| Eine Adresse | `curl -X PURGE -H 'Host: shop.example' 'http://127.0.0.1:6081/pfad/'` |

- Leere nach jedem Update des Shops und nach dem Kompilieren eines Themes alles.
- Antwortet ein Cache-Server nicht, wird trotzdem gespeichert. Das dauert höchstens 3 Sekunden länger, weil der Shop alle Server gleichzeitig fragt. Innerhalb eines Vorgangs, z. B. eines Imports, versucht er es erst nach 30 Sekunden wieder und leert dann alles. Der Fehler steht im Log und in der Systemprüfung. **Leere danach einmal alles**, sobald der Server wieder läuft; bis dahin kann er alte Seiten zeigen, höchstens so lange wie die eingestellte Speicherzeit.
- Vollständiges Leeren gilt für alles in diesem Varnish. Teilen sich mehrere Shop-Installationen einen Varnish, passe die mit `ADJUST` markierte Stelle in `shop_clear_pages` an.

## 6. Wenn der Shop ausfällt

- Läuft die Zeit einer Seite ab, bekommt der nächste Besucher noch bis zu 10 Sekunden die alte, während Varnish im Hintergrund die neue holt.
- Antwortet der Webserver nicht oder mit einem Fehler ab 500, liefert Varnish gespeicherte Seiten bis zu 6 Stunden nach Ablauf weiter. Seiten, die es nicht gespeichert hat, sowie Warenkorb, Kasse und Konto zeigen einen Fehler.
- Ein einzelner Block mit Fehler bleibt leer, die übrige Seite erscheint.
- Nach einer Störung dauert es etwa 15 Sekunden, bis Varnish den Shop wieder als erreichbar ansieht.
- **Wartungsmodus:** Er antwortet mit 503, deshalb zeigt Varnish gespeicherte Seiten weiter. Leere vorher alles, wenn auch sie verschwinden sollen.

## 7. Fehlersuche

| Beobachtung | Ursache und Abhilfe |
|---|---|
| Immer `X-Nuevo5-Cache: miss` oder `pass` | Produktivmodus aus, eingebauter Cache noch an oder Caches nach der Umstellung nicht geleert |
| Kein Header `X-Nuevo5-Cache` | Der Aufruf geht an Varnish vorbei, oder ein Server davor entfernt den Header |
| Nie `304` | Besucher mit Anmeldung, Warenkorb, Merkzettel oder Vergleich bekommen immer die ganze Seite (Abschnitt 8). Sonst entfernt oder ändert ein Server davor den Header `ETag` |
| Überall Fehler 503 „Der Shop ist gleich wieder da“ | `varnishadm backend.list`: Steht dort `sick`, stimmen Adresse, Port oder der Name in `.probe` nicht. Die Prüfung erwartet Status 200; eine Weiterleitung auf HTTPS genügt nicht |
| Links mit `http://` | `X-Forwarded-Proto` fehlt, die Adresse fehlt in `https_proxies` oder in `trustedproxies` |
| Endlose Weiterleitung | Der Webserver des Shops leitet selbst auf HTTPS weiter, obwohl er hinter Varnish nur HTTP sieht: Regel dort entfernen und nur im HTTPS-Server davor behalten |
| Systemprüfung: „lehnt das Leeren ab“ | Adresse des Shop-Servers fehlt in `purgers`, oder es ist die öffentliche Adresse eingetragen. Anfragen, die über einen anderen Proxy kommen, werden immer abgelehnt |
| Systemprüfung: unerwartete Antwort | Unter der Adresse läuft etwas anderes, z. B. der Webserver des Shops |
| Neue Artikel oder Preise erscheinen nicht | „Geänderte Seiten automatisch erneuern“ ausgeschaltet oder Änderung direkt in der Datenbank: alles leeren |
| Einzelne Seiten mit Fehler 503, sonst alles in Ordnung | `varnishlog -g request -q "RespStatus == 503"`; bei sehr langen Listen sind `http_resp_hdr_len` und `http_resp_size` zu klein |
| Ein Block zeigt `<esi:include …>` im Quelltext | `esi_disable_xml_check` fehlt (Abschnitt 3) |

## 8. Grenzen

- **Varnish 6.0 LTS ist nicht getestet.** Für `304` braucht die Datei `return (error(…))` in `vcl_backend_fetch`, das 6.0 nicht kennt; dort müsste dieser Teil entfallen.
- Aus Plugins, die `httpcache` erweitern oder eigene Cookies für den Cache nutzen, folgt eine Anpassung: `cache_cookies` und `ignored_url_parameters` aus der `config.php` wirken nur im eingebauten Cache. Trage Änderungen auch in der VCL ein. Die Vorgabewerte beider Dateien vergleicht ein Test.
- Zeigt ein Plugin auf einer Seite etwas, das vom Besucher abhängt, meldet es das mit `Nuevo5\Components\HttpCache\PersonalAnswer::mark($this->Request())`, spätestens beim Ausgeben des Templates. Die Seite wird dann nicht gespeichert, weder von Varnish noch vom eingebauten Cache. Besser ist ein eigener Block (ESI), damit die übrige Seite gespeichert bleibt.
- Ein eigener Pfad für das neue Backend oder die Admin-API muss in `vcl_recv` stehen, ebenso ein Unterordner mit mehr als einer Ebene.
- **Änderung, während eine Seite entsteht:** Der Shop merkt sich, wann er welche Nummern geleert hat. Hat sich etwas geändert, seit er mit der Seite begonnen hat, erlaubt er das Speichern nicht. Es bleibt eine Lücke von wenigen Millisekunden zwischen dieser Prüfung und dem Eintreffen der Antwort bei Varnish. Bei mehreren Webservern kennt jeder nur die eigenen Änderungen; eine Seite, die ein anderer Server gerade erzeugt, kann dann bis zum Ablauf den alten Stand enthalten.
- **`304` bei Wiederbesuch** gibt es für Besucher, die auf der Seite nichts Eigenes haben. Angemeldete Kunden und Besucher mit Warenkorb, Merkzettel oder Vergleich bekommen immer die ganze Seite, weil der Shop ihre Blöcke bei jedem Aufruf neu erzeugt und Varnish den fertigen Inhalt vor dem Senden nicht kennt. Der eingebaute Cache kann `304` auch ihnen schicken. Nach jedem Leeren, auch eines einzelnen Artikels, und spätestens nach 5 Minuten überträgt Varnish jede Seite einmal neu. Ein Block eines Plugins, der auch ohne solche Merkmale bei jedem Aufruf anders ist, kann für wiederkehrende Besucher deshalb bis zu 5 Minuten alt sein. Hilfe: den Block per JavaScript nachladen oder die Zeit in `shop_new_revision` verkürzen.
- `GET` mit einem Inhalt (Body) lehnt Varnish für Seiten des Shops mit 400 ab. Browser senden so etwas nicht; Schnittstellen und Backends sind nicht betroffen.
- Dateien (Bilder, CSS, JavaScript) reicht Varnish nur durch. Der HTTPS-Server kann sie direkt ausliefern.
- Seiten komprimiert Varnish mit gzip. Dateien reicht es durch; sie kommen mit Brotli an, wenn der Webserver dahinter es kann ([`komprimierung.md`](./komprimierung.md)).
- HTTP/2 zum Besucher übernimmt der HTTPS-Server.

## 9. Regeln im Einzelnen

Für Betreiber, die die Konfiguration ändern, und für Entwickler. Ein Vergleich von 13 Seiten in 7 Situationen (Gast, Warenkorb, Endkunde, Händler, zweite Währung, Merkzettel, Vergleich; 91 Seiten) ergab mit beiden Caches denselben Inhalt. Nicht verglichen wurden Skriptblöcke und `rel="nofollow"`: Ohne eingebauten Cache fragt der Cookie-Hinweis seinen Zustand mit einem eigenen Aufruf ab, und der Testshop lief auf einem Port.

| Thema | Regel des Shops (Quelle) | in Varnish |
|---|---|---|
| Schlüssel der Seite | Adresse mit Protokoll und Host, Parameter sortiert, ohne `ignored_url_parameters`; dazu die Cookies `shop`, `currency`, `x-cache-context-hash` (`Store::generateCacheKey`) | gleich, `shop_cache_key` |
| Kundengruppe, Steuern | Cookie `x-cache-context-hash`; ohne Anmeldung nur gesetzt, wenn eigene Steuerregeln gelten (`CacheControl::setContextCacheKey`) | Teil des Schlüssels |
| Inhalt nur für einen Besucher | Seite oder Block wird nicht gespeichert (`CacheControl::isForThisVisitorOnly`, `PersonalAnswer`) | wirkt über `Cache-Control` |
| Änderung, während die Seite entsteht | wird nicht gespeichert (`PurgeTimes`; eingebauter Cache: `AppCache::store`, Varnish: `onDispatchLoopShutdown` im Plugin „HttpCache“) | wirkt über `Cache-Control` |
| Warenkorb, Merkzettel, Vergleich | Die Seite nennt Merker in `x-shopware-allow-nocache`, der Besucher trägt sie im Cookie `nocache`. Bei Übereinstimmung weder speichern noch aus dem Cache liefern (`AppCache::containsNoCacheTag`) | `vcl_hit`; für andere Besucher bleibt die Seite gespeichert |
| Vergleich der Merker | ganze Merker, `checkout-1` ist nicht `checkout-10` | gleich |
| Wiedererkannter Kunde | Cookie `slt` zählt wie der Merker `slt` (`AppCache::checkSltCookie`) | `vcl_recv` |
| Was gespeichert wird | `Cache-Control` mit `public` oder `s-maxage`, Status 200, 203, 300, 301, 302, 404, 410; Dauer laut Shop | `vcl_backend_response` |
| Cookies gespeicherter Seiten | werden entfernt (`Store`) | werden entfernt |
| Blöcke (ESI) | nur mit `Surrogate-Capability`; jeder Block hat eigene Dauer, Merker und Nummern | `do_esi`, auch verschachtelt |
| Nie aus dem Cache | `/backend`, `/widgets/index/refreshStatistic`, `/captcha`, alles außer GET und HEAD (`AppCache::handle`) | zusätzlich `/admin`, `/admin-api`, `/api`, `/recovery`, Konto, Kasse, Merkzettel, Newsletter, Token, Vorschauen und Basic Auth. Auch diese Seiten erlaubt der Shop nie zu speichern. Eine Kategorie, deren Adresse so aussieht (z. B. `/service/api/`), kommt deshalb jedes Mal aus dem Shop |
| Leeren | `BAN` mit `x-shopware-invalidates` entfernt alle Seiten mit dieser Nummer in `x-shopware-cache-id`, ohne den Header alles; `PURGE` eine Adresse (`AppCache::invalidate`) | gleich, nur für `purgers` und nur ohne Proxy dazwischen |
| Nummern | Artikel `a`, Kategorie `c`, Einkaufswelt `e`, Shopseite `s`, Formular `f`, Product Stream `ps`, fehlende Seite `nf` (`CacheIdCollector`) | unverändert |
| Browser | speichert keine Seiten: `no-cache, private`, Kundenkonto `no-store` (`AppCache::handle`) | gleich |
| `ETag` und `304` | Prüfsumme der fertigen Seite samt Blöcken, für alle Besucher (`AppCache::answerRepeatedVisit`) | **anders:** Nummer der gespeicherten Seite und der letzten Änderung, nur für Besucher ohne eigene Blöcke (`shop_entity_tag`) |
| `X-Nuevo5-Cache` | `hit`, `miss`, `pass` (`AppCache::getCacheState`) | gleich, nur für Seiten des Shops |
| Werbeparameter | nicht Teil des Schlüssels; auch Links und Sprachangaben (hreflang) der gespeicherten Seite hängen nicht davon ab (`PageParameters`) | gleich |
| Vorladen von CSS und JavaScript | `Link` nur ohne Sitzungscookie (`filterHttp2ServerPushHeader`) | gleich |
| Nach einem Formular (POST) auf derselben Adresse | Seite gilt als veraltet (Symfony `HttpCache`) | **anders:** Seite bleibt gespeichert, der Shop leert gezielt über Nummern |
| Interne Header | `x-shopware-*` werden entfernt | ebenso `Surrogate-*`, `X-Varnish`, `Via`, `Age` |
| Weiterleitungs-Header von außen | `X-Forwarded-*` gilt nur von `trustedproxies` | `X-Forwarded-Host`, `-Port`, `-Prefix` und `Forwarded` werden immer entfernt, auch für jeden Block |

## English summary

[`varnish.vcl.dist`](../../varnish.vcl.dist) is a configuration for Varnish 7 in front of the shop (tested with 7.1.1, not run with 6.0 LTS). It delivers the same pages as the built-in cache without starting PHP. Copy the file, adjust everything marked `ADJUST`, switch off the built-in cache (`'httpcache' => ['enabled' => false]`), set `trustedproxies` (the shop then reads `X-Forwarded-For`, `-Host`, `-Proto` and `-Port`; `trustedheaderset` is needed only for a proxy that sends other headers), switch on the production mode and enter the address of Varnish itself in the performance settings. The system check reports a cache server that cannot be reached or refuses to clear pages. Visitors who only browse benefit most; for visitors with items in the basket the complete page is hardly faster, because the basket always comes from the shop. If the shop fails, stored pages are shown for up to 6 hours after they have expired.
