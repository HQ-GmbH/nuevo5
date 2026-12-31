<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Rückmeldung zum Umstieg: Dateiformat

Stand: 31.12.2026 · *English summary at the end.*

Umstiegs-Check und Umstiegs-Assistent erstellen auf Wunsch eine kurze Datei für eine freiwillige Rückmeldung an das Projekt. Sie senden nichts. Wer mag, gibt die Datei von Hand über ein Formular auf nuevo5.de ab. Das Formular gibt es noch nicht; diese Seite beschreibt das Format so, dass es die Datei einlesen kann. Anleitung für Betreiberinnen und Betreiber: [Umstieg von Shopware 5, Abschnitt 13](./handbuch/umstieg-von-shopware-5.md#rückmeldung-geben).

## Datei

- JSON (RFC 8259) in UTF-8, Endung `.json`, ein Objekt.
- Höchstens `262144` Byte (256 KiB). Größere Dateien ablehnen. Die Werkzeuge bleiben deutlich darunter.
- Beispiel (gekürzt):

```json
{
    "format": "nuevo5-umstieg-rueckmeldung",
    "format_version": 1,
    "hinweis": "Freiwillig, nichts wird von selbst gesendet. …",
    "ergebnis": "problem",
    "problem": "Der Updater blieb beim Aufräumen stehen.",
    "erfolg": "",
    "werkzeug": {"name": "umstiegs-assistent", "version": "1.0.0"},
    "stand": "updater",
    "versionen": {
        "shopware": "5.7.20",
        "php": "8.2.27",
        "php_neu": null,
        "datenbank": "MariaDB",
        "datenbank_version": "10.11.6",
        "nuevo5": "1.0.0-beta.1"
    },
    "kerndateien": {"geaendert": 2, "fehlend": 0, "zusaetzlich": 1},
    "plugins": [
        {"name": "SwagImportExport", "version": "2.9.0", "aktiv": true, "befund": "geht nach Anpassung", "gruende": ["dbal-fetch-methods"]},
        {"name": "eigenes Plugin 1", "version": null, "aktiv": true, "befund": "blockiert", "gruende": ["verschluesselt"]}
    ],
    "weitere_plugins": 0,
    "warnungen": ["kerndateien", "plugins"],
    "blocker": []
}
```

## Felder

| Feld | Typ | Inhalt |
|---|---|---|
| `format` | Text | immer `nuevo5-umstieg-rueckmeldung` |
| `format_version` | Zahl | zurzeit 1 |
| `hinweis` | Text | Erklärung für Menschen, nicht auswerten |
| `ergebnis` | Text | `geklappt`, `problem`, `blockiert` (kommt nicht weiter) oder leer: dann fragt das Formular danach |
| `problem`, `erfolg` | Text | freie Texte des Betreibers, je höchstens `2000` Zeichen; leer möglich |
| `werkzeug` | Objekt | `name`: `umstiegs-check` oder `umstiegs-assistent`, `version` |
| `stand` | Text oder null | wie weit der Umstieg ist: `geprueft`, `vorbereitung`, `updater`, `umgestellt`, `rueckweg` (läuft), `zurueck` (alter Stand läuft wieder), `abgebrochen` |
| `versionen` | Objekt | `shopware`, `php` (bei der Prüfung), `php_neu` (nach dem Umstieg), `datenbank` (`MySQL`, `MariaDB`), `datenbank_version`, `nuevo5` (Version des Pakets); jeweils Text oder null |
| `kerndateien` | Objekt oder null | Anzahl der Abweichungen von Shopware 5.7.20: `geaendert`, `fehlend`, `zusaetzlich`; null: nicht verglichen |
| `plugins` | Liste | höchstens `100` Plugins mit `name`, `version` (Text oder null), `aktiv` (true oder false), `befund` (`geht`, `geht nach Anpassung`, `blockiert` oder null) und `gruende` (höchstens `20` Kennungen). Leer auch, wenn die Prüfung die Datenbank nicht lesen konnte, siehe `datenbank-verbindung`, `datenbank-abfrage` und `config-php` |
| `weitere_plugins` | Zahl | installierte Plugins, die nicht mehr in die Liste passten |
| `warnungen`, `blocker` | Listen | Kennungen, jede höchstens einmal |

Versionen bestehen aus ein bis vier Zahlen mit Punkten. Nur `nuevo5` kann zusätzlich auf `-alpha`, `-beta` oder `-rc` mit Nummer enden.

### Kennungen in `warnungen` und `blocker`

| Bereich | Kennungen |
|---|---|
| Shop | `shop-verzeichnis`, `unfertiges-update`, `zweite-konfiguration`, `shopware-version`, `nuevo5-vorhanden`, `config-php`, `proxy` |
| Datenbank | `datenbank-verbindung`, `datenbank-version`, `datenbank-rechte`, `datenbank-abfrage`, `migrationen-unvollstaendig` |
| PHP | `php-erweiterungen`, `php-einstellungen`, `php-konsole` |
| Plugins und Kern | `plugins` (Einzelheiten in der Liste), `loader` (für verschlüsselte Plugins), `kerndateien`, `htaccess-abschnitt` |
| Themes und Pfade | `alte-templates`, `felder-ohne-label`, `backend-pfad-verzeichnis`, `backend-pfad-seo` |
| Server | `speicherplatz`, `schreibrechte`; nur vom Assistenten: `speicherplatz-sicherung`, `nicht-beschreibbar` |
| Sonst | `unerwarteter-fehler`, `sonstiges` |

### Kennungen in `gruende`

`dateien-fehlen`, `freigabe-zu-alt`, `version-ausgeschlossen`, `php-bedingung`, `php-bedingung-unklar`, `verschluesselt`, `mpdf`, `kern-namensraum`, `kern-dienste`, `in-config`, `nur-teilweise-geprueft`, dazu die Kennungen der Regeln des Werkzeugs „Plugin anpassen“, z. B. `dbal-fetch-methods` ([`rules.php`](../engine/Nuevo5/PluginMigration/Resources/rules.php)).

## Was nie darin steht

Name und Adresse des Shops, Pfade, Zugangsdaten, Kunden-, Bestell- und Umsatzdaten, Namen, Hersteller und Versionen nicht allgemein bekannter Plugins, Meldungstexte. Dafür sorgt eine Positivliste: Die Werkzeuge schreiben nur Kennungen aus festen Listen, Zahlen und Versionen. Ausgenommen sind `problem` und `erfolg`: Darin steht, was der Betreiber selbst schreibt.

Beim Namen genannt werden nur Plugins aus der Liste `Feedback::KNOWN_PLUGINS` im Umstiegs-Check: die öffentlichen Plugins der Organisation „shopware5“ auf GitHub und `SwagSecurity`. Alle anderen heißen „eigenes Plugin 1“, „eigenes Plugin 2“ und so weiter. Neue Einträge brauchen eine öffentliche Quelle.

## Regeln für das Einlesen

- Die Datei wird von Hand geändert. Jeder Wert kann fehlen oder etwas anderes enthalten: Typ, Länge und Liste prüfen, Ausgaben maskieren, nichts daraus ausführen.
- Fehlende Felder sind erlaubt, außer `format` und `format_version`. Unbekannte Felder verwerfen. Unbekannte Kennungen, z. B. von neuen Regeln, nur mit Kleinbuchstaben, Ziffern und Bindestrichen annehmen.
- `format_version` steigt nur, wenn sich die Bedeutung vorhandener Felder ändert oder Felder entfallen. Unbekannte Versionen mit einer verständlichen Meldung ablehnen.
- Ist das JSON beschädigt, die Zeile nennen und die Texte auch direkt im Formular eingeben lassen.
- Den Inhalt vor dem Absenden anzeigen. Eine E-Mail-Adresse gehört nicht in die Datei; das Formular fragt nur danach, wenn eine Antwort gewünscht ist.

## Fundstellen

Klasse `Feedback` in [`nuevo5-umstiegs-check.php`](../tools/umstiegs-check/nuevo5-umstiegs-check.php), genutzt auch vom Assistenten. `tests/Unit/Tools/UmstiegsRueckmeldungTest.php` prüft Inhalt, Grenzen und diese Beschreibung.

## English summary

On request, the migration check (`--rueckmeldung=FILE`) and the migration assistant (page “Rückmeldung”, console command `rueckmeldung`) create a short JSON file for voluntary feedback. They send nothing; the operator reads and edits the file and submits it by hand through a form on nuevo5.de, which does not exist yet. Format `nuevo5-umstieg-rueckmeldung`, `format_version` 1, UTF-8, at most 262144 bytes. It holds the result (`geklappt` = worked, `problem`, `blockiert` = stuck), two free texts of up to 2000 characters, versions, the number of changed core files, up to 100 plugins with result and reasons, warnings and blockers. Apart from the free texts, all values are numbers, versions or identifiers from fixed lists; plugins that are not on the list of publicly known ones are only numbered. Readers must treat the file as untrusted input: check types, lengths and lists, escape output, drop unknown fields and reject unknown format versions.
