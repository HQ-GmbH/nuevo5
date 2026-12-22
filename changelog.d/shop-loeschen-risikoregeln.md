# Löschen von Shops und Risikoregeln

## CHANGELOG: Geändert
- **Verwendete Shops lassen sich auch im klassischen Backend nicht mehr löschen** (2026-12-22; geändert `engine/Shopware/Controllers/Backend/Config.php`, `themes/Backend/ExtJs/backend/config/controller/form.js`, `snippets/backend/config/controller/main.ini`): Bestellungen, Kunden, Sprachshops und Inhalte nur für diesen Shop verhindern es, ebenso ist der Standardshop geschützt. Stattdessen den Shop deaktivieren.
  *Shops in use can no longer be deleted in the classic backend either.*
- **Risikoregeln „Lieferland ist nicht“ und „Rechnungsland ist nicht“ mit mehreren Ländern** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`): Eine Regel wie `DE|AT` traf bisher immer zu und sperrte die Zahlungsart für alle. Jetzt sperrt sie nur Kundschaft aus anderen Ländern. Vorhandene Regeln mit mehreren Ländern nach dem Update prüfen, die Zahlungsart wird dadurch wieder angeboten.
  *Risk rules "country is not" now work with several countries; before, they blocked everybody.*

## CHANGELOG: Behoben
- **Unbekannte Risikoregeln brechen den Bestellabschluss nicht mehr ab** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`): Kennt weder der Shop noch ein aktives Plugin eine Regel, überspringt sie der Shop und schreibt einen Eintrag ins Systemprotokoll. Sie sperrt die Zahlungsart dann nicht.
  *Unknown risk rules are skipped and logged instead of stopping the checkout.*
