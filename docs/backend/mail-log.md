# E-Mail-Protokoll

Modul `mail-log` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/mail-log.md`](../admin-api/mail-log.md).

Seiten: `/mail-log` (Reiter „E-Mails“ und „Einstellungen“) und `/mail-log/{id}`. Der Menüeintrag „E-Mail-Log“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Schutz des Inhalts

Protokollierte E-Mails enthalten Links, die wie ein Passwort wirken (Passwort zurücksetzen, Newsletter bestätigen), und personenbezogene Daten. Deshalb bereitet `Nuevo5\AdminApi\MailLog\MailContent` den Inhalt auf dem Server auf:

- Links haben kein Ziel mehr. Ihre Adressen stehen als Text unter der E-Mail; geheime Teile sind durch `•••` ersetzt. Als geheim gelten Werte hinter bekannten Namen (`hash`, `sConfirmation`, `token` …) und lange zufällige Zeichenfolgen, auch in Adressen innerhalb einer Adresse.
- Skripte, Formularziele, Rahmen und Kommentare werden entfernt.
- Die Seite zeigt das HTML in einem Rahmen mit leerem `sandbox`. Bilder anderer Server lädt sie erst nach einem Klick auf „Bilder laden“: Der Server des Absenders erfährt sonst Zeitpunkt und IP-Adresse. Dafür öffnet der Rahmen `/content`, das als einzige Antwort der Admin-API eine eigene Content-Security-Policy hat (`Nuevo5\AdminApi\Http\FrameResponse`).
- Der Inhalt ist nicht durchsuchbar, sonst ließen sich geheime Teile mit Filtern erraten.
- Das klassische Modul folgt denselben Regeln: Es zeigt den aufbereiteten Inhalt, sortiert und filtert nicht danach (`EntityAccess`) und sendet E-Mails mit geheimen Links nur an ihre ursprünglichen Empfänger (`MailResender::mayBeSentTo()`). Auch dort hat eine E-Mail 1 bis 10 gültige Empfänger (`MailResender::addresses()`).

Die Datenbank enthält die E-Mails unverändert; nur so lassen sie sich erneut senden. Links zum Zurücksetzen des Passworts laufen ab, das Protokoll sollte trotzdem nur so lange aufbewahrt werden wie nötig.

## Erneut senden

- Die Rückfrage nennt die Empfänger und die Anhänge. Der Benutzer kann andere Adressen eintragen (bis 10), aber nicht bei E-Mails mit geheimen Links: Diese gehen nur an ihre ursprünglichen Empfänger.
- Inhalt und Absender sind die von damals, Belege der Bestellung werden wieder angehängt, solange es die Dateien gibt. Anhänge der Vorlage sind die von heute, weil das Protokoll die damaligen nicht speichert; die Rückfrage sagt das.
- Ohne gültigen Absender wird nicht gesendet. Das klassische Modul nimmt dafür `invalid@example.com`.
- Tests ersetzen `MailResender::$transport`, es geht keine E-Mail hinaus.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden: Liste, Detail, Vorschau, erneut senden, löschen, Einstellungen mit Arten, die nicht protokolliert werden.
- Neu: Spalten für Vorlage und Bestellnummer, Filter nach Zeitraum, Betreff, Absender, Empfänger, Bestellnummer und Shop (über die API auch nach Vorlage), Export, Mehrfachauswahl zum Löschen, Schalter für das automatische Löschen (Cronjob `MailLogCleanup`) mit Zustand und letztem Lauf, Anzahl und ältester Eintrag.
- Anders: Der Filter nach Empfänger ist ein Textfeld statt einer Auswahlliste aller Adressen. Der Inhalt ist nicht durchsuchbar (siehe oben).
- Neue Installationen löschen alte Einträge automatisch (365 Tage); in bestehenden Shops bleibt der Cronjob, wie er ist, und die Seite weist darauf hin.

Tabellen: `s_mail_log`, `s_mail_log_recipient`, `s_mail_log_contact`, `s_mail_log_document`. Migration 3211 ergänzt die Indizes für Sendezeit und Adresse.
