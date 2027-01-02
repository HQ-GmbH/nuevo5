# Art eines Gutscheins

## CHANGELOG: Hinzugefügt
- **Rabattgutscheine** (2027-01-02; neu `engine/Nuevo5/Components/Voucher/VoucherType.php`, `_sql/migrations/3400-voucher-type.php`; geändert `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Controllers/Frontend/Checkout.php`, `engine/Shopware/Models/Voucher/Voucher.php`, `engine/Nuevo5/AdminApi/Voucher/`, `engine/Nuevo5/AdminApi/Controller/VoucherController.php`, `admin-app/src/features/vouchers/`, `themes/Frontend/Bare/frontend/checkout/error_messages.tpl`, `themes/Frontend/Bare/frontend/checkout/ajax_cart.tpl`, `snippets/frontend/checkout/error_messages.ini`): Gutscheine haben im neuen Backend und in der Admin-API eine Art (`type`). Ein Rabattgutschein wird auf den Warenwert gekürzt, der Rest verfällt; Warenkorb und Kasse nennen den genutzten Betrag. Neue Gutscheine sind dort Rabattgutscheine, vorhandene bleiben ohne Art und entfallen wie bisher ganz. Der Mindestbestellwert eines Rabattgutscheins darf kleiner sein als sein Betrag.
  *Vouchers have a type in the new backend and the admin API: a discount voucher is reduced to the value of the products and the rest is forfeited; cart and checkout name the amount used. Existing vouchers have no type and work as before.*

## CHANGELOG: Geändert
- **Gratisartikel und Versandkosten nach dem Gutschein** (2027-01-02; `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Controllers/Frontend/Checkout.php`): Der Warenkorb berechnet erst den Gutschein neu und prüft dann Gratisartikel. Ändert sich der Betrag des Gutscheins, zum Beispiel bei einem prozentualen Gutschein nach einer neuen Menge, werden die Versandkosten gleich mit dem neuen Betrag berechnet, nicht erst beim nächsten Aufruf.
  *The cart refreshes the voucher before it checks premium articles, and calculates the shipping costs again if the amount of the voucher has changed.*

## FEATURELISTE: Backend
| Art eines Gutscheins: Rabattgutscheine werden auf den Warenwert gekürzt, der Rest verfällt; Hinweis mit dem genutzten Betrag in Warenkorb und Kasse | umgesetzt | Betreiber, Kunden | 2027-01-02 | [Arten von Gutscheinen](docs/handbuch/STICHPUNKTE.md#gutschein-arten) |

## FEATURELISTE: Geplant
| Wertgutscheine als Zahlungsmittel mit Restguthaben je Code | geplant nach der Beta, vor Release 1.0 | Betreiber, Kunden | – | [Roadmap](docs/ROADMAP.md#gutscheinarten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Arten von Gutscheinen
<a id="gutschein-arten"></a>

- Was: Die Art bestimmt, was geschieht, wenn ein Gutschein zusammen mit anderen Rabatten mehr wert ist als die Artikel im Warenkorb.
- Wo: neues Backend, „Marketing“ > „Gutscheine“, Feld „Art“. Die Liste lässt sich nach der Art filtern.
- Rabattgutschein (Standard für neue Gutscheine): Der Shop kürzt ihn auf den Warenwert, der Rest verfällt mit der Bestellung. Beispiel: Gutschein 20 €, Artikel für 14,18 €: Abgezogen werden 14,18 €, der Kunde zahlt nur den Versand. Kommen Artikel dazu, steigt der Abzug wieder bis 20 €.
- Nicht festgelegt: Der Shop entfernt den Gutschein ganz und der Code bleibt gültig. So verhalten sich alle Gutscheine von vor dem Update, aus Shopware 5 und aus dem klassischen Modul. Du kannst die Art nachträglich ändern.
- Verkaufte Gutscheine: Lege sie vorerst mit „Nicht festgelegt“ an, sonst verfällt bei kleinen Bestellungen Guthaben. Wertgutscheine mit Restguthaben sind geplant. Wie verkaufte Gutscheine steuerlich zu behandeln sind, klärst du mit deiner Steuerberatung.
- Mindestbestellwert: Bei Rabattgutscheinen darf er kleiner sein als der Betrag. Bleibt das Feld beim Anlegen leer, gilt weiter der Betrag; dann greift die Kürzung nur zusammen mit anderen Rabatten oder durch unterschiedliche Steuersätze.
- „Rabatt nur auf die gewählten Artikel“: Der Rabattgutschein zählt höchstens bis zum Wert der passenden Artikel.
- Nicht gedeckt sind Versandkosten und Zuschläge, zum Beispiel für kleine Bestellungen oder Nachnahme. Mit „Versandkostenfrei“ entfällt der Versand wie bisher.
- Feste Abschläge für Zahlungs- und Versandarten gehen vor. Erreichen sie schon den Warenwert, entfällt auch ein Rabattgutschein und bleibt gültig.
- Hinweis: Warenkorb, kleiner Warenkorb und Kasse nennen den genutzten und den vollen Betrag. Textbaustein `VoucherReduced` in `frontend/checkout/error_messages`. Eigene Themes mit eigener Datei `error_messages.tpl` oder `ajax_cart.tpl` müssen den Block `frontend_checkout_error_messages_voucher_reduced` bzw. `frontend_checkout_ajax_cart_voucher_reduced` übernehmen, sonst fehlt der Hinweis.

### Gutschein und Rabatte über dem Warenwert
- Das gilt für Gutscheine ohne Art. Rabattgutscheine werden gekürzt, siehe [Arten von Gutscheinen](#gutschein-arten).

## HANDBUCH: Entwicklung und Betrieb
### Gutscheine: Admin-API und Läufe
- Art in `s_emarketing_vouchers.voucher_type` (Migration 3400), Regeln in `docs/backend/vouchers.md#arten`. Der gekürzte Betrag steht in der Position des Warenkorbs; Plugins lesen ihn dort und rechnen nicht mit dem Wert des Gutscheins. `sBasket::sAddVoucher()` nennt bei einem Gutschein, von dem nichts übrig bleibt, zusätzlich `reason`.
