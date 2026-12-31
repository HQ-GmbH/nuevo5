# Modul „Plugin-Verwaltung“

Modulname `plugin-management`. Endpunkte: [`../admin-api/plugin-management.md`](../admin-api/plugin-management.md). Erweitert die Plugin-Liste und die Konfiguration des Moduls `plugin-config` ([`../admin-api/plugin-config.md`](../admin-api/plugin-config.md)) um Installieren, Aktualisieren, Entfernen, Hochladen und den Notfall-Zugang. Ersetzt die lokalen Teile des Ext-JS-Moduls `plugin_manager`; das klassische Modul bleibt über den Link in der Kopfzeile erreichbar, z. B. für Konfigurationsformulare mit eigenem Ext-JS-Code. Eine Verbindung zu einem Store gibt es nicht.

Oberfläche: `admin-app/src/features/plugins/` mit `PluginsView.vue` (Liste, abgesicherter Modus), `PluginView.vue` (ein Plugin), `PluginUploadView.vue` (Hochladen in drei Schritten) und `PluginRescueView.vue` (Notfall-Seite).

## Dienste

Alle in `engine/Nuevo5/AdminApi/Plugin/`, angemeldet in `DependencyInjection/admin-api/plugin-management.xml`.

| Klasse | Aufgabe |
|---|---|
| `PluginDirectories` | Orte der Plugins (`custom/plugins`, `custom/project`, `Local`, `Community`), Verschieben, Ablage und Rückholen der vorigen Dateien, Löschen ohne Verknüpfungen zu folgen |
| `PluginPackageInspector` | prüft ZIP-Datei und entpackten Ordner, ohne Code des Plugins auszuführen |
| `PluginUploads` | Upload, Ergebnis der Prüfung, Übernehmen; auch für Paketquellen |
| `PluginRecords` | Zeilen aus `s_core_plugins` |
| `PluginDetails` | Antwort des Details, mit `PluginDependencies` und den Folgen einer Deinstallation |
| `PluginActions` | führt eine Aktion über den `InstallerService` des Kerns aus und fängt ab, was das Plugin dabei anrichtet |
| `PluginSafeMode` | abgesicherter Modus (`s_core_plugins.in_safe_mode`, wie im klassischen Backend) |
| `PluginRescue` | Ausschalten und Zurücknehmen ohne Code des Plugins |

Der Probestart liegt im Kern unter `engine/Nuevo5/Components/Plugin/LoadCheck/`, weil ihn auch Konsole und klassisches Backend nutzen.

## Aktionen

`PluginActions` nutzt denselben `InstallerService` wie das klassische Backend und `sw:plugin:*`. Ereignisse und Methoden der Plugins (`install()`, `update()`, `uninstall()`, …) laufen also unverändert. Drum herum:

- `ShopLock` lässt nur eine Aktion gleichzeitig zu (`busy`).
- Ausgaben des Plugins landen nicht in der Antwort. Eine offen gelassene Transaktion wird zurückgerollt.
- Eine Ausnahme wird zu `422` / `plugin_failed`. Den Text sieht der Benutzer nur, wenn das Plugin ihn selbst geschrieben hat; Pfade, SQL und Programmfehler stehen nur im Log.
- Beendet das Plugin die Anfrage (`exit`, schwerer Fehler), antwortet eine Shutdown-Funktion mit `500` / `plugin_aborted`. Die Oberfläche erklärt das und bietet an, das Plugin auszuschalten.
- Scheitert eine Aktualisierung, ist das Plugin danach so aktiv wie vorher. Beendet es dabei die Anfrage oder startet der Shop mit den neuen Dateien nicht, bleibt es aus.
- Fehlen die Dateien eines aktiven Plugins, lässt es sich ohne seinen Code ausschalten.
- Nach Installieren, Einschalten und Aktualisieren liest `ThemeFileManager::refresh()` die Themes eines aktiven Plugins ein. Der Shop kennt nur Themes aktiver Plugins; scheitert das Einlesen, gilt die Aktion trotzdem und die Oberfläche weist darauf hin (`themes`).
- Deinstallieren ist gesperrt, solange ein Shop ein Theme des Plugins nutzt oder ein anderes Theme davon erbt (`theme_in_use`), denn die Themes gehen mit.
- Caches leert der Server nicht selbst. `caches` nennt, was das Plugin verlangt; die Oberfläche fragt mit `askToClearCaches()`.

„Neu installieren“ hat keinen eigenen Endpunkt. Die Oberfläche sendet Deinstallieren (mit Daten, wenn das Plugin sie behalten kann), Installieren und, wenn es vorher aktiv war, Aktivieren als einzelne Anfragen: So arbeitet jede mit einem frischen Container.

