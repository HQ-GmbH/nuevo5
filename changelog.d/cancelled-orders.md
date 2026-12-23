# Abgebrochene Bestellungen

## CHANGELOG: Hinzugefügt
- **Abbruch-Analyse im neuen Backend** (2026-12-23; neu `engine/Nuevo5/AdminApi/Controller/CancelledOrderController.php`, `engine/Nuevo5/AdminApi/Order/CancelledOrders.php`, `engine/Nuevo5/AdminApi/Order/CancelledOrderContact.php`, `engine/Nuevo5/AdminApi/Report/Core/CancelledOrdersReport.php`, `CancelledPaymentsReport.php`, `BasketReport.php`, `BasketsReport.php`, `BasketArticlesReport.php`, `ExitPagesReport.php`, `admin-app/src/features/cancelled-orders/`; geändert `engine/Nuevo5/AdminApi/Controller/OrderBatchController.php`, `engine/Nuevo5/AdminApi/Report/`, `engine/Nuevo5/AdminApi/MailTemplate/MailTemplateRenderer.php`, `admin-app/src/features/reports/`): Abgebrochene Bestellungen und Warenkörbe auswerten, exportieren, umwandeln und löschen, Kunden nach dem Grund fragen oder ihnen einen Gutschein senden. Auswertungen können ein Suchfeld haben. Einzelheiten: `docs/backend/cancelled-orders.md`.
  *New backend: analysis of abandoned orders and carts with export, conversion into orders, deletion, question and voucher mails to the customer; reports can offer a search field.*

## CHANGELOG: Behoben
- **Umgewandelte abgebrochene Bestellungen bleiben erhalten** (2026-12-23; geändert `engine/Shopware/Controllers/Backend/CanceledOrder.php`, `engine/Nuevo5/AdminApi/Order/CancelledOrders.php`): Öffnete der Kunde in derselben Sitzung noch einmal die Kasse, löschte der Shop die bereits umgewandelte Bestellung. Im neuen Backend gilt außerdem ein individueller Gutscheincode der Bestellung nach dem Umwandeln als eingelöst.
  *Converted abandoned orders are no longer deleted when the customer opens the checkout again in the same session; in the new backend their individual voucher code counts as redeemed.*

## FEATURELISTE: Backend
| Abgebrochene Bestellungen und Warenkörbe im neuen Backend: Auswertungen mit Export, Umwandeln, Löschen, Rückfrage und Gutschein per E-Mail | in Arbeit | Betreiber | 2026-12-23 | [Abgebrochene Bestellungen](docs/handbuch/STICHPUNKTE.md#abgebrochene-bestellungen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Abgebrochene Bestellungen im neuen Backend
<a id="abgebrochene-bestellungen"></a>
- Was: Bestellungen und Warenkörbe, die nicht abgeschlossen wurden. Ersetzt das klassische Modul „Abbruch-Analyse“ und die Angaben zu abgebrochenen Bestellungen (Schritt C3b7) im Abschnitt zu den Bestellungen.
- Wo: Bestellungen > Abgebrochene Bestellungen.
- Bestellungen: Liste mit Filtern für Zeit, Zahlungsart, Betrag, Shop und gesendete E-Mails, mit Export. Ein Klick öffnet Kunde und Positionen.
- Umwandeln: Die Bestellung bekommt die nächste Bestellnummer, auf Wunsch sinkt der Lagerbestand. Der Kunde hat sie nicht abgeschickt: nur umwandeln, wenn er sie bestätigt hat. Steht eine Transaktionsnummer dabei, zuerst beim Zahlungsanbieter prüfen, ob bezahlt wurde.
- Nach dem Grund fragen, Gutschein senden: mit Vorschau, an die Adresse des Kundenkontos, je Bestellung nur einmal. Für einen Gutschein braucht es einen gültigen Gutschein mit individuellen Codes. Texte: E-Mail-Vorlagen `sCANCELEDQUESTION` und `sCANCELEDVOUCHER`.
- Einwilligung: Solche E-Mails gelten in der Regel als Werbung. Nur an Kunden senden, die Werbung per E-Mail zugestimmt haben; das Backend verlangt diese Bestätigung. Keine Rechtsberatung.
- Löschen: einzeln oder mehrere ausgewählte, nach Rückfrage und endgültig. Gelöschte Bestellungen fehlen auch in den Auswertungen. Bestellungen mit Belegen bleiben erhalten.
- Auswertungen: Verlauf, Zahlungsarten, Warenkörbe, Artikel, Ausstiegsseiten, jeweils mit Zeitraum, Diagramm und Export. Warenkörbe, die in den letzten 24 Stunden geändert wurden, zählen noch nicht.
- Rechte „canceledorder“: lesen (ansehen), bearbeiten (E-Mails), löschen. Umwandeln braucht zusätzlich „order“ bearbeiten.
