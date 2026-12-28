# Einkaufswelten: große Ansicht

## CHANGELOG: Geändert
- **Einkaufswelten gestalten mit mehr Platz** (2026-12-28; neu `admin-app/src/wholeWindow.ts`, `admin-app/src/features/emotion-designer/useWorkspace.ts`; geändert `EmotionDesignerPage.vue`, `DesignerGrid.vue` und `i18n.ts` im selben Ordner, `admin-app/src/layouts/ShellLayout.vue`): Die Gestaltung nutzt das ganze Fenster ohne Menü und offene Vorgänge. Elemente und Eigenschaften lassen sich einklappen, die Werkzeuge brauchen weniger Höhe. „Navigation einblenden“ holt das Menü zurück.
  *Designing shopping worlds uses the whole window; the columns beside the grid can be folded.*

## HANDBUCH: Betreiberinnen und Betreiber
### Einkaufswelten im neuen Backend (Vorschau)
- Große Ansicht: „Gestaltung“ öffnet sich ohne Menü, damit viel Platz für die Einkaufswelt bleibt. Mit „Navigation einblenden“ kommt das Menü zurück, mit „Große Ansicht“ verschwindet es wieder. Dein Browser merkt sich die Wahl.
- Spalten: „Elemente“ und „Eigenschaften“ klappen die Spalten links und rechts ein und aus. Die Eigenschaften erscheinen, sobald du ein Element anklickst. Klickst du daneben, gehört der Platz wieder der Einkaufswelt. Ein Doppelklick auf ein Element öffnet die Eigenschaften immer.
