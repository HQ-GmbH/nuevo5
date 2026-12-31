# Vorgaben für neue Shops

## CHANGELOG: Hinzugefügt
- **Abgebrochene Bestellungen: Hinweis auf feste Angaben** (2026-12-31; neu `engine/Nuevo5/AdminApi/Order/FixedVoucherDetails.php`, geändert `engine/Nuevo5/AdminApi/Order/CancelledOrderContact.php`, `engine/Nuevo5/AdminApi/MailTemplate/MailTemplateRenderer.php`, `admin-app/src/features/cancelled-orders/`, `docs/admin-api/openapi/cancelled-orders.yaml`): Stehen in der E-Mail-Vorlage Beträge, Fristen oder Daten fest im Text, nennt sie der Dialog vor dem Senden. Die Admin-API liefert sie als `fixedDetails`.
  *Abandoned orders: the dialog points out amounts, periods and dates that are written out in the mail template.*

## CHANGELOG: Geändert
- **Installer ohne Beispielangaben** (2026-12-31; neu `recovery/install/src/Service/RequiredFields.php`, geändert `recovery/install/templates/configuration.php`, `recovery/install/src/app.php`, `recovery/install/src/Command/InstallCommand.php`, `recovery/install/src/Service/AdminService.php`): Shopname, E-Mail-Adressen, Name, Benutzername und Passwort sind nicht mehr vorausgefüllt und müssen angegeben werden, im Browser und auf der Konsole. Ohne Rückfragen (`--no-interaction`) bricht die Konsole mit der Liste der fehlenden Optionen ab, bevor sie etwas ändert. `sw:admin:create` und `make init` bleiben gleich.
  *Installer: no example values any more; shop name, email addresses, user name and password are required.*
- **Unsichtbarer Spamschutz in neuen Shops** (2026-12-31; Migration `3346-invisible-spam-protection.php`): Kontaktformular, Bewertungen, Blog-Kommentare, Weiterempfehlen, Registrierung, Newsletter, „Passwort vergessen“ und „Benachrichtigen, wenn verfügbar“ verwenden „Honeypot“. Bestehende Shops und Umstiege behalten ihre Einstellung.
  *New shops use the invisible spam protection for all forms; existing shops keep their settings.*
- **Gutschein-E-Mail zu abgebrochenen Bestellungen** (2026-12-31; Migration `3347-voucher-mail-validity.php`, `recovery/install/data/sql/en.sql`, `engine/Nuevo5/AdminApi/MailTemplate/MailSampleData.php`): In neuen Shops nennt sie das Enddatum des gewählten Gutscheins statt immer „2 Monate“. Bestehende Vorlagen bleiben unverändert.
  *New shops: the voucher mail names the end date of the chosen voucher instead of "2 months".*
- **„Fehlende Bilder“ im Menü** (2026-12-31; `admin-app/src/features/missing-images/module.ts`): im neuen Backend unter „Artikel“, für Rollen mit dem Recht, Artikel anzusehen.
  *Missing pictures: now in the menu "Articles" of the new backend.*

## CHANGELOG: Behoben
- **PHP 8.5** (2026-12-31; `engine/Nuevo5/Components/Http/PublicDownload.php`): veralteten Aufruf `curl_close()` entfernt; er hatte seit PHP 8.0 keine Wirkung.
  *PHP 8.5: deprecated call of `curl_close()` removed.*

## FEATURELISTE: Backend
| Abgebrochene Bestellungen: Hinweis auf feste Beträge und Fristen in der E-Mail-Vorlage; Gutschein-E-Mail nennt in neuen Shops das Enddatum des Gutscheins | umgesetzt | Betreiber | 2026-12-31 | [Vorgaben für neue Shops](docs/handbuch/STICHPUNKTE.md#vorgaben-neue-shops) |
| Neue Shops: Installer ohne Beispielangaben, unsichtbarer Spamschutz für alle Formulare | umgesetzt | Betreiber | 2026-12-31 | [Vorgaben für neue Shops](docs/handbuch/STICHPUNKTE.md#vorgaben-neue-shops) |

## HANDBUCH: Betreiberinnen und Betreiber
### Vorgaben für neue Shops
<a id="vorgaben-neue-shops"></a>
- Installer: schlägt weder Namen noch E-Mail-Adressen, Benutzername oder Passwort vor. Alle Felder sind Pflicht. Konsole mit `--no-interaction`: `--shop-name`, `--shop-email`, `--shop-locale`, `--admin-username`, `--admin-password`, `--admin-email`, `--admin-name`, `--admin-locale` angeben (die `--admin-…` nicht mit `--skip-admin-creation`).
- Spamschutz: neue Shops verwenden für alle Formulare „Honeypot“, ein unsichtbares Feld, das nur Programme ausfüllen. Kunden geben nichts ein. Es hält einfache Programme ab, gezielte nicht. Ändern: „Einstellungen“, dort nach „Captcha“ oder „Schutz“ suchen.
- Newsletter: Ist ein Schutz eingestellt, führt die Anmeldung in der Fußzeile auf die Newsletter-Seite und wird dort abgeschlossen. Wer die Anmeldung direkt in der Fußzeile möchte, schaltet den Schutz der Newsletter-Anmeldung aus.
- Gutschein-E-Mail zu abgebrochenen Bestellungen: nennt Wert und Enddatum des gewählten Gutscheins. Hat er kein Enddatum, steht keine Frist in der E-Mail.
- Bestehende Shops und Umstiege: Spamschutz und E-Mail-Vorlagen bleiben, wie sie sind. In der alten Gutschein-Vorlage steht fest „2 Monate“; ersetzen durch `{$sVouchervalidto|date_format:"%d.%m.%Y"}`.
- Hinweis vor dem Senden: Der Dialog nennt Beträge, Fristen und Daten, die fest in der Vorlage stehen, auch bei der Rückfrage (die mitgelieferte verspricht fest 5,00 €).
