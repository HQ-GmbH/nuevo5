# Preise und Partner

## CHANGELOG: Hinzugefügt
- **Geworbene Kunden dauerhaft dem Partner zuordnen** (2026-12-31; neu Migration 3355, `engine/Nuevo5/Components/Partner/PartnerAttribution.php`; geändert `engine/Shopware/Controllers/Frontend/Register.php`, `engine/Shopware/Bundle/AccountBundle/Service/RegisterService.php`): neue Einstellung unter Anmeldung / Registrierung, ab Werk aus. Bisher ging der Code bei der Registrierung verloren, wenn er Buchstaben enthielt. Sie gilt nur für Kunden, die sich nach dem Einschalten registrieren.
  *New setting, off by default: customers who register after opening the link of a partner belong to that partner permanently.*
- **Systemprüfung: Artikel mit Staffelpreisen und Preisgruppe** (2026-12-31; geändert `engine/Nuevo5/AdminApi/SystemCheck/Check/ArticleChecks.php`): Hinweis auf Artikel, bei denen beide Nachlässe gelten. Die Prüfung auf Lücken in Staffelpreisen umfasst jetzt auch Artikel mit Preisgruppe.
  *System check: hint for articles with graduated prices of their own and a price group; the check for gaps includes articles with a price group.*

## CHANGELOG: Geändert
- **Bestellungen zählen nur für aktive Partner** (2026-12-31; geändert `engine/Shopware/Plugins/Default/Frontend/Statistics/Bootstrap.php`, `engine/Shopware/Core/sOrder.php`): Abgeschaltete und unbekannte Codes stehen nicht mehr in der Bestellung, auch nicht als Partner-Kennung eines Produktexports ohne passenden Partner. Links in Newslettern zählen wie bisher.
  *Orders count for active partners only. Codes of inactive or unknown partners are no longer stored in the order, including partner codes of product exports without a matching partner. Newsletter links are unchanged.*

## CHANGELOG: Behoben
- **Artikelseite zeigt bei Staffelpreisen mit Preisgruppe den Preis des Warenkorbs** (2026-12-31; geändert `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/GraduatedPricesService.php`, `PriceCalculationService.php`, `ListProductService.php`, `engine/Shopware/Bundle/StoreFrontBundle/Struct/Product/PriceRule.php`, `engine/Shopware/Bundle/EmotionBundle/ComponentHandler/`; neu `engine/Nuevo5/Components/Price/GraduatedListPrice.php`): Bisher zeigte sie bei größeren Mengen einen höheren Preis, auch wenn wegen der Mindestabnahme nur eine Staffel gilt. Der Warenkorb rechnet unverändert, Listen und Einkaufswelten zeigen im Standard dieselben Preise. „ab“ entfällt, wenn wegen der Mindestabnahme nur ein Preis übrig bleibt.
  *The product page shows the price of the basket for articles with graduated prices and a price group. The basket is unchanged, lists and shopping worlds show the same prices by default, without "from" if the minimum purchase leaves only one price.*
- **Listen mit „Staffelpreise in der Günstigsten Preis Berechnung berücksichtigen“** (2026-12-31; geändert `engine/Shopware/Bundle/SearchBundleDBAL/`, `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductListingPriceLoader.php`, `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/`): Artikel mit Preisgruppe zeigen, filtern und sortieren nach der letzten Staffel mit Rabatt. Mit Elasticsearch/OpenSearch den Suchindex neu aufbauen.
  *With the setting for graduated prices in lists, articles with a price group are shown, filtered and sorted by the last graduated price with the discount. Rebuild the search index when using Elasticsearch/OpenSearch.*

