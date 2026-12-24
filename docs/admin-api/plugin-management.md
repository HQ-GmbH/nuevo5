# Admin-API: Plugin-Verwaltung

Modul `plugin-management` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/plugin-management.yaml`](./openapi/plugin-management.yaml). Liste und Konfiguration der Plugins: [`plugin-config.md`](./plugin-config.md). Entscheidungen, Dienste und Vergleich mit dem Ext-JS-Modul: [`../backend/plugin-management.md`](../backend/plugin-management.md).

Rechte wie im Ext-JS-Backend mit der Ressource `pluginmanager`: `read`, `install`, `update` und `upload`. Passwort bestätigen heißt: vorher [`POST /v1/auth/confirm-password`](./README.md), sonst `403` mit dem Code `password_required`. Aktionen mit Passwort sind mit einem Zugangstoken nicht möglich (`session_required`).

Antwort der Aktionen auf ein Plugin: `plugin`, `installed`, `active`, `message` (Meldung des Plugins als reiner Text oder `null`) und `caches` (Caches, die das Plugin geleert haben möchte, für `POST /v1/caches/clear`; der Server leert sie nicht selbst), `themes` und `loadCheck`. Bringt das Plugin Themes mit, steht dort nach Installieren, Einschalten und Aktualisieren `registered` (im Theme-Manager auswählbar), `after_activation` (erst nach dem Einschalten) oder `failed` (Einlesen fehlgeschlagen oder ein Theme passt nicht, z. B. Klasse und Ordner heißen verschieden; Grund im Log, die Aktion selbst gilt; mit `POST /v1/shop-themes/refresh` wiederholen), sonst `null`. `loadCheck` sagt nach Einschalten und Aktualisieren, ob der Shop vorher probeweise mit dem Plugin gestartet ist: `passed`, oder `skipped`, wenn der Server das nicht kann (dann den Shop selbst prüfen; vorher fragen: `GET /v1/plugin-load-check`); sonst `null`. Gemeinsame Fehler:

| Status, Code | Bedeutung |
|---|---|
| `409`, `busy` | Eine andere Aktion auf Plugins läuft; auch beim Einlesen der Ordner, beim abgesicherten Modus und beim Übernehmen eines Uploads. |
| `409`, `files_missing` | Die Dateien des Plugins fehlen auf dem Server. Ausschalten geht trotzdem. |
| `409`, `not_supported` | Das Plugin lässt Installieren und Deinstallieren oder Aktualisieren nicht zu (`can` im Detail). |
| `422`, `plugin_failed` | Das Plugin hat einen Fehler gemeldet. `reason` ist sein Text, falls es ihn selbst geschrieben hat; bei Programm- und Datenbankfehlern `null`, dann steht der Grund nur im Log. |
| `422`, `plugin_load_failed` | Beim Einschalten, Aktualisieren und Übernehmen hochgeladener Dateien: Der Shop startet mit diesem Plugin nicht oder müsste Teile davon weglassen ([Plugin-SDK](./plugins.md)). `reason` nennt den Fehler. Beim Einschalten und Aktualisieren ist das Plugin danach ausgeschaltet, beim Übernehmen ist nichts geändert. Eine Aktualisierung kann trotzdem gelaufen sein, wenn der Shop das Plugin erst danach ausprobieren konnte: Detail neu laden. |
| `500`, `plugin_aborted` | Der Code des Plugins hat die Anfrage beendet, z. B. mit `exit` oder einem schweren Fehler. Der Stand ist offen: Detail neu laden, notfalls `POST /v1/plugin-rescue/{name}/deactivate`. |

## `POST /v1/plugins/refresh` – Plugin-Ordner neu einlesen

Angemeldet, Recht `pluginmanager` / `read`. Nimmt neue Plugins und neue Versionen aus den Plugin-Ordnern in die Liste auf. Die Liste selbst liest die Ordner nicht. Antwort `204`.

## `GET /v1/plugins/{name}/details` – Alles zu einem Plugin

Angemeldet, Recht `pluginmanager` / `read`. Texte in der Sprache des Benutzers, immer als reiner Text. Neben Name, Hersteller, Versionen und Zustand:

- `can`: was im jetzigen Zustand möglich ist (`install`, `activate`, `deactivate`, `update`, `uninstall`, `delete`), unabhängig von den Rechten. `keepData` sagt, ob das Plugin seine Daten beim Deinstallieren behalten kann.
- `requires`, `requiredBy`: Plugins, die dieses braucht, und aktive Plugins, die dieses brauchen (aus `plugin.xml`).
- `consequences`: Zahl der Cronjobs, Menüeinträge und Themes, die eine Deinstallation in jedem Fall entfernt, der Elemente in Einkaufswelten (`shoppingWorldElements`) und Einstellungen (`configValues`), beide nur mit den Daten, und der Zahlungsarten (bleiben).
- `licence`, `packages`: nur mit einer Erweiterung, die sie liefert, sonst `null` und `[]`.

## `GET /v1/plugins/{name}/icon` – Symbol

Angemeldet, Recht `pluginmanager` / `read`. `plugin.png` des Plugins, höchstens 256 KB, sonst `404`.

## `POST /v1/plugins/{name}/install` – Installieren

Angemeldet, Recht `pluginmanager` / `install`. Das Plugin bleibt zunächst ausgeschaltet. `409` mit `already_installed`.

## `POST /v1/plugins/{name}/uninstall` – Deinstallieren

Angemeldet, Recht `pluginmanager` / `install`. Inhalt:

- `keepData` (Pflicht): `true` behält Tabellen, Einstellungen, Texte und Elemente in Einkaufswelten für eine spätere Installation, `false` löscht sie und verlangt das bestätigte Passwort.
- `force`: trotzdem deinstallieren, wenn andere aktive Plugins dieses brauchen.

`409` mit `not_installed`, `cannot_keep_data` (das Plugin kann seine Daten nicht behalten), `theme_in_use` oder `required_by` (mit `plugins`). `theme_in_use`: Ein Shop nutzt ein Theme des Plugins (`usedBy`) oder ein anderes Theme erbt davon (`childNames`); erst ein anderes zuweisen, `force` hilft hier nicht.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```json
{"keepData": true}
```

## `POST /v1/plugins/{name}/activate` – Einschalten

Angemeldet, Recht `pluginmanager` / `install`. `409` mit `not_installed`.

## `POST /v1/plugins/{name}/deactivate` – Ausschalten

Angemeldet, Recht `pluginmanager` / `install`. `409` mit `required_by`, wenn andere aktive Plugins dieses brauchen; dann mit `{"force": true}` wiederholen. Fehlen die Dateien des Plugins, wird es ohne seinen Code ausgeschaltet.

## `POST /v1/plugins/{name}/update` – Aktualisieren

Angemeldet, Recht `pluginmanager` / `update`. Bringt ein installiertes Plugin auf die Version seiner Dateien (`updateVersion`). Während der Aktualisierung ist es ausgeschaltet. Scheitert sie, ist es danach wieder so aktiv wie vorher; nur wenn das Plugin die Anfrage beendet (`plugin_aborted`) oder der Shop mit den neuen Dateien nicht startet (`plugin_load_failed`), bleibt es aus. `409` mit `not_installed` oder `no_update`.

## `DELETE /v1/plugins/{name}` – Dateien löschen

Angemeldet, Recht `pluginmanager` / `install`, Passwort bestätigt. Löscht den Ordner und den Eintrag eines nicht installierten Plugins, dazu behaltene Einstellungen und Elemente in Einkaufswelten. Ist der Ordner eine Verknüpfung, wird nur die Verknüpfung entfernt. `409` mit `installed`, `core_plugin` (gehört zum Shop) oder `not_writable`.

## `GET /v1/plugin-load-check` – Probestart möglich?

Angemeldet, Recht `pluginmanager` / `read`. `possible` sagt vor dem Einschalten oder Aktualisieren, ob der Server ein Plugin vorher ausprobieren kann. Der Aufruf startet selbst keinen PHP-Prozess: Er liest die Einstellungen des Webservers und das Ergebnis seines letzten Probestarts. Einschalten bleibt in jedem Fall möglich. `reason` ist `null` oder:

| `reason` | Bedeutung |
|---|---|
| `disabled` | in `config.php` abgeschaltet (`plugin_management.load_check.enabled`) |
| `functions_blocked` | PHP darf keine Prozesse starten (`disable_functions`) |
| `no_php` | kein PHP für die Kommandozeile gefunden, oder der Pfad in `php_binary` ist falsch |
| `not_started` | der Prozess ließ sich zuletzt nicht starten |
| `other_version` | der Prozess hatte zuletzt eine andere PHP-Version als der Shop |
| `missing_extensions` | dem Prozess fehlen Erweiterungen des Shops: Ein geglückter Probestart gilt, ein gescheiterter nicht |
| `shop_fails` | der Shop startete im eigenen Prozess zuletzt auch ohne das Plugin nicht |

## `GET /v1/plugin-safe-mode` – Stand des abgesicherten Modus

Angemeldet, Recht `pluginmanager` / `read`. `enabled`, `switchedOff` (durch den Modus ausgeschaltet) und `active` (eingeschaltete Plugins, die nicht zum Shop gehören).

## `PUT /v1/plugin-safe-mode` – Abgesicherten Modus schalten

Angemeldet, Recht `pluginmanager` / `install`. `{"enabled": true}` schaltet alle Plugins aus, die nicht zum Shop gehören, und merkt sie sich; scheitert eines dabei, wird es ohne seinen Code ausgeschaltet. `{"enabled": false}` schaltet genau diese wieder ein; Plugins mit Fehler bleiben aus. Ist `enabled` danach noch `true`, hat ein Fehler die Anfrage unterbrochen: für die übrigen wiederholen. `failed` nennt die Plugins mit Fehler, `caches` die Caches zum Leeren.

## `GET /v1/plugin-uploads` – Upload möglich?

Angemeldet, Recht `pluginmanager` / `read`. `enabled` (Schalter `nuevo5_code_upload` in `config.php`, gilt für Plugins und Themes in beiden Backends) und `maxBytes` (Grenze des Servers).

## `POST /v1/plugin-uploads` – ZIP-Datei prüfen

Angemeldet, Recht `pluginmanager` / `upload`, Passwort bestätigt. `multipart/form-data` mit dem Feld `plugin`. Der Server entpackt die Datei in einen Arbeitsordner und prüft sie; ausgeführt wird nichts, und der Plugin-Ordner bleibt unverändert. Antwort `201` mit `id`, Angaben zum Plugin, `result` (`ok`, `warning`, `error`) und `checks`:

| Code | Prüfung |
|---|---|
| `name`, `name_reserved`, `name_core`, `name_taken` | Name frei; `error`, wenn er Klassen des Shops ersetzen würde, zu einem Plugin des Shops oder zu einem anderen Plugin gehört |
| `writable`, `linked` | Zielordner beschreibbar; `linked`: der vorhandene Ordner ist eine Verknüpfung |
| `class` | Klasse mit dem erwarteten Namen und einer Basisklasse vorhanden |
| `encrypted` | Verschlüsselter Code; `error`, wenn der ionCube Loader fehlt |
| `manifest`, `manifest_missing`, `requirements` | `plugin.xml` lesbar, Shop-Version und benötigte Plugins passen |
| `syntax`, `syntax_foreign` | PHP-Syntax für die PHP-Version des Servers; in `vendor/` und Tests nur eine Warnung |
| `newer_version`, `same_version`, `older_version` | Vergleich mit der installierten Version (`detail`) |
| `extension`, `sdk`, `prefix`, `extension_files` | nur mit `extension.json`: Datei gültig, passende SDK-Version (sonst `warning`), Präfix frei, Dateien vorhanden |
| `rights`, `rights_taken`, `rights_new` | nur mit `acl.xml`: Datei gültig, Rechte nicht schon vergeben, neue Rechte (`detail`) |
| `sdk_services` | `warning`: Dienste mit SDK-Tag über `<prototype>` oder `<instanceof>`, siehe [`plugins.md`](./plugins.md) |

`422` ohne Prüfergebnis: `not_zip`, `archive_invalid` (siehe unten), `not_one_folder`, `invalid_name`, `no_plugin`. `413` über der Grenze des Servers, `403` mit `upload_disabled`, wenn Uploads ausgeschaltet sind.

### Archivprüfung

Plugins, Themes und die Plugin-Umstellung prüfen ZIP-Dateien mit denselben Regeln. Wird eine abgelehnt, antwortet der Server mit `422` und `archive_invalid`; `archive.reason` nennt den Grund, `archive.entry` den Eintrag oder `null`:

| `reason` | Bedeutung |
|---|---|
| `unreadable` | keine ZIP-Datei oder beschädigt |
| `too_many_entries`, `too_large`, `file_too_large` | Grenzen überschritten: 20.000 Einträge, 256 MB insgesamt, 64 MB je Datei (Themes 10.000, 128 MB, 32 MB) |
| `path`, `link`, `encrypted` | unzulässiger Pfad, Verknüpfung, verschlüsselter Eintrag |
| `duplicate`, `name_conflict` | zwei Einträge mit gleichem Namen, auch bei anderer Groß- und Kleinschreibung; Datei und Ordner mit gleichem Namen |
| `not_writable` | der Server konnte nicht entpacken |

`__MACOSX`, `.DS_Store`, `Thumbs.db` und `desktop.ini` werden übergangen.

## `POST /v1/plugin-uploads/source` – Paket einer Paketquelle prüfen

Wie der Upload, mit `source`, `plugin` und `version` aus `packages` des Details. Paketquellen sind ein Erweiterungspunkt, nuevo5 enthält keine. `502` mit `source_failed`, `422` mit `other_plugin`.

## `GET /v1/plugin-uploads/{id}` – Prüfergebnis

Angemeldet, Recht `pluginmanager` / `upload`. Prüft erneut. Ein Upload gehört dem Benutzer, der ihn gesendet hat, und wird nach einer Stunde entfernt.

## `DELETE /v1/plugin-uploads/{id}` – Upload verwerfen

Angemeldet, Recht `pluginmanager` / `upload`. Antwort `204`.

## `POST /v1/plugin-uploads/{id}/apply` – Dateien übernehmen

Angemeldet, Recht `pluginmanager` / `upload`, Passwort bestätigt. Prüft noch einmal und setzt dann den ganzen Ordner auf einmal ein. `422` mit `checks_failed` bei Fehlern, `409` mit `warnings` bei Warnungen, dann mit `{"force": true}` wiederholen. Startet der Shop mit den neuen Dateien probeweise nicht, `422` mit `plugin_load_failed`, und die bisherigen Dateien bleiben. Ersetzte Dateien bleiben für den Notfall erhalten. Installiert oder aktualisiert wird dadurch nichts: danach `POST /v1/plugins/refresh` und `install` oder `update`.

## `GET /v1/plugin-rescue` – Notfall: Plugins

Angemeldet, Recht `pluginmanager` / `install`. Dieser und die folgenden Endpunkte laufen ohne den Code fremder Plugins und antworten deshalb auch, wenn ein Plugin jede andere Anfrage abbricht. `plugins` mit den zuletzt geänderten zuerst, auch noch nicht eingelesene; `previousVersion` ist die Version, deren Dateien der letzte Upload ersetzt hat. `csrfToken` wie bei `GET /v1/me`, das in diesem Fall nicht antwortet.

## `POST /v1/plugin-rescue/{name}/deactivate` – Notfall: ausschalten

Angemeldet, Recht `pluginmanager` / `install`. Schaltet das Plugin nur in der Datenbank aus und leert die Caches; das Plugin erfährt nichts davon.

## `POST /v1/plugin-rescue/{name}/withdraw` – Notfall: Dateien zurücknehmen

Angemeldet, Recht `pluginmanager` / `install`. Für Plugins, die den Shop auch ausgeschaltet stören. Setzt die Dateien von vor dem letzten Upload wieder ein (`restored`) oder verschiebt den Ordner nach `var/plugin-management/withdrawn/` (`moved`) und schaltet das Plugin aus. `409` mit `not_writable`.
