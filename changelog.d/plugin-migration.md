# Plugin anpassen

## CHANGELOG: Hinzugefügt
- **Plugin anpassen: mehr automatischer Umbau** (2026-12-26; neu unter anderem `engine/Nuevo5/PluginMigration/Fix/Fixer/`, `Scanner/ConfigSecrets.php`, `engine/Nuevo5/Components/Log/LogRecordFactory.php`): 20 neue Regeln, 8 davon bauen selbst um. Neu umgebaut werden auch eigene PSR-7-Klassen, `PDO::FETCH_GROUP`, `new DBALException()`, umbenannte Ereignisklassen und `getExtendedType()` von Symfony, Typ-Konstanten von DBAL und direkte Aufrufe von Monolog-Prozessoren.
  *Plugin migration: 20 new rules, 8 of them rewrite the code. Own PSR-7 classes, `PDO::FETCH_GROUP`, `new DBALException()`, renamed Symfony event classes, `getExtendedType()`, DBAL type constants and direct calls of Monolog processors are now rewritten as well.*
- **Plugin anpassen: Meldungen zu Sicherheit und Einstellungen** (2026-12-26): Der Bericht nennt REST-API-Controller ohne Recht, ändernde Aktionen ohne CSRF-Token, Zugangsdaten im Klartext in der `config.xml` und unverschlüsselt gespeicherte Einstellungen.
  *Plugin migration: the report names REST API controllers without a permission check, changing actions without a CSRF token, access data shown in plain text in `config.xml` and settings that are stored unencrypted.*

## CHANGELOG: Geändert
- **Seite „Plugin anpassen“** (2026-12-26; `admin-app/src/features/plugins/PluginMigrationView.vue`, `engine/Nuevo5/AdminApi/Controller/PluginMigrationController.php`): Rückfragen vor Installieren und Löschen im Dialog, mit Hinweis auf blockierte Funde; Name des Plugins im Titel; Schaltflächen über dem Bericht; Meldung auf Deutsch, wenn die Datei zu groß ist; bis zu 300 Sekunden für große Plugins; auf dem Handy steht jeder Fund als eigener Block.
  *Page "Plugin anpassen": questions in a dialog, with a note about blocked findings; name of the plugin in the title; buttons above the report; own text if the file is too large; up to 300 seconds for large plugins; on a phone every finding is a block of its own.*

## CHANGELOG: Behoben
- **Seite „Plugin anpassen“: Lizenz** (2026-12-26; `admin-app/src/features/plugins/migration.ts`): Die Seite zeigte immer „keine Angabe“. Sie nennt jetzt die Lizenz mit ihrer Quelle.
  *Page "Plugin anpassen": the licence was always shown as "not stated"; it is now shown with its source.*
- **Plugin anpassen: voller Speicher** (2026-12-26; `engine/Nuevo5/PluginMigration/Migration/FileWriter.php`, `Archive/SafeZipExtractor.php`): War beim Entpacken oder Umbauen kein Speicherplatz mehr frei, entstanden ohne Meldung gekürzte Dateien. Der Shop bricht jetzt ab, nennt den Grund und behält keine halbe Kopie. Dasselbe Entpacken nutzen die Uploads von Plugins, Themes und Einkaufswelten.
  *Plugin migration: when the disk was full while unpacking or adapting, shortened files were left without a message. The shop now stops, names the reason and keeps no partial copy. The uploads of plugins, themes and shopping worlds use the same unpacking.*

## FEATURELISTE: Backend
<!-- ersetzt: Plugin-Migrationstool im neuen Backend -->
| Plugin-Migrationstool im neuen Backend (Seite „Plugin anpassen“) und über die Admin-API: Shopware-5-Plugin als ZIP hochladen, Bericht, Zustimmung des Herstellers, Vergleich, angepasstes Plugin als ZIP herunterladen oder direkt im Testshop installieren und aktivieren (vorhandene Plugins werden nie überschrieben); standardmäßig aus (Schalter in `config.php`), nur Administratoren; große Plugins im Hintergrund: offen | fertig (M1c1–M1c3) | Betreiber, Plugin-Anbieter | 2026-12-26 | [Plugin anpassen](docs/handbuch/plugin-anpassen.md) |

