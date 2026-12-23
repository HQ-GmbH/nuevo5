# Listen und Bestellung

## CHANGELOG: Behoben
- **Listen: Filter zusammen mit Product Streams und einzeln gezeigten Varianten** (2026-12-23; `engine/Shopware/Bundle/SearchBundleDBAL/VariantHelper.php`, `ConditionHandler/ManufacturerConditionHandler.php`, `ConditionHandler/VoteAverageConditionHandler.php`): Hersteller- und Bewertungsfilter in einem Product Stream mit derselben Bedingung und Preisfilter bei einzeln gezeigten Varianten brechen nicht mehr ab.
  *Listings: manufacturer and rating filters together with a product stream, and price filters with expanded variants, no longer fail.*
- **Listen: Pseudopreis einzeln gezeigter Varianten** (2026-12-23; `engine/Shopware/Bundle/SearchBundleDBAL/VariantHelper.php`, `ListingPriceHelper.php`, `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/VariantCheapestPriceGateway.php`, `engine/Shopware/Bundle/ESIndexingBundle/Product/ProductListingPriceLoader.php`, `ProductMapping.php`): Der Filter „Pseudopreis“ richtet sich nach dem Preis, den der Eintrag zeigt, mit Datenbank und Suchserver gleich. Hat eine Kundengruppe einen eigenen Preis ohne Pseudopreis, zählt der Pseudopreis der Standardkundengruppe nicht mehr, auch ohne einzeln gezeigte Varianten. Mit Suchserver den Suchindex einmal neu aufbauen; die Systemprüfung meldet einen alten Index.
  *Listings: the pseudo price filter goes by the price an expanded variant shows; an own price of a customer group without a pseudo price counts as none. Rebuild the search index once.*
- **Listen: Handsortierung nach einer anderen Sortierung** (2026-12-23; `engine/Shopware/Bundle/SearchBundleDBAL/SortingHandler/ManualSortingHandler.php`): Sortierungen davor bleiben erhalten.
  *Manual sorting keeps the sortings before it.*
- **Bestellung bei fehlerhafter Mailvorlage** (2026-12-23; `engine/Shopware/Core/sOrder.php`): Lassen sich die Hinweismails `sNOSERIALS` oder `sVOUCHER` nicht senden, geht die Bestellung trotzdem durch; der Fehler steht im Protokoll.
  *An order goes through if the notice mails sNOSERIALS or sVOUCHER cannot be sent; the error is logged.*
- **Neues Backend: Überschrift in Hinweisboxen und fehlende Vorschaubilder** (2026-12-23; `admin-app/src/styles/backend.css`, `admin-app/src/features/articles/components/ArticleImagesTab.vue`): Titel von Hinweisboxen haben die Schrift der Kartenüberschriften. Fehlt die Bilddatei eines Artikels, steht dort „Keine Vorschau“ statt eines kaputten Bildes.
  *New backend: titles of notices use the heading font; missing article images show a text.*
