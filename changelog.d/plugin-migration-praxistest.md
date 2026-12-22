# Plugin-Migrationstool: Praxistest mit echten Plugins

## CHANGELOG: Behoben
- **`SchemaTool::updateSchema()` eines Plugins löscht keine Tabellen des Shops mehr** (2026-12-22; neu `engine/Nuevo5/Components/Dbal/SchemaToolTableFilter.php`; geändert `engine/Shopware/Components/DependencyInjection/Bridge/Db.php`, `custom/project/HQGmbHEnterpriseSearch/HQGmbHEnterpriseSearch.php`): Plugins legen ihre Tabellen üblicherweise mit `updateSchema($klassen, true)` an. Doctrine ORM 3 kennt das zweite Argument nicht mehr; ohne diesen Schutz löschte der Aufruf bei der Installation alle Tabellen, die nicht zum Plugin gehören. Betroffen war auch die mitgelieferte Enterprise Suche.
  *`SchemaTool::updateSchema()` called by a plugin no longer drops the tables of the shop.*
- **Dienste, die keine Objekte sind, funktionieren als Argument und mit `getValue()`** (2026-12-22; `engine/Shopware/Components/DependencyInjection/Container.php`, `engine/Shopware/Components/DependencyInjection/LegacyPhpDumper.php`): Betrifft die Konfiguration eines Plugins als öffentlicher Dienst (`getByPluginName`); vorher `TypeError`.
  *Services that are no objects (plugin configuration) work as arguments and with `getValue()`.*
- **Neue Tabellen übernehmen die eingestellte Sortierung** (2026-12-22; `engine/Shopware/Components/DependencyInjection/Bridge/Db.php`): Doctrine DBAL 4 liest `defaultTableOptions.collation` statt `collate`; der Kern übersetzt die Angabe. Vorher bekamen Tabellen von Plugins die Standardsortierung der Datenbank, Vergleiche mit Kerntabellen brachen mit „Illegal mix of collations“ ab.
  *New tables get the configured collation again (`collate` is passed on as `collation`).*
- **Enterprise Suche lässt sich wieder installieren** (2026-12-22; `custom/project/HQGmbHEnterpriseSearch/Models/Statistics.php`, `SynonymGroups.php`): Die Spalten für Shop und Product Stream haben jetzt denselben Typ wie im Kern (ohne Vorzeichen); vorher brach die Installation beim Anlegen der Fremdschlüssel ab.
  *The bundled Enterprise Search can be installed again (column types of the foreign keys).*
- **Plugin-Migrationstool: Fehlalarme und Plugin-Name** (2026-12-22; `engine/Nuevo5/PluginMigration/`): Funde in der Testsuite eines Plugins entscheiden nicht mehr über das Ergebnis, die PHP-Bedingung in `composer.json` ist nur noch ein Hinweis, eine mitgelieferte Kopie von Smarty ergibt einen Fund statt vieler, Rundungen werden nur bei möglichen Geldbeträgen gemeldet. Heißt der Ordner im ZIP `<Name>-master` o. ä., bekommt die Kopie den Namen des Plugins.
  *Plugin migration tool: fewer false positives; the copy gets the technical name of the plugin.*

## CHANGELOG: Hinzugefügt
- **Plugin-Migrationstool: 13 neue Regeln und sechs neue Umbauten** (2026-12-22; `engine/Nuevo5/PluginMigration/`, neu `build/plugin-migration/generate-core-data.php`, `Resources/signatures.php`, `Resources/core-services.php`): fehlende Rückgabetypen an überschriebenen Methoden, `execute()` von Konsolenbefehlen, private Dienste, Dienste ohne Objekt, `new Process()` mit Zeichenkette, `implode()`, `DBALException`, fehlende Klassen, SQLLogger.
  *Plugin migration tool: 13 new rules and six new automatic rewrites.*
