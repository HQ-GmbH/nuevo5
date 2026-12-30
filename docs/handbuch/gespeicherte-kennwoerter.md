<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Gespeicherte Kennwörter

Der Shop speichert Kennwörter für andere Dienste verschlüsselt in der Datenbank. Den Schlüssel dafür legt er in eine eigene Datei. Für dich ändert sich im Alltag nichts; wichtig ist die Schlüsseldatei bei **Sicherung, Umzug und mehreren Webservern**.

*English summary at the end.*

## Was verschlüsselt ist

| Wert | Verschlüsselt |
|---|---|
| geheime Einstellungen des Shops (zurzeit das SMTP-Passwort) | ja |
| Geheimnisse ausgehender und eingehender Webhooks | ja |
| geheime Einstellungen von Plugins | nur, wenn der Hersteller zustimmt ([Sicherheit in Plugins](../plugins/sicherheit.md#geheime-und-versteckte-einstellungen)) |
| Werte in eigenen Tabellen von Plugins (viele Zahlungs-Plugins) | nur, wenn das Plugin sie selbst verschlüsselt; die Befehle unten wandeln sie mit um ([Anleitung für Hersteller](../plugins/geheimnisse.md)) |
| Werte, die der Shop selbst unverändert braucht: API-Schlüssel der REST-API, Ordnername der ESD-Dateien, Schlüssel für Cronjobs und Signaturen | nein |
| Zugangsschlüssel der Admin-API, Passwörter von Kunden und Benutzern | Sie stehen schon immer nur als Prüfwert in der Datenbank |
| Zugangsdaten in `config.php` (Datenbank, Suchserver) | nein, sie stehen nicht in der Datenbank |

Verfahren: AES-256-GCM der PHP-Erweiterung `openssl`, die nuevo5 ohnehin voraussetzt.

## Die Schlüsseldatei

`config_secrets.php` liegt neben der `config.php`. Ist die `config.php` ein Link in einen gemeinsamen Ordner, liegt sie dort. Installer und Updater legen sie an. Im Browser aufgerufen zeigt sie nichts.

Sie bekommt Besitzer und Gruppe der `config.php`. Andere Benutzer des Servers dürfen sie nicht lesen (Rechte 640 oder 600), auch wenn sie die `config.php` lesen dürfen. Lässt sich die Gruppe nicht übernehmen, darf nur der Besitzer sie lesen (600), sofern Webserver und Konsole als dieser Benutzer laufen; sonst legt der Shop die Datei nicht an und nennt den Grund. Ausnahme: Webserver, Konsole und Besitzer der Shop-Dateien sind verschiedene Benutzer ohne gemeinsame Gruppe, oder der Shop erkennt den Benutzer des Webservers nicht. Dann bekommt sie dieselben Leserechte wie die `config.php`, und die Systemprüfung nennt sie unter „Schutz der Zugangsdaten“. Abhilfe: beiden dieselbe Gruppe geben, die Gruppe der Datei darauf setzen und die Rechte auf 640. Ein späterer Aufruf von `nuevo5:secrets:encrypt` schränkt die Rechte ein, sobald es geht.

Lässt sich die Datei nicht sicher anlegen und zurücklesen, bleibt alles, wie es war. Die [Systemprüfung](../backend/system-check.md) meldet das unter „Gespeicherte Kennwörter“.

**Behandle die Datei wie die `config.php`:** nie ins Git, nie per E-Mail, beim Ausrollen nicht löschen.

## Befehle

Führe sie als der Benutzer aus, dem die `config.php` gehört.

| Befehl | Wirkung |
|---|---|
| `php bin/console nuevo5:secrets:status` | zeigt, was verschlüsselt ist und was sich nicht lesen lässt; nie Werte |
| `php bin/console nuevo5:secrets:encrypt` | legt bei Bedarf den Schlüssel an und verschlüsselt alles |
| `php bin/console nuevo5:secrets:encrypt --discard-lost` | gibt Werte endgültig auf, die sich nicht entschlüsseln lassen |
| `php bin/console nuevo5:secrets:decrypt` | schreibt alles wieder im Klartext und schaltet die Verschlüsselung aus |
| `php bin/console nuevo5:secrets:change-key` | neuer Schlüssel, alles wird umgeschlüsselt |

Die Befehle leeren den Zwischenspeicher der Einstellungen selbst, auch für die Webseiten.

### Plugins mit eigenen Tabellen

Verschlüsselt ein Plugin Werte in eigenen Tabellen, wandeln die Befehle sie nach denen des Shops um und nennen das Plugin in der Ausgabe. Das geht nur, solange es eingeschaltet ist.

| Meldung | Was du tust |
|---|---|
| `status`, `encrypt` und `change-key` nennen ein Plugin als ausgeschaltet oder defekt | Seine Werte bleiben, wie sie sind, und brauchen den bisherigen Schlüssel. Einschalten und `encrypt` aufrufen |
| ein Plugin ist gescheitert (Rückgabewert 1) | Es ging nichts verloren. Den Fehler im Plugin beheben lassen, dann `encrypt` |
| `change-key --forget-old` hört auf | Es gibt noch Werte, die einen alten Schlüssel brauchen. **Alle Schlüssel sind noch da.** Die Meldung nennt das Plugin oder die Spalte der Tabelle: Plugin einschalten oder aktualisieren und `encrypt` aufrufen. Braucht die Werte niemand mehr, Plugin mit seinen Daten deinstallieren oder die Werte löschen |
| `decrypt` hört auf, bevor es etwas ändert | Ein betroffenes Plugin ist ausgeschaltet oder defekt. Einschalten und noch einmal. `--skip-plugins` macht trotzdem weiter; die Werte dieser Plugins bleiben verschlüsselt |
| `decrypt` nennt am Ende Spalten mit verschlüsselten Werten | Noch nicht zu einer älteren Version zurückkehren, sie kann diese Werte nicht lesen |

`--forget-old` und `decrypt` suchen dafür in allen Tabellen der Datenbank, `encrypt` nur, wenn es einen neuen Schlüssel anlegen müsste. Bei großen Datenbanken dauert das: Eine Tabelle mit 1 GB Text brauchte im Test rund eine halbe Minute. Installer, Updater und Systemprüfung kümmern sich nur um die Werte des Shops: Rufe nach der Installation eines solchen Plugins `nuevo5:secrets:status` auf.

Spielst du Updates nur mit `sw:migrations:migrate` ein, rufe `nuevo5:secrets:encrypt` einmal selbst auf.

## Sicherung

- Sichere `config_secrets.php` **getrennt von der Datenbank**. Wer beides zusammen hat, kann die Kennwörter lesen.
- Ohne die Datei sind die Kennwörter einer Datenbanksicherung verloren, alles andere nicht.
- Ältere Sicherungen und Binärlogs der Datenbank enthalten die Kennwörter noch im Klartext. Ändere wichtige Kennwörter nach der Umstellung beim jeweiligen Dienst.

## Sicherung einspielen und umziehen

Nimm die Schlüsseldatei mit: Datenbank einspielen, `config.php` und `config_secrets.php` kopieren, Caches leeren, `nuevo5:secrets:status` aufrufen.

Hat der neue Server schon eine eigene Schlüsseldatei, ersetze sie. Oder trage den alten Schlüssel in der `config.php` unter `previous_keys` ein und rufe `nuevo5:secrets:encrypt` auf. Der Schlüssel steht in der Datei unter `keys`.

Eine **Testkopie** ohne Schlüsseldatei läuft, nur gelten die Kennwörter als leer: Sie kann keine E-Mails über deinen Mailserver senden.

## Schlüssel verloren oder falsch

Der Shop läuft weiter. Werte, die er nicht entschlüsseln kann, gelten als leer: E-Mails über SMTP mit Anmeldung gehen nicht hinaus, Webhooks warten. Das Core-Log nennt jeden Fall einmal, die Systemprüfung nennt die Einstellungen.

1. Spiele `config_secrets.php` aus der Sicherung zurück. Alle Werte sind sofort wieder da, denn der Shop überschreibt sie nicht.
2. Gibt es keine Sicherung, lösche eine beschädigte Datei und rufe `nuevo5:secrets:encrypt --new-key` auf. Gib danach die genannten Werte im Backend neu ein und erzeuge neue Geheimnisse für Webhooks. Erst wenn der alte Schlüssel sicher nicht wiederkommt: `nuevo5:secrets:encrypt --discard-lost` räumt den Rest auf. Diese Einstellungen sind dann leer, und eingehende Webhooks von Plugins bekommen ein neues Geheimnis, das du beim anderen Dienst einträgst.

## Mehrere Webserver

Jeder Webserver braucht denselben Schlüssel, **bevor** etwas verschlüsselt wird.

- **Vor dem Update:** Erzeuge einen Schlüssel und trage ihn auf allen Servern in die `config.php` ein (nächster Abschnitt). Oder lass die Verschlüsselung mit `'enabled' => false` erst aus.
- **Gemeinsames Verzeichnis:** Nenne mit `key_file` eine Datei, die alle Server lesen.
- **Schlüssel wechseln:** `change-key --prepare`, Datei auf alle Server kopieren, `change-key`, Datei erneut kopieren. `change-key --forget-old` entfernt alte Schlüssel; ältere Sicherungen sind damit nicht mehr lesbar.

## Container und schreibgeschützte Konfiguration

Trage den Schlüssel in der `config.php` ein. Dann schreibt der Shop keine Datei.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
'nuevo5_secrets' => [
    // Erzeugen: php -r "echo base64_encode(random_bytes(32));"
    'key' => getenv('NUEVO5_SECRETS_KEY'),
    'previous_keys' => [],
],
```

| Option | Bedeutung |
|---|---|
| `enabled` | `false`: Neue Werte bleiben im Klartext, verschlüsselte bleiben lesbar |
| `key` | Base64 von 32 Zufallsbytes. Fehlt die Umgebungsvariable, verschlüsselt der Shop nichts und die Systemprüfung meldet einen Fehler |
| `previous_keys` | frühere Schlüssel, nur zum Lesen |
| `key_file` | anderer Ort der Schlüsseldatei, absoluter Pfad |

Nach jeder Änderung die Caches leeren. Werte aus der `config.php` stehen wie das Datenbank-Passwort auch im Container-Cache unter `var/cache`; mit `key_file` steht dort nur der Pfad.

Schlüssel wechseln: neuen Schlüssel als `key`, alten unter `previous_keys` eintragen, Caches leeren, `nuevo5:secrets:encrypt`. Den alten Schlüssel erst entfernen, wenn `nuevo5:secrets:status` keinen Wert mit älterem Schlüssel und kein ausgeschaltetes Plugin mehr nennt; hier prüft der Shop das nicht selbst.

## Wer Zugangsdaten ändern darf

Ein Plugin kann für seine Zugangsdaten ein eigenes Recht verlangen. Rollen ohne dieses Recht sehen die Felder, können sie aber nicht ändern; die übrigen Einstellungen des Plugins speichern sie wie bisher. Das gilt im neuen und im klassischen Backend und in der Admin-API, auch wenn das Plugin ausgeschaltet ist. Rollen mit vollem Zugriff dürfen es immer. Gib das Recht unter „Benutzerverwaltung“ der passenden Rolle.

Ist die Angabe des Plugins fehlerhaft, dürfen nur Rollen mit vollem Zugriff die Zugangsdaten ändern. Konsolenbefehle prüfen keine Rechte: Wer die Konsole benutzt, betreibt den Shop. Löschst du den Ordner eines Plugins, ohne es zu deinstallieren, kennt der Shop die Angabe nicht mehr.

## Ausschalten und Rückweg

- `nuevo5:secrets:decrypt` schreibt alles im Klartext zurück. Der Shop verschlüsselt dann nichts mehr, bis du `encrypt` aufrufst; auch ein Update schaltet es nicht wieder ein. Die Schlüssel bleiben in der Datei, weil Sicherungen sie brauchen können.
- Steht der Schlüssel in der `config.php`, setze vorher `'enabled' => false` und leere die Caches.
- **Vor der Rückkehr zu einer älteren Version** von nuevo5 oder zu Shopware 5 mit derselben Datenbank: erst `decrypt`. Mit der Datenbanksicherung von vor dem Update ist das nicht nötig.

## Zwischenspeicher

Verschlüsselte Einstellungen stehen auch im Cache (Dateien, APCu, Redis) nur verschlüsselt. Einstellungen von Plugins ohne Zustimmung des Herstellers stehen dort wie bisher im Klartext.

## Für Entwickler

- `Shopware()->Config()`, `config_writer`, die Dienste für Plugin-Einstellungen, die Models und die Admin-API liefern und nehmen den Klartext wie bisher.
- `Shopware()->Config()` entschlüsselt einen Wert erst, wenn ihn jemand liest. Seiten, die keinen brauchen, kosten deshalb nichts.
- SQL auf `s_core_config_values` liefert für verschlüsselte Werte einen Text, der mit `nuevo5-secret:` beginnt. Klartext, den jemand direkt hineinschreibt, gilt; das nächste Speichern verschlüsselt ihn.
- Klassen: `Nuevo5\Components\Config\Secret`, intern. `SettingSecrets` liest und schreibt, `SecretConversion` wandelt um, `SecretStorage` kennt die Orte des Shops, `PluginSecrets` die der Plugins, `SecretSearch` findet, was niemand genannt hat.
- Öffentlich für Plugins: `Nuevo5\PluginSdk\Secret`, siehe [Geheimnisse in eigenen Tabellen](../plugins/geheimnisse.md).

## English summary

nuevo5 encrypts secret settings of the shop (currently the SMTP password) and webhook secrets in the database with AES-256-GCM. Settings of plugins are only encrypted if the vendor agrees (`"encryptSettings": true` in `extension.json`). The key is in `config_secrets.php` next to `config.php`, made by the installer and the updater with the owner and group of `config.php` and no rights for other users (unless the web server and the console have no common group; the system check then says so); if that is not safely possible, everything stays as it was and the system check says so. **Back the file up apart from the database and take it along when you restore or move the shop.** Without it, encrypted values count as empty, stay untouched and work again once the file is back. Commands: `nuevo5:secrets:status`, `encrypt` (`--new-key` after a loss, `--discard-lost` gives up what cannot be decrypted), `decrypt` (needed before going back to an older version), `change-key` (`--prepare`, `--forget-old`). The commands clear the cached settings themselves, also for the web pages. With several web servers or containers, give every server the same key first: `nuevo5_secrets.key` (Base64 of 32 random bytes) or `key_file` in `config.php`. Older backups still contain plain values, so change important passwords afterwards.

Plugins may keep encrypted values in tables of their own. The commands convert them after those of the shop while the plugin is switched on. `change-key --forget-old` keeps all keys as long as any table still needs an old one, and names the plugin or the column. `decrypt` stops before it changes anything if such a plugin is switched off or fails (`--skip-plugins` goes on). A plugin can also require a right of its own for changing its credentials; it applies in both backends and the Admin API, also while the plugin is switched off. Console commands check no rights.
