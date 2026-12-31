# Admin-API: Plugin-Migration

Modul `plugin-migration` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/plugin-migration.yaml`](./openapi/plugin-migration.yaml).

Shopware-5-Plugins an nuevo5 anpassen, wie mit den Befehlen `nuevo5:plugin:migrate:check` und `…:apply` (Ablauf: [`docs/handbuch/plugin-anpassen.md`](../handbuch/plugin-anpassen.md)). Gemeinsame Regeln aller Endpunkte:

- Aus, bis es in `config.php` eingeschaltet wird: `'plugin_migration' => ['enabled' => true]`. Sonst antworten alle Endpunkte mit `404`. Nur in einer Testumgebung einschalten.
- Nur für Administratoren (Rolle mit „Administrator“), angemeldet mit Sitzung; mit Zugangsschlüssel `403`. Die Rechte der Benutzerverwaltung reichen nicht.
- Fehlt das Paket `nikic/php-parser` (Laufzeit-Abhängigkeit des Kerns, in eigenen Installationen trotzdem möglich), antworten die Endpunkte mit `503`.
- Jeder Upload gehört dem Benutzer, der ihn hochgeladen hat; andere sehen ihn nicht (`404`). Uploads werden nach 24 Stunden gelöscht, höchstens 10 je Benutzer (`409`).
- Der hochgeladene Code wird nur gelesen, nie ausgeführt oder eingebunden – erst `activate` führt die angepasste Kopie im Shop aus. Abgelegt wird er unter `var/plugin-migration/jobs/` (einstellbar mit `'plugin_migration' => ['directory' => …]`). Dieses Verzeichnis darf nicht über das Web erreichbar sein: Unter Apache sperrt es die mitgelieferte `.htaccess`; bei nginx muss die Server-Konfiguration `var/` sperren (Beispiel in [`docs/SYSTEMANFORDERUNGEN.md`](../SYSTEMANFORDERUNGEN.md#nginx-var-sperren)), oder das Verzeichnis liegt außerhalb des Web-Verzeichnisses.
- Plugins ohne erkannte Open-Source-Lizenz: Bericht und Änderungen erst nach Bestätigung der schriftlichen Zustimmung des Herstellers (`409` mit `code` `consent_missing`). Bis dahin enthält der Upload eine Vorlage für die Anfrage an den Hersteller zum Kopieren; versendet wird nichts.
- Prüfen und Umbauen laufen in der Anfrage, höchstens etwa 15 Sekunden. Was länger dauert, übernimmt die [Hintergrundverarbeitung](./background-runs.md) (Cronjob oder `nuevo5:runs:work`): Die Antwort ist dann `202` mit `run`, der Stand steht unter `GET /v1/background-runs/plugin_migration/{id}` (`total` 100, `done` in Prozent). Der Hintergrund beginnt von vorn.
- Solange ein Lauf an einem Upload arbeitet, antworten Zustimmung, `apply`, `install`, `activate` und Löschen mit `409` und `code` `busy`.
- Installieren und Aktivieren laufen in der Anfrage und dürfen bis zu 300 Sekunden dauern, soweit der Server das zulässt; auch die Zeitgrenze des Webservers beachten (z. B. `fastcgi_read_timeout`).
- Fehler mit eigenem Grund nennen ihn in `code`: `too_many_jobs`, `consent_missing`, `not_applied`, `plugin_exists`, `already_installed`, `not_installed`, `busy` (`409`), `size` (`413`), `archive_invalid` (`422`, den Grund nennt `archive`, siehe [Plugin-Verwaltung](./plugin-management.md#archivprüfung)), `not_writable` (der Shop konnte im Arbeitsverzeichnis nicht alle Dateien schreiben, zum Beispiel weil der Speicherplatz fehlt), `not_installable`, `namespace_required`, `install_failed` (`422`; bei `not_installable` und `install_failed` nennt `reason` den Ordner oder die technische Meldung oder ist `null`).

## `GET /v1/plugin-migration/jobs` – Uploads auflisten

Eigene Uploads, neueste zuerst, mit `id`, `createdAt`, `expiresAt`, `plugin` (`name`, `label`, `version`), `consentRequired`, `consentGiven`, `outcome` (`works`, `adaptable`, `blocked`; `null` ohne Zustimmung), `applied`, `installed` und `activated`.

`runs` nennt die eigenen Läufe im Hintergrund, die warten, arbeiten oder gescheitert sind, neueste zuerst: `id`, `kind` (`check` Prüfung, `apply` angepasste Kopie), `jobId`, `name` (Datei oder Plugin), `status` (`running`, `failed`), `error` und `createdAt`. `error` ist ein `code` dieses Moduls oder `expired` (der Upload ist gelöscht), `aborted` (PHP hat die Arbeit dreimal abgebrochen), `user_locked`, `forbidden` oder `error`.

## `POST /v1/plugin-migration/jobs` – Plugin hochladen und prüfen

Mit `X-CSRF-Token`. Die ZIP-Datei als `multipart/form-data` im Feld `plugin`. Grenzen wie bei den Befehlen (20.000 Einträge, 64 MB je Datei, 256 MB insgesamt) und das Upload-Limit von PHP (`upload_max_filesize`, `post_max_size`, sonst `413` mit `code` `size`). Antwort `201` mit dem Upload wie bei `GET …/{id}`, oder `202` mit `run` (Felder wie in `runs`), wenn die Prüfung im Hintergrund weiterläuft. Der Upload steht erst danach in der Liste, zählt aber schon für die Grenze von 10. Eine fehlerhafte ZIP-Datei wird immer sofort abgelehnt.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```bash
curl -b cookies.txt -H "X-CSRF-Token: $CSRF" -H "Origin: https://shop.example" \
  -F "plugin=@MeinPlugin.zip" https://shop.example/admin-api/v1/plugin-migration/jobs
