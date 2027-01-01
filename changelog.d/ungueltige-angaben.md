# Ungültige Angaben in Adressen und Formularen

## CHANGELOG: Behoben
- **Ungültige Angaben in Adressen und Formularen** (2027-01-01; neu `engine/Nuevo5/AdminApi/Form/DateInput.php`, `engine/Nuevo5/Components/Http/ClientError.php`, `engine/Nuevo5/Components/Http/PostOnlyException.php`; geändert `engine/Shopware/Controllers/Frontend/Error.php`, `engine/Shopware/Components/ErrorSubscriber.php`, `engine/Shopware/Plugins/Default/Core/ErrorHandler/Bootstrap.php`, `engine/Shopware/Bundle/SearchBundle/CriteriaRequestHandler/CoreCriteriaRequestHandler.php`, `engine/Shopware/Bundle/SearchBundleES/ProductNumberSearch.php`, `engine/Shopware/Bundle/ContentTypeBundle/Controller/Frontend/ContentType.php`, `engine/Shopware/Bundle/AccountBundle/Form/Account/AddressFormType.php`, `engine/Shopware/Controllers/Widgets/Emotion.php`, `engine/Nuevo5/Components/ResultLimit.php`, die Controller `Account`, `Address`, `Blog`, `Checkout`, `Newsletter` und `Register` unter `engine/Shopware/Controllers/Frontend/` und die Datumsfelder in `engine/Nuevo5/AdminApi/`):
  - Shop: Ungültige Filter, Seitenzahlen und Mengen führen nicht mehr zur Störungsseite (503). Der Shop lässt sie weg, nimmt den nächsten gültigen Wert oder antwortet mit 400, 404 oder 405.
  - Inhaltstypen im Shop: Ein fehlender Eintrag ergibt 404 statt 503.
  - Suchserver: Seiten jenseits von `max_result_window` (ab Werk 10.000 Artikel) sind leer wie die hinter dem letzten Artikel; in Kategorien ergibt das 404. Der Shop liest die Grenze aus `es.max_result_window`. Wer den Wert ändert, baut danach den Index neu auf.
  - Kundenkonto: Fehlt beim Ändern einer Adresse das Land, ist das Feld markiert. Wer eine Standardadresse löschen will, sieht eine Meldung.
  - Neues Backend: Ein ungültiges Datum wird überall als Fehler des Feldes gemeldet.
  - Protokoll: Nicht gefundene Seiten stehen nicht mehr als `CRITICAL` darin, Aufrufe mit der falschen Methode als Warnung. Störungen des Shops stehen unverändert darin.
  - Plugins: Codes ihrer Ausnahmen gelten wie bisher. Neu beachtet der Shop Symfony-Ausnahmen mit Status 400, 404 und 405. Produktslider laden höchstens 1.000 Artikel auf einmal oder so viele, wie unter „Höchstens so viele Artikel pro Seite“ eingestellt ist, wenn das mehr ist.

  *Invalid values in addresses and forms are answered with a default, a message at the field or 400, 404 or 405 instead of 503; missing pages are no longer logged as critical. Pages behind the result window of the search server are empty.*
