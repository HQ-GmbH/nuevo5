# Einkaufswelten

## CHANGELOG: Geändert
- **Einkaufswelten: Menüpunkt öffnet das neue Backend** (2026-12-24; `admin-app/src/features/emotions/module.ts`, `admin-app/src/navigation.ts`): „Marketing“ → „Einkaufswelten“ führt zur neuen Liste mit Designer (Vorschau). Das klassische Modul bleibt über „Im klassischen Backend öffnen“ erreichbar.
  *Shopping worlds: the menu entry opens the new backend (preview); the classic module stays reachable from there.*

## FEATURELISTE: Backend
<!-- ersetzt: Einkaufswelten im neuen Backend (Vorschau) -->
| Einkaufswelten im neuen Backend (Vorschau): Liste, Einstellungen, Landingpages, Designer mit Maus, Tastatur und Tabelle, Formulare aller Elemente, Übersetzung, Vorschau vor dem Speichern; Aufruf über das Menü | in Arbeit | Betreiber | 2026-12-24 | [Einkaufswelten im neuen Backend](docs/handbuch/STICHPUNKTE.md#einkaufswelten-oberflaeche) |

## HANDBUCH: Betreiberinnen und Betreiber
### Einkaufswelten im neuen Backend (Vorschau)
<!-- ersetzt -->
<a id="einkaufswelten-oberflaeche"></a>
- Wo: „Marketing“ → „Einkaufswelten“. Das klassische Modul öffnest du von dort mit „Im klassischen Backend öffnen“.
- Liste: Ansichten Aktiv, Geplant, Inaktiv, Abgelaufen und Landingpages. Den Schalter und die Position änderst du direkt in der Zeile. Bei mehreren Einkaufswelten auf einer Seite stehen kleinere Zahlen weiter oben.
- Anlegen: Name und Kategorie oder „Als Landingpage“ wählen. Neue Einkaufswelten und Kopien sind inaktiv, bis du sie einschaltest.
- Kopieren: mit denselben Geräten oder nur für Smartphone, Tablet oder Desktop. Die Kopie einer Landingpage wird Unterseite derselben Hauptseite.
- Löschen: Unterseiten und Einstellungen wie die Seite für nicht gefundene Adressen schützen eine Landingpage. Die Rückfrage nennt den Grund und bietet „Deaktivieren“ an. Ist die Seite für nicht gefundene Adressen inaktiv, zeigt der Shop dort seine Startseite.
- Einstellungen: Zuordnung, Zeitsteuerung, Zielgruppe, Geräte, Template und Freitextfelder. Aufbau und Spalten stellst du unter „Gestaltung“ ein.
- „Der Shop zeigt sie niemandem“: Es ist eine leere Auswahl von Customer Streams gespeichert. „Für alle sichtbar machen“ behebt das; ist die Einkaufswelt aktiv, kann sie danach sofort im Shop erscheinen.
- Templates: Name und Datei im Theme unter `widgets/emotion`. Löschen geht nur, wenn keine Einkaufswelt das Template verwendet.