Bringt ein Plugin Seiten für das neue Backend mit, lädt der Browser die Seite nach einer Aktion neu, wenn sich diese Skripte geändert haben (`reloadIfNeeded()` in `management.ts`): Ein geladenes Skript lässt sich nicht entfernen. Gibt es ungespeicherte Eingaben, fragt die Oberfläche vorher; die Meldung der Aktion steht auch nach dem Neuladen da. Erweiterungen, die nicht laufen, nennen Liste und Seite des Plugins mit Grund ([`plugin-sdk-ui.md`](plugin-sdk-ui.md)).

## Probestart

Ein aktives Plugin wird bei jeder Anfrage und jedem Konsolenbefehl geladen. Scheitert das, hält es Shop, Backend und Konsole an. `PluginInstaller` startet den Shop deshalb vor dem Einschalten und vor dem Aktualisieren einmal mit dem Plugin in einem eigenen PHP-Prozess. Beim Hochladen im neuen Backend geschieht das schon, bevor die neuen Dateien in den Plugin-Ordner kommen; die bisherige Version läuft sonst einfach weiter. Der Probestart gilt für jeden Weg, der diesen Dienst nutzt: neues Backend, klassisches Backend, `sw:plugin:*`, Ende des abgesicherten Modus und Plugin-Umstellung.

Ablauf (`PluginLoadCheck`):

1. `check-plugins.php` startet einen Kernel mit Konfiguration und Datenbank des Shops, in dem das Plugin als aktiv gilt (`CheckKernel`, `CheckPluginInitializer`). Er baut den Container neu, startet alle Plugins, lädt die Konsole mit allen Befehlen und fragt ab, was das Plugin im Backend anmeldet (Dienste, Routen, Beschreibungen; [Plugin-SDK: Server](plugin-sdk-server.md)). Container, Proxys und Caches landen in einem eigenen Ordner unter `var/cache/…/plugin-check` und werden danach gelöscht; an der Datenbank ändert der Probestart selbst nichts.
2. Scheitert der Start, folgt ein zweiter ohne das Plugin. Nur wenn der gelingt, liegt es am Plugin: `PluginLoadException`, das Plugin bleibt aus, weder `activate()` noch `update()` laufen. Ausnahme: Scheitert vor einer Aktualisierung nur eine Datenbankabfrage, legt vielleicht erst `update()` die Tabelle an. Dann läuft die Aktualisierung, und der Probestart folgt danach; scheitert er wieder, ist das Plugin aktualisiert, bleibt aber aus.
3. Lässt sich nichts beurteilen, gilt das bisherige Verhalten mit einem Hinweis in Antwort, Konsole und Plugin-Log (`loadCheck: skipped`). Die Konsole nennt den Grund dazu.

Vor `install()` und `update()` leert `InstallerService` den Zwischenspeicher der Doctrine-Metadaten. Sonst legte ein Plugin seine Tabellen nach den Modellen der vorigen Version an. Auf der Konsole betrifft das nicht den APCu-Speicher des Webservers; für ihn danach `sw:cache:clear` aufrufen.

### Wenn kein Probestart möglich ist

`PluginLoadCheck` nennt den Grund als `PluginLoadObstacle` mit festem Code:

| Methode | Kosten | Gründe |
|---|---|---|
| `obstacle()` | kein PHP-Prozess | `disabled`, `functions_blocked`, `no_php` |
| `knownObstacle()` | kein PHP-Prozess | dazu das Ergebnis des letzten Probestarts: `not_started`, `other_version`, `missing_extensions`, `shop_fails` |
| `diagnose()` | startet den Shop einmal, wie er ist | alle; nur für die Systemprüfung (`plugin-trial-start`) |

- Gebraucht werden `proc_open`, `proc_get_status`, `proc_close` und `proc_terminate` (beendet einen hängenden Probestart), dazu `getenv`, `stream_select`, `stream_set_blocking` und `usleep`, die Symfony beim Warten aufruft. Fehlt eine davon, gibt es keinen Probestart.
- Zeigt `php_binary` auf keine ausführbare Datei, gilt das als `no_php`. Mit `open_basedir` sieht der Shop die Datei womöglich nicht; dann entscheidet der Probestart.
- Das letzte Ergebnis liegt je Umgebung (`PHP_SAPI`) neben den Arbeitsordnern in `plugin-check/`. Es gilt nur für dieselbe PHP-Version, dieselben Erweiterungen und dieselbe Einstellung. Der Probestart selbst verlässt sich nie darauf und erneuert es jedes Mal. Nach dem Leeren des Cache-Ordners fehlt es bis zum nächsten Probestart.
- Die Oberfläche fragt `GET /v1/plugin-load-check`, bevor sie einschaltet, aktualisiert, ein aktives Plugin neu installiert oder den abgesicherten Modus beendet. Ist kein Probestart möglich, steht eine Warnung im Dialog, beim Hochladen auf der Seite. Beim Einschalten erscheint der Dialog nur dann. Für Plugins mit `Bootstrap.php` entfällt die Warnung, weil es für sie nie einen Probestart gibt.
- `proc_open` freigeben? Hoster sperren es, damit eingeschleuster Code keine Programme starten kann. Der Probestart allein ist selten Grund genug für eine Freigabe. Auf der Konsole gelten andere Einstellungen; dort ist er oft möglich: `php bin/console sw:plugin:activate <Name>`, mit derselben PHP-Version wie der Webserver.

