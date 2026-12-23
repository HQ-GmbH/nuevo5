# Plugin-SDK: Server

Modul `plugin-sdk-server` (23.12.2026). Regeln für Plugins: [`../admin-api/plugins.md`](../admin-api/plugins.md). Endpunkt: [`../admin-api/plugin-sdk-server.md`](../admin-api/plugin-sdk-server.md). Ziel für Änderungen an der Schnittstelle: Wir versuchen, höchstens eine im Jahr zu gewährleisten.

## Ein fehlerhaftes Plugin legt das Backend nicht lahm

Früher reichte ein Fehler im Konstruktor eines Controllers oder ein doppelter Routenname, und jede Anfrage der Admin-API endete mit einem Fehler. Jetzt lässt der Shop nur weg, was nicht stimmt, und schreibt es ins Core-Log; der Kontext `plugin` nennt das Plugin.

| Fehler im Plugin | Folge |
|---|---|
| Dienst mit SDK-Tag lässt sich nicht erzeugen | nur dieser Dienst fehlt |
| Route außerhalb von `/plugins/<präfix>/`, Name eines anderen, Adresse schon vergeben | nur diese Route fehlt |
| Name einer Kachel, eines Berichts, eines Datensatztyps schon vergeben | der Eintrag des Plugins fehlt, der Kern geht vor |
| Recht einer Route gibt es nicht | Route antwortet `403`, das Log nennt das fehlende Recht |
| Laufart eines Hintergrundlaufs schon vergeben oder Ausnahme bei der Abfrage | andere Läufe gehen weiter |
| SDK-Version passt nicht, `extension.json` ungültig, Präfix vergeben | alle Dienste mit SDK-Tag fehlen, die Plugin-Liste nennt Zahl und Grund |

Die übrigen Fehler der Tabelle stehen nur im Core-Log; der Prüfbefehl zeigt sie gesammelt.

Ausnahme: Ein Fehler während einer Löschprüfung (`usages()`) bricht weiterhin das Löschen ab. Sonst würde etwas gelöscht, das noch gebraucht wird. Lässt sich der Dienst für die Löschprüfung dagegen gar nicht erzeugen, oder passt die SDK-Version nicht, prüft der Shop ohne ihn. Das Core-Log nennt es, die Plugin-Liste nur bei der SDK-Version.

## Bausteine

- `Nuevo5\PluginSdk\Extension\`: `ExtensionManifest` liest `extension.json`, `ExtensionFiles` und `ExtensionHash` prüfen die Dateien, `ExtensionRegistry` entscheidet über Präfix und Zustand, `ExtensionPresenter` baut die Antworten.
- `Nuevo5\PluginSdk\Internal\PluginServices`: ersetzt die Tag-Iteratoren der Register. Erzeugt Dienste einzeln, zuerst die des Kerns.
- `Nuevo5\PluginSdk\Internal\PluginFaults`: Core-Log, das sich Fehler je Plugin merkt.
- `Nuevo5\AdminApi\Routing\PluginRouteGuard`: Regeln für Routen.
- `Nuevo5\PluginSdk\Internal\AclSynchronizer`: gleicht `acl.xml` mit der Datenbank ab. Neue Rechte entstehen vor `install()` und `update()`, überzählige verschwinden erst nach einem gelungenen `update()`.

Neues Register: in `plugin-sdk-server.xml` einen Dienst `nuevo5.plugin_sdk.services.<name>` mit dem Tag anlegen und ihn statt eines Tag-Iterators übergeben, Namen mit `PluginEntries` prüfen und das Register in `PluginProbe` abfragen.

## Drei Prüfungen vor dem Betrieb

1. **Beim Hochladen** liest `PackageCheck` `extension.json`, `acl.xml` und `services.xml`, ohne Code auszuführen. Fehler (ungültiges Manifest, vergebenes Präfix oder Recht) verhindern das Übernehmen.
2. **Beim Einschalten und Aktualisieren** fragt der Probestart ([Plugins verwalten](plugin-management.md)) in einem eigenen Prozess zusätzlich alles ab, was das Plugin anmeldet: Dienste, Routen, Beschreibungen. Was der laufende Shop nur weglassen würde, ist hier ein Grund zur Ablehnung. Eine unpassende SDK-Version steht nur als Warnung im Log, denn der Rest des Plugins funktioniert.
3. **Für Hersteller**, auch in deren CI:

```bash
bin/console nuevo5:extension:check AcmeSizeAdvisor
```

Der Befehl prüft beides und dazu die Dateien: unbekannte Felder, Namen und Endungen, statische Importe zwischen Dateien ohne Hash im Namen, CSS-Selektoren ohne Klasse, feste Farben, Rechte. Ein ausgeschaltetes Plugin startet er probeweise. Bei Fehlern ist der Rückgabewert 1; Warnungen ändern ihn nicht.

## Grenze: `<prototype>` und `<instanceof>`

Bei diesen Elementen lädt Symfony die Klassen schon beim Lesen von `services.xml`. Passt eine davon nicht mehr zum SDK, etwa weil eine Schnittstelle in einer neuen Hauptversion eine Methode mehr hat, endet jede Anfrage des Shops mit einem fatalen Fehler, bevor er das Plugin weglassen kann. Das lässt sich im Kern nicht abfangen. Deshalb meldet der Prüfbefehl sie bei Diensten mit SDK-Tag als Fehler und die Prüfung beim Hochladen als Warnung. Dienste mit SDK-Tag einzeln mit `<service>` und `<tag>` eintragen.
