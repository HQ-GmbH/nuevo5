# Paket bauen und unterschreiben

## Paket bauen

`package.sh` baut aus dem ausgecheckten Commit das Paket für Umstieg und Updates, dazu den Umstiegs-Assistenten und die Prüfsummen. Es braucht einen vollständigen Klon ohne eigene Änderungen, PHP 8.3 (`PHP_BIN`), Composer, Node.js und `zip`. Im Klon ändert es nichts.

```bash
bash build/update/package.sh 1.0.0 /pfad/zum/vendor-des-vorgaengers /pfad/zur/ausgabe
```

Der Vorgänger des ersten Releases ist Shopware 5.7.20: `composer install --no-dev` im ersten Commit dieses Repositorys. Aus dem Vergleich entsteht die Liste der Dateien, die der Updater entfernt. Ohne Netz geht der Bau mit gefüllten Zwischenspeichern: `COMPOSER_DISABLE_NETWORK=1 npm_config_offline=true`.

Heraus kommen, für dieselbe Download-Seite:

| Datei | Wofür |
|---|---|
| `nuevo5-<Version>.zip` | Paket für Umstieg und Update |
| `nuevo5-umstieg.php` | Umstiegs-Assistent, [Anleitung](../../docs/handbuch/umstieg-von-shopware-5.md) |
| `nuevo5-umstiegs-check.php` | Prüfung allein, für die Konsole |
| `nuevo5-<Version>.sha256` | Prüfsummen; der Assistent zeigt die des Pakets zum Vergleich an |

Vorher müssen die Daten im Umstiegs-Check stimmen. Hat sich an den Regeln des Werkzeugs „Plugin anpassen“ etwas geändert, schreibt `php build/umstiegs-check/generate.php` sie neu; `UmstiegsCheckTest` meldet das. Die Prüfsummen von Shopware 5.7.20 ändern sich nicht.

## Unterschreiben

Shops spielen Updates aus dem Backend nur ein, wenn die Beschreibung des Pakets mit einem Schlüssel von HQ GmbH unterschrieben ist (Ed25519). `update.php` erzeugt den Schlüssel, unterschreibt und prüft. Es läuft ohne Netz und ohne Composer und braucht PHP ab 8.3 mit `sodium` und `zip`.

Aufbau und Prüfungen im Shop: [`docs/backend/software-updates.md`](../../docs/backend/software-updates.md).

## Schlüssel erzeugen (einmalig)

Auf einem Rechner, der keine Pakete ausliefert, am besten ohne Netz:

```bash
php build/update/update.php key /Volumes/SCHLUESSEL/nuevo5-update-1.json
```

- Die Datei enthält den privaten Schlüssel, verschlüsselt mit deiner Passphrase (mindestens 16 Zeichen). Das Werkzeug schreibt sie nie in das Repository.
- Zwei Kopien auf getrennten Datenträgern an verschiedenen Orten aufbewahren, die Passphrase getrennt davon.
- Der private Schlüssel gehört nicht auf einen Webserver, nicht in die CI und nicht zu GitHub.
- Den angezeigten öffentlichen Schlüssel in `engine/Nuevo5/Components/Update/UpdateKeys.php` bei `CURRENT` eintragen. Der zugehörige Test in `tests/Unit/Components/Update/SignedManifestTest.php` erwartet bis dahin leere Schlüssel und wird mit geändert.
- Einen zweiten Schlüssel gleich miterzeugen, getrennt verwahren und bei `NEXT` eintragen. Geht der erste verloren oder wird er bekannt, können Shops trotzdem weiter Updates bekommen.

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

`sign` bricht ab, wenn im Paket die minimierten Kopien der Theme-Skripte (`themes/Frontend/Responsive/javascript.min.json`) fehlen oder nicht zu den Quellen passen. Dann `npm run build` in `admin-app/` ausführen und das Paket neu packen.

Größe, Prüfsumme, Zahl der Dateien und Daten ergänzt das Werkzeug. Es bricht ab, wenn das Paket unsichere Pfade, Daten von Betreibern oder eine andere Version enthält. `update.json` und das Paket kommen in dasselbe Verzeichnis; der Name des Pakets darf sich danach nicht mehr ändern.

## Beschreibung erneuern

`validDays` begrenzt, wie lange jemand eine veraltete Beschreibung als aktuell ausgeben kann. Läuft sie ab, ohne dass ein neues Release da ist, melden Shops bei der Suche einen Fehler. Deshalb vorher erneuern:

```bash
php build/update/update.php renew update.json /Volumes/SCHLUESSEL/nuevo5-update-1.json 90
```

Das Datum der Veröffentlichung, das Shops anzeigen, bleibt dabei erhalten.

## Schlüssel wechseln

1. Neuen Schlüssel erzeugen und in einem Release bei `NEXT` eintragen. Dieses Release ist noch mit dem alten Schlüssel unterschrieben.
2. Folgende Releases mit dem alten Schlüssel unterschreiben und die zweite Unterschrift anhängen: `php build/update/update.php add-signature update.json <Datei des neuen Schlüssels>`. So nehmen alte und neue Shops das Paket an.
3. Sobald genug Shops das Release aus Schritt 1 haben: neuer Schlüssel bei `CURRENT`, der alte fällt weg. Shops davor aktualisieren dann einmal von Hand.

Ist der alte Schlüssel bekannt geworden, entfällt Schritt 2: sofort ein Release ohne ihn, unterschrieben mit dem Schlüssel aus `NEXT`.
