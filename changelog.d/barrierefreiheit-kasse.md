# Barrierefreiheit: Listing, Kasse und Kundenkonto

## CHANGELOG: Behoben
- **Kalender per Tastatur** (2026-12-25; `jquery.datepicker.js`, `accessibility-forms.less`): Datumsfilter, Geburtsdatum als Einzelfeld und Partnerstatistik lassen sich mit Pfeiltasten, Bild auf/ab, Pos1/Ende, Enter und Escape bedienen. Tage und Schaltflächen haben Namen, der Fokus kehrt zum Feld zurück.
  *Calendar with the keyboard: date filter, date of birth and partner statistics work with arrow keys, Page Up/Down, Home/End, Enter and Escape. Days and buttons are named, focus returns to the field.*
- **Fehlertext am Feld beim Verlassen** (2026-12-25; neu `jquery.accessibility-forms.js`, `jquery.register.js`, `jquery.address-editor.js`, `frontend/checkout/confirm.tpl`): Registrierung und Adressfenster zeigen den Fehler als Text am Feld, verknüpfen ihn und sagen ihn an. Das Adressfenster setzt den Fokus auf das erste fehlerhafte Feld.
  *Error text at the field when leaving it: registration and address window show, link and announce the error; the address window moves focus to the first invalid field.*
- **Auswahlfelder laden nicht mehr bei jeder Pfeiltaste neu** (2026-12-25; `jquery.auto-submit.js`): Sortierung, Artikel pro Seite und Menge übernehmen die Auswahl mit Enter oder beim Verlassen.
  *Selects no longer reload the page with every arrow key: sorting, items per page and quantity are applied with Enter or when leaving the field.*
- **Listing-Filter** (2026-12-25; `jquery.listing-actions.js`, `facet-rating.tpl`): Der Bewertungsfilter ist per Tastatur erreichbar und hat einen Namen. Ein leeres Datum erscheint nicht mehr als aktiver Filter „von“ oder „bis“.
  *Listing filters: the rating filter is reachable with the keyboard and has a name. An empty date no longer shows up as an active filter.*
- **Namen, Überschriften und Titel in Kasse und Kundenkonto** (2026-12-25; Templates in `frontend/account`, `address`, `checkout`, `detail`, `listing`, `register`, `index`; `cart.less`, `account.less`; Snippets und Migration 3239): eigener Seitentitel je Schritt, aktueller Schritt, Gruppen der Zahlungs- und Versandarten, Spaltennamen, Produktname an „Löschen“ und Menge, alter Preis als solcher erkennbar.
  *Names, headings and titles in checkout and account: page title per step, current step, groups for payment and shipping, column names, product name on delete and quantity, old price marked as such.*
- **Zoom, Textabstände, Kontrastmodus, Bewegung** (2026-12-25; `accessibility-forms.less`): „Zurück zum Shop“, „Vertrag widerrufen“ und Produktnamen im Listing werden nicht mehr abgeschnitten. Schaltflächen, Kalender und aktueller Schritt sind bei erzwungenen Farben erkennbar; die Einstellung „Bewegung reduzieren“ gilt.
  *Zoom, text spacing, forced colours, motion: texts are no longer cut off, buttons, calendar and current step stay visible in forced colours, and “reduce motion” is respected.*
- **Bestellprüfung** (2026-12-25; `frontend/checkout/confirm.tpl`): Die Beschriftung der Zustimmung bei Dienstleistungen gehört jetzt zum richtigen Kontrollkästchen.
  *Order confirmation: the label of the consent for services now belongs to its checkbox.*
- **Prüfungen im Barrierefreiheitstest der Storefront** (2026-12-25; `tests/accessibility/storefront-axe.mjs`): Verhalten der genannten Punkte.
  *Checks in the storefront accessibility test for the behaviour above.*
