# Storefront: Ereignisse, Fokus und Ansagen

## CHANGELOG: Hinzugefügt
- **Ereignisse der Storefront ohne jQuery** (2026-12-24; neu `themes/Frontend/Responsive/frontend/_public/src/js/nuevo5.events.js`, `docs/handbuch/storefront-ereignisse.md`; geändert `themes/Frontend/Responsive/Theme.php` und in `src/js/` `jquery.add-article.js`, `jquery.ajax-variant.js`, `jquery.collapse-cart.js`, `jquery.emotion.js`, `jquery.infinite-scrolling.js`, `jquery.listing-actions.js`, `jquery.modal.js`, `jquery.off-canvas-menu.js`, `jquery.shipping-payment.js`): Das Theme meldet Austausch von Inhalten, Warenkorb, Zahlungs- und Versandart, Variante, Listing und Dialoge als `nuevo5:…` auf `document`. Neue Plugins nutzen bitte kein jQuery mehr; bestehende laufen weiter.
  *Storefront: native events on document (prefix “nuevo5:”) for plugins without jQuery. New plugins are asked to use plain JavaScript or Vue; existing jQuery plugins keep working.*

## CHANGELOG: Behoben
- **Warenkorb und Zahlungsseite: Fokus und Ansage** (2026-12-24; `jquery.collapse-cart.js`, `jquery.shipping-payment.js`, `jquery.accessibility.js`, `themes/Frontend/Bare/frontend/index/index.tpl`, `snippets/frontend/index/accessibility.ini`): Nach dem Löschen im Off-Canvas-Warenkorb und nach dem Wechsel der Zahlungs- oder Versandart bleibt der Fokus an der passenden Stelle, Screenreader hören die neue Summe.
  *Cart and payment page: the keyboard focus is kept after removing an item or changing the payment or shipping method, and the new amount is announced to screen readers.*
- **Ladeanzeige und Abbau des Warenkorbs** (2026-12-24; `jquery.loading-indicator.js`, `jquery.shipping-payment.js`, `jquery.collapse-cart.js`, `jquery.off-canvas-menu.js`): Die Ladeanzeige bleibt nach mehreren schnellen Wechseln der Zahlungsart oder einer fehlgeschlagenen Anfrage nicht mehr stehen; `swCollapseCart` lässt sich mit `StateManager.destroyPlugin` abbauen.
  *The loading indicator no longer stays after quick changes of the payment method or a failed request; swCollapseCart can be destroyed.*

## FEATURELISTE: Geplant
<!-- ersetzt: Interaktive Storefront-Teile (Warenkorb, Dialoge, Filter, Varianten, Checkout) als Vue-3-Komponenten -->
| Interaktive Storefront-Teile (Dialoge, Filter, Varianten; Warenkorb und Checkout nach Version 1.0) als Vue-3-Komponenten mit eingebauter Barrierefreiheit; Storefront bleibt server-gerendert, siehe `docs/ROADMAP.md` Phase F. Erster Schritt umgesetzt: Ereignisse ohne jQuery | geplant | Betreiber, Theme- und Plugin-Anbieter | 2026-12-12, geändert 2026-12-24 | [Ereignisse der Storefront](docs/handbuch/storefront-ereignisse.md) |

## HANDBUCH: Plugin-Anbieter
### Storefront-Ereignisse ohne jQuery
- Was: Bitte nutze in neuen Plugins kein jQuery mehr, sondern reines JavaScript oder Vue. Das Theme Responsive meldet Änderungen der Seite als native Ereignisse `nuevo5:…` auf `document`; `$.publish` bleibt unverändert.
- Wo: Tabelle, Beispiele und Grenzen in [`storefront-ereignisse.md`](storefront-ereignisse.md).
- Fundstellen: `themes/Frontend/Responsive/frontend/_public/src/js/nuevo5.events.js`, `themes/Frontend/Responsive/tests/nuevo5.events-spec.js`.
