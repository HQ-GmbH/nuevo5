# Modul „Theme-Manager“

Modulname `shop-themes`. Endpunkte: [`../admin-api/shop-themes.md`](../admin-api/shop-themes.md). Ersetzt das Ext-JS-Modul `Theme`: Themes ansehen, zuweisen, in der Vorschau zeigen, je Shop einstellen, anlegen, hochladen, löschen, Erzeugung von CSS und JavaScript einstellen. Das klassische Modul bleibt über den Kopf der Seite erreichbar.

## Aufbau

| Klasse (`Nuevo5\AdminApi\Theme`) | Aufgabe |
|---|---|
| `ThemeCatalog` | Themes und Shops lesen, Verwendung, neue und fehlende Ordner |
| `ThemeChange` | gemeinsamer Ablauf jeder Änderung: Transaktion, Design erzeugen, Caches leeren |
| `ThemeAssignment` | Theme eines Hauptshops |
| `ThemePreview` | Vorschau in der Storefront-Sitzung dieses Browsers |
| `ThemeConfigForm`, `ThemeConfigWriter`, `ThemeConfigValue` | Einstellungen als Formular lesen, prüfen, speichern |
| `ThemeSettings` | Erzeugung von CSS und JavaScript |
| `ThemeArchive`, `ThemePackage` | ZIP-Datei prüfen, ohne Code daraus auszuführen |
| `ThemeFileManager` | anlegen, hochladen, ersetzen, löschen, neu einlesen |
| `ThemeProblem` | Antworten mit `code` und `reason` ohne Serverpfade |

Grundlage sind die Dienste des Kerns (`theme_installer`, `theme_service`, `theme_generator`, `theme_path_resolver`) und [`ThemeWarmUp`](./maintenance-runs.md#theme-vorab-erzeugen-für-andere-module). Die Ereignisse `Shopware_Theme_Listing_Query_Created`, `Shopware_Theme_Listing_Loaded`, `Shopware_Theme_Detail_Loaded` und `Shopware_Theme_Preview_Starts` werden wie bisher ausgelöst.

## Erst erzeugen, dann umschalten

`ThemeChange::run()` ändert die Datenbank in einer Transaktion und erzeugt darin das Design der betroffenen Shops. Gelingt das nicht, wird alles zurückgenommen: Zuweisung, Einstellungen und Dateien sind wie vorher, der Zeitstempel des Designs auch, und die Meldung nennt den Grund. Erst nach dem Speichern werden Konfigurations-, Template- und HTTP-Cache geleert. Erzeugt wird nur, wenn ein aktiver Shop das Theme oder eines zeigt, das davon erbt. Beim Speichern von Einstellungen zählt ein erbendes Theme nur, wenn es nicht alle Einstellungen selbst hat (`ThemeCatalog::settingsApply()`): Mit `$inheritanceConfig = true` hat es sie, dann gelten nur seine Werte.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
$result = $this->themeChange->run(function () use ($shopId): array {
    $this->changeSomething($shopId);

    return [$shopId]; // Hauptshops, deren Design neu entsteht
});
// ['compiledShopIds' => [1], 'cachesCleared' => true]
```

## Hochladen

1. `ThemeArchive::inspect()` prüft die ganze Datei, bevor etwas auf der Platte entsteht. Sicherheit des Archivs (Pfade, symbolische Links, Verschlüsselung, doppelte Namen, Anzahl und Größe) liegt in `Nuevo5\PluginMigration\Archive\SafeZipExtractor`, die Struktur eines Themes in `ThemeArchive`. `Theme.php` wird nur zerlegt, nicht ausgeführt; `$extend` muss deshalb ein fester Text sein.
2. Entpackt wird in einen eigenen Ordner `themes/Frontend/.nuevo5-work-…`, danach wird verschoben. Beim Ersetzen liegt der bisherige Stand solange daneben.
3. Einlesen und Erzeugen laufen in einer Transaktion. Bei jedem Fehler, auch einem Abbruch durch PHP, kommt der bisherige Stand zurück.

`'nuevo5_code_upload' => ['enabled' => false]` in `config.php` schaltet Anlegen und Hochladen in beiden Backends ab, auch für Plugins ([`plugin-management.md`](./plugin-management.md#upload)). Das klassische Modul nutzt beim Hochladen dieselbe Prüfung (`ThemeFileManager::upload()`), fragt aber nicht nach dem Passwort. Im neuen Backend verlangen beides und das Löschen zusätzlich das eigene Passwort.

## Unterschiede zum klassischen Modul

- Die Liste ändert nichts mehr. Neue Ordner nennt sie, auch die aktiver Plugins; eingelesen wird mit „Neu einlesen“, bei Plugins schon beim Installieren, Einschalten und Aktualisieren. Fehlen die Dateien eines benutzten Themes, werden Einlesen, Anlegen und Hochladen abgelehnt; seine Einstellungen gingen sonst verloren. Das fehlende Theme selbst lässt sich hochladen.
- Löschen entfernt auch den Ordner. Mitgelieferte Themes, Themes aus Plugins, benutzte und solche, von denen andere erben, sind geschützt. Textbausteine des Themes bleiben.
- Hochladen ersetzt ein vorhandenes Theme nur nach Rückfrage.
- Farben mit zu geringem Kontrast sind vor dem Speichern zu sehen (`Nuevo5\Components\Theme\ContrastCheck`).
- Vorlagen ohne eine einzige passende Einstellung werden nicht angeboten.
- Werte, die im Stylesheet landen, dürfen keine Regeln und keine Dateizugriffe enthalten. Eigenes CSS gehört in ein eigenes Theme.
- Einstellungsseiten, die ein Plugin per Ext JS erweitert, zeigen die Erweiterung nur im klassischen Modul. Felder, die ein Theme mit `createConfig()` anlegt, erscheinen alle; ein unbekannter Feldtyp wird zum Textfeld.

## Oberfläche

Themenamen kommen überall aus `Nuevo5\AdminApi\Theme\ThemeNames`: `s_core_templates.name` kann der Platzhalter `__theme_name__` sein, der für den übersetzten Text des Themes steht. Fehlt der Text, nimmt der Dienst den Ordner. Nie die Spalte direkt anzeigen.

`admin-app/src/features/shop-themes/`: `ShopThemesView` (Übersicht), `ThemeConfigView` (Einstellungen), `ThemeSettingsView` (Erzeugung), Logik in `themes.ts`. Die Farbskizze braucht nur die berechneten Farben aus `colors`; sie lädt nichts nach.

Die mitgelieferten Themes beschriften viele Einstellungen nur mit ihrer LESS-Variablen (`@btn-default-top-bg`). `fieldTexts.ts` gibt diesen einen verständlichen Namen, die Variable steht in der Erklärung. Themes mit eigenen Beschriftungen behalten sie.

## Tests

`ThemeArchiveTest`, `ThemeConfigValueTest`, `GeneratorTest`, `ContrastCheckTest` (Unit), `ShopThemesApiTest`, `ShopThemeFilesTest` (Funktion), `admin-app/tests/shop-themes.test.ts`. `ShopThemeFilesTest` arbeitet in einem temporären Theme-Ordner, `themes/Frontend` bleibt unberührt.
