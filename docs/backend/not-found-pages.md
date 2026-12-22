# Nicht gefundene Seiten

Modul `not-found-pages` des neuen Backends. Endpunkte: [`../admin-api/not-found-pages.md`](../admin-api/not-found-pages.md). Seite: `/not-found-pages`, erreichbar über die Systemprüfung, Reiter „Shopdaten“. Das klassische Backend hat dafür nichts.

## Aufbau

| Klasse in `Nuevo5\AdminApi\NotFound` | Aufgabe |
|---|---|
| `NotFoundSubscriber` | erkennt nicht gefundene Seiten am Ende der Anfrage; Cronjob zum Aufräumen |
| `NotFoundAddress` | entfernt personenbezogene Angaben, verwirft Unbrauchbares; ohne Datenbank testbar |
| `NotFoundLog` | schreibt in `s_nuevo5_not_found`, Obergrenzen |
| `NotFoundSettings` | `nuevo5NotFoundLog` (ab Werk aus), `nuevo5NotFoundRetentionDays` (30) |
| `NotFoundRedirects` | Weiterleitungen in `s_core_rewrite_urls` |

Migration 3218 legt Tabelle, Einstellungen und den Cronjob `Shopware_CronJob_Nuevo5NotFoundCleanup` (täglich 4:10 Uhr) an.

## Was gespeichert wird

Shop, Adresse, Anzahl, erster und letzter Zeitpunkt, Seite mit dem Link. Nie IP-Adresse, Browser, Sitzung oder Kunde.

- Parameter: nur `sViewport`, `sAction`, `sArticle`, `sCategory`, `sSupplier` und `sCustom` mit Werten in der erwarteten Form. Alles andere entfällt, auch bei der Herkunftsseite (dort alle Parameter).
- Pfad: E-Mail-Adressen, IP-Adressen, Telefonnummern, lange Schlüssel und Werte hinter Wörtern wie `token` oder `search` werden zu `***`. Von Kundenkonto, Kasse, Suche u. Ä. bleibt nur der Name der Seite.
- Ein Name in einer Adresse (`/max-mustermann`) ist nicht erkennbar. Die Seite weist darauf hin.
- Fremde Herkunftsseiten nur mit Name des Servers, nicht mit IP-Adresse. Die Oberfläche zeigt sie als Text, nicht als Link, weil jeder sie frei erfinden kann.

## Obergrenzen

- höchstens 5.000 Einträge, 30 neue je Minute, eine Zählung je Adresse alle 10 Sekunden, eine Schreibanfrage je Aufruf
- Adressen bis 255 Zeichen. Typische Anfragen von Suchprogrammen für Schwachstellen und Adressen mit Endungen wie `.php` werden nicht gespeichert.
- Das Aufräumen löscht Einträge nach der Frist und, bei mehr als 4.000, die am seltensten aufgerufenen. Einträge mit Weiterleitung bleiben.

Die Zahlen sind Mindestwerte: Seiten aus dem HTTP-Cache erreichen PHP nicht. Erfasst werden nur Antworten mit Status 404 oder 410. Wer in den Grundeinstellungen einen anderen Status für nicht gefundene Seiten wählt, bekommt keine Einträge. Bilder und andere Dateien liefert der Webserver aus; sie fehlen ebenfalls.

## Weiterleitungen

Der Kern bewahrt frühere SEO-URLs als Zeilen mit `main = 0` auf und leitet sie mit 301 auf die aktuelle Adresse des Datensatzes. Eine Weiterleitung ist eine solche Zeile, deshalb bleibt sie richtig, wenn sich die Adresse des Ziels ändert. Freie Ziele, etwa andere Domains, gibt es bewusst nicht.

- Das Ziel muss eingeschaltet sein und braucht eine SEO-URL im selben Shop.
- Adressen vorhandener Datensätze sind geschützt, auch frühere und auch wenn der Datensatz nur inaktiv ist. Adressen gelöschter Artikel, Kategorien, Hersteller, Shopseiten, Blogartikel, Einkaufswelten und Formulare sind frei.
- Frühere Adressen wirken im Kern auch in anderen Shops, solange dort nichts Eigenes unter der Adresse liegt.
- Bekommt ein Datensatz später genau diese Adresse, gewinnt er. Die Liste zeigt die Weiterleitung dann als nicht mehr wirksam.
- Die Seite „nicht gefunden“ im HTTP-Cache trägt eine Kennung und wird beim Anlegen entfernt, wenn der Shop den Cache automatisch leert. Sonst wirkt die Weiterleitung nach Ablauf des Caches.