Beim Ende des abgesicherten Modus genügt ein Start für alle Plugins; nur wenn er scheitert, wird jedes einzeln geprüft.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
// config.php
'plugin_management' => [
    'load_check' => [
        'enabled' => true,
        'php_binary' => '/usr/bin/php8.4', // nur nötig, wenn der Shop das passende PHP nicht selbst findet
    ],
],
```

Grenzen:

- Der Probestart führt `build()` und `boot()` des Plugins aus, aber keine Seite des Shops. Fehler, die erst ein einzelnes Ereignis oder eine einzelne Seite auslöst, findet er nicht.
- Plugins mit `Bootstrap.php` lädt der Shop erst bei Bedarf; für sie gibt es keinen Probestart. Ihre Hauptdatei lädt die Installation ohnehin.
- Die Hauptdatei jedes Plugin-Ordners lädt der Shop auch bei ausgeschalteten Plugins. Ist sie nach dem Kopieren per FTP defekt, hilft nur der Notfall-Zugang mit `--withdraw`. Beim Hochladen im neuen Backend fällt das schon im Probestart auf.
- Bei `sw:plugin:update` liegen die neuen Dateien schon im Ordner. Scheitert der Probestart eines aktiven Plugins, holt `PluginUpdateRecovery` die aufgehobenen Dateien zurück, wenn es sie in genau der installierten Version gibt (nach einem Hochladen im neuen Backend) und `update()` noch nicht lief; das Plugin bleibt aktiv, die neuen Dateien liegen in `withdrawn`. Sonst wird es ausgeschaltet. Die Konsole sagt beides und nennt den Befehl zum Einschalten, der Exitcode ist 1. Sind die neuen Dateien so defekt, dass schon die Konsole nicht startet (z. B. eine fehlende Klasse in der Hauptdatei), kommt es nicht so weit: Jeder Befehl endet dann mit dem Fehler und nennt `nuevo5:plugin:rescue <Name> --withdraw`. Im klassischen Backend steht das Ausschalten in der Fehlermeldung.

## Upload

1. `POST /plugin-uploads`: eigenes Recht `upload` und bestätigtes Passwort. Geprüft wird vor dem Entpacken (Größe, Zahl und Größe der Einträge, Pfade, Verknüpfungen, genau ein Ordner), dann wird in einen eigenen Ordner unter `plugin_management.directory` entpackt und dort weiter geprüft: Name frei und kein Plugin des Shops, Hauptklasse, `plugin.xml`, Mindest- und Höchstversion, Syntax der PHP-Dateien, Version im Vergleich zur installierten.
2. Die Oberfläche zeigt das Ergebnis. Bis hier ist am Shop nichts geändert.
3. `POST /plugin-uploads/{id}/apply` prüft noch einmal, legt vorhandene Dateien zur Seite und verschiebt den Ordner an seinen Platz. Mit Hinweisen (`warning`) nur mit `force`.
4. `POST /plugins/refresh` nimmt das Plugin in die Liste auf; danach Installieren oder Aktualisieren.

Nicht übernommene Uploads löscht der nächste Upload nach einer Stunde. Die Prüfung erkennt Fehler, keinen bösartigen Code. Die Regeln für das Archiv teilen sich Plugins, Themes und Plugin-Umstellung (`SafeZipExtractor`); `ArchiveProblem` macht aus einer Ablehnung `archive_invalid` mit einem Grund, zu dem die Oberfläche einen Text hat (`archive.*` in `i18n/shared.ts`). Das klassische Backend hat keinen eigenen Upload mehr, sein Knopf „Plugin hochladen“ führt auf diese Seite.

Ein Schalter für Plugins und Themes in beiden Backends:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
// config.php
'nuevo5_code_upload' => [
    'enabled' => false,
],
```

`plugin_management.directory` darf nicht über HTTP erreichbar sein; die Vorgabe `var/plugin-management` ist gesperrt.

## Notfall-Zugang

Ein Plugin wird bei jeder Anfrage geladen, ein Fehler darin hält deshalb Shop und Backend an. Damit es sich trotzdem ausschalten lässt:

