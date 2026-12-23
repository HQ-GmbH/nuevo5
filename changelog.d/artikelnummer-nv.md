# Artikelnummern

## CHANGELOG: Geändert
- **Artikelnummern neuer Shops beginnen mit „NV“** (2026-12-23; neu `_sql/migrations/3234-article-number-prefix.php`; `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`, `engine/Nuevo5/AdminApi/MailTemplate/MailSampleData.php`): Der Vorschlag lautet NV10001 statt SW10001. Bestehende Shops behalten ihren Anfang; er lässt sich in den Grundeinstellungen ändern.
  *New shops suggest article numbers starting with "NV" instead of "SW". Existing shops keep their prefix.*
