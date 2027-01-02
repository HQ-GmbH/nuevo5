# Zeitzone der Datenbank

## CHANGELOG: Behoben
- **Datenbank und PHP haben dieselbe Uhrzeit** (2027-01-02; neu `engine/Nuevo5/Components/Dbal/SessionTimeZone.php`; geändert `engine/Shopware/Components/DependencyInjection/Bridge/Db.php`, `engine/Shopware/Configs/Default.php`, `engine/Nuevo5/Commands/BackgroundRunsWorkCommand.php`, `engine/Nuevo5/AdminApi/SystemInfo/ServerRequirements.php`, `recovery/common/autoload.php`, `recovery/update/index.php`, `recovery/update/src/Utils.php`, `admin-app/src/features/system-info/i18n.ts`, `admin-app/src/features/system-check/i18n.ts`): Lief der Datenbank-Server in einer anderen Zeitzone als PHP, oft in Weltzeit, lieferten `NOW()` und `CURDATE()` eine andere Uhrzeit und kurz nach Mitternacht einen anderen Tag. Betroffen waren unter anderem das Datum von Belegen und damit der Zeitraum des DATEV-Exports, Tageswerte der Startseite und die Gültigkeit von Gutscheinen und Einkaufswelten. Ohne `db.timezone` in der `config.php` gibt der Shop seinen Verbindungen jetzt die Zeitzone von PHP, ebenso der Updater. Vorhandene Einträge werden nicht umgerechnet.
  *The database connection now uses the time zone of PHP unless `db.timezone` is set. Before, `NOW()` and `CURDATE()` gave another time, and shortly after midnight another day, if the database server ran in another time zone. Existing entries are not converted.*
- **Ostern in der Feiertagstabelle** (2027-01-02; `engine/Shopware/Components/HolidayTableUpdater.php`): War das Betriebssystem des Servers der Zeitzone von PHP voraus, lagen Ostern und alle davon abhängigen Feiertage der Versandarten einen Tag zu früh.
  *Easter and the holidays that depend on it were a day early if the operating system was ahead of the time zone of PHP.*
- **Update in der Konsole: Migrationen mit dem neuen Ablauf** (2027-01-02; `recovery/update/index.php`): Der Updater führte sie dort noch mit der Klasse des alten Shops aus. Korrekturen daran wirkten erst beim übernächsten Update.
  *Updates on the console ran the migrations with the class of the old shop, so corrections to it came one update late.*

## HANDBUCH: Betreiberinnen und Betreiber
### Uhrzeit der Datenbank
- Was: Shop und Datenbank rechnen seit 02.01.2027 mit derselben Uhrzeit, der von PHP (`phpsettings` > `date.timezone` in der `config.php`, sonst `Europe/Berlin`). Einzustellen ist nichts.
- Lief die Datenbank schon bisher in dieser Zeitzone, ändert sich nichts.
- Lief sie in einer anderen, oft in Weltzeit: Neue Einträge haben ab dem Update die richtige Uhrzeit. **Alte Einträge bleiben, wie sie sind**, bei Weltzeit eine Stunde (Winter) oder zwei Stunden (Sommer) zu früh. Das betrifft z. B. Bestellungen, Statistiken und das Datum von Belegen, die kurz nach Mitternacht entstanden sind. Auswertungen über den Tag des Updates hinweg können deshalb um diese Stunden abweichen.
- Vor einem DATEV-Export: Belege, die in den ersten ein bis zwei Stunden eines Monats entstanden sind, können aus der Zeit vor dem Update noch im Vormonat stehen.
- Einmalig beim Update von Weltzeit: Angemeldete Kundinnen und Kunden müssen sich meist neu anmelden, der Warenkorb bleibt. Links zum Zurücksetzen des Passworts, die kurz vorher verschickt wurden, können abgelaufen sein; dann neu anfordern. Eine laufende Anmeldesperre eines Kundenkontos endet früher. Läuft der Cronjob für Bewertungs-Erinnerungen nachts in den ersten ein bis zwei Stunden, fällt die Erinnerung für die Bestellungen eines Tages aus. Ging die Datenbank vor, gilt das umgekehrt: Sperren und Links gelten einmalig länger, und die Erinnerung kann für einen Tag doppelt kommen.
- Andere Programme, die direkt in die Datenbank schreiben (z. B. eine Warenwirtschaft), haben weiter die Zeitzone des Datenbank-Servers. Stelle sie dort ein.
- Meldet die Systeminfo trotzdem verschiedene Uhren: Zeitzone in der `config.php` prüfen, sonst die Uhren der Server stellen lassen.

## HANDBUCH: Entwicklung und Betrieb
### Zeitzone der Datenbankverbindung
- Eine Stelle legt sie fest: `Nuevo5\Components\Dbal\SessionTimeZone`, verwendet von `Shopware\Components\DependencyInjection\Bridge\Db::createPDO()` (Shop, Backend, APIs, Konsole, Cronjobs, Sitzungen) und vom Updater mit denselben Einträgen der `config.php`. Es bleibt bei einer Anweisung je Verbindung, zusammen mit `sql_mode`.
- Reihenfolge: 1. `db.session['time_zone']`, 2. `db.timezone`, 3. Zone des Servers, wenn sie im Winter und im Sommer dieselbe Uhrzeit wie PHP hat, 4. Zone von PHP mit Namen (braucht die Zeitzonentabellen der Datenbank), 5. aktueller Abstand zur Weltzeit, z. B. `+01:00`.
- Der Abstand (5.) folgt der Zeitumstellung nicht. Der Worker `nuevo5:runs:work` endet deshalb, wenn sich der Abstand ändert, und der Dienst startet ihn neu. Andere lange Befehle rechnen bis zu ihrem Ende mit dem alten Abstand. Zeitzonentabellen laden vermeidet das.
- Bei anweisungsbasierter Replikation (`binlog_format` `STATEMENT` oder `MIXED`) kann der Name der Zone im Binärlog stehen: Auch das Replikat braucht dann die Zeitzonentabellen.
- Der Updater läuft bis zum Entpacken im alten Shop. Klassen aus `engine/`, die er vorher braucht (`Nuevo5\Components\Dbal`, `Shopware\Components\Migrations`), nimmt `recovery/update/index.php` deshalb zuerst aus dem entpackten Paket in `files/update/files`. Braucht er weitere, gehören sie dort in die Liste.
- Früheres Verhalten: `'db' => ['timezone' => 'SYSTEM']`.
- Nicht angeglichen: eine eigene `db.factory`, eigene Verbindungen von Plugins, der Installer und ein Plugin, das im Betrieb `date_default_timezone_set()` aufruft.
- Spalten: `DATETIME` und `DATE` speichern die Uhrzeit, wie sie ist; sie werden nie umgerechnet. Der Shop selbst hat keine Spalte vom Typ `TIMESTAMP`. Spalten dieses Typs aus Plugins rechnet die Datenbank je Verbindung um: Auch alte Werte erscheinen dann in der Zeit von PHP.
