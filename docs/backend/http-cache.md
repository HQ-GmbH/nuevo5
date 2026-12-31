# Seiten-Cache: was der Browser anzeigt und wie du ihn prüfst

Für Shopbetreiber und ihre Technik. Caches leeren und Produktivmodus: [`caches.md`](./caches.md). Mit [Varnish](../handbuch/varnish.md) vor dem Shop gilt dasselbe; Unterschiede nennt dessen Anleitung.

## Kurz

- Mit eingeschaltetem Seiten-Cache liegen Startseite, Kategorien, Landingpages, Artikel, Blog und Shopseiten fertig auf dem Server. Der erste Aufruf erzeugt die Seite, alle weiteren liefern sie aus.
- Der Browser zeigt trotzdem `Cache-Control: no-cache, private` an. Das heißt nicht „nicht gespeichert“, sondern „vor jeder Verwendung beim Shop nachfragen“.
- Ist die Seite unverändert, antwortet der Shop mit `304` und ohne Inhalt. Der Browser zeigt dann seine eigene Kopie.
- Ob die Seite aus dem Seiten-Cache kam, steht in der Kopfzeile `X-Nuevo5-Cache`.

## Warum „no-cache“ richtig ist

Dürfte der Browser eine Seite ungefragt wiederverwenden, sähe er nach einer Änderung noch den alten Preis oder einen alten Warenkorb. Der Shop kann die Kopie im Browser nicht zurückrufen, den eigenen Speicher auf dem Server schon.

- `private`: Ein Proxy oder CDN darf die Seite nicht für andere Besucher speichern.
- Es fehlt absichtlich `no-store`. So bleibt die Zurück-Taste schnell. Nur Konto, Kasse und Vorschauen tragen `no-store`.
- Beim Abmelden bittet der Shop den Browser, gespeicherte Seiten zu vergessen (`Clear-Site-Data`). Das wirkt nur mit https.
- Eine kurze Speicherzeit im Browser gibt es nicht als Einstellung: Sie spart nur die Nachfrage von einigen Millisekunden und brächte alle genannten Fehler zurück.

## Prüfen

**Im Browser:** Entwicklerwerkzeuge öffnen, „Netzwerk“, Seite zweimal aufrufen, oberste Zeile anklicken. „Cache deaktivieren“ darf nicht angekreuzt sein.

| `X-Nuevo5-Cache` | Bedeutung |
|---|---|
| `hit` | Seite kam aus dem Seiten-Cache |
| `miss` | Seite wurde neu erzeugt und gespeichert; der nächste Aufruf ist ein `hit` |
| `pass` | Seite wird für diesen Besucher nicht gespeichert, z. B. Suche, Konto, Kasse |
| fehlt | Seiten-Cache ist aus, oder ein vorgeschalteter Server entfernt die Kopfzeile |

Die Angabe gilt für die Seite selbst. Der kleine Warenkorb oben ist ein eigener Block. Er wird für Besucher mit Warenkorb und für angemeldete Kunden jedes Mal neu berechnet; die übrige Seite kommt weiter aus dem Cache.

**Auf der Kommandozeile:** zweimal ausführen, beim zweiten Mal muss `hit` erscheinen.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -s -o /dev/null -D - https://www.example.com/ | grep -iE '^(HTTP|cache-control|etag|x-nuevo5-cache)'

