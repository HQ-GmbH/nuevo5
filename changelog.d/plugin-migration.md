# Plugin-Migrationstool

## CHANGELOG: Hinzugefügt
- **Plugin-Migrationstool: Fälle aus vier Zahlungs-Plugins** (2026-12-24; `engine/Nuevo5/PluginMigration/Resources/rules.php`, `engine/Nuevo5/PluginMigration/Resources/types.php`, `engine/Nuevo5/PluginMigration/Rule/RuleSet.php`, `engine/Nuevo5/PluginMigration/Scanner/`, `engine/Nuevo5/PluginMigration/Fix/`, `engine/Nuevo5/PluginMigration/Plugin/`, `engine/Nuevo5/PluginMigration/Report/TextRenderer.php`, `engine/Nuevo5/PluginMigration/Support/ReceiverName.php`, `engine/Nuevo5/Commands/AbstractPluginMigrationCommand.php`, `admin-app/src/features/plugins/`, `docs/admin-api/openapi/plugin-migration.yaml`, `docs/handbuch/plugin-anpassen.md`): zehn neue Regeln und acht neue Umbauten, z. B. für Zahlen in `QueryBuilder::set()`, Spalten `decimal` ohne `precision`/`scale`, neue `{block}` mit `{$smarty.block.parent}`, `getEntity()` an Doctrine-Ereignissen und `<deprecated>` ohne Attribute. Zweige, die in nuevo5 sicher nie laufen, meldet das Tool nicht mehr. Importe in Klammern (`use Doctrine\DBAL\{…}`) prüft es jetzt mit. Fehlt im Plugin-Ordner eine Lizenzdatei, sagt es das.
  *Plugin migration tool: ten new rules and eight new rewrites from four payment plugins, e.g. numbers in `QueryBuilder::set()`, `decimal` columns without `precision`/`scale`, new `{block}`s with `{$smarty.block.parent}`, `getEntity()` of Doctrine events and `<deprecated>` without attributes. Branches that certainly never run in nuevo5 are no longer reported. Group imports (`use Doctrine\DBAL\{…}`) are checked as well. The tool points out plugin folders without a licence file.*

## CHANGELOG: Behoben
- **`plugin.xml` mit Auszeichnung in `description` und `changes`** (2026-12-24; `engine/Nuevo5/Components/Plugin/PluginXmlSchemaValidator.php`): Elemente wie `<br/>` in diesen Texten werden wieder angenommen. Shopware 5.7.20 nahm sie an, wenn das Element nicht an der im Schema vorgesehenen Stelle stand (z. B. nach `<compatibility>`); nuevo5 nimmt sie überall an. Gelesen wird nur der Text; alle anderen Prüfungen bleiben.
  *`plugin.xml` with markup in `description` and `changes`: elements such as `<br/>` in these texts are accepted again. Shopware 5.7.20 accepted them if the element was not at the place the schema expected (e.g. after `<compatibility>`); nuevo5 accepts them everywhere. Only the text is read; all other checks stay.*

