# Beträge in ganzen Cent

## CHANGELOG: Geändert
- **Bestellung im Backend speichern behält Beträge und Steuersätze** (2027-01-01; `engine/Shopware/Controllers/Backend/Order.php`, `engine/Nuevo5/AdminApi/Controller/OrderDetailController.php`, `OrderPositionController.php`, `engine/Shopware/Bundle/OrderBundle/Subscriber/OrderRecalculationSubscriber.php`, `engine/Shopware/Bundle/OrderBundle/Service/CalculationService.php`): Neu gerechnet wird nur, wenn sich Artikel, Menge, Preis, Steuersatz oder Versandkosten wirklich ändern. Eine Position behält den Steuersatz vom Kauf, solange du keine andere Steuer und keinen anderen Artikel wählst. Vorher konnte die Summe um einen Cent springen, obwohl nur Status oder Kommentar neu war.
  *Saving an order in the backend only calculates it again if products, quantities, prices, tax rates or shipping costs really change; positions keep their tax rate.*

## CHANGELOG: Behoben
- **Gutscheine, Rabatte und Zuschläge in ganzen Cent** (2027-01-01; neu `engine/Nuevo5/Math/Cents.php`; `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Components/Cart/ConditionalLineItemService.php`, `BasketHelper.php`, `engine/Nuevo5/Components/Order/DividedPrices.php`): Prozentwerte und umgerechnete Währungen wurden mit Bruchteilen eines Cents gespeichert, etwa −45,606. Zahlung und Rechnung konnten dadurch um einen Cent abweichen. Jetzt rundet der Warenkorb einmal, Zahlung, Bestellung und Rechnung lesen diesen Betrag. Nettobeträge haben zwei statt drei Nachkommastellen. Bestehende Bestellungen bleiben, wie sie sind.
  *Vouchers, discounts and surcharges are rounded to whole cents once in the cart; payment, order and invoice show the same amount.*
- **Neue Position zählt sofort zur Summe der Bestellung** (2027-01-01; `engine/Shopware/Controllers/Backend/Order.php`): Im klassischen Backend fehlte eine hinzugefügte Position im Gesamtbetrag, bis die Bestellung erneut berechnet wurde.
  *Former backend: a position added to an order is part of the order total at once.*
- **Preisgruppen: Netto der Bestellung wie auf der Rechnung** (2027-01-01; `engine/Shopware/Core/sBasket.php`): Der Nettopreis je Stück war bei Kunden mit Bruttopreisen auf drei Nachkommastellen gerundet. Dadurch konnte das Netto der Bestellung um einen Cent, bei großen Mengen um mehrere Cent von Rechnung, E-Rechnung und DATEV-Export abweichen. Jetzt gilt dieselbe Regel wie ohne Preisgruppe: Erst der Betrag der Position wird gerundet. Der Zahlbetrag bleibt gleich.
  *Price groups: the net amount of an order is rounded like that of its invoice.*
- **Position hinzufügen und wieder löschen lässt die Bestellung unverändert** (2027-01-01; `engine/Nuevo5/Components/Order/ShippingTaxSubscriber.php`): Hatte die Position einen anderen Steuersatz, konnte bei anteiliger Steuer danach das Netto der Versandkosten um einen Cent abweichen, in beiden Backends.
  *A position added to an order and removed again no longer changes the net shipping costs by a cent.*

## HANDBUCH: Betreiberinnen und Betreiber
### Beträge in ganzen Cent
- Was: Gutscheine, Kundengruppenrabatte, Mindermengenzuschläge sowie Zu- und Abschläge für Zahlung und Versand werden im Warenkorb auf zwei Nachkommastellen gerundet, in jeder Währung. Zahlung, Bestellung und Rechnung zeigen denselben Betrag.
- Was sich an der Kasse ändert: bei Prozentwerten und Fremdwährungen in seltenen Fällen ein Cent Steuer. Auch der Zahlbetrag kann sich um ein bis zwei Cent ändern: vor allem bei Kunden mit Nettopreisen und Zuschlägen in Prozent oder Fremdwährung, selten bei Bruttopreisen, wenn mehrere Prozentwerte zusammenkommen. Jeder weitere Prozentwert rechnet mit dem gerundeten Betrag davor. Artikelpreise und die Einstellung zur Rundung je Stück bleiben gleich.
- Bestellung ändern: Status, Kommentare oder Tracking-Code lassen alle Beträge stehen, in beiden Backends. Erst geänderte Artikel, Mengen, Preise, Steuersätze oder Versandkosten berechnen die Summe neu.
- Steuersatz einer Position: Er bleibt, wie er beim Kauf war, auch wenn sich der Satz im Shop oder die Lieferadresse später ändert. Soll der heutige Satz derselben Steuer gelten, speichere die Position erst mit einer anderen Steuer und dann wieder mit der richtigen.
- Noch offen bei 20 % Steuer: Liegt das Netto einer Position genau auf einem halben Cent (etwa 3 × 1,15 €), kann das Netto der Bestellung um einen Cent von der Rechnung abweichen. Der Zahlbetrag stimmt.
- Ältere Bestellungen behalten ihre gespeicherten Beträge, bis du etwas davon änderst.

## HANDBUCH: Plugin-Anbieter
### Beträge in ganzen Cent
- `Nuevo5\Math\Cents`: `round()` rundet einen Betrag, `net()` berechnet netto aus brutto wie die Belege, `same()` vergleicht zwei Beträge auf den Cent.
- Legt ein Plugin eigene Positionen in `s_order_basket` an, sollten `price` und `netprice` höchstens zwei Nachkommastellen haben. Der Kern rundet nur seine eigenen Gutscheine, Rabatte und Zuschläge.
- `CalculationServiceInterface::recalculateOrderTotals()` rechnet weiter bei jedem Aufruf. Rufe es nur auf, wenn sich an der Bestellung wirklich etwas geändert hat.
