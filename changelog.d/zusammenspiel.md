# Zusammenspiel der neuen Module

## CHANGELOG: Behoben
- **Backend bleibt bei fehlerhaften Mail-Einstellungen erreichbar** (2026-12-22; `engine/Nuevo5/AdminApi/Controller/OrderStatusController.php`, `engine/Shopware/Components/DependencyInjection/admin-api/orders.xml`): Die Admin-API erzeugte den Mailversand bisher bei jeder Anfrage, auch bei der Anmeldung. Jetzt entsteht er erst, wenn eine Statusmail gebraucht wird.
  *The new backend stays reachable with broken mail settings.*
- **E-Mail-Protokoll findet bekannte Empfänger** (2026-12-22; `engine/Shopware/Bundle/MailBundle/Service/LogService.php`): War ein Empfänger schon gespeichert, konnte das Schreiben des Protokolls an der doppelten Adresse scheitern.
  *The mail log finds recipients that are known already.*
- **Klassisches Backend: Anfrage ohne CSRF-Token** (2026-12-22; `engine/Shopware/Components/CSRFTokenValidator.php`): Sie wird jetzt mit der üblichen Meldung abgelehnt statt mit einem PHP-Fehler.
  *A backend request without CSRF token is refused with the usual message instead of a PHP error.*
