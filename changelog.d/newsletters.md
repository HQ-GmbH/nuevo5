# Newsletter

## CHANGELOG: Hinzugefügt
- **Newsletter im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Newsletter/`, `engine/Nuevo5/AdminApi/Controller/NewsletterController.php`, `NewsletterRecipientController.php`, `admin-app/src/features/newsletters/`): Editor, Vorschau und Testmail ohne Speichern, Empfängerauswahl mit Anzahl, Termin, Freigabe und Zurücknehmen, Duplizieren, Empfänger mit Kennzeichen für bestätigte Anmeldungen, Gruppen, Absender und Auswertung.
  *New backend: newsletters with editor, preview, test mail, recipients, schedule, release and statistics.*
- **Newsletter-Versand im Hintergrund** (2026-12-22; neu `engine/Nuevo5/Components/Newsletter/`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterRuns.php`, `_sql/migrations/3221-newsletter-deliveries.php`; geändert `engine/Shopware/Controllers/Backend/Newsletter.php`): zusätzlich zur Cron-Adresse, mit gemeinsamer Sperre. Jede Adresse erhält einen Newsletter höchstens einmal, auch nach einem Abbruch.
  *Newsletters are also sent in the background; every address gets a newsletter at most once, even after an interruption.*
- **Öffnungen und Klicks in Newslettern abschaltbar** (2026-12-22; Grundeinstellung `nuevo5NewsletterTracking`; `engine/Shopware/Controllers/Backend/Newsletter.php`, `engine/Shopware/Plugins/Default/Frontend/Statistics/Bootstrap.php`): bei neuen Installationen aus, nach einem Update wie bisher an.
  *Counting opened newsletters and clicks can be switched off; off for new installations.*

## CHANGELOG: Geändert
- **Testmails des klassischen Newsletter-Moduls** (2026-12-22; `engine/Shopware/Controllers/Backend/Newsletter.php`): neutrale Angaben für Adressen, die keine Empfänger sind, Beispielcode statt eines Gutscheincodes; nötig ist das Recht `newslettermanager` / `write`.
  *Test mails of the classic newsletter module use neutral data and an example voucher code and need the privilege to write.*
- **Klassisches Newsletter-Modul** (2026-12-22; `engine/Shopware/Controllers/Backend/NewsletterManager.php`): Löschen entfernt auch die Zustelldaten.
  *Deleting a newsletter also removes its delivery records.*

## FEATURELISTE: Backend
| Newsletter im neuen Backend mit Vorschau, Testmail, Versand im Hintergrund und Auswertung | in Arbeit | Betreiber | 2026-12-22 | [Newsletter](docs/handbuch/STICHPUNKTE.md#newsletter-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Newsletter im neuen Backend
<a id="newsletter-backend"></a>
- Wo: Marketing > Newsletter; dort auch „Empfänger“ und „Gruppen und Absender“.
- Ablauf: Text schreiben, Empfänger wählen, Vorschau und Testmail prüfen, speichern, freigeben. Vor der Freigabe steht, wie viele Adressen den Newsletter erhalten.
- Termin: Ohne Termin beginnt der Versand sofort nach der Freigabe, sonst zum gewählten Zeitpunkt.
- Versand: Der Shop verschickt im Hintergrund, du kannst die Seite verlassen. Dafür muss der Cronjob des Shops laufen. Die bisherige Cron-Adresse für Newsletter funktioniert weiter.
- Zurücknehmen: Es geht keine weitere E-Mail hinaus. Nach einer neuen Freigabe erhalten ihn nur die, die ihn noch nicht haben.
- Niemand erhält einen Newsletter doppelt. Wurde der Versand unterbrochen, kann eine Adresse als „unklar“ zählen; sie wird nicht noch einmal angeschrieben.
- Tempo: „E-Mails je Durchlauf“ in den Grundeinstellungen unter „Newsletter“ begrenzt den Versand, im Hintergrund je Minute. Beachte die Grenzen deines E-Mail-Anbieters.
- Hält der Versand an, weil der Mailserver ablehnt, prüfe die E-Mail-Einstellungen und wähle „Versand fortsetzen“.
- Empfänger: „Bestätigt“ heißt, dass die Anmeldung per E-Mail bestätigt wurde (Double-Opt-in). Von Hand hinzugefügte Adressen sind nicht bestätigt; du brauchst einen eigenen Nachweis der Einwilligung.
- Öffnungen und Klicks: Schalter in den Grundeinstellungen unter „Newsletter“. Kläre vor dem Einschalten, ob du eine Einwilligung brauchst. Ohne das Zählen gibt es auch keinen Umsatz je Newsletter.
- Rechte: `newslettermanager` mit `read`, `write`, `delete`.

## HANDBUCH: Entwicklung und Betrieb
### Newsletter-Versand
- Aufbau, Sperre, Zustelldaten und Hooks: `docs/backend/newsletters.md`; Endpunkte: `docs/admin-api/newsletters.md`.
- Läufe der Art `newsletters` verarbeitet der Cronjob „Nuevo5BackgroundRuns“ oder `nuevo5:runs:work`.
