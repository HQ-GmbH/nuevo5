# Länder, Zonen, Währungen, Lokalisierungen, Einheiten, Nummernkreise

## CHANGELOG: Hinzugefügt
- **Länder, Zonen, Währungen, Lokalisierungen, Preiseinheiten und Nummernkreise im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/{Country,CountryState,CountryArea,Currency,Locale,Unit,NumberRange}Controller.php`, `engine/Nuevo5/AdminApi/{Country,NumberRange}/`, `admin-app/src/features/countries-currencies/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/countries-currencies.xml`, `engine/Nuevo5/AdminApi/Form/BodyFields.php`, `engine/Nuevo5/AdminApi/Order/OrderDocuments.php`): Codes werden geprüft; ändert sich ein ISO-Code, eine Zone oder ein Zonenname, zeigt das Backend die Folgen und zieht Risikoregeln, Länderaufschläge und Steuerregeln mit. Nummernkreise zeigen die nächste Nummer, lassen sich nur mit Passwort ändern und nicht unter vergebene Rechnungsnummern senken; jede Änderung wird protokolliert.
  *New backend: countries, zones, currencies, locales, units and number ranges (preview). Consequences of new codes are shown and carried along; number ranges need the password and cannot fall below issued invoice numbers.*

## CHANGELOG: Geändert
- **Admin-API: Verwendung von Ländern, Bundesländern, Zonen, Währungen und Lokalisierungen vollständiger** (2026-12-22; `engine/Nuevo5/AdminApi/Usage/{CoreUsages,StreamConditionUsages}.php`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`): Risikoregeln, Customer Streams, Länderaufschläge und die Sprachauswahl des Backends zählen mit. Übersetzungen von Ländern und Bundesländern leeren den HTTP-Cache.
  *Admin API: usages of countries, states, zones, currencies and locales also cover risk rules, customer streams, surcharges and the backend languages.*

## FEATURELISTE: Backend
| Länder, Zonen, Währungen, Lokalisierungen, Preiseinheiten und Nummernkreise im neuen Backend (Vorschau): Folgen vor dem Speichern, Sammeländerung für Länder, Vorschauen, geschützte Nummernkreise mit Protokoll | in Arbeit | Betreiber | 2026-12-22 | [Länder und Nummernkreise](docs/handbuch/STICHPUNKTE.md#laender-waehrungen-nummernkreise) |

## HANDBUCH: Betreiberinnen und Betreiber
### Länder, Währungen und Nummernkreise im neuen Backend
<a id="laender-waehrungen-nummernkreise"></a>
- Wo: Einstellungen → Grundeinstellungen → Länder, Länder-Zonen, Währungen, Lokalisierungen, Preiseinheiten, Nummernkreise.
- Land freischalten: „Aktiv“ und „Lieferung erlaubt“ einschalten, mehrere auf einmal über die Auswahl in der Liste. Danach das Land bei den Versandarten auswählen; ohne Versandart kann dorthin niemand bestellen.
- ISO-Code, Zone oder Zonenname ändern: Vor dem Speichern zeigt das Backend, was sich dadurch ändert. Risikoregeln, Länderaufschläge der Zahlungsarten und Steuerregeln zieht es mit. Punkte unter „Bitte prüfen“ selbst ansehen.
- Bundesland als Pflichtangabe: erst Bundesländer anlegen, dann einschalten.
- Währungen: Der Kurs sagt, wie viel ein Euro (Standardwährung) in der anderen Währung kostet. Der Shop ruft keine Kurse ab.
- Nummernkreise: Eingetragen wird die zuletzt vergebene Nummer, die nächste steht daneben. Ändern verlangt das Passwort und wird protokolliert (Protokoll im Backend).
- Nummernkreise für Rechnungen, Gutschriften und Stornorechnungen lassen sich nicht unter eine vergebene Nummer senken, weil Rechnungsnummern nur einmal vorkommen dürfen. Bei Bestellungen, Kunden und Lieferscheinen fragt das Backend nach, ebenso bei Nummernkreisen von Plugins und Nummern mit Buchstaben.
- Löschen ist gesperrt, solange Bestellungen, Kunden, Artikel oder Shops den Eintrag verwenden. Länder stattdessen abschalten. Ist ein Land bei einer Zahlungsart als einziges gewählt, dort zuerst ein anderes Land wählen.
