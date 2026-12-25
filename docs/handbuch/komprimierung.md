<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Komprimierte Übertragung: Brotli und gzip

Stand: 25.12.2026 · Für Hoster und Betreiber mit eigenem Server.

*English summary at the end.*

Browser laden HTML, CSS und JavaScript komprimiert, wenn der Webserver es anbietet. Das erledigt allein der Webserver; der Shop komprimiert nichts selbst. Die mitgelieferten Vorlagen nutzen Brotli, wenn das Modul dafür da ist, sonst gzip.

## Was es bringt

Gemessen am 25.12.2026 mit Apache 2.4.58 in der Grundeinstellung der Module, Theme „Responsive“ mit Demodaten, übertragene Bytes ohne Kopfzeilen:

| Datei | ohne | gzip | Brotli | Brotli gegen gzip |
|---|---|---|---|---|
| Startseite (HTML) | 47.816 | 9.400 | 8.683 | −8 % |
| Kategorie (HTML) | 50.433 | 9.915 | 9.188 | −7 % |
| CSS des Themes | 417.705 | 57.557 | 52.599 | −9 % |
| JavaScript des Themes | 520.254 | 134.384 | 127.588 | −5 % |

Der große Schritt ist die Komprimierung an sich. Brotli spart gegenüber gzip noch einmal wenig, kostet aber nur das Einschalten eines Moduls.

Höhere Stufen lohnen sich beim Ausliefern kaum. CSS und JavaScript des Themes zusammen, Dauer für einen einzelnen Abruf auf dem Server selbst (schnellster von drei):

| Brotli-Stufe | übertragen | Dauer |
|---|---|---|
| 5 (Vorgabe von Apache) | 180.187 Byte | 0,03 s |
| 9 | 171.984 Byte | 0,10 s |
| 11 (höchste) | 159.687 Byte | 2,1 s |

Stufe 11 ist nichts für die Auslieferung: Apache komprimiert bei jedem Abruf neu.

## Apache

**Nötige Module:** `mod_filter` und `mod_deflate` (gzip), dazu `mod_brotli` und `mod_setenvif` (Brotli). Unter Debian und Ubuntu:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
a2enmod filter deflate setenvif brotli
systemctl restart apache2
```

Mehr ist nicht zu tun: Die Regeln stehen in der mitgelieferten `.htaccess` zwischen `# BEGIN Shopware` und `# END Shopware` und kommen mit dem Updater auch in bestehende Shops. Hast du diese beiden Zeilen entfernt oder installierst du über git, übernimm den Block selbst aus `.htaccess.dist`.

| Module auf dem Server | Ergebnis |
|---|---|
| filter, deflate, brotli, setenvif | Brotli für Browser, die es annehmen, sonst gzip |
| filter, deflate | gzip |
| ohne filter, oder weder deflate noch brotli | unkomprimiert, ohne Fehler |

- **Komprimiert werden** HTML, Text, CSS, JavaScript, JSON, XML, RSS und Atom, Web-App-Manifeste, WebAssembly und SVG. Bilder, Videos, Archive, PDF und WOFF-Schriften sind schon komprimiert und bleiben unverändert.
- **Serverweites gzip:** Debian und Ubuntu schalten gzip für alle Websites ein. Diese Regel käme vor Brotli an die Reihe. Deshalb schaltet die `.htaccess` gzip für Anfragen ab, die Brotli annehmen (Variable `no-gzip`).
- **Weitere Dateiarten:** Die Liste in der `.htaccess` ersetzt eine serverweite Liste für gzip, wie schon bisher. Trage zusätzliche Arten unterhalb von `# END Shopware` ein, für beide Verfahren: `AddOutputFilterByType BROTLI_COMPRESS font/ttf` und `AddOutputFilterByType DEFLATE font/ttf`, jeweils in `<IfModule>` wie in der Vorlage.
- **Eigene Zeilen nur mit `DEFLATE`:** Ergänze sie um `BROTLI_COMPRESS`. Hat der Server `mod_brotli`, kommen Dateiarten, die nur dort stehen, sonst bei heutigen Browsern unkomprimiert an. Dasselbe gilt für Dateiarten, die nur ein serverweites `SetOutputFilter DEFLATE` komprimiert.
- **Nichts doppelt:** Hat eine Antwort schon eine `Content-Encoding`, lassen beide Module sie unverändert.
- **Stufe einstellen** geht nur in der Serverkonfiguration (`BrotliCompressionQuality`, `DeflateCompressionLevel`), nicht in der `.htaccess`.

## nginx

Die Vorlage [`nginx.conf.dist`](../../nginx.conf.dist) schaltet gzip für dieselben Dateiarten ein, setzt `Vary: Accept-Encoding` und komprimiert auch Anfragen, die über einen Proxy kommen (`gzip_proxied any`).