## FEATURELISTE: Umstieg von Shopware 5
| Plugin-Migrationstool: 20 weitere Regeln, davon acht mit Umbau, dazu Umbau eigener PSR-7-Klassen und Meldungen zu Sicherheit und Einstellungen | fertig | Plugin-Anbieter, Betreiber | 2026-12-26 | [Regeln, Stand 26.12.2026](docs/handbuch/STICHPUNKTE.md#plugin-migrationstool-regeln-2) |

## HANDBUCH: Entwicklung und Betrieb
### Regeln des Plugin-Migrationstools, Stand 26.12.2026
<a id="plugin-migrationstool-regeln-2"></a>
- Was: ergänzt und ändert die Tabelle im Abschnitt „Plugin-Migrationstool“. Wo beide abweichen, gilt diese.
- Neue Regeln:

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-type-constants-removed` | D1 | blockiert | Typ-Konstanten ohne Nachfolger in DBAL 4 |
| `dbal-exception-new` | D1 | geht nach Anpassung (Umbau) | new DBALException() |
| `orm-entity-extends-entity` | D1 | blockiert | Entität erweitert eine andere Entität |
| `orm-schema-filter` | D1 | blockiert | Filter für Tabellennamen mit einem regulären Ausdruck |
| `symfony-exception-event-methods` | D2 | geht nach Anpassung (Umbau) | getException() am Ereignis für Ausnahmen |
| `symfony-form-extended-type-manual` | D2 | blockiert | Form-Erweiterung mit getExtendedType(), Rückgabewert unklar |
| `psr3-exception-context` | D5 | geht nach Anpassung (Umbau) | Ausnahme als Kontext einer Log-Meldung |
| `nuevo5-api-controller-rights` | nuevo5 | geht | Controller der REST-API ohne eigenes Recht |
| `nuevo5-csrf-whitelist` | nuevo5 | geht | Ändernde Aktion ohne Prüfung des CSRF-Tokens |
| `nuevo5-document-link` | nuevo5 | blockiert | Beleg über einen Link ohne CSRF-Token |
| `nuevo5-config-plain-secret` | nuevo5 | geht | Einstellung mit Zugangsdaten im Klartext |
| `nuevo5-config-unencrypted` | nuevo5 | geht | Geheime Einstellung wird unverschlüsselt gespeichert |
| `nuevo5-config-sql` | nuevo5 | geht | Einstellungen direkt aus der Datenbank |
| `php-functions-without-effect` | PHP | geht (Umbau) | Aufruf ohne Wirkung |
| `php-utf8-functions` | PHP | geht (Umbau) | utf8_encode() oder utf8_decode() |
| `php81-null-argument` | PHP | geht (Umbau) | null für einen Parameter, der es nicht annimmt |
| `php80-optional-before-required` | PHP | geht (Umbau) | Vorgabewert vor einem Pflichtparameter |
| `php82-dynamic-property` | PHP | geht (Umbau) | Nicht deklarierte Eigenschaft |
| `library-service-class-missing` | D5 | blockiert | Dienst mit einer Klasse, die nuevo5 nicht enthält |
| `psr7-return-types-manual` | D5 | blockiert | Eigene PSR-7-Klasse ohne Rückgabetypen, Umbau unklar |

- Geänderte Regeln:

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-result-fetch-removed` | D1 | geht nach Anpassung (Umbau) | Entfernte Abrufmethoden am DBAL-Ergebnis |
| `dbal-result-fetch-manual` | D1 | blockiert | Entfernte Abrufmethoden am DBAL-Ergebnis mit anderem Abrufmodus |
| `dbal-type-constants` | D1 | geht nach Anpassung (Umbau) | Typ-Konstanten an Doctrine\DBAL\Types\Type |
| `dbal-removed-classes` | D1 | blockiert | Entfernte Klassen von Doctrine DBAL |
| `symfony-removed-event-classes` | D2 | geht nach Anpassung (Umbau) | Umbenannte Ereignisklassen von Symfony |
| `symfony-form-extended-type` | D2 | geht nach Anpassung (Umbau) | Form-Erweiterung mit getExtendedType() |
| `monolog-processor-array-call` | D5 | geht nach Anpassung (Umbau) | Prozessor von Monolog mit einem Array aufgerufen |
| `psr7-return-types` | D5 | geht nach Anpassung (Umbau) | Eigene PSR-7-Klasse ohne Rückgabetypen (psr/http-message 2) |
| `php-deprecated-functions` | PHP | geht | Veraltete PHP-Funktion |

- `PDO::FETCH_GROUP` wird zu `Nuevo5\Components\Dbal\GroupedResult`. Die Klasse liefert dasselbe wie PDO, auch bei doppelten Spaltennamen (`SELECT id, a.*`).
- Prozessoren von Monolog, die ein Plugin direkt mit einem Array aufruft: `$processor(LogRecordFactory::fromArray($record))->toArray()` (`Nuevo5\Components\Log\LogRecordFactory`).
- PSR-7-Klassen: Umgebaut wird nur, wenn jeder Rückgabewert sicher zum Typ passt. Das Tool liest dafür Typen von Eigenschaften und Parametern und die Werte privater Eigenschaften. Sonst meldet `psr7-return-types-manual` Methode und Typ.
- Anonyme Klassen werden bei überschriebenen Methoden mitgeprüft.
- Abgleich mit Shopware 5.7.20 am 26.12.2026 (Blöcke und Vorlagen von Bare und Responsive, Dienst-IDs, Ereignisse, jQuery-Plugins der Storefront): nichts davon fehlt in nuevo5, deshalb gibt es dafür keine Regel. Nicht verglichen: Parameter der Ereignisse und Inhalte der Blöcke.
- Entitäten des Kerns (`Resources/core-entities.php`) erzeugt `build/plugin-migration/generate-core-data.php`.

### psr/http-message 2: Änderungen für Plugins
- Seit 26.12.2026 ergänzt das Plugin-Migrationstool die Rückgabetypen eigener PSR-7-Klassen (`psr7-return-types`). Der Satz „Noch kein automatischer Umbau“ oben gilt nicht mehr.
