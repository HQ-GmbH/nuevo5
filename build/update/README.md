# Paket bauen und unterschreiben

## Paket bauen

`package.sh` baut aus dem ausgecheckten Commit das Paket für Umstieg und Updates und das Paket für neue Shops, dazu den Umstiegs-Assistenten und die Prüfsummen. Es braucht einen vollständigen Klon ohne eigene Änderungen, PHP 8.3 (`PHP_BIN`), Composer, `zip` und Node.js in der Version aus `admin-app/.nvmrc`. Mit einer anderen Node.js-Version bricht es ab; für Probebauten, die nicht veröffentlicht werden, lässt `NUEVO5_TRIAL_BUILD=1` sie zu. Im Klon ändert es nichts.

```bash
# erstes Paket
bash build/update/package.sh 1.0.0-beta.1 /pfad/shopware-5.7.20/vendor /pfad/zur/ausgabe
# jedes weitere: zusätzlich die entpackten Pakete der früheren Versionen
bash build/update/package.sh 1.0.0-beta.2 /pfad/shopware-5.7.20/vendor:/pfad/nuevo5-1.0.0-beta.1 /pfad/zur/ausgabe
```

Der zweite Wert nennt, durch Doppelpunkte getrennt, die früheren Versionen: immer das Verzeichnis `vendor` von Shopware 5.7.20 (`composer install --no-dev` im ersten Commit dieses Repositorys), dazu jedes entpackte Paket von nuevo5, das sich aktualisieren lassen soll. Aus dem Vergleich entsteht die Liste der Dateien, die der Updater entfernt. Ohne Netz geht der Bau mit gefüllten Zwischenspeichern: `COMPOSER_DISABLE_NETWORK=1 npm_config_offline=true`, dazu den Nachweis einer vorher bestandenen Prüfung (siehe unten).

Heraus kommen, für dieselbe Download-Seite:

| Datei | Wofür |
|---|---|
| `nuevo5-<Version>.zip` | Paket für Umstieg und Update |
| `nuevo5-<Version>-installation.zip` | Paket für neue Shops, mit den Texten für den Installer und ohne die Dateien des Updaters (`update-assets/` würde die Wartungsseite zeigen). Nur dieses Paket enthält `.htaccess` und eine leere `config.php`; das andere würde damit die Dateien des Shops ersetzen |
| `nuevo5-umstieg.php` | Umstiegs-Assistent, [Anleitung](../../docs/handbuch/umstieg-von-shopware-5.md) |
| `nuevo5-umstiegs-check.php` | Prüfung allein, für die Konsole |
| `composer.cdx.json`, `THIRD-PARTY-LICENSES.txt` | Bibliotheken des Pakets und ihre Lizenztexte, als Anhang des Releases |
| `nuevo5-<Version>.audit.json` | Nachweis der Prüfung auf bekannte Schwachstellen; `sign` verlangt ihn neben dem Paket |
| `nuevo5-<Version>.sha256` | Prüfsummen; der Assistent zeigt die des Pakets zum Vergleich an |

Das Skript trägt drei Angaben ein:

| Wo | Wert | Wofür |
|---|---|---|
| `Nuevo5Version.php`, `update-assets/version`, `recovery/install/data/version` | Version von nuevo5, z. B. `1.0.0-beta.1` | Anzeige und Vergleich bei Updates |
| `engine/Shopware/Kernel.php`, `version` | immer `5.7.20`, ohne Zusatz in `version_text` | Prüfungen der Plugins (`compatibility` in `plugin.xml`, `assertMinimumVersion()`) |
| `engine/Shopware/Kernel.php`, `revision` | Zeit des Commits, z. B. `202701181200` | eigener Cache je Version, Adressen der Skripte im klassischen Backend |

Dazu kommen `THIRD-PARTY-LICENSES.txt` und die Prüfsummen der Programmdateien (`Files.md5sums`), mit denen der Shop vor einem Update geänderte Dateien findet.

Vor dem Bau müssen die Daten im Umstiegs-Check stimmen. Hat sich an den Regeln des Werkzeugs „Plugin anpassen“ etwas geändert, schreibt `php build/umstiegs-check/generate.php` sie neu; `UmstiegsCheckTest` meldet das. Die Prüfsummen von Shopware 5.7.20 ändern sich nicht.

### Prüfung auf bekannte Schwachstellen

Bevor `package.sh` etwas baut, prüft es alle Sperrdateien. Bei einem Fund oder wenn der Prüfdienst nicht antwortet, bricht es ab. Regeln und Ausnahmen: [`SECURITY.md`](../../SECURITY.md), Abschnitt 7.2. Einzeln geht es so:

```bash
php .github/scripts/dependency-audit.php            # hält auf: Code 1 Fund oder falsche Ausnahme, Code 2 nicht prüfbar, später wiederholen
php .github/scripts/dependency-audit.php --report   # nur Bericht, wie in Pull Requests
```