## HANDBUCH: Betreiberinnen und Betreiber
### Steuern, Kundengruppen, Preisgruppen
<!-- ersetzt -->
<a id="steuern-kundengruppen-preisgruppen"></a>
- Wo: neues Backend → Einstellungen → Grundeinstellungen → „Steuern“, „Kundengruppen“, „Preisgruppen“. Die Formulare in den Grundeinstellungen des klassischen Backends bleiben.
- Steuern: Der Satz gilt überall, solange keine Regel passt. Passen mehrere, gewinnt die genaueste: Bundesland, Land, Zone, überall. „Welcher Satz gilt?“ zeigt das Ergebnis für Kundengruppe und Lieferland.
- Satz ändern: Preise sind netto gespeichert, deshalb ändern sich sofort die Bruttopreise. Vorhandene Bestellungen bleiben unverändert.
- OSS: Die vorbelegten Regeln für andere EU-Länder stehen auf der Seite „Steuern“ und werden dort gemeinsam ein- und ausgeschaltet. Eine neue Kundengruppe bekommt sie automatisch.
- Kundengruppen: Preise brutto oder netto, Rabatt auf alles, Mindestbestellwert (Bestellung ablehnen oder Zuschlag), Rabatt nach Warenkorbwert. Das Kürzel steht fest, sobald Kunden, Preise oder Regeln es verwenden.
- Kundengruppe löschen: erst die Kunden auf der Seite der Gruppe in eine andere verschieben. Preise und Steuerregeln der Gruppe werden nach Rückfrage mit gelöscht.
- Preisgruppen: Mengenrabatte für mehrere Artikel. Hat ein Artikel eigene Staffelpreise, gilt beides: 8 € ab 10 Stück und 10 % ab 10 Stück ergeben 7,20 €. Artikelseite und Warenkorb zeigen denselben Preis. Welche Artikel beides haben, zeigt die Systemprüfung („Staffelpreise und Preisgruppe zugleich“).
- Mit Elasticsearch/OpenSearch nach Änderungen an Steuerregeln, Kunden- oder Preisgruppen den Suchindex neu aufbauen.

### Partnerprogramm im neuen Backend
<!-- ersetzt -->
<a id="partnerprogramm"></a>
- Was: Partner werben mit einem eigenen Link, der Shop rechnet ihre Provision aus. Auszahlen musst du sie selbst. Wo: Marketing > Partnerprogramm.
- So geht es: Firma, Tracking-Code und Provision eintragen, speichern, den angezeigten Link kopieren und dem Partner schicken.
- Tracking-Code: später möglichst nicht ändern. Bestellungen hängen am Code und zählen sonst nicht mehr für den Partner.
- „Link gilt“: wie lange der Browser sich den Partner merkt. Das geschieht mit einem Cookie; erwähne ihn in der Datenschutzerklärung.
- Kundenkonto: Damit sieht der Partner im Shop seine eigene Statistik.
- Statistik: Netto-Umsatz ohne Versandkosten in der Währung des Hauptshops, ohne stornierte Bestellungen. Die Provision rechnet immer mit dem aktuellen Satz, auch für alte Bestellungen.
- Aufhören: Partner auf inaktiv schalten statt löschen, dann bleibt die Statistik. Neue Bestellungen zählen nicht mehr für ihn, auch nicht nach einem Klick auf seinen Link.
- Nur Codes aktiver Partner zählen. Das gilt auch für die Partner-Kennung in Produktexporten: Lege für jedes Portal einen Partner mit diesem Tracking-Code an, sonst erscheint die Kennung nicht mehr in den Bestellungen.
- Geworbene Kunden dauerhaft zuordnen: Einstellungen > Grundeinstellungen > Anmeldung / Registrierung, ab Werk aus. Eingeschaltet zählen auch spätere Bestellungen neu registrierter Kunden für den Partner, ohne neuen Klick. Du zahlst dann mehr Provision. Schon zugeordnete Kunden bleiben beim Ausschalten zugeordnet. Partner mit reinem Zahlencode bekommen ihre Kunden wie bisher immer dauerhaft.
- Rechte: `partner` mit `read`, `create`, `update`, `delete`, `statistic`. Kundennamen in der Statistik nur mit Leserecht für Kunden oder Bestellungen.
