# Plugin-SDK: Spalten und Aktionen in Listen

## CHANGELOG: Hinzugefügt
- **Spalten von Plugins in den Listen der Kunden, Bestellungen und Artikel** (2026-12-24; neu `engine/Nuevo5/PluginSdk/Listing/`, `engine/Nuevo5/AdminApi/Listing/ExtraColumns.php`, `admin-app/src/extensions/listColumns.ts`, `docs/plugins/listen.md`; geändert die drei Controller, `engine/Nuevo5/AdminApi/ListExport/`, `engine/Nuevo5/AdminApi/UserSettings/BackendUserSettings.php`, `admin-app/src/components/ResourceList.vue`): Ein Dienst mit dem Tag `nuevo5.plugin_sdk.list_column` liefert die Werte einer ganzen Seite auf einmal. Benutzer schalten die Spalten in der Spaltenauswahl ein; Ansichten und Export enthalten sie. Ein fehlerhaftes oder langsames Plugin verliert nur seine Werte, ein Export bricht mit einer Meldung ab. Ohne eingeblendete Spalte wird kein Plugin nach Werten gefragt.
  *Plugin SDK: columns of plugins in the lists of customers, orders and articles, with one call per page, in saved views and exports. A faulty or slow plugin only loses its values, an export stops with a message.*
- **Aktionen von Plugins in Listen** (2026-12-24; neu `admin-app/src/extensions/actions.ts`, `ListActionMenu.vue`): Plugins können Aktionen für eine Zeile, für ausgewählte Zeilen und für die ganze Liste anbieten. Rückfrage, Sperre, Meldung und Fehlschläge zeigt das Backend.
  *Plugins can offer actions for a row, for the selected rows and for the whole list.*

## FEATURELISTE: Backend
| Plugin-SDK: Spalten und Aktionen von Plugins in den Listen der Kunden, Bestellungen und Artikel, auch in Ansichten und Export | in Arbeit | Plugin-Anbieter | 2026-12-24 | [Spalten und Aktionen in Listen](docs/handbuch/STICHPUNKTE.md#plugin-listen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Spalten von Plugins in Listen
- Was: Plugins können den Listen der Kunden, Bestellungen und Artikel Spalten hinzufügen. Sie sind meist ausgeblendet, höchstens 10 lassen sich gleichzeitig einblenden.
- Wo: Spaltenauswahl über der Liste, Abschnitt „Spalten von Plugins“. Ansichten und Export enthalten die eingeblendeten Spalten.
- Zeigt eine Spalte „–“ und ein Hinweis nennt das Plugin, ließen sich die Werte nicht lesen; Einzelheiten stehen im Log des Shops. Die Liste funktioniert weiter. Für einen Export die Spalte ausblenden.
- Nach diesen Spalten lässt sich nicht sortieren oder filtern.

## HANDBUCH: Plugin-Anbieter
### Spalten und Aktionen in Listen
<a id="plugin-listen"></a>
- Was: Ein Dienst mit dem Tag `nuevo5.plugin_sdk.list_column` fügt der Liste der Kunden, Bestellungen oder Artikel Spalten hinzu. `sdk.actions.add()` bietet Aktionen für eine Zeile, für ausgewählte Zeilen und über der Liste an.
- Regeln: alle Werte einer Seite mit einer Abfrage lesen, keine anderen Server aufrufen, höchstens 2 Sekunden je Dienst. In der Artikelliste keine personenbezogenen Daten.
- Achtung: Name der Spalte und Präfix des Plugins nie ändern, Benutzer haben sie in Ansichten gespeichert.
- Anleitung: `docs/plugins/listen.md`.
