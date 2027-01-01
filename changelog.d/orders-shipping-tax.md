# Steuer der Versandkosten

## CHANGELOG: Hinzugefügt
- **Steuer der Versandkosten wird mit der Bestellung gespeichert** (2027-01-01; neu `engine/Nuevo5/Components/Order/ShippingTaxCalculator.php`, `ShippingTaxStore.php`, `ShippingTaxSubscriber.php`, `_sql/migrations/3387-nuevo5-order-shipping-taxes.php`; `engine/Shopware/Controllers/Frontend/Checkout.php`, `engine/Shopware/Core/sOrder.php`, `engine/Shopware/Models/Document/Order.php`, `engine/Nuevo5/Components/EInvoice/OrderInvoiceMapper.php`): Die Kasse berechnet sie einmal, in ganzen Cent je Steuersatz. Belege, E-Rechnung, DATEV-Export, Admin-API und REST-API lesen nur noch diese Werte. Ändern sich Versandkosten oder Positionen, wird einmal neu gerechnet. Ältere Bestellungen bleiben, wie sie sind.
  *The tax of the shipping costs is calculated once, stored with the order per tax rate and only read by documents, e-invoice, DATEV export and the APIs.*
- **Bestellseite und APIs zeigen die Versandkosten je Steuersatz** (2027-01-01; `admin-app/src/features/orders/`, `engine/Nuevo5/AdminApi/Controller/OrderDetailController.php`, `OrderPositionController.php`, `engine/Shopware/Components/Api/Resource/Order.php`): neues Feld `shippingTaxes`. Die Versandkosten lassen sich jetzt auch bei anteiliger Steuer ändern; netto und Steuer folgen. Beim Anlegen über die REST-API gibt es zusätzlich `isProportionalCalculation`.
  *Order page and APIs show the shipping costs per tax rate; gross shipping costs can be changed with proportional tax, too.*

## CHANGELOG: Geändert
- **Versand, feste Rabatte, Gutscheine und Zuschläge werden netto auf die Steuersätze aufgeteilt** (2027-01-01; `engine/Shopware/Components/Cart/ProportionalTaxCalculator.php`, `ConditionalLineItemService.php`; neu `engine/Nuevo5/Components/Order/FormerTaxDivision.php`): Der Nettobetrag folgt dem Nettowert der Artikel, die Steuer kommt danach dazu. Shopware 5 verteilte den Bruttobetrag nach den Nettowerten, dadurch ändern sich die Anteile leicht: Aus 8,90 € Versand bei je 50 € Ware mit 7 % und 19 % werden 7,90 € netto statt 7,92 €. Bei Kundengruppen mit Nettopreisen wird der feste Betrag jetzt ganz als Nettobetrag aufgeteilt, auch beim Zuschlag der Zahlungsart. Bestehende Bestellungen und ihre Belege bleiben unverändert.
  *Shipping costs and fixed discounts, vouchers and surcharges are divided by their net amount; the tax is added afterwards. Existing orders are not changed.*
- **Feste Rabatte, Gutscheine und Zuschläge werden in ganzen Cent aufgeteilt** (2027-01-01; neu `engine/Nuevo5/Math/CentSplit.php`, `engine/Nuevo5/Components/Order/DividedPrices.php`; `engine/Shopware/Components/Cart/BasketHelper.php`, `engine/Shopware/Core/sBasket.php`): gilt bei Artikeln mit verschiedenen Steuersätzen. Die Positionen ergeben zusammen genau den Betrag.
  *Fixed discounts, vouchers and surcharges are divided by tax rate in whole cents.*

## CHANGELOG: Behoben
- **E-Rechnung mit getrennten Versandkosten bei mehreren Steuersätzen** (2027-01-01; `engine/Nuevo5/Components/EInvoice/OrderInvoiceMapper.php`): Stehen die Versandkosten nicht als Position auf dem Beleg, stand bei anteiliger Steuer 0 % in der E-Rechnung. Jetzt gibt es je Steuersatz eine Zeile.
  *E-invoice: shipping costs outside the positions had 0 % tax with proportional tax calculation.*
