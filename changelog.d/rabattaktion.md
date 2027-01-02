# Rabattaktionen und Gutscheine

## CHANGELOG: Hinzugefügt
- **Rabattaktionen** (2027-01-02; neu `engine/Nuevo5/Components/Voucher/VoucherType.php`, `_sql/migrations/3400-voucher-type.php`; geändert `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Controllers/Frontend/Checkout.php`, `engine/Shopware/Models/Voucher/Voucher.php`, `engine/Nuevo5/AdminApi/Voucher/`, `engine/Nuevo5/AdminApi/Controller/VoucherController.php`, `admin-app/src/features/vouchers/`, `themes/Frontend/Bare/frontend/checkout/error_messages.tpl`, `themes/Frontend/Bare/frontend/checkout/ajax_cart.tpl`, `snippets/frontend/checkout/error_messages.ini`, `snippets/backend/static/discounts_surcharges.ini`): Gutscheine haben im neuen Backend und in der Admin-API eine Art (`type`). Eine Rabattaktion wird auf den Warenwert gekürzt, der Rest verfällt; Warenkorb und Kasse nennen den genutzten Betrag. Ihre Position heißt in Warenkorb, Bestellung und Rechnung „Rabatt“. Neue Einträge sind dort Rabattaktionen, vorhandene bleiben ohne Art, heißen weiter „Gutschein“ und entfallen wie bisher ganz. Der Mindestbestellwert einer Rabattaktion darf kleiner sein als ihr Betrag.
  *Vouchers have a type in the new backend and the admin API: a discount promotion is reduced to the value of the products and the rest is forfeited; cart and checkout name the amount used, and the position is called "Discount". Existing vouchers have no type and keep their name and behaviour.*

## CHANGELOG: Geändert
- **„Rabattaktionen und Gutscheine“** (2027-01-02; `admin-app/src/features/vouchers/`, `admin-app/src/features/orders/i18n.ts`, `admin-app/src/features/newsletters/i18n.ts`, `admin-app/src/features/cancelled-orders/i18n.ts`, `admin-app/src/features/manufacturers/i18n.ts`, `admin-app/src/i18n/`, `snippets/frontend/checkout/cart_footer.ini`, `snippets/frontend/checkout/cart_footer_left.ini`, `snippets/frontend/checkout/error_messages.ini`, `snippets/frontend/basket/internalMessages.ini`): Die Seite „Gutscheine“ im neuen Backend heißt jetzt so, denn „Gutschein“ meint künftig nur das gekaufte Zahlungsmittel. Warenkorb und Kasse fragen nach einem „Gutschein- oder Rabattcode“, auch die Meldungen dazu passen zu beidem. Selbst geänderte Textbausteine bleiben, wie sie sind. Auf der Bestellseite heißt die Art solcher Positionen ebenfalls „Gutschein- oder Rabattcode“, beim Erzeugen von Dokumenten wählst du „Rabattaktion oder Gutschein“. Ebenso in den Dialogen von Newsletter und abgebrochenen Bestellungen.
  *The page "Vouchers" of the new backend is called "Discount promotions and gift vouchers". Cart and checkout ask for a gift voucher or discount code. Snippets changed by the operator stay.*
- **Gratisartikel und Versandkosten nach dem Code** (2027-01-02; `engine/Shopware/Core/sBasket.php`, `engine/Shopware/Controllers/Frontend/Checkout.php`): Der Warenkorb berechnet erst den Rabatt des Codes neu und prüft dann Gratisartikel. Ändert sich der Betrag, zum Beispiel bei einem prozentualen Rabatt nach einer neuen Menge, werden die Versandkosten gleich mit dem neuen Betrag berechnet, nicht erst beim nächsten Aufruf.
  *The cart refreshes the discount of the code before it checks premium articles, and calculates the shipping costs again if its amount has changed.*

## CHANGELOG: Behoben
- **Emojis in der neuen Massenbearbeitung** (2027-01-02; `engine/Nuevo5/AdminApi/Article/MassEditOperations.php`, `admin-app/src/features/articles/i18n/articleMassEdit.ts`, `admin-app/src/features/articles/i18n/articleRowEdit.ts`): Lieferzeit und Freitextfelder nehmen dort keine Zeichen mehr an, die die Datenbank nicht speichern kann. Die Meldung erscheint schon bei der Vorschau. Auch die Zeilenbearbeitung der Artikelliste nennt diesen Grund statt „Ungültiger Wert“.
  *The mass editing of the new backend refuses emojis in the delivery time and in free text fields.*

