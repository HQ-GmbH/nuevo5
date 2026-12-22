# E-Mail-Vorlagen

Modul `mail-templates` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/mail-templates.md`](../admin-api/mail-templates.md).

Seiten: `/mail-templates` (Liste nach Gruppen) und `/mail-templates/{id}`. Der Menüeintrag „E-Mail-Vorlagen“ öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Funktionen sind vorhanden: Gruppen für Bestellstatus, Zahlungsstatus, System, Belege und eigene Vorlagen, Anlegen, Duplizieren, Löschen, Absender, Betreff, Text und HTML, Variablen, Vorschau, Testmail, Anhänge je Shop, Freitextfelder, Übersetzung.
- Die Vorschau ist der Standard, der Quelltext ein zweiter Reiter. Technische Namen wie `sORDER` haben eine verständliche Bezeichnung und eine Erklärung, wann der Shop die Mail verschickt.
- Vorschau und Testmail zeigen den Stand im Formular, auch vor dem Speichern, für jeden Shop, auch vor dessen Freischaltung, mit dessen Übersetzung, Einstellungen und Theme.
- Die Testmail ging an die Adresse des Shops; jetzt muss die Adresse eingegeben werden.
- Duplizieren geht auch bei Vorlagen des Shops. Die Kopie enthält Anhänge, Übersetzungen und Freitextfelder.
- Löschen prüft auf dem Server, ob ein Cronjob die Vorlage nutzt (`s_crontab.inform_template`), und entfernt die Übersetzungen mit.
- Beim Umbenennen einer eigenen Vorlage übernehmen Cronjobs, die sie nutzen, den neuen Namen.
- Ein Anhang, der für einen Shop gilt, kann wieder für alle Shops gelten.
- Fehler in Smarty-Texten fallen beim Speichern auf, mit Feld und Zeile. Nach einer Rückfrage lassen sie sich trotzdem speichern, z. B. für Funktionen eines Plugins, das gerade nicht aktiv ist. Übersetzungen prüft der gemeinsame Dialog nicht; nach dem Speichern zeigt die Vorschau deshalb den übersetzten Shop und meldet Fehler dort.

## Erfundene Daten

`s_core_config_mails.context` kann Angaben aus einer verschickten Mail enthalten. Die Admin-API gibt sie nie aus. `MailTemplate\MailSampleData` verwendet davon nur den Aufbau: welche Variablen es gibt, nicht ihren Inhalt. So sind auch Variablen von Plugins bekannt. Für die Vorlagen des Shops sind passende Werte hinterlegt, z. B. eine Bestellung mit zwei Positionen; alle anderen Werte entstehen nach dem Namen der Variable. Eine Kopie speichert die erfundenen Daten, nicht die des Originals.

Neue Vorlagen des Kerns brauchen einen Eintrag in `MailSampleData::known()`; `MailTemplateApiTest::testPreviewOfAllTemplates` prüft, dass jede Vorlage der Installation eine Vorschau hat.

## Erstellen der Mail

`MailTemplate\MailTemplateRenderer` benutzt `Shopware_Components_TemplateMail::createMail()`, damit Ereignisse, Theme, Übersetzung und Rückfall auf den übergeordneten Shop wie im Shop wirken. Die Vorlage ist dabei eine Kopie, die Doctrine nicht kennt: Der Kern schreibt sonst die Daten jeder Mail in die Vorlage. Plugins können über `TemplateMail_CreateMail_MailContext` weiterhin eigene Werte ergänzen; sie sollten dafür keine Kundendaten nehmen, wenn die Mail keine Bestellung enthält.

Smarty läuft mit der Sicherheitsrichtlinie des Kerns und weiteren Einschränkungen (`MailTemplate\MailPreviewEngine`), weil hier Texte ausgeführt werden, die noch niemand gespeichert hat: keine PHP-Funktionen, die andere Funktionen aufrufen, keine statischen Klassen außer `DateTime`, keine Konstanten, keine Tags, die Controller aufrufen oder Dateien und Adressen lesen. Einstellungen des Shops zeigt die Vorschau nur, wenn sie in Mails gehören (`MailPreviewSettings::VISIBLE`); alle anderen erscheinen als `[Name]`. Die Prüfung beim Speichern verwendet die Richtlinie des Shops ohne diese Einschränkungen und führt nichts aus. Eine Vorlage kann deshalb im Shop funktionieren, obwohl die Vorschau sie ablehnt; die Seite sagt das.

Die Vorschau im Browser steht in einem Rahmen ohne Skripte, Formulare und Links (`SandboxPreview`).

## Testmail

`MailTemplate\MailTestSender` begrenzt auf 20 Testmails je Benutzer und Stunde. Gezählt werden die Einträge im Log des Backends (`s_core_log`), unter einer Sperre und vor dem Versand, also auch Fehlversuche. Der Empfänger steht nicht im Log. Die Mail trägt `[Test]` im Betreff und fehlt im Mail-Log, das für Mails an Kundinnen und Kunden gedacht ist. In Tests ersetzt `MailTestSender::$transport` den Mailserver.

## Speichern

`changed` ist eine Prüfsumme über Texte und Freitextfelder, denn die Tabelle hat keine Änderungszeit. Eine Mail, die der Shop zwischendurch verschickt, ändert sie nicht. Name, Art und Status von Vorlagen des Shops sind nicht änderbar: Der Shop findet sie über den Namen.

Die Tabelle verwendet den Zeichensatz `utf8` von MySQL. Emojis würden darin ohne Fehlermeldung zu Fragezeichen, deshalb lehnt die API sie mit `characters` ab. In HTML gehen sie als Zeichencode. Nach einer Umstellung der Tabelle auf `utf8mb4` entfällt die Prüfung von selbst.
