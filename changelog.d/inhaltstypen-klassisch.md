# Inhaltstypen im klassischen Backend

## CHANGELOG: Behoben
- **Sonderzeichen in Inhaltstypen im klassischen Backend** (2026-12-30; `themes/Backend/ExtJs/backend/content_type/model/content.js`, `view/detail/content.js`, `view/detail/window.js`, `view/list/content.js`, `view/list/window.js`): Der Name eines Inhaltstyps sowie Beschriftungen, Hilfetexte und Optionen seiner Felder dürfen Apostroph, Anführungszeichen und Backslash enthalten. Bisher konnte sich das Modul dann nicht öffnen.
  *Classic backend: names of content types and labels and options of content type fields may contain quotes and backslashes.*