Der Nachweis neben dem Paket gilt 24 Stunden. Danach im Klon mit demselben Commit erneuern, das Paket bleibt:

```bash
php .github/scripts/dependency-audit.php --evidence=/pfad/zur/ausgabe/nuevo5-1.0.0-beta.1.audit.json
```

Bau ohne Netz: den Nachweis vorher mit Netz für denselben Commit erzeugen und mit `NUEVO5_AUDIT_EVIDENCE=<Datei>` angeben. `NUEVO5_TRIAL_BUILD=1` überspringt die Prüfung für Probebauten; ein solches Paket lässt sich nicht unterschreiben.

## Vorabversionen

Eine Version mit `-alpha.N`, `-beta.N` oder `-rc.N` ist eine Vorabversion. Die Reihenfolge ist `1.0.0-beta.1`, `1.0.0-beta.2`, `1.0.0-rc.1`, `1.0.0`.

- Auf GitHub das Häkchen „Set as a pre-release“ setzen. Eine Adresse mit `releases/latest/` führt dann weiter zur letzten stabilen Version.
- Es gibt zwei Adressen in `engine/Shopware/Configs/Default.php` (`nuevo5_update`): `url` für stabile Versionen, `preReleaseUrl` für Vorabversionen.

  | Release | `url` | `preReleaseUrl` |
  |---|---|---|
  | Vorabversion | nein | ja |
  | stabile Version | ja | ja, wenn dort keine höhere Version liegt |

- Shops mit einer stabilen Version fragen nur `url` und bekommen eine Vorabversion nie angeboten, auch wenn sie versehentlich dort liegt. Das prüft der Shop selbst (`SoftwareUpdates`). Ausnahme: Der Betreiber schaltet „Auch Vorabversionen anbieten“ ein.
- Mit diesem Schalter fragen Shops beide Adressen. Eine neuere stabile Version bieten sie zuerst an, danach die Vorabversion.
- Shops mit einer Vorabversion fragen `preReleaseUrl` und, wenn eingetragen, `url`. Sie bekommen die nächste und danach die stabile Version. Pakete aus der Zeit vor der ersten stabilen Version kennen `url` nicht, deshalb muss die stabile auch unter `preReleaseUrl` liegen.
- `url` bleibt `null`, bis es die erste stabile Version gibt. Sonst melden Testshops bei jeder Suche einen Fehler.
- Eine stabile Version immer zuerst unter `url` ablegen, dann unter `preReleaseUrl`. Shops, die sie unter `preReleaseUrl` gesehen haben, lehnen eine ältere unter `url` ab.
- Unter `preReleaseUrl` darf die Version nie sinken, sonst lehnen Shops sie als älter ab. Eine Korrektur der stabilen Version (z. B. `1.0.1`) während der Beta von `1.1.0` liegt nur unter `url`; für Shops, die schon die Beta haben, kommt sie als neue Beta (`1.1.0-beta.2`).
- `minimumVersion` von `1.0.0` muss `1.0.0-beta.1` sein, damit sich die Testshops aktualisieren lassen: `1.0.0-beta.1` ist kleiner als `1.0.0`.

## Unterschreiben

Shops spielen Updates aus dem Backend nur ein, wenn die Beschreibung des Pakets mit einem Schlüssel von HQ GmbH unterschrieben ist (Ed25519). `update.php` erzeugt den Schlüssel, unterschreibt und prüft. Es läuft ohne Netz und ohne Composer und braucht PHP ab 8.3 mit `sodium` und `zip`.

Aufbau und Prüfungen im Shop: [`docs/backend/software-updates.md`](../../docs/backend/software-updates.md).

## Schlüssel erzeugen (einmalig)

Auf einem Rechner, der keine Pakete ausliefert, am besten ohne Netz:

```bash
php build/update/update.php key /Volumes/SCHLUESSEL/nuevo5-update-1.json
```

- Die Datei enthält den privaten Schlüssel, verschlüsselt mit deiner Passphrase (mindestens 16 Zeichen). Das Werkzeug schreibt sie nie in das Repository.
- Von Anfang an gibt es zwei Schlüssel mit verschiedenen Passphrasen: den Hauptschlüssel und den Ersatzschlüssel (gleicher Befehl, andere Datei).
- Von jedem Schlüssel zwei Kopien auf getrennten Datenträgern bei zwei Personen aufbewahren, die Passphrasen getrennt davon. Haupt- und Ersatzschlüssel nie auf demselben Datenträger.
- Der private Schlüssel gehört nicht auf einen Webserver, nicht in die CI und nicht zu GitHub.
- Die angezeigten öffentlichen Schlüssel in `engine/Nuevo5/Components/Update/UpdateKeys.php` eintragen: Hauptschlüssel bei `CURRENT`, Ersatzschlüssel bei `NEXT`. Shops nehmen beide an. Es stehen immer beide dort oder keiner; das prüft `tests/Unit/Components/Update/SignedManifestTest.php`. Der Test, der noch leere Schlüssel erwartet, wird dabei mit geändert.

