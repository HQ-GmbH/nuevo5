# Newsletter abmelden

## CHANGELOG: Hinzugefügt
- **Newsletter: Abmelden mit einem Klick im Mailprogramm** (2026-12-22; neu `engine/Nuevo5/Components/Newsletter/OneClickUnsubscribe.php`, `NewsletterUnsubscribeLinks.php`, `NewsletterUnsubscriber.php`, `engine/Nuevo5/Components/Security/InstallationSecret.php`; geändert `engine/Shopware/Kernel.php`, `engine/Nuevo5/Components/Newsletter/NewsletterSender.php`, `engine/Nuevo5/Components/Review/ReviewVerification.php`): Echte Newsletter von Shops mit https haben die Kopfzeilen `List-Unsubscribe` und `List-Unsubscribe-Post` (RFC 2369, RFC 8058). Vorschau und Testmail haben sie nicht.
  *Newsletters carry the headers for unsubscribing with one click in the mail program.*

## CHANGELOG: Geändert
- **Newsletter: Abmeldelink füllt die Adresse aus** (2026-12-22; `engine/Shopware/Controllers/Backend/Newsletter.php`, `engine/Shopware/Controllers/Frontend/Newsletter.php`, `engine/Shopware/Core/sAdmin.php`, `engine/Shopware/Plugins/Default/Frontend/Statistics/Bootstrap.php`, `themes/Frontend/Bare/newsletter/index/footer.tpl`, `themes/Frontend/Bare/newsletter/alt/index.tpl`, `themes/Frontend/Bare/frontend/newsletter/index.tpl`, `themes/Frontend/Responsive/frontend/_public/src/js/jquery.newsletter.js`): Der Link führt zum Formular mit eingetragener Adresse, ohne sie zu enthalten; abgemeldet wird erst beim Absenden. Auch die Textfassung hat jetzt einen Abmeldelink. Beim Abmelden entfallen Zusatzfelder und Zustimmung zum Datenschutz, und die in der Empfängergruppe eingegebenen Kontaktdaten werden mit entfernt.
  *The link to unsubscribe opens the form with the address filled in; the text version has the link, too.*

## CHANGELOG: Behoben
- **Newsletter: erfolgreiche Abmeldung erschien als Fehler** (2026-12-22; `themes/Frontend/Bare/frontend/newsletter/index.tpl`): Die Meldung ist jetzt grün und für Screenreader ein Status. Der Code 5 für Plugins bleibt.
  *Unsubscribing successfully is no longer shown as an error.*

## HANDBUCH: Betreiberinnen und Betreiber
### Newsletter abmelden

<a id="newsletter-abmelden"></a>
- Der Link „Vom Newsletter abmelden“ öffnet das Formular mit eingetragener Adresse. Erst das Absenden meldet ab, das Öffnen nie.
- Mailprogramme können zusätzlich einen eigenen Knopf zum Abmelden zeigen; er wirkt sofort. Dafür braucht der Shop https, und dein Mailserver muss die Kopfzeilen `List-Unsubscribe` und `List-Unsubscribe-Post` mit DKIM unterschreiben. Frage dazu deinen E-Mail-Anbieter. Ob der Knopf erscheint, entscheidet das Mailprogramm.
- Ein Passwortschutz vor dem Shop verhindert die Abmeldung per Knopf.
- Testmails und Vorschau enthalten den Link ohne Adresse und keinen Knopf.

## HANDBUCH: Plugin-Anbieter
### Newsletter-Abmeldung in Themes und Plugins

- Beim Umstieg prüfen: Überschreibt ein Theme `newsletter/index/footer.tpl`, die Textfassung `newsletter/alt/index.tpl` oder `frontend/newsletter/index.tpl`, funktioniert der Abmeldelink weiter, aber ohne eingetragene Adresse. Die neuen Variablen und Blöcke stehen in `docs/backend/newsletters.md`, Abschnitt „Für eigene Themes“.
- `Shopware_Modules_Admin_Newsletter_Unsubscribe` meldet jede Abmeldung, auch die mit einem Klick im Mailprogramm. Dabei gibt es keine Sitzung. Hooks auf `sAdmin::sNewsletterSubscription()` laufen dort nicht.
- Code 5 von `sNewsletterSubscription()` bedeutet ohne `sErrorFlag` weiter „abgemeldet“.
