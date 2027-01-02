# Rabattaktionen im DATEV-Export

## CHANGELOG: Hinzugefügt
- **Bestellungen merken sich die Rabattaktion** (2027-01-02; neu `_sql/migrations/3401-order-voucher-type.php`, `engine/Nuevo5/Components/Voucher/OrderVoucherTypes.php`, `engine/Nuevo5/Components/Voucher/OrderVoucherTypeSubscriber.php`; geändert `engine/Shopware/Core/sOrder.php`, `engine/Shopware/Models/Order/Detail.php`, `engine/Shopware/Components/Api/Resource/Order.php`, `engine/Shopware/Components/DependencyInjection/services.xml`, `engine/Nuevo5/Components/Document/DocumentPosition.php`, `engine/Nuevo5/Components/Document/DocumentContent.php`, `engine/Nuevo5/AdminApi/Controller/OrderPositionController.php`, `admin-app/src/features/orders/`): Löst jemand den Code einer Rabattaktion ein, speichert der Shop die Art mit der Position der Bestellung und ihrer Belege. Änderst oder löschst du die Aktion später, bleibt die Bestellung, wie sie ist. Die Bestellseite zeigt solche Positionen in der Spalte „Art“ als „Rabattaktion“. Die Admin-API und die REST-API liefern `voucherType`. Vorhandene Bestellungen haben keine Art und zeigen weiter „Gutschein- oder Rabattcode“.
  *Orders and documents store that a position is a discount promotion. Later changes of the promotion do not change them. The order page shows "Discount promotion"; the admin API and the REST API return `voucherType`.*

## CHANGELOG: Behoben
- **DATEV: Rabattaktionen sind immer ein Nachlass** (2027-01-02; `engine/Nuevo5/Components/Datev/DocumentBookingBuilder.php`, `engine/Nuevo5/Components/Datev/DatevDocumentLoader.php`, `admin-app/src/features/datev/i18n.ts`): Mit der Option „Steuerfreie Gutscheine als Mehrzweckgutscheine“ ging eine Rabattaktion mit 0 % Steuer auf das Gutscheinkonto, in steuerfreien Bestellungen jede. Jetzt mindert sie den Erlös, auf demselben Konto wie jeder andere Rabatt der Bestellung. Steht ihre Bestellnummer in einer der Gutscheinlisten, gibt die Vorschau einen Hinweis. Für Bestellungen ohne gespeicherte Art gilt alles wie bisher.
  *DATEV export: discount promotions always reduce the revenue, also at 0 % tax and with the option "Tax-free vouchers as multi-purpose vouchers". Orders without a stored type are booked as before.*

## FEATURELISTE: Backend
| Bestellungen und Belege speichern, ob ein Code eine Rabattaktion war; der DATEV-Export bucht sie immer als Nachlass | umgesetzt | Betreiber | 2027-01-02 | [Rabattaktionen im DATEV-Export](docs/handbuch/STICHPUNKTE.md#rabattaktionen-im-datev-export) |

## HANDBUCH: Betreiberinnen und Betreiber
### Rabattaktionen im DATEV-Export
- Was: Eine Rabattaktion mindert im DATEV-Export immer den Erlös. Das gilt auch mit 0 % Steuer, in steuerfreien Bestellungen und wenn die Option „Steuerfreie Gutscheine als Mehrzweckgutscheine“ eingeschaltet ist.
- Konto: dasselbe wie für jeden anderen Rabatt der Bestellung, je Steuerfall einstellbar unter „DATEV-Einstellungen“. Mit 0 % Steuer in einer Bestellung mit Steuer ist das ohne eigenes Rabattkonto das Erlöskonto für 0 %.
- Hinweis in der Vorschau: Steht die Bestellnummer einer Rabattaktion in der Liste der Mehrzweck- oder Einzweckgutscheine, bucht der Export sie trotzdem als Rabatt. Entferne die Nummer dort.
- Woher die Art kommt: Der Shop speichert sie beim Anlegen der Bestellung. In der Bestellung steht dann in der Spalte „Art“ „Rabattaktion“. Spätere Änderungen an der Aktion ändern vorhandene Bestellungen nicht.
- Bestellungen von vor dem Update haben keine Art. Für sie gelten die DATEV-Einstellungen wie bisher, auch für ihre Stornorechnungen und Gutschriften.

## HANDBUCH: Entwicklung und Betrieb
### Art eines Gutscheins in der Bestellung
- Feld: `s_order_details.voucher_type`, für Belege `s_nuevo5_document_positions.voucher_type` (Migration 3401), am Modell `Shopware\Models\Order\Detail::getVoucherType()`. Werte wie `Nuevo5\Components\Voucher\VoucherType`, `NULL` ohne bekannte Art.
- Plugins: Positionen mit `modus` 2 bekommen die Art beim Anlegen über die Kasse oder die Doctrine-Modelle von selbst. Eigene `INSERT`-Anweisungen dürfen die Spalte weglassen; dann gilt die Position als ohne Art.
