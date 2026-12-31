# Widerrufe ohne Bestellung, bestätigte Newsletter-Adressen, geschützte Protokolleinträge

## CHANGELOG: Hinzugefügt
- **Widerrufe ohne Bestellung** (2026-12-31; `engine/Nuevo5/AdminApi/Controller/UnassignedWithdrawalController.php`, `engine/Nuevo5/Components/Withdrawal/WithdrawalService.php`, `admin-app/src/features/orders`, Migration 3350): Das neue Backend listet Widerrufe, zu denen keine Bestellung passt, mit Suche, Status und Hinweis auf der Startseite. Sie lassen sich einer Bestellung zuordnen; die Angaben des Kunden bleiben unverändert.
  *Withdrawals without a matching order: list, status, assignment to an order and hint on the start page.*
- **Newsletter nur an bestätigte Adressen** (2026-12-31; `engine/Nuevo5/Components/Newsletter/NewsletterRecipients.php`, `engine/Nuevo5/AdminApi/Newsletter`, Migration 3351): Schalter je Newsletter, bei neuen an, bei vorhandenen aus.
  *Newsletters can leave out unconfirmed addresses; on for new newsletters, off for existing ones.*

## CHANGELOG: Geändert
- **Klassisches Log-Modul** (2026-12-31; `engine/Shopware/Controllers/Backend/Log.php`, `engine/Nuevo5/AdminApi/Audit/BackendLogDeletion.php`): Einträge über Exporte von Kundendaten und über Löschungen lassen sich nicht mehr löschen, jede Löschung hinterlässt einen Eintrag. Es gelten dieselben Regeln wie im neuen Backend.
  *Ext JS log module: entries about exports of customer data and about deletions are kept, as in the new backend.*
- **Newsletter ohne Empfänger** (2026-12-31; `engine/Shopware/Controllers/Backend/NewsletterManager.php`, `engine/Nuevo5/Components/Newsletter/NewsletterSender.php`): Das klassische Backend gibt sie nicht mehr frei und nennt den Grund. Findet der Versand keine Adresse, wird der Newsletter wieder zum Entwurf statt „versendet“. Bei Newslettern nur an bestätigte Adressen stimmt die Zahl der Empfänger auch im klassischen Backend.
  *Newsletters without recipients cannot be released in the Ext JS backend and are no longer marked as sent.*

## FEATURELISTE: Backend
| Widerrufe ohne passende Bestellung: Liste mit Suche, Status, Zuordnung zu einer Bestellung und Hinweis auf der Startseite (neues Backend) | umgesetzt | Betreiber | 2026-12-31 | [Widerrufsfunktion](docs/handbuch/STICHPUNKTE.md#widerrufsfunktion) |
| Newsletter nur an bestätigte Adressen, Schalter je Newsletter (neues Backend) | umgesetzt | Betreiber | 2026-12-31 | [Newsletter](docs/handbuch/STICHPUNKTE.md#newsletter-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Widerrufsfunktion
- Widerrufe ohne Bestellung (seit 2026-12-31): Hat sich jemand bei der Bestellnummer vertippt, steht der Widerruf im neuen Backend unter Bestellungen > „Widerrufe ohne Bestellung“. Die Startseite weist darauf hin, solange einer offen ist. Mit „Zuordnen“ wählst du die Bestellung aus Vorschlägen oder über die Suche; der Widerruf steht danach auf der Seite der Bestellung. „Zuordnung aufheben“ nimmt es dort zurück. Die Angaben des Kunden bleiben unverändert, eine E-Mail geht nicht hinaus.
- Lässt sich keine Bestellung finden, kläre es mit dem Kunden und markiere den Widerruf als bearbeitet. Auch Widerrufe gelöschter Bestellungen stehen in dieser Liste. Automatisch gelöscht wird kein Widerruf.
- Nach dem Update können hier ältere Widerrufe als offen erscheinen, die du schon erledigt hast. Markiere sie als bearbeitet.

### Newsletter im neuen Backend
- „Nur bestätigte Adressen“ (seit 2026-12-31): Der Newsletter geht nur an Adressen, die ihre Anmeldung per E-Mail bestätigt haben. Bei neuen Newslettern und Kopien ist der Schalter an, bei den vorhandenen bleibt er aus. Das gilt auch für Newsletter aus dem klassischen Backend; ändern lässt er sich nur im neuen.
- Verlangt dein Shop für die Newsletter-Anmeldung keine Bestätigung, gibt es keine bestätigten Adressen. Der Newsletter lässt sich dann nicht freigeben, auch nicht im klassischen Backend. Schalte die Bestätigung in den Grundeinstellungen ein. Den Schalter solltest du nur ausschalten, wenn du für die übrigen Adressen einen eigenen Nachweis der Einwilligung hast.

### Protokolle
- Einträge über Exporte von Kundendaten und über Löschungen bleiben bis zum Ende ihrer Aufbewahrungsfrist, seit 2026-12-31 auch im klassischen Log-Modul.
