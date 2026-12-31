# Inhaltstypen

## CHANGELOG: Geändert
- **Inhaltstypen im neuen Backend ohne Vorschau** (2026-12-31; `admin-app/src/features/content-types/`): Der Menüeintrag „Inhaltstypen“ öffnet die neue Seite, die klassische erreichst du über den Link in der Kopfzeile. Als Menüsymbol geht jetzt jede CSS-Klasse, nicht nur eines der 41 Symbole.
  *Content types in the new backend are no preview any more: the menu entry opens the new page. Any CSS class can be the menu icon now, not only one of the 41 icons.*

## FEATURELISTE: Backend
<!-- ersetzt: Inhaltstypen im neuen Backend (Vorschau) -->
| Inhaltstypen im neuen Backend: anlegen, ändern, löschen, mit Vorschau der Folgen und Reparatur | umgesetzt | Betreiber | 2026-12-31 | [Inhaltstypen](docs/handbuch/STICHPUNKTE.md#inhaltstypen-neues-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Inhaltstypen im neuen Backend (Vorschau)
<!-- ersetzt -->
<a id="inhaltstypen-neues-backend"></a>
- Wozu: eigene Inhalte mit eigenen Feldern, z. B. FAQ, Rezepte, Filialen. Wo: Einstellungen > Inhaltstypen. Die Einträge pflegst du über den Menüpunkt des Typs.
- Anlegen: Name, Menüpunkt mit Symbol, dann die Felder. Rechts zeigt die Seite, wie das Formular aussieht. Der technische Name steht nach dem Anlegen fest.
- Im Shop zeigen: braucht je ein Feld für Titel, Text und Bild. Die Seite zeigt eine Beispieladresse und warnt, wenn alle Einträge dieselbe bekämen. Ändert sich die Vorlage, bekommen vorhandene Einträge ihre neue Adresse beim Neuaufbau der SEO-URLs unter „Wartungsläufe“; die Seite verlinkt ihn.
- Rechte: Benutzer ohne Administratorrechte sehen den neuen Menüpunkt erst, wenn ihre Rolle das Recht dafür hat.
- Felder ändern: Vor dem Speichern steht, welche Spalten sich ändern und wie viele Werte verloren gehen. Dann sind Name des Typs und Passwort nötig; vorher die Datenbank sichern.
- Löschen entfernt auch alle Einträge, Übersetzungen, Rechte und Adressen. Gesperrt, solange ein anderer Inhaltstyp darauf verweist.
- Meldung „Die Tabelle passt nicht zum Inhaltstyp“: „Reparieren“ gleicht sie an und fragt, bevor Werte verloren gehen.
- Meldung, dass der Cache nicht geleert wurde: erst Cache leeren, dann Plugins installieren.
- Verweise auf den eigenen Inhaltstyp und gegenseitige Verweise sind möglich, z. B. „verwandte Fragen“. Ein Eintrag, der schon geladen wird, erscheint in der tieferen Ebene nicht noch einmal.
- Menüsymbol: eines der 41 Symbole oder „Andere CSS-Klasse“, z. B. von einem Plugin. Das neue Backend zeigt dafür ein allgemeines Symbol.
