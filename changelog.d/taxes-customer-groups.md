# Steuern, Kundengruppen, Preisgruppen

## CHANGELOG: Hinzugefügt
- **Steuern, Kundengruppen und Preisgruppen im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/{Tax,TaxRule,CustomerGroup,CustomerGroupMove,PriceGroup}Controller.php`, `engine/Nuevo5/AdminApi/{Tax,CustomerGroup}/`, `engine/Nuevo5/AdminApi/Form/BodyFields.php`, `admin-app/src/features/taxes-customer-groups/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/taxes-customer-groups.xml`): Steuersätze mit Regeln, die einzeln gespeichert werden und ihre ID behalten, Prüfhilfe „Welcher Satz gilt?“, OSS-Vorbelegung auf derselben Seite. Kundengruppen mit Rabatt, Mindestbestellwert, Warenkorbstaffel, Freitextfeldern und Verschieben von Kunden. Preisgruppen mit Mengenrabatten und Preisvorschau. Vor dem Löschen zeigt das Backend, wo ein Eintrag verwendet wird.
  *New backend: taxes with single rules, customer groups and price groups (preview).*

## CHANGELOG: Geändert
- **Neue Kundengruppen bekommen die OSS-Steuerregeln** (2026-12-22; geändert `engine/Nuevo5/Components/Datev/OssTaxRules.php`): Wer im neuen Backend eine Kundengruppe anlegt und die OSS-Vorbelegung nutzt, bekommt deren Regeln auch für die neue Gruppe. Bisher galt für sie der Inlandssatz.
  *New customer groups created in the new backend get the suggested OSS tax rules.*
- **Verwendungsprüfung für Kundengruppen und Preisgruppen erweitert** (2026-12-22; geändert `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`, `engine/Nuevo5/AdminApi/Entity/CoreEntityTypes.php`): berücksichtigt auch wartende Freischaltungen, Risikoregeln, Customer Streams, nicht versendete Newsletter und Preisgruppen.
  *Usage check for customer groups and price groups extended.*

- **OSS-Steuerregeln leeren den HTTP-Cache** (2026-12-22; geändert `engine/Nuevo5/AdminApi/Controller/DatevController.php`): Nach dem Ein- und Ausschalten oder Übernehmen im neuen Backend zeigen alle Seiten sofort die neuen Bruttopreise.
  *Switching or taking over the suggested OSS tax rules clears the HTTP cache.*

## CHANGELOG: Entfernt
- **Unbenutzte Ext-JS-App „tax“** (2026-12-22; entfernt `themes/Backend/ExtJs/backend/tax/`): Sie war nirgends eingebunden. Die Steuern im klassischen Backend liegen unverändert in den Grundeinstellungen.
  *Removed the unused Ext JS app "tax".*

## FEATURELISTE: Backend
| Steuern, Kundengruppen und Preisgruppen im neuen Backend (Vorschau): Regeln mit Prüfhilfe, Vorschauen, Verwendungsprüfung, Kunden verschieben | in Arbeit | Betreiber | 2026-12-22 | [Steuern und Gruppen](docs/handbuch/STICHPUNKTE.md#steuern-kundengruppen-preisgruppen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Steuern, Kundengruppen, Preisgruppen
<a id="steuern-kundengruppen-preisgruppen"></a>
- Wo: neues Backend → Einstellungen → „Steuern“, „Kundengruppen“, „Preisgruppen“. Die Formulare in den Grundeinstellungen des klassischen Backends bleiben.
- Steuern: Der Satz gilt überall, solange keine Regel passt. Passen mehrere, gewinnt die genaueste: Bundesland, Land, Zone, überall. „Welcher Satz gilt?“ zeigt das Ergebnis für Kundengruppe und Lieferland.
- Satz ändern: Preise sind netto gespeichert, deshalb ändern sich sofort die Bruttopreise. Vorhandene Bestellungen bleiben unverändert.
- OSS: Die vorbelegten Regeln für andere EU-Länder stehen auf der Seite „Steuern“ und werden dort gemeinsam ein- und ausgeschaltet. Eine neue Kundengruppe bekommt sie automatisch.
- Kundengruppen: Preise brutto oder netto, Rabatt auf alles, Mindestbestellwert (Bestellung ablehnen oder Zuschlag), Rabatt nach Warenkorbwert. Das Kürzel steht fest, sobald Kunden, Preise oder Regeln es verwenden.
- Kundengruppe löschen: erst die Kunden auf der Seite der Gruppe in eine andere verschieben. Preise und Steuerregeln der Gruppe werden nach Rückfrage mit gelöscht.
- Preisgruppen: Mengenrabatte für mehrere Artikel. Sie ersetzen die Staffelpreise des Artikels.
- Mit Elasticsearch/OpenSearch nach Änderungen an Steuerregeln, Kunden- oder Preisgruppen den Suchindex neu aufbauen.
