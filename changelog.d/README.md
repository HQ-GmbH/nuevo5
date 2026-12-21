# Fragmente für Changelog, Featureliste und Handbuch

Ein Pull Request ändert `CHANGELOG.md`, `FEATURELISTE.md` und `docs/handbuch/STICHPUNKTE.md` nicht selbst. Er legt hier eine Datei an, `changelog.d/<modul>.md`. So stören sich gleichzeitige Pull Requests nicht. Regel: [`CONTRIBUTING.md`](../CONTRIBUTING.md), Abschnitt 4.

## Name

`<modul>.md` mit dem Namen des Moduls ([`docs/backend/README.md`](../docs/backend/README.md)), sonst ein kurzes Stichwort; Kleinbuchstaben, Ziffern und Bindestriche. Liegt schon ein Fragment des Moduls hier, das nicht zum eigenen Pull Request gehört, einen Zusatz anhängen: `<modul>-<stichwort>.md`.

## Aufbau

Jeder Abschnitt nennt die Zieldatei und die Stelle darin. Nicht gebrauchte Abschnitte weglassen; `CHANGELOG` ist immer nötig (Änderungsvermerk nach AGPLv3 § 5 a, mit Datum und betroffenen Dateien).

````markdown
# Beispielmodul

## CHANGELOG: Hinzugefügt
- **Beispiel im neuen Backend (Vorschau)** (2026-12-21; neu `engine/Nuevo5/AdminApi/Controller/BeispielController.php`): Liste und Detail.
  *New backend: example module (preview).*

## FEATURELISTE: Backend
| Beispiel im neuen Backend (Vorschau): Liste und Detail | in Arbeit | Betreiber | 2026-12-21 | [Beispiel](docs/handbuch/STICHPUNKTE.md#beispiel) |

## HANDBUCH: Betreiberinnen und Betreiber
### Beispiel
- Was: …
- Wo: …

## HANDBUCH: Entwicklung und Betrieb
### Eins
<!-- ersetzt -->
- Neuer Text für einen vorhandenen Abschnitt.
````

| Abschnitt | Wirkung |
|---|---|
| `## CHANGELOG: <Rubrik>` | Eintrag oben in der Rubrik unter `[Unreleased]`: Hinzugefügt, Geändert, Veraltet, Sicherheit und Datenschutz, Behoben, Entfernt |
| `## FEATURELISTE: <Bereich>` | neue Zeilen am Ende der Tabelle, fünf Spalten |
| `<!-- ersetzt: Anfang der alten Zeile -->` | direkt über einer Tabellenzeile: ersetzt die Zeile, die so beginnt (geänderte Funktionen nicht doppelt eintragen) |
| `## HANDBUCH: <Kapitel>` | Kapitel ohne Nummer. Darin `### Überschrift`: Gibt es sie im Kapitel noch nicht, entsteht ein neuer Abschnitt am Ende, sonst kommt der Text ans Ende des Abschnitts |
| `<!-- ersetzt -->` | erste Zeile nach der Überschrift: ersetzt den ganzen Abschnitt |

- Senkrechte Striche innerhalb einer Tabellenzelle maskieren: `\|`.
- Braucht ein neuer Handbuch-Abschnitt einen festen Anker, steht `<a id="…"></a>` als erste Zeile unter der Überschrift.

## Prüfen und übertragen

```bash
php tools/changelog/transfer.php --check   # im Pull Request; läuft auch in den Unit-Tests
php tools/changelog/transfer.php           # auf main nach dem Zusammenführen: überträgt alle Fragmente und löscht sie
php tools/changelog/transfer.php --none    # vor einem Release: Fehler, solange Fragmente übrig sind
```