- **Brücken `bindParam()` und `rowCount()` an vorbereiteten Anweisungen** (2026-12-22; `engine/Library/Doctrine/Nuevo5/Dbal/Statement.php`): in Doctrine DBAL 4 entfernt, laufen mit Deprecation weiter.
  *Bridges for `Statement::bindParam()` and `Statement::rowCount()`.*

## FEATURELISTE: Entwicklung und CI
| Plugin-Migrationstool: Regeln und Umbauten nach einem Praxistest mit neun quelloffenen Plugins (Rückgabetypen, Konsolenbefehle, private Dienste, fehlende Klassen, weniger Fehlalarme) | in Arbeit | Plugin-Anbieter, Betreiber | 2026-12-22 | [Plugin-Migrationstool](docs/handbuch/STICHPUNKTE.md#plugin-migrationstool) |

## HANDBUCH: Plugin-Anbieter
### Plugin-Migrationstool
| `dbal-exception-name` | D1 | geht nach Anpassung (Umbau) | Doctrine\DBAL\DBALException in use, catch, instanceof oder Typangabe |
| `dbal-statement-legacy-methods` | D1 | geht | bindParam() und rowCount() an vorbereiteten Anweisungen |
| `dbal-sql-logger` | D1 | blockiert | SQLLogger von Doctrine DBAL |
| `orm-schema-tool-save-mode` | D1 | geht | SchemaTool::updateSchema() mit zweitem Argument |
| `symfony-container-get-value-manual` | D2 | blockiert | get() für Werte, die keine Objekte sind, an einem unbekannten Objekt |
| `symfony-private-service` | D2 | geht nach Anpassung (Umbau) | Eigener Dienst ist nicht öffentlich, wird aber aus dem Container gelesen |
| `symfony-command-execute-return-manual` | D2 | blockiert | Konsolenbefehl ohne Rückgabetyp int an execute(), Rückgabewert unklar |
| `library-return-type` | D2 | geht nach Anpassung (Umbau) | Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns |
| `library-return-type-manual` | D2 | blockiert | Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns, Umbau unklar |
| `library-class-missing` | D5 | blockiert | Klasse, die nuevo5 nicht enthält |
| `symfony-process-argument` | D2 | geht | new Process() mit unbekanntem Argument |
| `smarty-bundled-copy` | D3 | blockiert | Eigene Kopie von Smarty im Plugin |
| `php-implode-order` | PHP | geht nach Anpassung (Umbau) | implode() mit dem Trennzeichen als zweitem Argument |

Geändert am 22.12.2026 nach einem Praxistest mit echten Plugins; wo die Tabelle oben abweicht, gilt:

- `symfony-container-get-value`, `symfony-command-execute-return-type` und `symfony-process-string` baut das Tool jetzt um („geht nach Anpassung“). Stellen, bei denen der Umbau nicht sicher ist, melden die Regeln mit der Endung `-manual` bzw. `symfony-process-argument`.
- `plugin-composer-php` und `nuevo5-core-service-override` ergeben „geht“. Die PHP-Bedingung wertet der Plugin-Manager nicht aus; ein ersetzter Kerndienst läuft, solange die Klasse zur Schnittstelle passt. Die zweite Regel meldet nur noch Dienste, die es im Kern gibt (`Resources/core-services.php`).
- `dbal-removed-classes` meldet `DBALException` nur noch dort, wo der Code sie erzeugt oder erweitert (`new`, `extends`), und `new Doctrine\DBAL\Exception` (ein Interface). `dbal-parameter-colon` gilt nicht für den QueryBuilder des ORM.
- `nuevo5-rounding` meldet nur Stellen, an denen nach den Namen oder zwei Nachkommastellen Geldbeträge gerundet werden können.
- Testsuite: Funde unter `tests/` in der Plugin-Wurzel zählen als „geht“, weil dieser Code nicht im Shop läuft; die Meldung nennt das.
- Rückgabetypen: `Resources/signatures.php` enthält die nativen Rückgabetypen der Methoden von Kern, Symfony, Doctrine, Monolog, PSR, Flysystem und Laminas, die ein Plugin überschreiben kann. Fehlt der Typ im Plugin, bricht PHP beim Laden der Klasse ab, im ungünstigen Fall in jeder Anfrage. Das Tool ergänzt ihn nur, wenn jeder Weg durch die Methode einen passenden Wert liefert (Literale, Vergleiche, Funktionen und Methoden mit bekanntem Typ, Weitergabe an dieselbe Methode eines umhüllten Objekts). Bei `void` bleibt ein zurückgegebener Aufruf als Anweisung stehen; bei `execute()` werden fehlende Werte, `null` und Wahrheitswerte zu 0.
- Fehlende Klassen: Geprüft wird über den Autoloader von Composer, ohne eine Klasse zu laden. Bringt das Plugin `vendor/autoload.php` mit oder prüft es mit `class_exists()`, entfällt der Fund. In einer Entwicklungsinstallation (mit den Paketen aus `require-dev`) kann eine Klasse vorhanden sein, die im Release-Paket fehlt.
- Name: Der Plugin-Name kommt aus der Hauptklasse (`<Name>.php` mit Namensraum und Klasse `<Name>`), sonst aus dem Ordner.
- Nach einem Update von Composer-Paketen: `php build/plugin-migration/generate-core-data.php`.

### Doctrine ORM 3 / DBAL 4: Änderungen für Plugins
- `SchemaTool::updateSchema($klassen, true)` (Stand 22.12.2026): ORM 3 hat das zweite Argument (`$saveMode`) entfernt; PHP übergeht es ohne Meldung, und ORM 3 löscht dann alle Tabellen, die nicht zu den übergebenen Klassen gehören. Die Verbindung von nuevo5 verhindert das mit `Nuevo5\Components\Dbal\SchemaToolTableFilter`: `updateSchema()` und `getUpdateSchemaSql()` vergleichen nur die Tabellen der übergebenen Klassen. An einer selbst aufgebauten Verbindung (`DriverManager::getConnection()`) fehlt dieser Schutz, ebenso wenn ein Plugin den Filter mit `setSchemaAssetsFilter()` durch einen eigenen ersetzt, der alles zulässt; ein eigener Filter ruft deshalb den vorhandenen mit auf. Alle Tabellen der Datenbank auf einmal abzugleichen, ist damit nicht mehr möglich.
- `Statement::bindParam()` und `rowCount()` (Stand 22.12.2026): Anders als oben angegeben, sind beide jetzt überbrückt und melden eine Deprecation (`dbal-statement-bindparam`, `dbal-statement-rowcount`). `bindParam()` liest die Variable erst beim Ausführen; ein späteres `bindValue()` für denselben Parameter ersetzt sie. Ersatz: `bindValue()` bzw. der Rückgabewert von `executeStatement()`.
- Sortierung neuer Tabellen (Stand 22.12.2026): DBAL 4 liest nur `defaultTableOptions.collation`. Der Kern übernimmt dafür `collate`, wenn `collation` fehlt; ohne das galt die Vorgabe `utf8_unicode_ci` nicht. Passt die Sortierung nicht zum Zeichensatz (`config.php` ändert nur `charset`), gilt die Standardsortierung des Zeichensatzes. Tabellen, die ein Plugin vorher angelegt hat, behalten ihre Sortierung; bei „Illegal mix of collations“ umstellen mit `ALTER TABLE … CONVERT TO CHARACTER SET utf8 COLLATE utf8_unicode_ci`.

### Symfony 6.4/7.4: Änderungen für Plugins
- Konfiguration des Plugins als Dienst (Stand 22.12.2026): Ein Dienst mit `<factory service="shopware.plugin.cached_config_reader" method="getByPluginName"/>` ist ein Array. Als Argument anderer Dienste funktioniert er unverändert, auch öffentlich; aus dem Container liest ihn `getValue()` statt `get()`.
