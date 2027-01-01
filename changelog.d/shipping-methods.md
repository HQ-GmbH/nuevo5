# Versandarten

## CHANGELOG: Hinzugefügt
- **Warnung bei fest gewähltem Steuersatz der Versandkosten** (2027-01-01; `engine/Nuevo5/AdminApi/SystemCheck/Check/ShopDataChecks.php`, `admin-app/src/features/shipping-methods/`, `admin-app/src/features/system-check/`): Ein fester Steuersatz gilt auch bei Artikeln mit anderen Steuersätzen. Die Versandart und die Systemprüfung weisen darauf hin, dass das möglicherweise nicht dem deutschen Steuerrecht entspricht.
  *Shipping methods: warning if the tax rate of the shipping costs is fixed.*

## CHANGELOG: Geändert
- **Neue Shops teilen die Steuer von Versand, Rabatt und Zuschlag anteilig auf** (2027-01-01; neu `_sql/migrations/3386-proportional-tax-for-new-shops.php`; `engine/Nuevo5/AdminApi/SystemCheck/Check/ShopDataChecks.php`): gilt bei Artikeln mit verschiedenen Steuersätzen im Warenkorb. Bestehende Shops behalten ihre Einstellung; die Systemprüfung weist darauf hin.
  *New shops divide the tax of shipping costs, discounts and surcharges in proportion.*

## CHANGELOG: Behoben
- **Zuschläge und Rabatte bei Artikeln ohne Steuer** (2027-01-01; `engine/Shopware/Components/Cart/ProportionalTaxCalculator.php`, `engine/Shopware/Components/Cart/BasketQueryHelper.php`): Mit anteiliger Berechnung fielen sie weg, wenn alle Artikel 0 % Steuer hatten oder kostenlos waren; bei gemischten Warenkörben zählten Artikel mit 0 % nicht mit.
  *Surcharges and discounts are no longer lost if the products have no tax or are free.*
