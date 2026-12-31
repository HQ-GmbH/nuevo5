# Newsletter-Anmeldung in der Fußzeile

## CHANGELOG: Geändert
- **Newsletter-Anmeldung in der Fußzeile in einem Schritt** (2026-12-31; `themes/Frontend/Bare/frontend/index/footer-navigation.tpl`, `themes/Frontend/Bare/frontend/_includes/privacy.tpl`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/footer.less`, `engine/Shopware/Controllers/Frontend/Newsletter.php`): Mit dem Spamschutz „Honeypot“ enthält das Formular in der Fußzeile das unsichtbare Feld, und die Anmeldung ist mit einem Klick erledigt. Verlangt der Shop die Zustimmung zum Datenschutz, steht das Kästchen dort. Andere Schutzarten und Themes mit eigenem Formular führen wie bisher auf die Newsletter-Seite.
  *Newsletter: with the protection "Honeypot" the form in the footer needs only one step; other protections and themes with their own form lead to the newsletter page as before.*

## HANDBUCH: Betreiberinnen und Betreiber
### Newsletter-Anmeldung in der Fußzeile
<a id="newsletter-fusszeile"></a>
- Spamschutz „Honeypot“ oder „Kein Captcha“: Adresse in der Fußzeile eintragen und absenden genügt. Bei „Honeypot“ prüft der Shop dabei ein unsichtbares Feld, das nur Programme ausfüllen.
- Andere Schutzarten: Die Newsletter-Seite öffnet sich, dort wird die Anmeldung mit dem Captcha abgeschlossen.
- Ist die Zustimmung zum Datenschutz Pflicht, steht das Kästchen in der Fußzeile.
- Eigene Themes, die `frontend_index_footer_column_newsletter_form_field` oder `frontend_index_footer_column_newsletter_privacy` ersetzen: Fehlt im Formular `first_name_confirmation` oder das vorgeschriebene `privacy-checkbox`, bleibt es bei zwei Schritten. Für einen Schritt `{include file="widgets/captcha/honeypot.tpl"}` in das Formular aufnehmen.