- `Shopware\Kernel::bootFor()` startet für `/v1/plugin-rescue` einen Container ohne zusätzliche Plugins (`bootWithoutPlugins()`), mit eigenem Namen im Cache. Die Startseite von `/admin/` wird ausgeliefert, bevor der Container entsteht.
- Antwortet `GET /v1/me` mit einem Serverfehler, öffnet der Router die Seite `/plugin-rescue`. Sie braucht eine bestehende Anmeldung und das Recht `install`.
- Ohne Anmeldung hilft die Konsole: `php bin/console nuevo5:plugin:rescue` zeigt die Plugins, mit Namen schaltet der Befehl eines aus, mit `--withdraw` nimmt er auch die Dateien zurück, mit `--all` startet er den abgesicherten Modus.
- Hält ein Plugin die Konsole an, z. B. weil `Bootstrap.php` fehlt oder einen Syntaxfehler enthält, nennt sie auf der Fehlerausgabe das Plugin, die Ursache und den Befehl zum Ausschalten; dieselbe Meldung steht in `var/log/core_<Umgebung>-<Datum>.log`. Der Exitcode ist 1, bei Fehlern, die PHP nicht abfangen lässt (z. B. eine Methode, die nicht zur Basisklasse passt), 255. Befehle, die das Plugin nicht brauchen (`nuevo5:plugin:rescue`, `sw:cache:clear`), laufen weiter.

Was der Shop bei einem eingeschalteten Plugin mit defekten Dateien macht:

| | Ordner fehlt | Syntaxfehler in der Hauptdatei |
|---|---|---|
| Plugin mit `Bootstrap.php` | Fehler, sobald eines seiner Ereignisse eintritt | ebenso; `sw:plugin:refresh` scheitert auch bei ausgeschaltetem Plugin, dann hilft `--withdraw` |
| Plugin in `custom/plugins` | der Shop läuft ohne das Plugin | der Shop startet nicht |

Beim Ausschalten auf diesem Weg läuft kein Code des Plugins, also auch nicht `deactivate()`.

## Erweiterungspunkte

Zwei Schnittstellen in `Plugin/Extension/`. Ohne Dienst dafür zeigt die Oberfläche nichts davon.

| Schnittstelle | Tag | Aufgabe |
|---|---|---|
| `PluginPackageSource` | `nuevo5.plugin_package_source` | nennt eine Version eines Plugins und schreibt sie als ZIP-Datei in eine vorgegebene Datei; danach folgt dieselbe Prüfung wie beim Upload |
| `PluginLicenceProvider` | `nuevo5.plugin_licence_provider` | Lizenzzustand eines Plugins: gültig, läuft ab, abgelaufen, fehlt; reine Anzeige, nichts wird gesperrt |

Beide werden beim Öffnen eines Plugins gefragt und müssen schnell antworten. Fehler werden protokolliert und übergangen.

## Vergleich mit dem klassischen Modul

| Klassisch | Neu |
|---|---|
| Liste mit Suche, Gruppen nach Zustand | Seite „Plugins“ mit Ansichten je Zustand; Bestandteile des Shops getrennt |
| Plugin-Ordner bei jedem Laden der Liste einlesen | beim Öffnen der Seite (`POST /plugins/refresh`) |
| Installieren, Aktivieren, Deaktivieren, Aktualisieren | Seite des Plugins, mit Rückfrage und Folgen |
| Deinstallieren mit oder ohne Daten | ein Dialog mit beiden Möglichkeiten; ohne Daten nur mit Passwort |
| Neu installieren | ebenda |
| Löschen | nur nach der Deinstallation, mit Passwort |
| Plugin hochladen | Seite „Plugin hochladen“, mit Prüfung vor dem Übernehmen |
| Sicherheitsmodus | „Abgesicherter Modus“; erfasst alle Plugins, die nicht zum Shop gehören, ohne Ausnahme nach Namen |
| Beschreibung, Änderungen, Symbol | Seite des Plugins |
| Konfigurieren | Seite „Plugin-Konfiguration“; Formulare mit eigenem Ext-JS-Code bleiben klassisch |
| Store, Konto, Lizenzen, Bewertungen, Bilder aus dem Store | entfällt; siehe Erweiterungspunkte |

## Tests

`tests/Unit/AdminApi/Plugin*Test.php`, `tests/Functional/AdminApi/PluginManagementApiTest.php`, `PluginRescueKernelTest.php`, `tests/Functional/Components/Plugin/PluginLoadCheckTest.php` (echter Probestart) und `admin-app/tests/plugin-management.test.ts`. Sie legen eigene Plugins in temporären Ordnern an und fassen vorhandene nicht an.