```

## `GET /v1/plugin-migration/jobs/{id}` – Upload mit Bericht

`plugin` (Name, Format, Version, Bezeichnung, Hersteller, Lizenzen, `openSource`, `licenseFile`: im Plugin-Ordner liegt eine Lizenzdatei), `consentRequired`, `consentGivenAt`, `consentRequest` (Vorlage, nur solange die Zustimmung fehlt), `report` (Bericht wie `nuevo5:plugin:migrate:check --json`; `null` ohne Zustimmung) `applied` (`at`, `changedFiles`, `report` der angepassten Kopie) oder `null` und `installed` (`at`, `name`, `directory` relativ zum Shop, `activatedAt`) oder `null`.

## `DELETE /v1/plugin-migration/jobs/{id}` – Upload löschen

Mit `X-CSRF-Token`. Löscht den Upload mit allen Dateien. Antwort `204`.

## `POST /v1/plugin-migration/jobs/{id}/consent` – Zustimmung des Herstellers bestätigen

Mit `X-CSRF-Token`, Inhalt `{"confirmed": true}`. Die Bestätigung wird mit Zeitpunkt beim Upload vermerkt. Antwort wie bei `GET …/{id}`.

## `GET /v1/plugin-migration/jobs/{id}/changes` – Änderungen ansehen

Die automatischen Umbauten als Vergleich, ohne etwas zu schreiben: `files` mit `file` (Pfad im Plugin), `rules` (Regel-IDs) und `diff` (unified diff).

## `POST /v1/plugin-migration/jobs/{id}/apply` – angepasste Kopie erstellen

Mit `X-CSRF-Token`. Schreibt eine angepasste Kopie im Arbeitsverzeichnis des Uploads, prüft sie erneut und packt sie als ZIP-Datei. Der hochgeladene Stand bleibt unverändert; eine frühere Kopie wird ersetzt, sobald die neue vollständig ist – nicht mehr, sobald sie in den Shop kopiert wurde (`409`, `already_installed`; dann das Plugin neu hochladen). Antwort wie bei `GET …/{id}` mit `applied`, oder `202` mit `run`.

## `DELETE /v1/plugin-migration/runs/{id}` – Lauf abbrechen

Mit `X-CSRF-Token`. Bricht eine Prüfung oder einen Umbau im Hintergrund ab oder entfernt einen gescheiterten Lauf aus der Liste. Nach einer abgebrochenen Prüfung ist der Upload gelöscht; bricht ein Umbau ab, bleibt die Kopie von vorher. Antwort `204`; Läufe anderer Benutzer sind `404`.

## `GET /v1/plugin-migration/jobs/{id}/download` – angepasstes Plugin herunterladen

Die angepasste Kopie als ZIP-Datei für den Plugin-Manager (`<Plugin>-nuevo5.zip`). Ordner von Plugins im alten Format (`Frontend/`, `Backend/`, `Core/`) bleiben erhalten. Vorher `apply`, sonst `409` mit `code` `not_applied`.

## `POST /v1/plugin-migration/jobs/{id}/install` – in den Testshop kopieren

Mit `X-CSRF-Token`. Kopiert die angepasste Kopie in den Shop und trägt sie im Plugin-Manager ein, installiert sie aber noch nicht. Ziel: Plugins mit `plugin.xml` nach `custom/plugins/<Name>`, Plugins im alten Format nach `engine/Shopware/Plugins/Community/<Frontend|Backend|Core>/<Name>`. Fehlt bei einem Plugin im alten Format dieser Ordner im Archiv, antwortet der Endpunkt mit `422` und `code` `namespace_required`; dann erneut senden mit dem Inhalt `{"namespace": "Frontend"}` (bzw. `Backend`, `Core`; andere Werte `400`).

- Ein vorhandenes Plugin gleichen Namens – als Verzeichnis in einem der Plugin-Verzeichnisse oder im Plugin-Manager eingetragen – wird nie überschrieben oder aktualisiert: `409` mit `plugin_exists`. Dann das Plugin im Plugin-Manager entfernen oder die Kopie herunterladen.
- Jede Kopie wird nur einmal kopiert (`409`, `already_installed`).
- Vorher `apply`, sonst `409` mit `not_applied`.

Antwort wie bei `GET …/{id}` mit `installed`. Nur für eine Testumgebung gedacht.

## `POST /v1/plugin-migration/jobs/{id}/activate` – im Testshop installieren und aktivieren

Mit `X-CSRF-Token`. Installiert und aktiviert das kopierte Plugin über den Plugin-Manager. **Dabei läuft der Code des Plugins.** Eine eigene Anfrage nach `install`, weil der Shop ein neues Plugin erst ab der nächsten Anfrage kennt. Vorher `install`, sonst `409` mit `not_installed`; scheitert die Installation, `422` mit `install_failed` und der Meldung des Plugin-Managers (die Dateien bleiben im Shop; im Plugin-Manager prüfen oder entfernen). Antwort wie bei `GET …/{id}` mit `installed.activatedAt`.
