# Kasse: Zahlungsseite

## CHANGELOG: Geändert
- **Bestellformular führt immer zur Zahlungsseite** (2026-12-31; `engine/Shopware/Controllers/Frontend/Checkout.php`, `docs/plugins/bestellung-bestand.md`): Hat die Zahlungsart eine eigene Zahlungsseite, öffnet `checkout/finish` sie beim Absenden der Bestellung, wie es das Bestellformular vorsieht. Das gilt auch in Themes mit eigener Bestellseite. Plugins, die solche Bestellungen bewusst direkt anlegen, erlauben das mit dem neuen Ereignis `Nuevo5_Checkout_OrderWithoutPaymentPage`.
  *The order form always leads to the payment page if the payment method has one, also in themes with their own confirmation page. Plugins that create such orders directly allow it with the new event `Nuevo5_Checkout_OrderWithoutPaymentPage`.*

## HANDBUCH: Entwicklung und Betrieb
### Bestellen mit eigener Zahlungsseite
- Zahlungsarten mit `action` oder `embedIFrame`: Das Absenden der Bestellung führt immer zur Zahlungsseite, die Bestellung legt danach der Zahlungs-Controller des Plugins an.
- Ausnahme für Plugins: Filter-Ereignis `Nuevo5_Checkout_OrderWithoutPaymentPage`, Argumente `payment`, `request`, `subject`; Rückgabe `true` legt die Bestellung direkt an.
- Anleitung: `docs/plugins/bestellung-bestand.md`, Abschnitt 4.
