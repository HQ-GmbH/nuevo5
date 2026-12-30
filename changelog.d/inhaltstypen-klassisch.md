# Inhaltstypen im klassischen Backend

## CHANGELOG: Behoben
- **Sonderzeichen in Inhaltstypen im klassischen Backend** (2026-12-30; `themes/Backend/ExtJs/backend/content_type/model/content.js`, `view/detail/content.js`, `view/list/content.js`): Beschriftungen, Hilfetexte und Optionen der Felder dürfen Apostroph, Anführungszeichen und Backslash enthalten. Bisher konnte sich das Modul dann nicht öffnen.
  *Classic backend: labels and options of content type fields may contain quotes and backslashes.*
