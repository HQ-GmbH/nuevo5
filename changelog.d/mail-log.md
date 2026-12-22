# E-Mail-Protokoll, Bewertungen, Benachrichtigungen

## CHANGELOG: Hinzugefügt
- **E-Mail-Protokoll im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/MailLog/`, `engine/Nuevo5/AdminApi/Controller/MailLogController.php`, `engine/Nuevo5/AdminApi/Http/FrameResponse.php`, `engine/Nuevo5/AdminApi/Cronjob/CronjobSummary.php`, `admin-app/src/features/mail-log/`, Migration 3211; geändert `engine/Nuevo5/AdminApi/Http/ResponseFactory.php`): Gesendete E-Mails mit Suche, Filtern und Export, Anzeige ohne Skripte und klickbare Links, externe Bilder erst nach Zustimmung, erneutes Senden mit Nennung der Empfänger, Löschen und Einstellungen samt automatischem Löschen.
  *New backend: mail log with search, filters and export; mails are shown without scripts and working links, external pictures only after consent; sending again names the recipients; deleting and settings including automatic deletion.*
- **Bewertungen im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Review/`, `engine/Nuevo5/AdminApi/Controller/ReviewController.php`, `admin-app/src/features/reviews/`): Freigeben, ausblenden, beantworten und löschen; Text und Sterne bleiben unverändert. Das Merkmal „Verifizierter Kauf“ wird erklärt und mit der Bestellung belegt.
  *New backend: approve, hide, answer and delete reviews; text and stars stay unchanged; the mark “verified purchase” is explained and shown with its order.*
