# Admin-API: Systeminfo, Protokolle, Cronjobs

Modul `system-info` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/system-info.yaml`](./openapi/system-info.yaml). Entscheidungen, Dienste und Vergleich mit den Ext-JS-Modulen: [`../backend/system-info.md`](../backend/system-info.md).

## Systeminfo

Alle Endpunkte: angemeldet, Recht `systeminfo` / `read`.

## `GET /v1/system/requirements` – Anforderungen an den Server

`checks` nennt je Prüfung Gruppe (`core`, `extension`, `config`, `other`), geforderten und vorhandenen Wert und `status` (`ok`, `warning`, `error`). `maxVersion` ist die neueste unterstützte Version. `opcache.jit` steht auf `warning`, wenn der JIT läuft. `summary` zählt die Ergebnisse. `time.differenceMinutes` ist die Uhr der Datenbank in der Verbindung des Shops minus die Uhr von PHP. Der Shop gleicht die Zeitzone selbst an; ein Unterschied kommt also von `db.timezone` oder `db.session` in der `config.php`, einer eigenen `db.factory` oder falsch gehenden Uhren zweier Server.

## `POST /v1/system/webserver/check` – gesperrte Pfade prüfen

Mit Sitzung zusätzlich `X-CSRF-Token`. Ruft einige Pfade des Hauptshops wie ein Besucher auf und meldet, ob der Webserver ihren Inhalt ausliefert. Aufgerufen wird nur der eigene Shop; das dauert einige Sekunden.

| `status` | Bedeutung |
|---|---|
| `ok` | gesperrt oder ausgeschaltet |
| `error` | `reason: exposed`, der Inhalt ist öffentlich erreichbar |
| `warning` | nicht geprüft oder auffällig: `request` (Shop vom Server aus nicht erreichbar), `shop` (kein Host), `probe` (Testdatei nicht schreibbar), `source_map` (Theme-Compiler schreibt eine Source-Map) |
| `skipped` | `reason: password`, der Shop liegt hinter einem Passwortschutz |

## `GET /v1/system/paths` – Schreibrechte

`data` nennt alle Verzeichnisse und Dateien, in die der Shop schreiben muss, mit `exists` und `writable`. Namen gelten ab dem Verzeichnis des Shops.

## `GET /v1/system/integrity` – Dateien abgleichen

Vergleicht die Dateien mit den Prüfsummen des Veröffentlichungspakets. `available: false`: Diese Installation enthält keine Prüfsummen, z. B. ein Entwicklungsstand. `problems` nennt höchstens 1.000 Dateien (`changed`, `missing`); die Zahlen sind vollständig.

## `GET /v1/system/versions` – Versionen

`version` ist die Version von nuevo5 oder `null` bei einem Entwicklungsstand, `base` die Version, auf der der Shop beruht, `revision` der Stand des Pakets oder `null`. Dazu PHP, Datenbank und alle Plugins.

## `GET /v1/system/libraries` – Bibliotheken

Angemeldet, Recht `systeminfo` / `read`. `data` nennt je Bibliothek `group` (`php`, `backend`, `embedded`), `name`, `version`, `license`, bei `php` zusätzlich `installed` und in `state` den Vergleich mit der Auslieferung (`ok`, `different`, `missing`, `additional`). `missing` nennt Gruppen, deren Liste in dieser Installation fehlt. `support` enthält für PHP und Datenbank das Ende der Sicherheitsupdates des Herstellers (`until`, `state`) und den Stand der Angaben (`asOf`). Alles stammt aus Dateien des Shops, nichts aus dem Internet.

## `GET /v1/system/optimizers` – Bildoptimierung

Programme, die hochgeladene Bilder verkleinern, mit Bildarten und `runnable`.

## `GET /v1/system/php` – PHP-Angaben

Feste Auswahl von Einstellungen und alle Erweiterungen. Umgebungsvariablen, Servervariablen und Pfade fehlen absichtlich.

## Backend-Protokoll

Die Admin-API schreibt jede erfolgreiche Änderung selbst in das Protokoll. Der Eintrag nennt Methode, Pfad, Nummern der Datensätze, die Namen der gesendeten Felder und den Benutzer, nie Werte.

## `GET /v1/logs/backend` – Einträge

Angemeldet, Recht `log` / `read`. Liste nach [`README.md`](./README.md). `route` nennt den Endpunkt der Admin-API, wenn der Eintrag von dort stammt. HTML älterer Einträge wird entfernt, IP-Adressen sind gekürzt.

## `GET /v1/logs/backend/schema` – Spalten der Liste

Angemeldet, Recht `log` / `read`.

## `POST /v1/logs/backend/delete` – Einträge löschen

Angemeldet, Recht `log` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Höchstens 500 Einträge. Antwort: `deleted` und `kept`; Einträge über Löschungen und über Exporte personenbezogener Daten bleiben.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"ids": [118, 119]}
```

Das Löschen steht danach selbst im Protokoll. Einträge über Löschungen bleiben stehen und zählen in `kept`.

## Systemprotokolle

Recht `log` / `system`. Passwörter, Schlüssel, E-Mail- und IP-Adressen, Kontonummern, Suchbegriffe in Adressen und Werte aus Datenbankfehlern werden durch `***` ersetzt. Das arbeitet nach Mustern: Ein Name mitten in einem Satz kann stehen bleiben. Lesen und Herunterladen stehen im Backend-Protokoll.

## `GET /v1/logs/system` – Protokolldateien

Neueste zuerst, mit Kanal, Umgebung, Tag und Größe. `name` hat keine Dateiendung, weil Webserver Adressen mit `.log` sperren.

