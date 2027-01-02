# Updater und Migrationen

## CHANGELOG: Hinzugefügt
- **Prüfung der Migrationsnummern in der CI** (2027-01-02; neu `.github/scripts/check-migrations.sh`, `tests/Unit/Components/Update/MigrationNumbersTest.php`; geändert `.github/workflows/ci.yml`, `CONTRIBUTING.md`, `CONTRIBUTING.en.md`): Ein Shop führt beim Update nur Migrationen aus, deren Nummer über der zuletzt ausgeführten liegt. Die CI vergleicht deshalb mit dem jüngsten Versions-Tag und schlägt fehl, wenn eine neue Migration keine höhere Nummer hat oder eine ausgelieferte geändert oder gelöscht wurde.

## CHANGELOG: Behoben
- **Updater mit der Zeitzone des Shops** (2027-01-02; geändert `recovery/update/index.php`, `recovery/update/src/app.php`, `recovery/update/src/Utils.php`, `recovery/common/autoload.php`, `engine/Nuevo5/Components/Dbal/SessionTimeZone.php`): Der Updater rechnete im Browser immer mit `Europe/Berlin` und auf der Konsole mit der Zeitzone der `php.ini`, auch wenn in der `config.php` eine andere steht. Jetzt haben Updater, Datenbankverbindung und der Shop, den er am Ende startet, dieselbe Zeitzone.

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
- Der Updater liest nur `config.php`. Steht deine Konfiguration in einer `config_production.php` oder einer `config_<umgebung>.php`, übernimm sie vor dem Update in die `config.php` und verschiebe die andere Datei aus dem Ordner des Shops (`config_secrets.php` bleibt). Sonst kann der Updater eine andere Datenbank ändern als die des Shops.

## HANDBUCH: Entwicklung und Betrieb
### Zeitzone der Datenbankverbindung
- Updater: `recovery/update/index.php` gibt PHP beim Start die Zeitzone aus der `config.php` (`SessionTimeZone::useZoneOfShop()`). Sonst setzt sie dort niemand, auch nicht mit `date_default_timezone_set()`: Diese Funktion hätte Vorrang vor dem Kernel, den der Updater am Ende startet.

### Konfigurationsdatei im Updater
- Der Shop liest genau eine Datei: `config_<umgebung>.php`, wenn es sie gibt, sonst `config.php` (`engine/Shopware/Configs/Default.php`). Die Umgebung kommt im Browser aus `SHOPWARE_ENV`, auf der Konsole aus `--env` oder `SHOPWARE_ENV`, sonst gilt `production`.
- Der Updater liest immer `config.php` (`Shopware\Recovery\Update\Utils::getConfig()`). Er kennt die Umgebung nicht sicher: Der Webserver kann `SHOPWARE_ENV` je Adresse oder nur für `shopware.php` setzen, auf der Konsole fehlt es meist. Mit einer falsch geratenen Datei liefen die Migrationen in einer anderen Datenbank, zum Beispiel aus einer Testkopie heraus in der des Shops.
- Themes, Kennwörter und Attribut-Modelle bearbeitet er am Ende mit dem Kernel der Umgebung `production`. Dieser liest eine vorhandene `config_production.php`. Vor einem Update gehört deshalb alles in die `config.php`.

### Nummern der Migrationen
- `Shopware\Components\Migrations\Manager::getMigrationsForVersion()` überspringt ohne Meldung jede Migration, deren Nummer nicht über der höchsten abgeschlossenen in `s_schema_version` liegt.
- `.github/scripts/check-migrations.sh` vergleicht `_sql/migrations` mit dem jüngsten Versions-Tag, den der Stand enthält (`1.0.0-beta.1`, auch mit `v` oder `nuevo5-` davor). Es zählen nur Tags, deren Stand nuevo5 enthält, keine von Shopware 5. Ohne einen solchen Tag besteht die Prüfung mit einem Hinweis.
- Ein Release aus einem Zweig, der nicht in `main` enthalten ist, sieht die Prüfung nicht.
