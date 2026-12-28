# Kasse: fehlende Zustimmung markieren

## CHANGELOG: Geändert
- **Kasse: fehlendes Häkchen wird deutlich markiert** (2026-12-28; `themes/Frontend/Responsive/frontend/_public/src/js/jquery.accessibility-forms.js`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/accessibility.less`, `themes/Frontend/Bare/frontend/checkout/confirm.tpl`): Fehlt beim Bestellen die Zustimmung zu AGB, Dienstleistungen oder digitalen Inhalten, erscheinen Zeile und Kästchen in der Fehlerfarbe des Themes, dazu der Hinweis als Text. Nach dem Anhaken verschwindet beides sofort.
  *Checkout: a consent that was not given is marked in the error colour of the theme, with a text; ticking the box removes the mark.*