## FEATURELISTE: Umstieg von Shopware 5
| Plugin-Migrationstool: Regeln und Umbauten aus vier quelloffenen Zahlungs-Plugins (DBAL 4, ORM 3, Smarty 4, Monolog 3, Symfony 7), Hinweis auf fehlende Lizenzdatei | in Arbeit | Plugin-Anbieter, Betreiber | 2026-12-24 | [Plugin-Migrationstool](docs/handbuch/STICHPUNKTE.md#plugin-migrationstool-regeln) |

## HANDBUCH: Plugin-Anbieter
### plugin.xml und libxml2
- Auszeichnung in Texten (seit 24.12.2026): `<description>` und `<changes>` dürfen Elemente wie `<br/>` oder `<b>` enthalten, an jeder Stelle der Datei. Der Shop liest nur den Text („a`<br/>`b“ wird „ab“), wie Shopware 5.7.20; Formatierung geht nur als maskierter Text oder in `<![CDATA[…]]>`. In allen anderen Elementen bleiben Unterelemente ein Fehler, ebenso unbekannte Attribute.

### Plugin-Migrationstool
- Neue Regeln aus vier Zahlungs-Plugins (24.12.2026). „(Umbau)“: baut `nuevo5:plugin:migrate:apply` selbst um.

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-querybuilder-value` | D1 | geht nach Anpassung (Umbau) | `QueryBuilder::set()`/`setValue()` mit Zahl oder Wahrheitswert |
| `dbal-driver-connection-type` | D1 | geht nach Anpassung (Umbau) | Typangabe oder Import `Doctrine\DBAL\Driver\Connection` |
| `dbal-driver-connection-class` | D1 | blockiert | `Doctrine\DBAL\Driver\Connection` im Code (eigene Treiberklasse, `::class`) |
| `dbal-driver-statement-type` | D1 | blockiert | Typangabe `Doctrine\DBAL\Driver\Statement` |
| `dbal-driver-statement-import` | D1 | geht | Import von `Doctrine\DBAL\Driver\Statement`, der im Code nicht vorkommt |
| `orm-decimal-precision` | D1 | geht nach Anpassung (Umbau) | Spalte `decimal` ohne `precision` oder `scale` |
| `orm-metadata-cache-impl` | D1 | geht nach Anpassung (Umbau) | `getMetadataCacheImpl()`, `getQueryCacheImpl()`, `getResultCacheImpl()` |
| `orm-event-args-entity` | D1 | geht nach Anpassung (Umbau) | `getEntity()`, `getEntityManager()` an Doctrine-Ereignissen |
| `symfony-xml-deprecated-without-package` | D2 | geht nach Anpassung (Umbau) | `<deprecated>` ohne `package` und `version` |
| `smarty-inner-block-parent` | D3 | geht nach Anpassung (Umbau) | Neuer `{block}` mit `{$smarty.block.parent}` in einem überschriebenen Block |
| `monolog-processor-array-call` | D5 | blockiert | Prozessor von Monolog mit einem Array aufgerufen |
| `nuevo5-attribute-type-int` | nuevo5 | geht (Umbau) | Freitextfeld mit dem Typ `int` statt `integer` |

- `dbal-querybuilder-value`: DBAL 4 verlangt eine Zeichenkette. Gemeldet wird nur in Dateien mit `declare(strict_types=1)`; ohne die Angabe wandelt PHP den Wert um. `values()` prüft die Werte nicht und nimmt weiter Zahlen an.
- `orm-decimal-precision`: Shopware 5.7.20 (Doctrine DBAL 2.13.9) legte solche Spalten als `NUMERIC(10, 0)` an, also ohne Nachkommastellen; Beträge rundet die Datenbank auf ganze Einheiten. Das Tool schreibt `precision=10, scale=0` und ändert damit nichts am Verhalten. Für Beträge mit Cent muss der Hersteller `scale` erhöhen und vorhandene Tabellen selbst anpassen.
- `fetchAll(PDO::FETCH_GROUP | PDO::FETCH_UNIQUE)` und `FETCH_UNIQUE` allein werden zu `fetchAllAssociativeIndexed()`; `FETCH_GROUP` ohne `FETCH_UNIQUE` bleibt eine Meldung mit Beispiel. `$x->execute()->fetchAll(PDO::FETCH_…)` meldet das Tool auch, wenn der Typ von `$x` unbekannt ist, und es liest `@return` an Methoden derselben Klasse.
- `smarty-inner-block-parent`: Der Umbau entfernt nur die Tags des inneren Blocks. Fremde Themes und Plugins verlieren damit diesen Block als Ansatzpunkt. Blöcke mit weiteren Angaben (`append`, `nocache` …) meldet das Tool nur. Gemeldet wird nur, wenn der innere Name in keiner Vorlage des Shops und in keiner anderen Vorlage des Plugins steht.
- Zweige, die nie laufen: `if` mit `version_compare()` auf die Shopware-Version, mit `assertMinimumVersion()` oder mit `!class_exists()`/`!interface_exists()` auf eine vorhandene Klasse des Kerns (nicht `Shopware_Plugins_…`). Die Version nimmt das Tool aus den Release-Angaben des Shops, in dem es läuft. In einer Installation aus dem Git-Repository steht dort nur ein Platzhalter; `version_compare()` hält ihn für älter als jede Version, deshalb laufen dort die alten Zweige, und das Tool meldet sie weiter.
- Lizenzdatei: Der Bericht (Text, JSON-Feld `plugin.licenseFile`) weist darauf hin, wenn im Plugin-Ordner keine Lizenzdatei liegt. Manche Hersteller veröffentlichen sie nur in ihrem Repository.
