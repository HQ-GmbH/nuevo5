<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Schnellstart / Quick start

Stand: 31.12.2026

*[English version below](#english-version).*

> [!WARNING]
> nuevo5 ist eine Entwicklungs- und Testversion. Nutze sie nur in einer Testumgebung.

## Ausprobieren

Fertige Pakete gibt es ab der Testversion 1.0.0-beta. Die Schritte stehen in [BETA.md](./BETA.md), Abschnitt „Neu installieren“. Bis dahin geht es über den Quellcode.

## Aus dem Quellcode starten

Du brauchst:

- Git, Make und Composer 2
- PHP 8.3, 8.4 oder 8.5 mit den Erweiterungen aus den [Systemanforderungen](./SYSTEMANFORDERUNGEN.md)
- MySQL ab 8.0 oder MariaDB ab 10.6
- Node.js 24 für das neue Backend

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
git clone https://github.com/HQ-GmbH/nuevo5.git
cd nuevo5
cp .env.dist .env
```

Trage in `.env` die Zugangsdaten einer **eigenen Test-Datenbank** ein und passe den Shop an:

| Eintrag | Wert |
|---|---|
| `DB_HOST`, `DB_PORT` | meist `127.0.0.1` und `3306` (die Vorgabe `mysql` ist der Name eines Containers) |
| `DB_USER`, `DB_PASSWORD` | Benutzer, der die Datenbank löschen und anlegen darf. Das Passwort darf kein `/`, `&`, `\`, `$`, `#` oder `'` enthalten. |
| `DB_NAME` | Name der Test-Datenbank |
| `SW_HOST` | `localhost:8000` |

Die übrigen Einträge kannst Du lassen.

> [!CAUTION]
> `make init` löscht die eingetragene Datenbank und legt sie neu an, bei jedem Aufruf.

```bash
make init
make admin-build
php -S localhost:8000 tests/accessibility/router.php
```

- Shop: `http://localhost:8000/`
- Neues Backend: `http://localhost:8000/admin/`, klassisches Backend: `http://localhost:8000/backend/`
- Anmeldung: Benutzer `demo`, Passwort `demo`. Dieser Zugang ist nur für den eigenen Rechner gedacht.

`make init` und `make admin-build` dauern zusammen einige Minuten; die erste Seite im Shop braucht danach ein paar Sekunden. Der eingebaute Webserver von PHP reicht zum Ausprobieren und Entwickeln, nicht für einen echten Shop. Gib die Datei `tests/accessibility/router.php` mit an: Ohne sie fehlen Gestaltung, Bilder und das neue Backend.

### Shop mit Bildern

`make init` spielt die alten Demodaten von Shopware 5 ein, die auch die Tests brauchen. Ihre Bilder gehören nicht zum Repository, deshalb bleiben im Shop viele Flächen leer. Für einen Shop mit Artikeln, Startseite und Bildern von nuevo5 richtest Du die Datenbank nach `make init` ohne die alten Demodaten neu ein (**löscht die Datenbank ebenfalls**, dauert etwa eine halbe Minute):

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
./bin/console sw:database:setup --steps=drop,create,import
./bin/console sw:cache:clear
./bin/console sw:database:setup --steps=setupShop --shop-url=http://localhost:8000
./bin/console sw:snippets:to:db --include-plugins
./bin/console sw:theme:initialize
./bin/console sw:firstrunwizard:disable
./bin/console sw:admin:create --name=Demo --email=demo@example.org --username=demo --password=demo --locale=de_DE -n
make demo-nuevo5
```

## Tests ausführen

```bash
make test-phpunit   # Tests des PHP-Kerns
make admin-test     # Tests des neuen Backends
make check-code     # PHPStan und Code-Stil
```

- `make test-phpunit` ruft zuerst `make init` auf und **löscht damit die Test-Datenbank**. Alle Tests zusammen dauern über 20 Minuten. Auf dem Rechner darf kein Suchserver auf Port 9200 laufen; unter Debian und Ubuntu braucht ein Test das Paket `tzdata-legacy`.
- `make init` richtet außerdem eine Prüfung vor jedem Commit ein (Code-Stil und PHPStan für geänderte Dateien).

## Wie es weitergeht

- Shop umstellen: [Umstieg von Shopware 5](./handbuch/umstieg-von-shopware-5.md)
- Plugin schreiben: [Plugins entwickeln](./plugins/README.md)
- Mitarbeiten: [CONTRIBUTING.md](../CONTRIBUTING.md)

---

## English version

As of 31 December 2026

> [!WARNING]
> nuevo5 is a development and test version. Use it in a test environment only.

### Try it

Packages will be available with test version 1.0.0-beta, see [BETA.en.md](./BETA.en.md), section “New installation”. Until then, start from the source code.

### Start from the source code

You need:

- Git, Make and Composer 2
- PHP 8.3, 8.4 or 8.5 with the extensions listed in the [system requirements](./SYSTEMANFORDERUNGEN.en.md)
- MySQL 8.0 or later or MariaDB 10.6 or later
- Node.js 24 for the new backend

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

```bash
git clone https://github.com/HQ-GmbH/nuevo5.git
cd nuevo5
cp .env.dist .env
```

Enter the credentials of a **separate test database** in `.env` and adjust the shop:

| Entry | Value |
|---|---|
| `DB_HOST`, `DB_PORT` | usually `127.0.0.1` and `3306` (the default `mysql` is the name of a container) |
| `DB_USER`, `DB_PASSWORD` | user who may delete and create the database. The password must not contain `/`, `&`, `\`, `$`, `#` or `'`. |
| `DB_NAME` | name of the test database |
| `SW_HOST` | `localhost:8000` |

You can leave the other entries as they are.

> [!CAUTION]
> `make init` deletes the database entered there and creates it again, every time you run it.

```bash
make init
make admin-build
php -S localhost:8000 tests/accessibility/router.php
```

- Shop: `http://localhost:8000/`
- New backend: `http://localhost:8000/admin/`, classic backend: `http://localhost:8000/backend/`
- Login: user `demo`, password `demo`. This account is for your own computer only.

`make init` and `make admin-build` take a few minutes together; the first page of the shop then needs a few seconds. The built-in web server of PHP is enough for trying out and developing, not for a live shop. Do include the file `tests/accessibility/router.php`: without it, styles, images and the new backend are missing.

#### Shop with images

`make init` imports the old demo data of Shopware 5, which the tests need as well. Its images are not part of the repository, so many areas of the shop stay empty. For a shop with products, home page and images by nuevo5, set up the database again after `make init` without the old demo data (**this deletes the database as well** and takes about half a minute):

*MIT-0: our own example code, free to copy (`LICENSES/MIT-0.txt`).*

```bash
./bin/console sw:database:setup --steps=drop,create,import
./bin/console sw:cache:clear
./bin/console sw:database:setup --steps=setupShop --shop-url=http://localhost:8000
./bin/console sw:snippets:to:db --include-plugins
./bin/console sw:theme:initialize
./bin/console sw:firstrunwizard:disable
./bin/console sw:admin:create --name=Demo --email=demo@example.org --username=demo --password=demo --locale=en_GB -n
make demo-nuevo5
```

### Run the tests

```bash
make test-phpunit   # tests of the PHP core
make admin-test     # tests of the new backend
make check-code     # PHPStan and code style
```

- `make test-phpunit` runs `make init` first and therefore **deletes the test database**. All tests together take more than 20 minutes. No search server may run on port 9200 of the computer; on Debian and Ubuntu, one test needs the package `tzdata-legacy`.
- `make init` also sets up a check before every commit (code style and PHPStan for changed files).

### What next

- Migrate a shop: [Migration from Shopware 5](./handbuch/umstieg-von-shopware-5.en.md)
- Write a plugin: [Develop plugins](./plugins/README.en.md)
- Contribute: [CONTRIBUTING.en.md](../CONTRIBUTING.en.md)
