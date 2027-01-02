# Paket bauen und veröffentlichen

## Paket bauen

`package.sh` baut aus dem ausgecheckten Commit das Paket für Umstieg und Updates und das Paket für neue Shops, dazu den Umstiegs-Assistenten und die Prüfsummen. Es braucht einen vollständigen Klon ohne eigene Änderungen, PHP 8.3 (`PHP_BIN`), Composer, `zip` und Node.js in der Version aus `admin-app/.nvmrc`. Mit einer anderen Node.js-Version bricht es ab; für Probebauten, die nicht veröffentlicht werden, lässt `NUEVO5_TRIAL_BUILD=1` sie zu. Im Klon ändert es nichts.

```bash
# erstes Paket
bash build/update/package.sh 1.0.0-beta.1 /pfad/shopware-5.7.20/vendor /pfad/zur/ausgabe-beta.1
# jedes weitere: zusätzlich die entpackten Pakete der früheren Versionen
bash build/update/package.sh 1.0.0-beta.2 /pfad/shopware-5.7.20/vendor:/pfad/nuevo5-1.0.0-beta.1 /pfad/zur/ausgabe-beta.2
```

Jede Version bekommt einen eigenen Ausgabeordner: `update.json` heißt immer gleich, und `package.sh` überschreibt nichts. Liegt dort schon ein Paket, bricht es ab.

Vorher `release.json` in diesem Verzeichnis für die neue Version anpassen und einchecken, sonst bricht der Bau ab: `version`, `minimumVersion` (älteste Version, die sich direkt aktualisieren lässt), `security` (schließt Sicherheitslücken) und `notes` (was sich ändert, als einfacher Text auf Deutsch und Englisch). Diese Hinweise sehen Shops vor dem Update.

Der zweite Wert nennt, durch Doppelpunkte getrennt, die früheren Versionen: immer das Verzeichnis `vendor` von Shopware 5.7.20 (`composer install --no-dev` im ersten Commit dieses Repositorys), dazu jedes entpackte Paket von nuevo5, das sich aktualisieren lassen soll. Aus dem Vergleich entsteht die Liste der Dateien, die der Updater entfernt. Ohne Netz geht der Bau mit gefüllten Zwischenspeichern: `COMPOSER_DISABLE_NETWORK=1 npm_config_offline=true`, dazu den Nachweis einer vorher bestandenen Prüfung (siehe unten).

Heraus kommen, alle für dasselbe Release:

| Datei | Wofür |
|---|---|
| `nuevo5-<Version>.zip` | Paket für Umstieg und Update |
| `nuevo5-<Version>-installation.zip` | Paket für neue Shops, mit den Texten für den Installer und ohne die Dateien des Updaters (`update-assets/` würde die Wartungsseite zeigen). Nur dieses Paket enthält `.htaccess` und eine leere `config.php`; das andere würde damit die Dateien des Shops ersetzen |
| `update.json` | Beschreibung des Pakets für Updates aus dem Backend: Version, Größe, SHA-256, Voraussetzungen, Hinweise |
| `nuevo5-umstieg.php` | Umstiegs-Assistent, [Anleitung](../../docs/handbuch/umstieg-von-shopware-5.md) |
| `nuevo5-umstiegs-check.php` | Prüfung allein, für die Konsole |
| `composer.cdx.json`, `THIRD-PARTY-LICENSES.txt` | Bibliotheken des Pakets und ihre Lizenztexte, als Anhang des Releases |
| `nuevo5-<Version>.audit.json` | Nachweis der Prüfung auf bekannte Schwachstellen; die Beschreibung entsteht nur mit ihm |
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
php .github/scripts/dependency-audit.php --evidence=/pfad/zur/ausgabe-beta.1/nuevo5-1.0.0-beta.1.audit.json
```

Bau ohne Netz: den Nachweis vorher mit Netz für denselben Commit erzeugen und mit `NUEVO5_AUDIT_EVIDENCE=<Datei>` angeben. `NUEVO5_TRIAL_BUILD=1` überspringt die Prüfung für Probebauten; ein solches Paket bekommt keine `update.json` und darf nicht veröffentlicht werden.

## Veröffentlichen

Shops holen Updates aus den Releases des Projekts auf GitHub ([Quelle](../../docs/backend/software-updates.md#quelle)). `package.sh` hat alles erzeugt, von Hand ändert sich an den Dateien nichts mehr.

1. Auf GitHub ein Release als Entwurf („Draft“) anlegen. Der Tag ist die Version ohne „v“, z. B. `1.0.1`, auf dem gebauten Commit. Einen anderen Tag erkennen Shops nicht.
2. Alle Dateien aus der Ausgabe hochladen, Namen unverändert.
3. Bei einer Vorabversion „Set as a pre-release“ ankreuzen.
4. Veröffentlichen, erst wenn alle Dateien da sind. Entwürfe sehen Shops nicht. Fehlt `update.json`, melden sie bei der Suche einen Fehler.

Ein Release zurückziehen: wieder zum Entwurf machen oder löschen. Shops bieten es nach ihrer nächsten Suche nicht mehr an. Ein fehlerhaftes Paket nie unter derselben Version austauschen, sondern eine höhere Version veröffentlichen.

Eine Kopie prüfen, mit denselben Regeln wie im Shop, ohne Netz:

```bash
php build/update/update.php verify update.json nuevo5-1.0.1.zip
```

Die Beschreibung allein neu schreiben geht mit `php build/update/update.php describe nuevo5-1.0.1.zip build/update/release.json`. Liegt die Prüfsummendatei `nuevo5-1.0.1.sha256` daneben, trägt der Befehl darin die neue Prüfsumme von `update.json` ein; lade dann beide Dateien hoch. Er bricht ab, wenn neben dem Paket kein gültiger Nachweis der [Prüfung auf bekannte Schwachstellen](#prüfung-auf-bekannte-schwachstellen) liegt, wenn die minimierten Kopien der Theme-Skripte (`themes/Frontend/Responsive/javascript.min.json`) fehlen oder nicht zu den Quellen passen oder wenn das Paket unsichere Pfade, Daten von Betreibern oder eine andere Version enthält.

Prüfsumme und Paket liegen am selben Ort. Die Prüfsumme zeigt Fehler beim Übertragen, keine Herkunft; dafür steht das GitHub-Konto. Ab dem ersten Release Candidate brauchen alle Personen mit Schreibzugriff deshalb Zwei-Faktor-Anmeldung ([Release-Checkliste](../../docs/RELEASE-CHECKLISTE.md), Abschnitt 2b).

## Vorabversionen

Eine Version mit `-alpha.N`, `-beta.N` oder `-rc.N` ist eine Vorabversion. Die Reihenfolge ist `1.0.0-beta.1`, `1.0.0-beta.2`, `1.0.0-rc.1`, `1.0.0`.

- Shops mit einer stabilen Version bekommen sie nur, wenn der Betreiber „Auch Vorabversionen anbieten“ einschaltet. Eine neuere stabile Version bieten sie immer zuerst an.
- Shops mit einer Vorabversion bekommen die nächste und danach die stabile Version.
- Eine Korrektur der stabilen Version (z. B. `1.0.1`) während der Beta von `1.1.0` erreicht Shops mit dieser Beta nicht, sie ist kleiner. Für sie kommt die Korrektur als neue Beta (`1.1.0-beta.2`).
- `minimumVersion` von `1.0.0` muss `1.0.0-beta.1` sein, damit sich die Testshops aktualisieren lassen: `1.0.0-beta.1` ist kleiner als `1.0.0`.
