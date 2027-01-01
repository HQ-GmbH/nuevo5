# Steuer der Versandkosten

## CHANGELOG: Hinzugefügt
- **Steuer der Versandkosten wird mit der Bestellung gespeichert** (2027-01-01; neu `engine/Nuevo5/Components/Order/ShippingTaxCalculator.php`, `ShippingTaxStore.php`, `ShippingTaxSubscriber.php`, `_sql/migrations/3387-nuevo5-order-shipping-taxes.php`; `engine/Shopware/Controllers/Frontend/Checkout.php`, `engine/Shopware/Core/sOrder.php`, `engine/Shopware/Models/Document/Order.php`, `engine/Nuevo5/Components/EInvoice/OrderInvoiceMapper.php`): Die Kasse berechnet sie einmal, in ganzen Cent je Steuersatz. Belege, E-Rechnung, DATEV-Export, Admin-API und REST-API lesen nur noch diese Werte. Ändern sich Versandkosten oder Positionen, wird einmal neu gerechnet. Ältere Bestellungen bleiben, wie sie sind.
  *The tax of the shipping costs is calculated once, stored with the order per tax rate and only read by documents, e-invoice, DATEV export and the APIs.*
- **Bestellseite und APIs zeigen die Versandkosten je Steuersatz** (2027-01-01; `admin-app/src/features/orders/`, `engine/Nuevo5/AdminApi/Controller/OrderDetailController.php`, `OrderPositionController.php`, `engine/Shopware/Components/Api/Resource/Order.php`): neues Feld `shippingTaxes`. Die Versandkosten lassen sich jetzt auch bei anteiliger Steuer ändern; netto und Steuer folgen. Beim Anlegen über die REST-API gibt es zusätzlich `isProportionalCalculation`.
  *Order page and APIs show the shipping costs per tax rate; gross shipping costs can be changed with proportional tax, too.*

## CHANGELOG: Geändert
- **Feste Rabatte, Gutscheine und Zuschläge werden in ganzen Cent aufgeteilt** (2027-01-01; neu `engine/Nuevo5/Math/CentSplit.php`, `engine/Nuevo5/Components/Order/DividedPrices.php`; `engine/Shopware/Components/Cart/BasketHelper.php`, `engine/Shopware/Core/sBasket.php`): gilt bei Artikeln mit verschiedenen Steuersätzen. Die Positionen ergeben zusammen genau den Betrag.
  *Fixed discounts, vouchers and surcharges are divided by tax rate in whole cents.*

## CHANGELOG: Behoben
- **E-Rechnung mit getrennten Versandkosten bei mehreren Steuersätzen** (2027-01-01; `engine/Nuevo5/Components/EInvoice/OrderInvoiceMapper.php`): Stehen die Versandkosten nicht als Position auf dem Beleg, stand bei anteiliger Steuer 0 % in der E-Rechnung. Jetzt gibt es je Steuersatz eine Zeile.
  *E-invoice: shipping costs outside the positions had 0 % tax with proportional tax calculation.*

## FEATURELISTE: Backend
| Versandkosten je Steuersatz: einmal berechnet, mit der Bestellung gespeichert, gleich in Kasse, Mail, Belegen, E-Rechnung und DATEV-Export | umgesetzt | Betreiber | 2027-01-01 | [Versandkosten einer Bestellung](docs/handbuch/STICHPUNKTE.md#versandkosten-einer-bestellung) |

## HANDBUCH: Betreiberinnen und Betreiber
### Versandkosten einer Bestellung
<a id="versandkosten-einer-bestellung"></a>
- Was: Brutto, netto und Steuer der Versandkosten je Steuersatz werden beim Bestellen festgehalten. Kasse, Bestellbestätigung, Rechnung, E-Rechnung und DATEV-Export zeigen dieselben Beträge.
- Beispiel: Versand 8,90 €, im Warenkorb je 50 € mit 7 % und 19 %. Gespeichert werden 4,69 € mit 7 % (netto 4,38 €) und 4,21 € mit 19 % (netto 3,54 €), zusammen netto 7,92 €.
- Wo: Bestellseite, Karte „Bezahlung und Versand“. Die Aufteilung steht unter den Feldern, wenn es mehrere Steuersätze gibt.
- Ändern: Du änderst den Bruttobetrag, netto und Steuer folgen. Mit nur einem Steuersatz kannst du auch netto oder den Satz ändern. Auch geänderte Positionen berechnen die Aufteilung neu.
- Positionen mit Minuspreis, etwa eine Gutschrift, können den Anteil ihres Steuersatzes bis auf null senken. Negative Versandanteile gibt es nicht.
- Ein von Hand gewählter Steuersatz bleibt fest, auch wenn später Artikel mit anderem Steuersatz dazukommen.
- Ältere Bestellungen ohne gespeicherte Aufteilung rechnen wie bisher.

## HANDBUCH: Plugin-Anbieter
### Steuer der Versandkosten einer Bestellung
- Lesen: `Nuevo5\Components\Order\ShippingTaxStore::load($orderId)` liefert die Versandkosten je Steuersatz oder `null` bei älteren Bestellungen; im Belegmodell stehen sie unter `$Order._order.shippingTaxes`. Über die Admin-API und die REST-API: `shippingTaxes`.
- Anlegen und Ändern über die Doctrine-Modelle (`Order`, `Detail`): Die Aufteilung entsteht beim `flush()` von selbst. `setIsProportionalCalculation(true)` teilt nach den Artikeln auf, `setInvoiceShippingTaxRate()` legt einen Satz fest.
- Direkte SQL-Änderungen an `s_order` kennt die Aufteilung nicht. Passt sie nicht mehr zu den Versandkosten, rechnen die Belege wie früher aus den Positionen.
- `Shopware_Modules_Order_SaveOrder_FilterParams` kann die Versandkosten weiter ändern; die Aufteilung folgt den geänderten Werten.
