# Modul „Wartungsläufe“

Modulname `maintenance-runs`. Endpunkte: [`../admin-api/maintenance-runs.md`](../admin-api/maintenance-runs.md). Ersetzt die Handläufe des Ext-JS-Moduls `performance`: SEO-URLs, Sitemap, Suchindex, Topseller, Empfehlungen, Kategoriereparatur, HTTP- und Theme-Warmup. Caches leeren und Einstellungen: [`caches.md`](./caches.md).

## Aufbau

| Klasse (`Nuevo5\AdminApi\Maintenance`) | Aufgabe |
|---|---|
| `MaintenanceKind` | Arten, Rechte, Name der Sperre |
| `MaintenanceRuns` | Läufe anlegen, anhalten, abbrechen; Fortschritt in `s_nuevo5_maintenance_runs`; Anschluss an [`background-runs.md`](./background-runs.md) |
| `MaintenanceTask` | Arbeit einer Art: Abschnitte und ein Schritt je Aufruf |
| `CategoryCheck` | Prüfung vor der Reparatur, ändert nichts |
| `PageRequests` | Aufrufe der eigenen Seiten |
| `MaintenanceStatus` | letzte Berechnung je Art |

Der Suchindex behält seinen eigenen Lauf, siehe [`search-settings.md`](./search-settings.md); die Seite startet und zeigt ihn nur.

- Je Art gibt es einen offenen Lauf und eine Sperre (`ShopLock`). Der passende Cronjob nimmt dieselbe Sperre: Er lässt seine Runde aus, solange ein Lauf arbeitet, und umgekehrt wartet der Lauf.
- Der Plan entsteht im ersten Schritt. Danach merkt sich der Lauf Abschnitt und Position und setzt nach einem Abbruch dort fort. Ein Schritt muss deshalb wiederholbar sein.
- Beendete Läufe werden nach 30 Tagen gelöscht, sobald ein neuer entsteht.

- Wird ein Lauf abgebrochen, der schon gearbeitet hat, ruft `MaintenanceRuns` bei Aufgaben mit `MaintenanceCleanup` `cleanUp()` auf: Theme-Warmup und Kategoriereparatur leeren dann den HTTP-Cache, den sonst ihr letzter Abschnitt leert.

## Neue Art ergänzen

1. Konstante in `MaintenanceKind` (`ALL`, bei Bedarf `PER_SHOP` und `rights()`).
2. Klasse mit `MaintenanceTask`, Dienst mit dem Tag `nuevo5.maintenance_task`.
3. `GROUPS`, Texte und Typ in `admin-app/src/features/maintenance-runs/`, Art im OpenAPI-Teil.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
public function stages(MaintenanceJob $job): array
{
    return [new MaintenanceStage('article', $this->count())];
}

public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
{
    $ids = $this->idsAfter($position, 100);
    $this->calculate($ids);

    return $ids === [] ? new MaintenanceStep($position, 0, true) : new MaintenanceStep(max($ids), count($ids), false);
}
```

Hängt der Umfang der folgenden Abschnitte vom Ergebnis eines Abschnitts ab, gibt dessen letzter `MaintenanceStep` sie als `following` mit; Plan und Gesamtzahl gelten dann neu (Beispiel: `DemoDataTask`). Was das Ergebnis nennen soll, sammelt `notes` über alle Schritte (Spalte `notes`, zu lesen mit `MaintenanceRuns::notes()`).

Ein Abschnitt braucht einen Namen in `maintenance.stage`; sonst zeigt die Oberfläche den technischen. Wirft `work()` eine `ProblemException` mit `code: busy`, versucht es der Hintergrund später erneut; bei jedem anderen `code` bleibt der Lauf mit diesem Grund stehen.

## Theme vorab erzeugen (für andere Module)

`Nuevo5\AdminApi\Theme\ThemeWarmUp` erzeugt CSS und JavaScript eines Hauptshops. Der Dienst ist öffentlich und unabhängig von den Läufen, z. B. für den Theme-Manager.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
try {
    foreach ($this->themeWarmUp->shops() as $shopId) {
        $this->themeWarmUp->compile($shopId);
    }
} catch (ThemeWarmUpBusyException) {
    // ein anderer Prozess erzeugt gerade ein Theme: später erneut
}
$this->cacheCleaner->clear([CacheCleaner::HTTP]);
```

