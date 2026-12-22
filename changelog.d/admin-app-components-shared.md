# Gemeinsame Bausteine der Oberfläche

## CHANGELOG: Hinzugefügt
- **Neues Backend: gemeinsame Bausteine** (2026-12-22; neu u. a. `admin-app/src/components/EntityField.vue`, `MediaField.vue`, `MediaPicker.vue`, `TranslationDialog.vue`, `TreeView.vue`, `SortableList.vue`, `ShopSelect.vue`, `DateRange.vue`, `ConfirmDialog.vue`, `RunProgress.vue`, `AttributeForm.vue`, `CodeField.vue`, `SandboxPreview.vue`, `admin-app/src/composables/`, `format.ts`, `docs/backend/admin-app-components.md`; geändert `ResourceList.vue`, `ConfigForm.vue`, `forms.ts`, `lists.ts`): Grundlage für weitere Module. Listen mit Filterleiste und Zustand in der Adresse, Formulare mit Gruppen, abhängigen Feldern, Datensatz- und Medienauswahl, Übersetzen, Bäume mit Verschieben per Tastatur, Speichern mit Schutz gegen gleichzeitige Änderungen, Löschen mit Anzeige der Verwendung.
  *New backend: shared components for lists, forms, trees, media, translations, saving and deleting.*

## CHANGELOG: Geändert
- **Neues Backend: HTML-Editor mit Bildern und Tabellen** (2026-12-22; `admin-app/src/components/HtmlEditor.vue`, `admin-app/src/html.ts`, neu `admin-app/src/htmlExtensions.ts`): Bilder aus der Medienverwaltung, Tabellen und Ausrichtung; `<div>`, `<span>`, `class` und `id` bleiben erhalten. Texte, die der Editor verändern würde, bleiben im Quelltext.
  *New backend: the HTML editor supports images, tables and alignment and keeps more markup.*
- **Neues Backend: Datum, Beträge und Dateigrößen** (2026-12-22; `admin-app/src/format.ts` und Seiten unter `admin-app/src/features/`): eine gemeinsame Formatierung statt eigener Kopien je Seite, Anzeige unverändert.
  *New backend: shared formatting of dates, amounts and file sizes.*

## HANDBUCH: Betreiberinnen und Betreiber
### Plugin-Konfiguration im neuen Backend
- HTML-Felder (erweitert 22.12.2026): Der Editor kann auch Bilder aus der Medienverwaltung (mit Bildbeschreibung und Größe), Tabellen und Ausrichtung. `<div>`, `<span>`, `<img>`, `class`, `id` und einfache Styles (Ausrichtung, Breite, Höhe) bleiben jetzt erhalten; nur bei anderem Markup bleibt das Feld im Quelltext. Bilder werden wie im klassischen Backend gespeichert. Die Bild-Schaltfläche erscheint nur mit dem Recht, Medien zu lesen. Text in Listenpunkten und Tabellenzellen wird nicht mehr in `<p>` gesetzt.