- **Benachrichtigungen bei Verfügbarkeit im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/StockNotification/`, `engine/Nuevo5/AdminApi/Controller/StockNotificationController.php`, `admin-app/src/features/stock-notifications/`, Migration 3211): Gewünschte Artikel mit dem Grund für ausstehende E-Mails, Anmeldungen mit Suche und Export, Aufbewahrung nach der E-Mail in Tagen.
  *New backend: articles customers wait for with the reason why no mail went out yet, registrations with search and export, retention after the mail in days.*

## CHANGELOG: Behoben
- **Benachrichtigung bei Verfügbarkeit** (2026-12-22; `engine/Shopware/Plugins/Default/Frontend/Notification/Bootstrap.php`): Wartete mehr als eine Person auf denselben Artikel, bekam nur die erste eine E-Mail. Jetzt bekommen alle eine, auch bei mehrfacher Anmeldung derselben Adresse genau eine. Eine abgelehnte Adresse bricht den Lauf nicht mehr ab. Nach einem Tippfehler in Adresse oder Captcha ist ein neuer Versuch möglich, „bereits angemeldet“ wird für Varianten richtig erkannt, und der Bestätigungslink nimmt nur eigene Codes an.
  *Availability notification: if several customers waited for the same article, only the first got a mail; now all of them do, exactly one even if an address was registered several times. A refused address no longer stops the run, a typing error no longer blocks a second attempt, “already registered” is recognized for variants, and the confirmation link accepts its own codes only.*
- **Datum der Antwort auf Bewertungen** (2026-12-22; `engine/Shopware/Models/Article/Vote.php`): Ohne Antwort speicherte das Modell das heutige Datum statt keines.
  *Date of the answer to a review: without an answer, the model stored today's date instead of none.*

## CHANGELOG: Sicherheit und Datenschutz
- **Aufbewahrung** (2026-12-22; Migration 3211): Neue Installationen löschen Einträge des E-Mail-Protokolls nach 365 Tagen und benachrichtigte Anmeldungen nach 30 Tagen. In bestehenden Shops ändert sich nichts von selbst; die neuen Seiten empfehlen, beides einzuschalten.
  *Retention: new installations delete mail log entries after 365 days and notified registrations after 30 days. Existing shops keep their behaviour; the new pages recommend switching both on.*

## FEATURELISTE: Backend
| E-Mail-Protokoll im neuen Backend: Suche, Filter, Export, sichere Anzeige ohne klickbare Links, erneut senden, automatisch löschen | in Arbeit | Betreiber | 2026-12-22 | [E-Mail-Protokoll](docs/handbuch/STICHPUNKTE.md#backend-mail-protokoll) |
| Bewertungen im neuen Backend: freigeben, ausblenden, beantworten, löschen, Merkmal „Verifizierter Kauf“ mit Bestellung | in Arbeit | Betreiber | 2026-12-22 | [Bewertungen](docs/handbuch/STICHPUNKTE.md#backend-bewertungen) |
| Benachrichtigungen bei Verfügbarkeit im neuen Backend: gewünschte Artikel mit Grund für ausstehende E-Mails, Anmeldungen, Aufbewahrung | in Arbeit | Betreiber | 2026-12-22 | [Benachrichtigungen](docs/handbuch/STICHPUNKTE.md#backend-benachrichtigungen) |

## HANDBUCH: Betreiberinnen und Betreiber
### E-Mail-Protokoll im neuen Backend
<a id="backend-mail-protokoll"></a>
- Was: Kopien der E-Mails, die der Shop verschickt hat, zum Nachsehen und erneuten Senden. Das Protokoll ist ab Werk aus; einschalten unter „Einstellungen“ auf der Seite.
- Wo: Menüeintrag „E-Mail-Log“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Links in E-Mails sind nicht anklickbar, geheime Teile stehen als Punkte da. Wer das Protokoll lesen darf, könnte sonst fremde Passwörter zurücksetzen.
- Bilder anderer Server lädt die Seite erst nach „Bilder laden“.
- Erneut senden: Die Rückfrage nennt die Empfänger, andere Adressen sind möglich. E-Mails mit persönlichen Links gehen nur an ihre ursprünglichen Empfänger. Anhänge der Vorlage sind die von heute.
- Datenschutz: Das Protokoll enthält personenbezogene Daten. Aufbewahrung in Tagen festlegen und das automatische Löschen einschalten; die Frist gehört ins Verzeichnis der Verarbeitungstätigkeiten.
- Rechte: Ressource `maillog` mit `read`, `resend` und `manage` (löschen, Einstellungen).

### Bewertungen im neuen Backend
<a id="backend-bewertungen"></a>
- Was: Bewertungen prüfen, freigeben, ausblenden, beantworten und löschen.
- Wo: Menüeintrag „Bewertungen“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Text, Sterne und Name lassen sich nicht ändern. Nur gute Bewertungen freizugeben kann irreführend sein (§ 5 UWG).
- „Verifizierter Kauf“ vergibt nur der Shop, anhand einer Bestellung. Ohne Merkmal ist eine Bewertung nicht geprüft, aber nicht unbedingt falsch.
- Die Antwort steht öffentlich unter der Bewertung. Die Person bekommt dazu keine E-Mail.
- Rechte: Ressource `vote` mit `read`, `accept` (freigeben), `comment` (antworten) und `delete`.

### Benachrichtigungen bei Verfügbarkeit im neuen Backend
<a id="backend-benachrichtigungen"></a>
- Was: Wer auf welchen ausverkauften Artikel wartet. Die E-Mail schickt der Cronjob „Verfügbarkeits-Benachrichtigung“, sobald der Artikel wieder da ist.
- Wo: Menüeintrag „E-Mail Benachrichtigung“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Die Liste nennt je Artikel, warum noch keine E-Mail hinausgeht: Bestand fehlt, Artikel inaktiv, Benachrichtigung beim Artikel aus.
- Aufbewahrung: Nach der E-Mail wird die Adresse nicht mehr gebraucht; empfohlen sind 30 Tage. 0 = nie löschen (Vorgabe in bestehenden Shops).
- Seit diesem Stand bekommen alle Wartenden eine E-Mail, nicht nur die erste Person je Artikel. Wer früher leer ausging, gilt im Shop als benachrichtigt und bekommt keine mehr.
- Rechte: Ressource `notification` mit `read` und `delete` (löschen, Aufbewahrung).

### Bewertungen: Verifizierter Kauf (R8b)
- **Neues Backend (seit 22.12.2026):** Die Bewertungsverwaltung gibt es auch dort und in der Admin-API, siehe [Bewertungen im neuen Backend](#backend-bewertungen). Der frühere Hinweis, sie fehle noch, ist überholt.
