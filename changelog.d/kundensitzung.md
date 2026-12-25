# Kundensitzung in der Kasse

## CHANGELOG: Sicherheit und Datenschutz
- **Sitzung in der Kasse speichert nur noch benötigte Felder des Kunden** (2026-12-25; `engine/Shopware/Controllers/Frontend/Checkout.php`, Test): In `sOrderVariables` fehlen unter `sUserData.additional.user` jetzt `password` und `encoder`; damit auch in den Warenkörben, die Zahlungs-Plugins mit `persistBasket()` ablegen. Alle anderen Felder bleiben. Ein Plugin, das die beiden Felder braucht, liest sie aus `s_user`.
  *The checkout session keeps only the needed fields of the customer: `sOrderVariables` no longer contains `password` and `encoder`, nor do the baskets that payment plugins persist. All other fields stay. A plugin that needs the two fields reads them from `s_user`.*
