# Modul „Caches, Performance, Sitemap“

Modulname `caches`. Endpunkte: [`../admin-api/caches.md`](../admin-api/caches.md). Ersetzt das Ext-JS-Modul `performance` (Tabs „Start“, „Cache“, „Einstellungen“) und den Menüpunkt „Shopcache leeren“. Läufe wie SEO-URLs, Suchindex und Aufwärmen: [`maintenance-runs.md`](./maintenance-runs.md). Was der Seiten-Cache tut, warum der Browser „no-cache“ zeigt und wie man ihn prüft: [`http-cache.md`](./http-cache.md).

## Caches leeren

Alle Module nutzen denselben Weg, keines leert selbst.

| Wo | Aufruf |
|---|---|
| Server | `Nuevo5\AdminApi\Cache\CacheCleaner::clear([CacheCleaner::CONFIG, CacheCleaner::HTTP])` |
| Oberfläche, mit Rückfrage und Meldung | `askToClearCaches(['theme'])` aus `admin-app/src/clearCaches.ts` |
| Andere Programme | `POST /admin-api/v1/caches/clear` |

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```ts
import { askToClearCaches } from '../../clearCaches';

// nach dem Aktivieren eines Plugins; true, wenn etwas geleert wurde
await askToClearCaches(['config', 'template', 'theme', 'http', 'proxy']);
```

- Rückfrage, Fortschritt und Ergebnis zeigt `components/ClearCaches.vue`, das `ShellLayout.vue` erst beim ersten Aufruf lädt. Es gibt immer nur eine Rückfrage.
- Es genügt eines der Rechte in `CacheCleaner::RIGHTS`, damit z. B. eine Rolle für Themes ohne das Recht `performance` auskommt. Neue Module ergänzen die Liste und `CLEAR_RIGHTS` in `clearCaches.ts`.
- `clear()` gibt `null` zurück, wenn eine andere Anfrage gerade leert (`ShopLock`, 10 Sekunden). Ein Fehler bei einem Cache hält die übrigen nicht auf.
- Die laufende Anfrage und Sitzungen bleiben bestehen: Sitzungen liegen in der Datenbank, der Container im Arbeitsspeicher der Anfrage.
- `theme` löscht nicht den ganzen Ordner. `ThemeFiles` vergibt neue Dateinamen und behält die bisher verwendeten Dateien bis zum nächsten Leeren. So verlieren Seiten, die Besucher gerade offen haben, nicht ihr Aussehen, und Browser laden keine alte Datei aus dem eigenen Cache.
- Einträge des allgemeinen Caches nach Schlagwort entfernt nur `TaggedCache::clean()`: APCu, der übliche Speicher auf Servern mit dieser Erweiterung, kennt keine Schlagwörter. `Zend_Cache_Core::clean()` wirkt dort nur mit den Schlagwörtern für Einstellungen, Plugins und Metadaten (`CONFIG`, `PLUGIN`, `MODELS` in `CacheManager`), weil `GeneralCache` dann die Marke im Cache-Verzeichnis erneuert. Bei anderen Schlagwörtern bleiben die alten Einträge bis zu einer Stunde bestehen.
- `http` leert auch die eingetragenen Cache-Server (`Nuevo5\Components\HttpCache\CacheServers`, [Varnish](../handbuch/varnish.md)). Antwortet einer nicht, steht `http` in `failed`. Höchstens 3 Sekunden je Aufruf; danach fragt derselbe Vorgang den Server 30 Sekunden lang nicht und leert ihn dann ganz, weil er Änderungen verpasst hat.
- Für einzelne Artikel oder Kategorien ist `ContentRefresh` da; dafür leert niemand den ganzen Cache.

Tastenkürzel: Strg+Alt+X wie im klassischen Backend. AltGr zählt nicht, weil es Zeichen erzeugt; bei offenem Dialog ist das Kürzel aus.

## Einstellungen

`PerformanceFields` beschreibt die Felder, die im klassischen Modul über mehrere Formulare verteilt sind, `PerformanceSettings` liest und schreibt sie über dieselben Dienste wie das Modul [`settings`](./settings.md).

- Ein Feld ändert nur den Wert des gewählten Shops. Das klassische Modul schreibt immer alle Felder; hier werden nur geänderte gesendet, und andere Shops behalten ihre Werte.
- `routerlastupdate`, der Stand der SEO-URLs, ist nicht mehr von Hand änderbar. Zum Zurücksetzen dient der Cache `router`.
- Die Regeln des HTTP-Caches sind Tabellen statt Textfelder. Zeilen, die nicht passen, bleiben sichtbar und müssen berichtigt werden, wenn die Liste geändert wird.
- „Performance“ und „Sitemap“ stehen über `PerformanceSettingsPages` auch in der Suche der Einstellungen.

## Sitemap

- `SitemapEntries` nutzt den `ConfigHandler` der Sitemap. Einträge aus Plugins werden angezeigt, aber nicht in die Datenbank kopiert (`locked`).
- Ein Ausschluss ohne ID schließt alle Seiten der Art aus. Die Oberfläche fragt deshalb ausdrücklich „Nur ausgewählte“ oder „Alle“.
- Das klassische Modul speichert je Datensatz eine Zeile. `SitemapEntries` fasst sie je Art und Shop zusammen, damit auch lange Listen bearbeitbar bleiben.
- `priority` ist seit Migration 3205 eine Dezimalzahl von 0,0 bis 1,0.

## Vergleich mit dem klassischen Modul

| Klassisch | Neu |
|---|---|
| Shopcache leeren, Strg+Alt+X | Kopfzeile, überall |
| Caches einzeln leeren, Übersicht | Seite „Caches und Performance“ |
| Produktiv- und Entwicklungsmodus | ebenda, mit Rückfrage |
| Prüfungen (PHP, OPcache, APCu) | ebenda, mit Hinweis, was zu tun ist |
| Einstellungen je Bereich | Seite „Performance-Einstellungen“, je Shop |
| Sitemap: eigene Adressen, Ausschlüsse | Seite „Sitemap“ |
| SEO-URLs, Suchindex, Topseller, Empfehlungen neu aufbauen, Kategoriebaum reparieren, HTTP- und Theme-Cache aufwärmen, Sitemap erzeugen | Seite „Wartungsläufe“, siehe [`maintenance-runs.md`](./maintenance-runs.md) |