- **0 % ist ein Steuersatz** (2027-01-01; `engine/Shopware/Models/Document/Order.php`, `engine/Shopware/Components/Cart/TaxAggregator.php`, `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Bundle/OrderBundle/Service/CalculationService.php`, `engine/Nuevo5/Components/Order/ShippingTaxStore.php`): Gutscheine, Rabatte und Zuschläge zu 0 % bekamen auf dem Beleg den Satz aus den Einstellungen, Zuschläge im Warenkorb 19 %. Jetzt gilt der gespeicherte Satz, auch wenn die Bestellung geändert wird. Ältere Bestellungen ohne anteilige Steuer bleiben, wie sie sind.
  *A stored tax rate of 0 % is used instead of being treated as missing.*

## FEATURELISTE: Backend
| Versandkosten je Steuersatz: einmal berechnet, mit der Bestellung gespeichert, gleich in Kasse, Mail, Belegen, E-Rechnung und DATEV-Export | umgesetzt | Betreiber | 2027-01-01 | [Versandkosten einer Bestellung](docs/handbuch/STICHPUNKTE.md#versandkosten-einer-bestellung) |

## HANDBUCH: Betreiberinnen und Betreiber
### Versandkosten einer Bestellung
<a id="versandkosten-einer-bestellung"></a>
- Was: Brutto, netto und Steuer der Versandkosten je Steuersatz werden beim Bestellen festgehalten. Kasse, Bestellbestätigung, Rechnung, E-Rechnung und DATEV-Export zeigen dieselben Beträge.
- Beispiel: Versand 8,90 €, im Warenkorb je 50 € mit 7 % und 19 %. Gespeichert werden 4,45 € mit 7 % (netto 4,16 €, Steuer 0,29 €) und 4,45 € mit 19 % (netto 3,74 €, Steuer 0,71 €), zusammen netto 7,90 € und 1,00 € Steuer.
- Rechenweg: Der Nettobetrag wird nach dem Nettowert der Artikel je Steuersatz aufgeteilt, dann kommt die Steuer dazu. Zusammen ergibt das genau die Versandkosten. Gutscheine, Rabatte und Zuschläge mit festem Betrag folgen derselben Regel.
- Unterschied zu Shopware 5: Dort wurde der Bruttobetrag nach den Nettowerten verteilt (im Beispiel 4,69 € und 4,21 €, netto 7,92 €). Neue Bestellungen können deshalb um wenige Cent Steuer abweichen.
- Wo: Bestellseite, Karte „Bezahlung und Versand“. Die Aufteilung steht unter den Feldern, wenn es mehrere Steuersätze gibt.
- Ändern: Du änderst den Bruttobetrag, netto und Steuer folgen. Mit nur einem Steuersatz kannst du auch netto oder den Satz ändern. Auch geänderte Positionen berechnen die Aufteilung neu.
- Positionen mit Minuspreis, etwa eine Gutschrift, können den Anteil ihres Steuersatzes bis auf null senken. Negative Versandanteile gibt es nicht.
- Ein von Hand gewählter Steuersatz bleibt fest, auch wenn später Artikel mit anderem Steuersatz dazukommen.
- Ältere Bestellungen ohne gespeicherte Aufteilung rechnen wie bisher.

## HANDBUCH: Plugin-Anbieter
### Steuer der Versandkosten einer Bestellung
- Lesen: `Nuevo5\Components\Order\ShippingTaxStore::load($orderId)` liefert die Versandkosten je Steuersatz oder `null` bei älteren Bestellungen; im Belegmodell stehen sie unter `$Order._order.shippingTaxes`. Über die Admin-API und die REST-API: `shippingTaxes`.
- Anlegen und Ändern über die Doctrine-Modelle (`Order`, `Detail`): Die Aufteilung entsteht beim `flush()` von selbst. `setIsProportionalCalculation(true)` teilt nach den Artikeln auf, `setInvoiceShippingTaxRate()` legt einen Satz fest.
- Direkte SQL-Änderungen an `s_order` kennt die Aufteilung nicht. Passt sie nicht mehr zu den Versandkosten, rechnen die Belege aus den Positionen.
- `shopware.cart.proportional_tax_calculator`: `calculate()` teilt netto nach den Nettowerten auf. Der Betrag ist mit `$isNetPrice` netto, sonst brutto; die Anteile ergeben zusammen diesen Betrag.
- Liefert ein angebundenes System Versandkosten netto nach der Aufteilung von Shopware 5, erkennt der Shop das beim Anlegen am Nettobetrag und behält diese Aufteilung. Dafür müssen Bestellung und Positionen zusammen gespeichert werden.
- `Shopware_Modules_Order_SaveOrder_FilterParams` kann die Versandkosten weiter ändern; die Aufteilung folgt den geänderten Werten.