Brotli gehört nicht zu nginx, sondern kommt aus dem Zusatzmodul `ngx_brotli`. Die Zeilen dafür stehen auskommentiert in der Vorlage, weil nginx mit ihnen ohne das Modul nicht startet. **Brotli mit nginx haben wir nicht getestet.**

## Varnish

- **Seiten** speichert und liefert Varnish mit gzip, weil es die Blöcke (ESI) selbst einsetzt und dafür nur gzip lesen kann.
- **Dateien** (CSS, JavaScript, SVG) reicht [`varnish.vcl.dist`](../../varnish.vcl.dist) unverändert durch. Sie kommen mit Brotli an, wenn der Webserver dahinter Brotli kann (geprüft mit Varnish 7.1.1 und Apache 2.4.58).

Ein HTTPS-Server oder CDN davor kann selbst noch einmal anders komprimieren. Prüfe deshalb immer die öffentliche Adresse des Shops.

## Prüfen

**Im Backend:** *Einstellungen > Systemprüfung*, Eintrag „Komprimierte Übertragung“. Der Shop ruft eine eigene CSS- und eine eigene JavaScript-Datei über die Adresse des Hauptshops ab.

| Meldung | Bedeutung |
|---|---|
| in Ordnung | beide Dateien kommen mit Brotli an |
| Hinweis „ohne Brotli“ | komprimiert, aber nicht mit Brotli. Es besteht kein Handlungsbedarf |
| Warnung „unkomprimiert“ | mindestens eine der beiden Dateien kommt unkomprimiert an |
| konnte nicht geprüft werden | Passwortschutz, Weiterleitung, oder der Server erreicht seine eigene Adresse nicht |

Die Prüfung fragt vom Server aus. Führt die Adresse dort an einem CDN vorbei, gilt das Ergebnis nur für den Webserver. HTML-Seiten prüft sie nicht.

**Mit curl**, am besten von einem anderen Rechner:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
# Adresse einer CSS- oder JavaScript-Datei aus dem Quelltext der Startseite einsetzen, dazu die Startseite selbst prüfen
URL=https://www.example.com/

# Wie ein heutiger Browser. Erwartet: "content-encoding: br" (oder gzip) und "vary: Accept-Encoding"
curl -s -o /dev/null -D - -H 'Accept-Encoding: gzip, deflate, br' "$URL" | grep -iE '^(HTTP|content-encoding|vary)'

# Übertragene Bytes im Vergleich
for a in identity gzip br; do
  curl -s -o /dev/null -H "Accept-Encoding: $a" -w "$a %{size_download}\n" "$URL"
done
```

| Beobachtung | Ursache und Abhilfe |
|---|---|
| kein `content-encoding` | Module fehlen, `AllowOverride` ist aus, oder ein Server davor entpackt die Antwort |
| `gzip` statt `br` | `mod_brotli` oder `mod_setenvif` fehlt, die `.htaccess` ist älter, oder ein CDN komprimiert selbst |
| `vary` fehlt bei komprimierten Dateien | Ein Cache davor könnte die falsche Fassung ausliefern: `gzip_vary on` in nginx, sonst den Server davor prüfen |

## Wiederholte Besuche (`ETag`, `304`)

Apache hängt an das `ETag` einer komprimierten Seite `-br` oder `-gzip` an. Der Shop berücksichtigt das: Eine unveränderte Seite beantwortet er weiter mit `304` ohne Inhalt. CSS, JavaScript, Bilder und Schriften haben unter Apache kein `ETag`, sondern `Last-Modified`; auch dort kommt `304`. Geprüft für beide Verfahren.

## English summary

The web server compresses text files, the shop itself does not. The supplied [`.htaccess.dist`](../../.htaccess.dist) uses Brotli if Apache has `mod_brotli` (with `mod_filter` and `mod_setenvif`) and the browser accepts it, otherwise gzip (`mod_deflate`); without these modules files are sent uncompressed and nothing fails. Because Debian and Ubuntu enable gzip for all sites, which would run before Brotli, gzip is switched off for requests that accept Brotli. Own rules that name only `DEFLATE` for further types therefore need a second line with `BROTLI_COMPRESS`. The nginx template [`nginx.conf.dist`](../../nginx.conf.dist) uses gzip; the lines for the additional module `ngx_brotli` are commented out and have not been tested. Varnish delivers pages with gzip and passes files through, so they arrive with Brotli if the web server supports it. The system check "Compressed transfer" reports what arrives; to check from outside use the `curl` commands above. Sizes measured with the demo shop: theme CSS 417,705 bytes uncompressed, 57,557 with gzip, 52,599 with Brotli.
