# Feinschliff im neuen Backend

## CHANGELOG: Behoben
- **Darstellung im neuen Backend (Vorschau)** (2026-12-22; `admin-app/src/styles/backend.css`, `admin-app/src/theme.ts`, `admin-app/src/charts.ts`, neu `admin-app/src/scrollAreas.ts`, `admin-app/src/hintPlace.ts`, Bausteine in `admin-app/src/components/`): Feldbeschriftungen kleben nicht mehr an der Kartenüberschrift, Info-Zeichen stehen direkt am Schalter, „Speichern“ ist am Handy immer sichtbar, breite Tabellen zeigen, dass sie sich schieben lassen, und Diagramme sind im dunklen Thema gut lesbar. Leere Listen zeigen keine Seitenzahlen, leere Anlegen-Seiten bleiben nicht als offener Vorgang stehen.
  *New backend: spacing, info icons, a save button that stays in reach on phones, scrollable tables, dark charts, empty lists and leftover tabs.*
- **Verständlichere Angaben im neuen Backend (Vorschau)** (2026-12-22; `engine/Nuevo5/AdminApi/SystemCheck/Check/ServerChecks.php`, `admin-app/src/features/`): Die Systemprüfung nennt die nicht erfüllte Anforderung mit Soll- und Istwert. Bestellquoten über 100 % erscheinen als „–“, der Export enthält weiter den errechneten Wert. Die Startseite spricht von „Neuen Kundenkonten“, der Produktexport ohne Shop vom „Standardshop“, verschickte Newsletter sind als nur lesbar erkennbar.
  *New backend: named server requirements, implausible conversion rates shown as a dash, clearer names on the start page and in product exports, read-only look for sent newsletters.*

## CHANGELOG: Geändert
- **Anrede im neuen Backend (Vorschau)** (2026-12-22; `admin-app/src/i18n/`, `admin-app/src/features/`): Alle Texte verwenden einheitlich „du“.
  *New backend: German texts use the informal address throughout.*
