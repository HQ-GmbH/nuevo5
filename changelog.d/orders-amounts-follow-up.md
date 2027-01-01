# Beträge: Netto, Preisgruppen, Gutscheine

## CHANGELOG: Behoben
- **Netto der Bestellung bei halben Cent** (2027-01-01; geändert `engine/Shopware/Core/sBasket.php`): Der Warenkorb berechnet das Netto einer Position aus Menge × Preis, wie die Rechnung. Bisher nahm er den gespeicherten Nettopreis je Stück, dem Nachkommastellen fehlen: 3 × 1,15 € mit 20 % Steuer ergaben 2,87 € statt 2,88 € netto. Der Zahlbetrag bleibt gleich, Kunden mit Nettopreisen betrifft es nicht.
  *Order net amounts are calculated from quantity × price, as on the invoice.*
- **Preisgruppen: überall der Preis des Warenkorbs** (2027-01-01; neu `engine/Nuevo5/Components/Price/PriceGroupPrice.php`; geändert `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/{GraduatedPricesService,PriceCalculationService,CheapestPriceService,VariantListingPriceService}.php`, `engine/Shopware/Bundle/SearchBundleDBAL/{ListingPriceHelper,PriceHelper}.php`, `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductMapping.php`): Artikelseite, Listen, Filter, Sortierung und Suchindex runden bei Artikeln mit Preisgruppe wie der Warenkorb: erst den Preis, dann den Preis nach Rabatt. Bisher konnten sie um einen Cent abweichen, vor allem bei Nettopreisen und Fremdwährungen. Die Preise im Warenkorb ändern sich nicht. Filter und Sortierung runden halbe Cent jetzt bei allen Artikeln wie die Anzeige. Mit Elasticsearch/OpenSearch den Suchindex einmal neu aufbauen; die Systemprüfung meldet einen alten Index.
  *Products with a price group show the price of the cart on all pages, in filters and in the search index. Rebuild the index once.*
- **Gutschein über dem Warenwert** (2027-01-01; geändert `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Controllers/Frontend/Checkout.php`, `themes/Frontend/Bare/frontend/checkout/{error_messages,ajax_cart}.tpl`, `snippets/frontend/checkout/error_messages.ini`): Der Warenkorb sah leer aus, die Bestellseite brach mit einem Fehler ab. Jetzt entfernt der Shop den Gutschein und nennt den Grund; die Artikel lassen sich bestellen. Entfällt ein Gutschein, berechnet der Shop Versandkosten und Zuschläge sofort neu.
  *A voucher above the value of the products is removed with a message. The cart stays usable.*

## HANDBUCH: Betreiberinnen und Betreiber
### Gutschein über dem Warenwert
- Ist ein Gutschein mehr wert als die Artikel im Warenkorb, entfernt ihn der Shop und sagt es dem Kunden. Der Gutschein gilt nicht als eingelöst: Kommen weitere Artikel dazu, kann der Kunde den Code noch einmal eingeben.
- Textbaustein: `VoucherAboveCartValue` in `frontend/checkout/error_messages`. Eigene Themes mit eigener Datei `error_messages.tpl` oder `ajax_cart.tpl` zeigen weiter den allgemeinen Hinweis, dass der Gutschein entfernt wurde.