## FEATURELISTE: Backend
| Rabattaktionen: werden auf den Warenwert gekürzt, der Rest verfällt; Hinweis mit dem genutzten Betrag in Warenkorb und Kasse | umgesetzt | Betreiber, Kunden | 2027-01-02 | [Rabattaktionen und ihre Art](docs/handbuch/STICHPUNKTE.md#gutschein-arten) |
<!-- ersetzt: Gutscheine im neuen Backend: Liste -->
| Rabattaktionen und Gutscheine im neuen Backend: Liste mit Status und Export, Formular mit Vorschau der Wirkung, individuelle Codes ergänzen oder ersetzen (große Mengen im Hintergrund), Codes suchen, exportieren und als eingelöst markieren | umgesetzt | Betreiber, Entwicklung | 2026-12-22 | [Rabattaktionen und Gutscheine](docs/handbuch/STICHPUNKTE.md#gutscheine-im-neuen-backend) |

## FEATURELISTE: Geplant
| Gutscheine als gekauftes Zahlungsmittel mit Restguthaben je Code | geplant nach der Beta, vor Release 1.0 | Betreiber, Kunden | – | [Roadmap](docs/ROADMAP.md#gutscheinarten) |
| Teilrabatt auf Versandkosten, Rabattaktionen für Kategorien und Product Streams | geplant nach der Beta, vor Release 1.0 | Betreiber, Kunden | – | [Roadmap](docs/ROADMAP.md#gutscheinarten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Gutscheine im neuen Backend
<!-- ersetzt -->
- Was: Rabattaktionen mit einem Code für alle oder mit individuellen Codes, die je einmal gelten. Die Seite heißt „Rabattaktionen und Gutscheine“, weil gekaufte Gutscheine als Zahlungsmittel dazukommen sollen.
- Wo: Menü „Rabattaktionen und Gutscheine“ unter „Marketing“; das klassische Modul „Gutscheine“ erreichst du über den Link oben auf der Seite.
- Anlegen: Bezeichnung, Art, Bestellnummer und Wert eingeben. Unter „So wirkt der Code“ steht, was die Kundschaft bekommt. Mehr zur Art: [Rabattaktionen und ihre Art](#gutschein-arten).
- Individuelle Codes: erst speichern, dann im Reiter „Codes“ „Codes erzeugen“. Große Mengen laufen im Hintergrund weiter (Cronjob der Hintergrundverarbeitung nötig).
- Codes ersetzen: Nur freie Codes werden ungültig. Eingelöste und vergebene Codes und solche in einem Warenkorb bleiben. Gedruckte Codes, die der Shop nicht als vergeben kennt, gelten als frei und werden ersetzt.
- Deaktivieren statt löschen: „Weitere Aktionen“, „Deaktivieren“ beendet die Gültigkeit sofort. Einträge mit eingelösten oder vergebenen Codes lassen sich nicht löschen.
- Exportieren: Schaltfläche „Exportieren“ über der Liste der Codes. Die Datei enthält auch Namen von Kundinnen und Kunden und gehört in sichere Hände.
- Rechte: `voucher` mit `read`, `create`, `update`, `delete`, `export` und `generate` (Codes erzeugen und Status ändern).

### Rabattaktionen und ihre Art
<a id="gutschein-arten"></a>

- Was: Die Art bestimmt, was geschieht, wenn der Rabatt eines Codes zusammen mit anderen Rabatten höher ist als der Wert der Artikel im Warenkorb.
- Wo: neues Backend, „Marketing“ > „Rabattaktionen und Gutscheine“, Feld „Art“. Die Liste lässt sich nach der Art filtern.
- Rabattaktion (Standard für neue Einträge): Der Shop kürzt den Rabatt auf den Warenwert, der Rest verfällt mit der Bestellung. Beispiel: Rabatt 20 €, Mindestbestellwert 0 €, Artikel für 14,18 €: Abgezogen werden 14,18 €, der Kunde zahlt nur den Versand. Kommen Artikel dazu, steigt der Abzug wieder bis 20 €.
- Mindestbestellwert: Bleibt das Feld beim Anlegen leer, gilt der Betrag, im Beispiel also 20 €. Der Code gilt dann in kleineren Warenkörben gar nicht, und gekürzt wird nur zusammen mit anderen Rabatten oder durch unterschiedliche Steuersätze. Soll er auch in kleinen Warenkörben gelten, trage 0 oder einen Wert unter dem Betrag ein.
- Nicht festgelegt: Der Shop entfernt den Code ganz aus dem Warenkorb und er bleibt gültig. So verhalten sich alle Gutscheine von vor dem Update, aus Shopware 5 und aus dem klassischen Modul. Du kannst die Art nachträglich ändern.
- Verkaufte Gutscheine: Lege sie vorerst mit „Nicht festgelegt“ an, sonst verfällt bei kleinen Bestellungen Guthaben. Gutscheine mit Restguthaben sind geplant. Die steuerliche Einordnung verkaufter Gutscheine hängt vom Sortiment ab und ist mit der Steuerberatung zu klären.
- „Rabatt nur auf die gewählten Artikel“: Die Rabattaktion zählt höchstens bis zum Wert der passenden Artikel.
- Nicht gedeckt sind Versandkosten und Zuschläge, zum Beispiel für kleine Bestellungen oder Nachnahme. Mit „Versandkostenfrei“ entfällt der Versand wie bisher.
- Feste Abschläge für Zahlungs- und Versandarten gehen vor. Erreichen sie schon den Warenwert, entfällt auch eine Rabattaktion und ihr Code bleibt gültig.
- Name: In Warenkorb, Bestellung, E-Mail und Rechnung heißt die Position „Rabatt“, bei Prozent zum Beispiel „Rabatt 10 %“. Ohne Art heißt sie wie bisher „Gutschein“. Textbausteine `discount_promotion_name` und `voucher_name` in `backend/static/discounts_surcharges`, je Sprache. Hast du `voucher_name` geändert, gilt das nur noch für Einträge ohne Art. Für Shops in weiteren Sprachen übersetze beide, sonst heißt die Position in der Ersatzsprache. Die Spalte „Art“ der Bestellseite zeigt für beides „Gutschein- oder Rabattcode“.
- Hinweis: Warenkorb, kleiner Warenkorb und Kasse nennen den genutzten und den vollen Betrag. Textbaustein `VoucherReduced` in `frontend/checkout/error_messages`. Eigene Themes mit eigener Datei `error_messages.tpl` oder `ajax_cart.tpl` müssen den Block `frontend_checkout_error_messages_voucher_reduced` bzw. `frontend_checkout_ajax_cart_voucher_reduced` übernehmen, sonst fehlt der Hinweis.
- Eingabefeld: Warenkorb und Kasse fragen nach einem „Gutschein- oder Rabattcode“. Textbausteine in `frontend/checkout/cart_footer`, Meldungen in `frontend/basket/internalMessages`. Textbausteine, die du selbst geändert hast, bleiben beim Update, wie sie sind.

### Gutschein und Rabatte über dem Warenwert
- Das gilt für Gutscheine ohne Art. Rabattaktionen werden gekürzt, siehe [Rabattaktionen und ihre Art](#gutschein-arten).

### Artikel und Gutschein im Newsletter
<!-- ersetzt -->

<a id="newsletter-artikel-gutschein"></a>
- Wo: „Newsletter“ > Newsletter öffnen > „Inhalte und Reihenfolge“.
- Artikel: „Artikel einfügen“, nach Name oder Nummer suchen oder den Shop wählen lassen (zufällig, neu, beliebt). Bild und Preis kommen beim Versand aus dem Shop.
- Rabattaktion oder Gutschein: „Rabattaktion oder Gutschein einfügen“. Nur mit individuellen Codes, höchstens ein Eintrag je Newsletter. An die Stelle von „Code einfügen“ kommt für jeden Empfänger ein eigener Code. Vorschau und Testmail zeigen einen Beispielcode, wenn der Code am geplanten Versandtag gilt.
- Reihenfolge: mit den Pfeilen oder durch Ziehen.
- Freigabe: Die Rabattaktion oder der Gutschein muss am Versandtag gültig sein und genug freie Codes haben, sonst meldet es der Shop vorher, auch im klassischen Modul.
- Codes gehen beim Versand aus: Der Versand hält an und nennt den Grund, niemand erhält eine E-Mail ohne Code. Erzeuge weitere Codes unter „Marketing“ > „Rabattaktionen und Gutscheine“ und wähle im Newsletter „Versand fortsetzen“. Wer ihn schon hat, erhält ihn nicht noch einmal.
- Das klassische Modul zeigt und ändert nur den Text, auch in seiner Vorschau. Artikel und Code bleiben dort erhalten.

## HANDBUCH: Entwicklung und Betrieb
### Gutscheine: Admin-API und Läufe
- Art in `s_emarketing_vouchers.voucher_type` (Migration 3400), Regeln in `docs/backend/vouchers.md#arten`. Der gekürzte Betrag und der Name stehen in der Position des Warenkorbs; Plugins lesen sie dort und rechnen nicht mit dem Wert des Eintrags. Eine solche Position erkennen sie an `modus` 2, nicht am Namen: Er ist je nach Art und Sprache verschieden. `sBasket::sAddVoucher()` nennt bei einer Rabattaktion, von der nichts übrig bleibt, zusätzlich `reason`.
