# Rückmeldung zum Umstieg

## CHANGELOG: Hinzugefügt
- **Freiwillige Rückmeldung zum Umstieg** (2026-12-31; `tools/umstiegs-check/nuevo5-umstiegs-check.php`, `tools/umstieg/nuevo5-umstieg.php`, neu `docs/umstieg-rueckmeldung.md`): Umstiegs-Check (`--rueckmeldung=DATEI`) und Umstiegs-Assistent (Seite „Rückmeldung“, Befehl `rueckmeldung`) erstellen auf Wunsch eine kurze, lesbare Datei zum Weitergeben von Hand. Gesendet wird nichts. Enthalten sind Versionen, bekannte Plugins mit Befund, die Zahl geänderter Kerndateien, Warnungen und Blocker als feste Kennungen; andere Plugins stehen nur mit Nummer darin. Das Formular auf nuevo5.de folgt.
  *Voluntary feedback on the migration: check and assistant create a short file on request and send nothing.*

## FEATURELISTE: Umstieg von Shopware 5
| Freiwillige Rückmeldung zum Umstieg: Umstiegs-Check und Assistent erstellen auf Wunsch eine kurze Datei ohne Angaben zum Shop, die Du ansiehst, änderst und von Hand weitergibst; gesendet wird nichts. Formular auf nuevo5.de folgt | in Arbeit | Betreiber | 2026-12-31 | [Anleitung](docs/handbuch/umstieg-von-shopware-5.md#rückmeldung-geben) |

## HANDBUCH: Betreiberinnen und Betreiber
### Umstiegs-Check
- Seit 31.12.2026: `--rueckmeldung=DATEI` schreibt eine kurze Datei für eine freiwillige Rückmeldung, zeigt sie an und überschreibt nichts Vorhandenes. `--bericht` ist damit nicht mehr die einzige Schreiboperation.

### Umstiegs-Assistent
- Rückmeldung (seit 31.12.2026): „Rückmeldung ansehen“ zeigt die Datei vor dem Herunterladen, Konsole `php nuevo5-umstieg.php rueckmeldung [--datei=PFAD]`. Der Assistent sendet nichts. Vor dem Aufräumen erstellen.

## HANDBUCH: Entwicklung und Betrieb
### Umstiegs-Assistent und Paket
- Rückmeldung: Klasse `Feedback` im Umstiegs-Check, Format in [`umstieg-rueckmeldung.md`](../umstieg-rueckmeldung.md). Neue Prüfungen mit Warnung oder Fehler brauchen dort eine Kennung in `CODES`, neue Gründe bei Plugins eine in `REASONS`; `UmstiegsRueckmeldungTest` prüft das. In `KNOWN_PLUGINS` nur Plugins mit öffentlicher Quelle aufnehmen.
