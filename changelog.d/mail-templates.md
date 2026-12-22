# E-Mail-Vorlagen

## CHANGELOG: Hinzugefügt
- **E-Mail-Vorlagen im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/MailTemplateController.php`, `MailTemplatePreviewController.php`, `MailTemplateAttachmentController.php`, `Form/MailTemplateInput.php`, `engine/Nuevo5/AdminApi/MailTemplate/`, `admin-app/src/features/mail-templates/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/mail-templates.xml`, `docs/admin-api/openapi/_common.yaml`, `admin-app/src/api/client.ts`, `admin-app/src/i18n/shared.ts`): Vorlagen nach Gruppen mit verständlichen Namen, Vorschau als Standard und Quelltext als zweiter Reiter, Variablen zum Einfügen, Anhänge je Shop, Duplizieren auch von Vorlagen des Shops, Testmail an eine eingegebene Adresse. Vorschau und Testmail enthalten nur erfundene Daten. Fehler in Vorlagen fallen vor dem Speichern auf.
  *New backend: mail templates (preview) in groups with readable names; preview first, source second; variables, attachments per shop, copies and test mails. Previews and test mails contain invented data only, and mistakes are reported before saving.*

## FEATURELISTE: Backend
| E-Mail-Vorlagen im neuen Backend (Vorschau): Vorschau mit erfundenen Daten je Shop, Quelltext mit Variablen, Anhänge, Übersetzung, Testmail, Fehlerprüfung | in Arbeit | Betreiber | 2026-12-22 | [E-Mail-Vorlagen](docs/handbuch/STICHPUNKTE.md#backend-e-mail-vorlagen) |

## HANDBUCH: Betreiberinnen und Betreiber
### E-Mail-Vorlagen im neuen Backend
<a id="backend-e-mail-vorlagen"></a>
- Was: Texte aller E-Mails, die der Shop verschickt: Bestellbestätigung, Statusmails, Belege, Anmeldung, Newsletter und eigene Vorlagen.
- Wo: Menüeintrag „E-Mail-Vorlagen“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Vorschau: zeigt die E-Mail mit erfundenen Daten so, wie sie im gewählten Shop aussieht, auch vor dem Speichern. Echte Kundendaten erscheinen nie.
- Quelltext: HTML-Fassung und Textfassung mit Zeilennummern und einer Liste der Variablen zum Einfügen.
- Fehler: Kann der Shop eine Vorlage nicht verarbeiten, nennt die Seite Feld und Zeile. Speichern geht dann nur nach einer Rückfrage, weil die E-Mail sonst nicht ankommt.
- Testmail: geht an eine Adresse, die du eingibst, mit „[Test]“ im Betreff; höchstens 20 je Stunde.
- Anhänge: Dateien aus der Medienverwaltung für alle Shops oder einen Shop. Änderungen gelten sofort.
- Eigene Vorlagen lassen sich umbenennen und löschen, Vorlagen des Shops nicht. Duplizieren geht bei allen.
- Umbenennen: Cronjobs übernehmen den neuen Namen, Plugins nicht.
- Emojis: gehen nur in der HTML-Fassung, als Zeichencode wie `&#128512;`.
- Rechte: Ressource `mail`.