- `shops()` nennt aktive Hauptshops mit einem Theme, das übersetzt wird. Sprachshops nutzen die Dateien ihres Hauptshops.
- `compile()` schaltet erst um, wenn beide Dateien fertig sind. Bei einem Fehler im Theme bleibt der Shop, wie er war, und die Ausnahme kommt beim Aufrufer an. Ihr Text kann Serverpfade enthalten: ins Log, nicht in die Antwort.
- Die bisherigen Dateien bleiben bis zum nächsten Mal liegen, weil geöffnete Seiten sie noch laden.
- Den HTTP-Cache leert der Aufrufer einmal am Ende; sonst verweisen fertige Seiten auf die alten Dateien.
- Ein Theme zu übersetzen dauert einige Sekunden. Für alle Shops ist der Lauf besser: `MaintenanceRuns::create(MaintenanceKind::THEME)` und `hand($id, true)`; für einen Shop dessen Nummer als zweites Argument von `create()`.

## Seiten aufwärmen

- Aufgerufen werden nur Adressen der eigenen Shops. Einer Weiterleitung folgt der Server nur, wenn auch ihr Ziel zu einem eigenen Shop gehört.
- Fünf Sekunden für die Verbindung, 30 Sekunden für die Seite.
- Zuerst prüft der Lauf die Startseite jedes Shops. Erst danach leert er auf Wunsch den Cache: Erreicht der Server sich selbst nicht, bleibt der Cache gefüllt.
- Einzelne Seiten mit Fehler zählt der Lauf und schreibt sie ins Log. Ist ein ganzer Schritt nicht erreichbar, bleibt er mit einer Erklärung stehen.

## Kategorien reparieren

Die Oberfläche zeigt vorher, was gelöscht würde, und sendet diese Zahl mit. Der Lauf löscht nur Zuordnungen, die es bei der Bestätigung schon gab. Der Index wird Kategorie für Kategorie abgeglichen und nie als Ganzes geleert; Kategorieseiten zeigen währenddessen ihre Artikel. Die Prüfung vergleicht Index und Pfade mit den Oberkategorien, wie `CategoryPaths::repair()` sie schreibt. Eine Kategorie, deren Oberkategorie fehlt, bleibt ohne Platz im Baum: Ihr Pfad wird leer.

## Ereignisse

Unverändert ausgelöst: `Shopware_Controllers_Seo_filterCounts`, `Shopware_Controllers_Backend_Seo_seoArticle_filterArticles`, `Shopware_Controllers_Performance_filterCounts`, `Shopware_Components_CacheWarmer_ErrorOccured`. Der Lauf `seo` löst zusätzlich `Shopware_CronJob_RefreshSeoIndex_CreateRewriteTable` aus, damit auch Plugins ihre Adressen schreiben, die nur den Cronjob kennen.

Seitenarten aus Plugins (URL-Provider des Cache-Warmers) erscheinen in der Auswahl mit ihrem technischen Namen.

## Grenzen

- Konsolenbefehle, z. B. `sw:rebuild:seo:index`, und die Berechnung beim Seitenaufruf („Live“) kennen die Sperre nicht. Gleichzeitig mit einem Lauf arbeiten sie doppelt.
- Arbeitet der Hintergrund nicht (Cronjob oder Selbstaufruf), bleiben die Läufe stehen, siehe [`background-runs.md`](./background-runs.md).

## Vergleich mit dem klassischen Modul

| Klassisch | Neu |
|---|---|
| Fenster muss offen bleiben | arbeitet im Hintergrund, anhalten und fortsetzen |
| Größe der Pakete wählbar | legt der Server fest |
| Topseller und Empfehlungen: Tabelle leeren, dann füllen | Artikel für Artikel ausgetauscht |
| Kategorien reparieren ohne Vorschau | Prüfung mit Beispielen, Rückfrage mit Zahl |
| HTTP-Warmup je Shop, Auswahl je Benutzer | ebenso, zusätzlich alle Shops; Erreichbarkeit vorher geprüft |
| Theme-Warmup löscht zuerst die Dateien | neue Dateien zuerst fertig, dann umgeschaltet |
