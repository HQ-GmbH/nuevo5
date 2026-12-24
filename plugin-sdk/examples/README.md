<!-- SPDX-License-Identifier: MIT-0 -->
# Beispiele

Anleitung: [`docs/plugins/README.md`](../../docs/plugins/README.md). Lizenz MIT-0: übernehmen erlaubt, auch ohne Nennung.

## AcmeHello

Das kleinste Plugin mit einer Seite im neuen Backend, ohne Build. Ordner nach `custom/plugins/` kopieren, installieren, fertig.

## AcmeSizeAdvisor („Größenberater“)

Größentabellen für Artikel und Einkaufswelten.

| Erweiterungspunkt | Datei |
|---|---|
| Tabellen anlegen und entfernen | `AcmeSizeAdvisor.php`, `SizeTables.php` |
| Rechte, Manifest | `Resources/acl.xml`, `admin-src/public/extension.json` |
| Routen der Admin-API | `TablesController.php`, `AssignmentsController.php` |
| Seiten und Menü | `admin-src/TablesPage.vue`, `TablePage.vue`, `AssignPage.vue` |
| Reiter am Artikel, Karte an der Bestellung | `admin-src/ArticleTab.vue`, `OrderCard.vue` |
| Aktionen an vier Plätzen | `admin-src/main.ts` |
| Listenspalte mit eigener Darstellung | `SizeTableColumn.php`, `admin-src/TableCell.vue` |
| Kachel mit eigener Darstellung | `MissingTablesTile.php`, `admin-src/GapsTile.vue` |
| Bericht | `TableUsageReport.php` |
| Ereignis: Artikel gelöscht | `ArticleListener.php` |
| Eingehender Webhook mit Geheimnis | `HooksController.php` |
| Element für Einkaufswelten mit Formular | `SizeTableElement.php`, `SizeTableHandler.php`, `admin-src/SizeTableForm.vue` |
| Systemprüfung | `EmptyTablesCheck.php` |
| Shop ohne jQuery | `Resources/frontend/`, `Resources/views/`, `Resources/snippets/` |

Die Oberfläche muss einmal gebaut werden (Node.js 24). Im Repository:

```bash
cd plugin-sdk/examples/AcmeSizeAdvisor
npm install && npm run build
```

Danach den Ordner ohne `node_modules/` nach `custom/plugins/` kopieren und installieren. Wer außerhalb des Repositorys baut, legt `plugin-sdk/admin/` als `admin-sdk/` in das Plugin und trägt in `package.json` `file:./admin-sdk` ein.

Der Webhook erwartet eine Tabelle wie `{"name": "Hemden", "rows": [{"size": "M", "chest": [90, 96], "waist": [74, 80], "hip": [96, 102]}]}`, signiert nach [`docs/plugins/webhooks.md`](../../docs/plugins/webhooks.md).

Die Beispiele sind zugleich Tests des SDK (`tests/Unit/PluginSdk/PluginSdkExamplesTest.php`, `tests/Functional/PluginSdk/PluginSdkExampleTest.php`, `admin-app/tests/sdk-examples.test.ts`). Bitte nicht an eine Änderung des Kerns anpassen, ohne zu klären, ob sie auch Plugins anderer Hersteller bricht.
