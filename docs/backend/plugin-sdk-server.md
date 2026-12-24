# Plugin-SDK: Server

Modul `plugin-sdk-server` (23.12.2026). Regeln für Plugins: [`../admin-api/plugins.md`](../admin-api/plugins.md). Endpunkt: [`../admin-api/plugin-sdk-server.md`](../admin-api/plugin-sdk-server.md). Ziel für Änderungen an der Schnittstelle: Wir versuchen, höchstens eine im Jahr zu gewährleisten.

## Ein fehlerhaftes Plugin legt das Backend nicht lahm

Früher reichte ein Fehler im Konstruktor eines Controllers oder ein doppelter Routenname, und jede Anfrage der Admin-API endete mit einem Fehler. Jetzt lässt der Shop nur weg, was nicht stimmt, und schreibt es ins Core-Log; der Kontext `plugin` nennt das Plugin.

| Fehler im Plugin | Folge |
|---|---|
| Dienst mit SDK-Tag lässt sich nicht erzeugen | nur dieser Dienst fehlt |
| Name oder Adresse einer Route schon vergeben; mit `extension.json` auch: Route außerhalb von `/plugins/<präfix>/` | nur diese Route fehlt |
| Name einer Kachel, eines Berichts, eines Datensatztyps schon vergeben | der Eintrag des Plugins fehlt, der Kern geht vor |
| Recht einer Route gibt es nicht | Route antwortet `403`, das Log nennt das fehlende Recht |
| Zuhörer für Ereignisse lässt sich nicht erzeugen | nur er fehlt, die übrigen bekommen die Änderung |
| Dienst für die Löschprüfung lässt sich nicht erzeugen oder seine SDK-Version passt nicht | Datensätze der betroffenen Art lassen sich nicht löschen, die Meldung nennt das Plugin |
| Dienst für Listenspalten wirft eine Ausnahme, ist zu langsam oder liefert unpassende Werte | seine Zellen bleiben leer, die Liste nennt das Plugin; ein Export bricht ab ([Listen](../plugins/listen.md)) |
| Laufart eines Hintergrundlaufs schon vergeben oder Ausnahme bei der Abfrage | andere Läufe gehen weiter |
| SDK-Version passt nicht, `extension.json` ungültig, Präfix vergeben | alle Dienste mit SDK-Tag fehlen, die Plugin-Liste nennt Zahl und Grund |

Die übrigen Fehler der Tabelle stehen nur im Core-Log; der Prüfbefehl zeigt sie gesammelt. Denselben Fehler schreibt der Shop höchstens einmal je Stunde ins Log; das merkt er sich im Cache. Nach dem Leeren des Caches erscheint er wieder. Ein Aufruf ohne Fehler fragt den Cache danach nicht.

Plugins ohne `extension.json` stammen aus der Zeit vor diesen Regeln. Ihre Routen außerhalb von `/plugins/<präfix>/` bleiben in Betrieb, Einschalten und Aktualisieren gehen weiter; nur der Prüfbefehl weist darauf hin. Auch sie bekommen keine Route des Kerns und keinen Pfad unter dem Präfix eines anderen Plugins.

Ausnahme Löschprüfung: Kann ein aktives Plugin nicht sagen, ob es einen Datensatz noch braucht, löscht der Shop ihn nicht. Ein Fehler in `usages()` bricht das Löschen ab. Fehlt der Dienst ganz, lehnt der Shop das Löschen mit einer Meldung ab: Plugin aktualisieren oder ausschalten. Welche Art von Datensätzen betroffen ist, sagt das Attribut `record-type` am Tag, sonst die Klasse, wenn sie sich laden lässt. Bleibt sie unbekannt, sind alle Arten betroffen; das Attribut lohnt sich also. Das endgültige Löschen aus dem Papierkorb der Medien gehört dazu, das Verschieben dorthin nicht.

## Bausteine

- `Nuevo5\PluginSdk\Extension\`: `ExtensionManifest` liest `extension.json`, `ExtensionFiles` und `ExtensionHash` prüfen die Dateien, `ExtensionRegistry` entscheidet über Präfix und Zustand, `ExtensionPresenter` baut die Antworten.
- `Nuevo5\PluginSdk\Internal\PluginServices`: ersetzt die Tag-Iteratoren der Register. Erzeugt Dienste einzeln, zuerst die des Kerns.
- `Nuevo5\PluginSdk\Internal\PluginFaults`: Core-Log, das sich Fehler je Plugin merkt und Wiederholungen eine Stunde lang auslässt.
- `Nuevo5\AdminApi\Usage\MissingUsageProviders`: Löschprüfungen, die der Shop nicht fragen kann.
- `Nuevo5\AdminApi\Routing\PluginRouteGuard`: Regeln für Routen.
- `Nuevo5\AdminApi\Listing\ExtraColumns`: Spalten von Plugins im Schema und in den Zeilen der Listen, mit Rechten und Zeitgrenze.
- `Nuevo5\PluginSdk\Internal\AclSynchronizer`: gleicht `acl.xml` mit der Datenbank ab. Neue Rechte entstehen vor `install()` und `update()`, überzählige verschwinden erst nach einem gelungenen `update()`.

Neues Register: in `plugin-sdk-server.xml` einen Dienst `nuevo5.plugin_sdk.services.<name>` mit dem Tag anlegen und ihn statt eines Tag-Iterators übergeben, Namen mit `PluginEntries` prüfen und das Register in `PluginProbe` abfragen.

## Drei Prüfungen vor dem Betrieb

1. **Beim Hochladen** liest `PackageCheck` `extension.json`, `acl.xml` und `services.xml`, ohne Code auszuführen. Fehler (ungültiges Manifest, vergebenes Präfix oder Recht) verhindern das Übernehmen.
2. **Beim Einschalten und Aktualisieren** fragt der Probestart ([Plugins verwalten](plugin-management.md)) in einem eigenen Prozess zusätzlich alles ab, was das Plugin anmeldet: Dienste, Routen, Beschreibungen. Was der laufende Shop nur weglassen würde, ist hier ein Grund zur Ablehnung. Eine unpassende SDK-Version steht nur als Warnung im Log, denn der Rest des Plugins funktioniert.
3. **Für Hersteller**, auch in deren CI:

```bash
bin/console nuevo5:extension:check AcmeSizeAdvisor
```

Der Befehl prüft beides und dazu die Dateien: unbekannte Felder, Namen und Endungen, statische Importe zwischen Dateien ohne Hash im Namen, CSS-Selektoren ohne Klasse, feste Farben, Rechte, jQuery im Shop und Templates in `Resources/views/`, die mangels `$autoloadViews` niemand sieht. Ein ausgeschaltetes Plugin startet er probeweise. Bei Fehlern ist der Rückgabewert 1; Warnungen ändern ihn nicht.

## Grenze: `<prototype>` und `<instanceof>`

Bei diesen Elementen lädt Symfony die Klassen schon beim Lesen von `services.xml`. Passt eine davon nicht mehr zum SDK, etwa weil eine Schnittstelle in einer neuen Hauptversion eine Methode mehr hat, endet jede Anfrage des Shops mit einem fatalen Fehler, bevor er das Plugin weglassen kann. Das lässt sich im Kern nicht abfangen. Deshalb meldet der Prüfbefehl sie bei Diensten mit SDK-Tag als Fehler und die Prüfung beim Hochladen als Warnung. Dienste mit SDK-Tag einzeln mit `<service>` und `<tag>` eintragen.
