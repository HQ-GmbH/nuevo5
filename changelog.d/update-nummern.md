# Updater und Migrationen

## CHANGELOG: Hinzugefügt
- **Prüfung der Migrationsnummern in der CI** (2027-01-02; neu `.github/scripts/check-migrations.sh`, `tests/Unit/Components/Update/MigrationNumbersTest.php`; geändert `.github/workflows/ci.yml`, `CONTRIBUTING.md`, `CONTRIBUTING.en.md`): Ein Shop führt beim Update nur Migrationen aus, deren Nummer über der zuletzt ausgeführten liegt, und von zweien mit derselben Nummer nur eine. Die CI vergleicht deshalb mit dem jüngsten Versions-Tag und schlägt fehl, wenn eine neue Migration keine höhere Nummer hat, eine ausgelieferte geändert oder gelöscht wurde oder eine Nummer doppelt vorkommt.

## CHANGELOG: Behoben
- **Updater mit der Zeitzone des Shops** (2027-01-02; geändert `recovery/update/src/Utils.php`, `recovery/update/src/app.php`, `recovery/common/autoload.php`, `engine/Nuevo5/Components/Dbal/SessionTimeZone.php`): Der Updater rechnete im Browser immer mit `Europe/Berlin` und auf der Konsole mit der Zeitzone der `php.ini`, auch wenn in der `config.php` eine andere steht. Jetzt haben Updater, Datenbankverbindung und der Shop, den er am Ende startet, dieselbe Zeitzone. Eine Zeitzone, die PHP nicht kennt, meldet er vor dem ersten Schritt. Bisher brach er erst nach den Migrationen ab, und der Shop blieb im Wartungsmodus.
- **Updater führt die `config.php` nur einmal aus** (2027-01-02; geändert `recovery/update/src/Utils.php`, `recovery/update/src/DependencyInjection/Container.php`, `engine/Shopware/Components/ConfigLoader.php`): Mit einem `define()` oder einer Funktion in der `config.php` brach das Update auf der Konsole nach den Migrationen ab.
- **Updater: Meldungen aus der `config.php` nur mit Zugangscode** (2027-01-02; geändert `recovery/update/src/app.php`): War in `recovery/update/config/config.php` die Prüfung der IP-Adresse eingeschaltet (`check.ip`), konnten sie vor der Seite für den Zugangscode erscheinen.

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
- Der Updater liest nur `config.php`. Steht deine Konfiguration in einer `config_production.php` oder einer `config_<umgebung>.php`, übernimm sie vor dem Update in die `config.php` und verschiebe die andere Datei aus dem Ordner des Shops (`config_secrets.php` bleibt). Sonst kann der Updater eine andere Datenbank ändern als die des Shops.
- Meldet der Updater „Unknown time zone“, steht in der `config.php` unter `phpsettings` bei `date.timezone` ein Name, den PHP nicht kennt. Berichtige ihn und starte das Update erneut, zum Beispiel mit `Europe/Berlin`.

## HANDBUCH: Entwicklung und Betrieb
### Zeitzone der Datenbankverbindung
- Updater: `Shopware\Recovery\Update\Utils::getConnection()` gibt PHP die Zeitzone aus der `config.php` (`SessionTimeZone::useZoneOfShop()`), bevor die Verbindung entsteht. Auf der letzten Seite im Browser setzt sie der Kernel. Sonst setzt sie dort niemand, auch nicht mit `date_default_timezone_set()`: Diese Funktion hätte Vorrang vor dem Kernel, den der Updater am Ende startet. Seiten ohne Datenbank haben die Zeitzone der `php.ini`.

### Konfigurationsdatei im Updater
- Der Shop liest genau eine Datei: `config_<umgebung>.php`, wenn es sie gibt, sonst `config.php` (`engine/Shopware/Configs/Default.php`). Die Umgebung kommt im Browser aus `SHOPWARE_ENV`, auf der Konsole aus `--env` oder `SHOPWARE_ENV`, sonst gilt `production`.
- Der Updater liest immer `config.php` (`Shopware\Recovery\Update\Utils::getConfig()`). Er kennt die Umgebung nicht sicher: Der Webserver kann `SHOPWARE_ENV` je Adresse oder nur für `shopware.php` setzen, auf der Konsole fehlt es meist. Mit einer falsch geratenen Datei liefen die Migrationen in einer anderen Datenbank, zum Beispiel aus einer Testkopie heraus in der des Shops.
- Je Prozess läuft die `config.php` nur einmal, denn sie kann Konstanten und Funktionen enthalten. Was der Updater gelesen hat, übernimmt der Kernel (`ConfigLoader::useExecuted()`).
- Im Browser wird sie erst nach der Prüfung des Zugangscodes gelesen. Meldungen aus ihr enthalten Pfade des Servers.
- Themes, Kennwörter und Attribut-Modelle bearbeitet er am Ende mit dem Kernel der Umgebung `production`. Dieser liest eine vorhandene `config_production.php`. Vor einem Update gehört deshalb alles in die `config.php`.

### Nummern der Migrationen
- `Shopware\Components\Migrations\Manager::getMigrationsForVersion()` überspringt ohne Meldung jede Migration, deren Nummer nicht über der höchsten abgeschlossenen in `s_schema_version` liegt. Von zwei Migrationen mit derselben Nummer läuft nur eine, ebenfalls ohne Meldung.
- `.github/scripts/check-migrations.sh` vergleicht `_sql/migrations` mit dem jüngsten Versions-Tag, den der Stand enthält (`1.0.0-beta.1`, auch mit `v` oder `nuevo5-` davor). Es zählen nur Tags, deren Stand nuevo5 enthält, keine von Shopware 5. Ohne einen solchen Tag prüft das Skript nur auf doppelte Nummern.
- Ein Release aus einem Zweig, der nicht in `main` enthalten ist, sieht die Prüfung nicht.