## Paket unterschreiben

Beschreibung anlegen, z. B. `nuevo5-1.0.1.json`:

```json
{
  "version": "1.0.1",
  "minimumVersion": "1.0.0",
  "minimumPhp": "8.3.0",
  "minimumMysql": "8.0",
  "minimumMariadb": "10.6",
  "security": false,
  "validDays": 90,
  "notes": {"de": "Was sich ändert, als einfacher Text.", "en": "What changes, as plain text."}
}
```

```bash
php build/update/update.php sign nuevo5-1.0.1.zip nuevo5-1.0.1.json /Volumes/SCHLUESSEL/nuevo5-update-1.json
php build/update/update.php verify update.json nuevo5-1.0.1.zip <öffentlicher Schlüssel>
```

`sign` bricht ab, wenn neben dem Paket kein gültiger Nachweis der [Prüfung auf bekannte Schwachstellen](#prüfung-auf-bekannte-schwachstellen) liegt. Es bricht auch ab, wenn im Paket die minimierten Kopien der Theme-Skripte (`themes/Frontend/Responsive/javascript.min.json`) fehlen oder nicht zu den Quellen passen. Dann `npm run build` in `admin-app/` ausführen und das Paket neu packen.

Größe, Prüfsumme, Zahl der Dateien und Daten ergänzt das Werkzeug. Es bricht ab, wenn das Paket unsichere Pfade, Daten von Betreibern oder eine andere Version enthält. `update.json` und das Paket kommen in dasselbe Verzeichnis; der Name des Pakets darf sich danach nicht mehr ändern.

## Beschreibung erneuern

Eine Unterschrift gilt höchstens 90 Tage (`validDays`, ohne Angabe 90). So lange könnte jemand eine veraltete Beschreibung als aktuell ausgeben. Läuft sie ab, ohne dass ein neues Release da ist, melden Shops bei der Suche einen Fehler. Deshalb vorher erneuern:

```bash
php build/update/update.php renew update.json /Volumes/SCHLUESSEL/nuevo5-update-1.json
```

Das Datum der Veröffentlichung, das Shops anzeigen, bleibt dabei erhalten. Danach die Datei an jeder Adresse ersetzen, an der sie liegt.

### Erinnerung

`expiry` nennt für jede Datei die restlichen Tage. Ab 21 Tagen vor Ablauf, nach Ablauf und bei einer ungültigen Datei endet es mit Code 1. Es braucht weder Schlüssel noch Netz:

```bash
php build/update/update.php expiry stable/update.json pre-release/update.json
```

Am besten täglich auf einem eigenen Rechner, mit den veröffentlichten Dateien statt der eigenen Kopien. Cron schickt die Ausgabe per E-Mail an `MAILTO`, hier nur, wenn etwas zu tun ist (`<…>` ersetzen). Der Klon muss auf dem Stand des letzten Release sein, damit er die Schlüssel kennt.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
#!/bin/sh
# Prints something only if a description has to be renewed or cannot be fetched
directory=$(mktemp -d) && trap 'rm -rf "$directory"' EXIT && cd "$directory" || exit 1
curl -fsSL -o stable.json <url> && curl -fsSL -o pre-release.json <preReleaseUrl> || { echo "update.json cannot be fetched"; exit 1; }
result=$(php <Klon>/build/update/update.php expiry stable.json pre-release.json 2>&1) || { echo "$result"; exit 1; }
```

## Schlüssel wechseln

Verloren, bekannt geworden oder geplant, der Weg ist gleich. Shops kennen den Ersatzschlüssel schon, deshalb muss niemand von Hand aktualisieren:

1. Neuen Ersatzschlüssel erzeugen.
2. Release vorbereiten: bisheriger Ersatzschlüssel bei `CURRENT`, neuer bei `NEXT`. Der alte Hauptschlüssel fällt weg.
3. Dieses und alle folgenden Releases mit dem bisherigen Ersatzschlüssel unterschreiben, er ist jetzt der Hauptschlüssel. Auch die Beschreibungen an beiden Adressen gehören dazu.

Ist der alte Schlüssel bekannt geworden, eilt das Release: Shops vertrauen ihm, bis sie es eingespielt haben.

Beim nächsten Wechsel kennen Shops, die das Release aus Schritt 2 nie eingespielt haben, den dann aktuellen Schlüssel nicht. Für sie eine zweite Unterschrift mit dem vorigen Schlüssel anhängen, solange er nicht bekannt geworden ist: `php build/update/update.php add-signature update.json <Datei des vorigen Schlüssels>`. Sonst aktualisieren sie einmal von Hand.