## `GET /v1/logs/system/{name}` – Einträge einer Datei

`name` muss aus der Liste stammen, sonst `404`.

- `order`: `desc` (Standard, neueste zuerst) oder `asc`. `limit`: 1 bis 200, Standard 50.
- `level`: diese Schwere und höher (`debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency`). Zeilen ohne erkennbare Schwere (`level: null`) erscheinen immer.
- `q`: Suche im angezeigten Text.
- `position`: `next` der vorigen Antwort. `next: null` heißt Ende der Datei.

Eine Antwort liest höchstens rund 8 MB. Trifft ein Filter dort wenig, enthält sie weniger Einträge oder keinen, aber ein `next`: weiterlesen.

## `GET /v1/logs/system/{name}/download` – Datei herunterladen

Ganze Datei als Text, mit denselben Ersetzungen.

## Cronjobs

| `state` | Bedeutung |
|---|---|
| `waiting` | wartet auf den nächsten Termin |
| `due` | startet beim nächsten Aufruf |
| `running` | arbeitet gerade |
| `failed` | der letzte Lauf brach mit einem Fehler ab (`error`) |
| `stuck` | hängt; der letzte Lauf arbeitet nachweislich nicht mehr |
| `unclear` | hängt; ob der letzte Lauf noch arbeitet, ist nicht bekannt |
| `inactive` | ausgeschaltet, auch wenn der Cronjob noch nie lief und keinen Termin oder kein Ende hat: So liefert der Shop z. B. das Löschen von Gastkonten aus. Einschalten mit `PUT`, `active: true` |

`blocked: true` heißt: Der letzte Lauf hat kein Ende, deshalb startet der Cronjob nicht mehr. `safeToRelease` sagt, ob er sich gefahrlos freigeben lässt.

## `GET /v1/cronjobs` – Liste

Angemeldet, Recht `config` / `read`. Liste nach [`README.md`](./README.md). `title` ist der Name in der Sprache des Benutzers, danach ist die Liste sortiert; `name` der gespeicherte Name. Die Suche findet beide. `origin`: `core` (Shop), `plugin` oder `own` (von Hand angelegt).

## `GET /v1/cronjobs/schema` – Spalten der Liste

Angemeldet, Recht `config` / `read`.

## `GET /v1/cronjobs/status` – Einrichtung

Angemeldet, Recht `config` / `read`. `command` ist die Zeile für die Crontab des Servers, `url` die Adresse für Hoster, die nur Adressen aufrufen können. `overdue` zählt Cronjobs, die seit über 15 Minuten fällig sind, `blocked` hängende. `background.problem` ist `null`, solange die Hintergrundverarbeitung läuft, sonst `missing`, `inactive`, `blocked` oder `not_running`.

## `GET /v1/cronjobs/actions` – freie Ereignisse

Angemeldet, Recht `config` / `read`. Ereignisse von Shop und Plugins, für die es noch keinen Cronjob gibt.

## `POST /v1/cronjobs` – anlegen

Angemeldet, Recht `config` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"name": "Lager abgleichen", "action": "Shopware_CronJob_MeinPluginLager", "interval": 3600, "active": true, "disableOnError": false}
```

- `interval`: Sekunden; `0` startet bei jedem Aufruf.
- `nextRunAt`: erster Termin, ohne Angabe sofort.
- `informTemplate`, `informMail`: E-Mail-Vorlage und Empfänger, nur für Cronjobs, die sie auswerten (Lagerbestandswarnung). `{$sConfig.sMAIL}` steht für die Adresse des Shops.
- `422` mit `taken`: Für dieses Ereignis gibt es schon einen Cronjob.
- `handled: false` in der Antwort: Weder Shop noch ein aktives Plugin kennt die Aktion; der Cronjob bewirkt nichts.

## `GET /v1/cronjobs/{id}` – ein Cronjob

Angemeldet, Recht `config` / `read`. `result` zeigt das Ergebnis des letzten Laufs, ohne personenbezogene Daten.

## `PUT /v1/cronjobs/{id}` – ändern

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie beim Anlegen, nicht gesendete bleiben. Pflicht: `changed`. `clearResult: true` entfernt Ergebnis und Fehler des letzten Laufs. `action` lässt sich nur bei `origin: own` ändern (`422`, `protected`).

`409` mit `code`: `changed` (inzwischen geändert), `running` (arbeitet gerade, später erneut), `background_runs` (Hintergrundverarbeitung ausschalten seltener als jede Minute oder erst später starten; mit `confirmed: true` bestätigen).

## `DELETE /v1/cronjobs/{id}` – löschen

Angemeldet, Recht `config` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur von Hand angelegte Cronjobs und solche entfernter Plugins, sonst `409` mit `code: protected`.

## `POST /v1/cronjobs/{id}/release` – hängenden Lauf freigeben

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Danach startet der Cronjob wieder zum nächsten Termin. `409` mit `code`:

- `running`: Ein Prozess arbeitet daran, Freigeben ist nicht möglich.
- `unclear`: Es ist nicht sicher, dass der Lauf beendet ist. Mit `confirmed: true` trotzdem freigeben; der Cronjob kann dann doppelt laufen.
- `not_blocked`: Der Cronjob hängt nicht.

## `POST /v1/cronjobs/{id}/run` – beim nächsten Aufruf ausführen

Angemeldet, Recht `config` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Macht den Cronjob fällig; die regelmäßigen Zeiten bleiben. Der Aufruf selbst führt nichts aus. `409` mit `code: inactive`, `blocked` oder `running`.