# Unveränderte Seite: 304 und 0 Bytes. Den Wert der Kopfzeile ETag einsetzen.
curl -s -o /dev/null -w '%{http_code} %{size_download}\n' -H 'If-None-Match: W/"…"' https://www.example.com/
```

Immer `miss` oder `pass`? Der Reihe nach prüfen: Ist der Produktivmodus an? Hat die Seitenart unter „Performance-Einstellungen“ eine Cachezeit? Verändert ein Plugin die Kopfzeilen oder hängt bei jedem Aufruf neue Parameter an die Adresse? Parameter von Werbenetzen wie `gclid` oder `utm_source` stören nicht (Liste: `httpcache` > `ignored_url_parameters` in `engine/Shopware/Configs/Default.php`; eine eigene Liste in `config.php` überschreibt die mitgelieferte Eintrag für Eintrag von vorn, übernimm deshalb immer die ganze Liste und ergänze deine Parameter am Ende). Die gespeicherte Seite ist mit und ohne diese Parameter dieselbe; Plugins, die Links aus den Parametern der Anfrage bauen, entfernen sie mit `Nuevo5\Components\HttpCache\PageParameters::withoutIgnored()`.

## Wann sich gespeicherte Seiten erneuern

Preis und Lieferbarkeit sind Teil der Seite, keine eigenen Blöcke (ESI). Dafür merkt sich der Cache zu jeder Seite, welche Artikel, Kategorien und Einkaufswelten darauf stehen. Voraussetzung ist die Grundeinstellung „Geänderte Seiten automatisch erneuern“.

Gemessen am 23. und 24.12.2026 (Demodaten, drei Prozessorkerne, Gast, mittlerer Wert je Aufruf): Eine gespeicherte Artikelseite kommt in 16 ms aus dem eingebauten Cache und in 2 ms aus Varnish. Mit einem Block für Preis und Bestand, der nie gespeichert wird, sind es 139 und 132 ms. Ein eigener Block lohnt sich nur, wenn ein Programm Preise oder Bestände direkt in die Datenbank schreibt; besser ist dann, die Nummern der Artikel nach dem Schreiben zu leeren.

| Änderung | Was erneuert wird |
|---|---|
| Artikel, Preis oder Bestand im Backend, über Schnittstellen oder Import | alle Seiten mit diesem Artikel, auch Artikelseiten, die ihn als Zubehör oder ähnlichen Artikel zeigen, und Slider |
| Mehrfachänderung | Seiten der Artikel, ab 101 Artikeln der ganze Cache; abschaltbar in den Grundeinstellungen unter „Mehrfachänderung“ |
| Bestellung | Seiten des Artikels, aber nur wenn man etwas sieht: ausverkauft, Mindestmenge nicht mehr lieferbar oder kürzere Mengenauswahl bei Abverkaufsartikeln |
| Artikel ist wieder lieferbar | Seiten des Artikels; wenn der Shop Abverkaufsartikel ohne Bestand ausblendet, auch seine Kategorien sowie Einkaufswelten und Artikelseiten, die ihn nennen |
| Bewertung oder Blogkommentar freigegeben, geändert oder gelöscht | Seiten des Artikels oder der Blogkategorie; ein Eintrag, der auf Freigabe wartet, erneuert nichts |
| Einkaufswelt gespeichert, ein- oder ausgeschaltet | die Einkaufswelt und die Seiten ihrer Kategorien |
| Erscheinungsdatum, befristete Einkaufswelt, Blogartikel mit Datum, Banner mit Zeitraum | Seite läuft genau zu diesem Zeitpunkt ab |
| Skript oder Programm schreibt direkt in die Datenbank | nichts. Danach den Cache leeren oder das Ereignis `Shopware_Plugins_HttpCache_InvalidateCacheId` auslösen |

Erneuert wird erst, wenn die Änderung endgültig gespeichert ist. Eine Seite, die während der Änderung erzeugt wurde, speichert der Cache nicht, weil sie noch den alten Stand enthalten kann. Vorgeschaltete Cache-Server bekommen jede Änderung ebenfalls. Eine Sortierung nach Bestand oder Verkäufen kann bis zum Ablauf der Cachezeit den alten Stand zeigen. Mit Suchserver kann eine gerade erneuerte Liste kurz den Stand vor der Aktualisierung des Suchindex enthalten.

## Wer welche Seite bekommt

Eigene Fassungen gibt es je Shop, Währung, Kundengruppe und Steuersatz. Bekommt ein Kunde im Backend eine andere Kundengruppe, während er angemeldet ist, sieht er die neuen Preise spätestens nach dem nächsten Anmelden.

## Für Plugins und Themes

- **Angezeigter Bestand:** Zeigt dein Theme die genaue Stückzahl, soll jede Bestellung die Seite erneuern. Setze dafür im Filter-Ereignis `Nuevo5_HttpCache_Stock_Change_Is_Visible` den Wert auf `true` (Argumente `number`, `articleId`, `previousStock`, `stock`).
- **Bestand ohne Modelle geändert:** Löse `product_stock_was_changed` aus, mit `number` und `quantity` (Menge, um die der Bestand sank, bei Zugang negativ) oder `previousStock`. Suchindex und Seiten-Cache folgen.
- **Nach dem Speichern:** `Nuevo5\Components\Dbal\Connection::runAfterCommit($connection, $callback)` führt etwas erst nach dem Ende der äußersten Transaktion aus. Wird die Transaktion verworfen, in der du es angemeldet hast, entfällt es, auch bei einer inneren.
- **Zufällige oder zeitabhängige Inhalte** in einer Seite ändern das `ETag` bei jedem Erzeugen, nicht bei jedem Aufruf. Persönliche Inhalte gehören in einen eigenen Block oder werden per JavaScript nachgeladen.
- **Inhalte für einen einzelnen Besucher:** Zeigt dein Plugin auf einer Seite oder in einem Block etwas, das vom Besucher abhängt, rufe `Nuevo5\Components\HttpCache\PersonalAnswer::mark($request)` auf, spätestens beim Ausgeben des Templates. Die Antwort wird dann nicht gespeichert.
