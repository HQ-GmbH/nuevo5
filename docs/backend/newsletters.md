# Newsletter

Modul `newsletters` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/newsletters.md`](../admin-api/newsletters.md).

Seiten: `/newsletters` (Liste), `/newsletters/new`, `/newsletters/{id}`, `/newsletters/recipients` (Empfänger) und `/newsletters/groups` (Empfängergruppen und Absender). Der Menüeintrag „Newsletter“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden sind: Newsletter anlegen, bearbeiten, duplizieren, löschen, Vorschau, Testmail, Empfänger aus Kundengruppen, Empfängergruppen und Customer Streams, Termin, Freigabe, Archiv im Shop, Empfänger, Gruppen, Absender und Auswertung.
- Anders: Die Adresse eines Empfängers lässt sich nicht ändern, denn Einwilligung und Bestätigung gelten nur für die alte. Entferne den Empfänger und füge die neue Adresse hinzu.
- Neu: Versand im Hintergrund mit Fortschritt, Zurücknehmen der Freigabe, Zahl der Empfänger vor der Freigabe, Kennzeichen für bestätigte Anmeldungen, Zahl der nicht zustellbaren Adressen, eigene Überschrift, Prüfung der Texte beim Speichern und Schutz gegen gleichzeitiges Bearbeiten.
- Vorschau und Testmail speichern nichts. Sie zeigen den Stand des Formulars mit einem erfundenen Empfänger und einem Beispielcode statt eines Gutscheincodes. Es gilt die strengere Smarty-Richtlinie der Vorschau von E-Mail-Vorlagen.
- Ein freigegebener Newsletter lässt sich erst nach dem Zurücknehmen ändern, damit alle denselben Text erhalten.
- Der bearbeitete Text ist der erste Textblock. Weitere Inhalte (Artikel, Banner, Links, Gutschein, Inhalte von Plugins) bleiben erhalten und werden versendet, lassen sich aber nur im klassischen Modul oder im Plugin ändern.

## Versand

| Teil | Aufgabe |
|---|---|
| `Nuevo5\Components\Newsletter\NewsletterSender` | verschickt eine Portion; für beide Wege |
| `Nuevo5\Components\Newsletter\NewsletterDeliveries` | merkt je Newsletter und Adresse, dass der Versand begonnen hat (`s_nuevo5_newsletter_deliveries`, Migration 3221) |
| `Nuevo5\AdminApi\Newsletter\NewsletterRuns` | Lauf der [Hintergrundverarbeitung](background-runs.md), Art `newsletters` (`s_nuevo5_newsletter_runs`) |
| `/backend/newsletter/cron` | bisherige Cron-Adresse, funktioniert weiter |

- Kein doppelter Versand: Vor jeder E-Mail wird die Adresse für diesen Newsletter eingetragen. Ein eindeutiger Schlüssel lässt nur einen Eintrag zu, und nur wer ihn anlegt, verschickt. Das gilt auch nach einem Abbruch, bei zwei Läufen und wenn mehrere Newsletter abwechselnd verschickt werden.
- Bricht der Server genau zwischen Eintrag und Versand ab, ist offen, ob die E-Mail hinausging. Sie wird nicht wiederholt und zählt als „unklar“.
- Eine gemeinsame Sperre (`ShopLock`, `nuevo5_newsletter_send`) sorgt dafür, dass Cron-Adresse und Hintergrundverarbeitung nacheinander arbeiten. Sie endet mit der Datenbankverbindung, ein abgebrochener Aufruf blockiert also nichts.
- Vor jeder E-Mail wird geprüft, ob die Freigabe noch gilt und die Adresse noch angemeldet ist.
- Lehnt der Mailserver fünf E-Mails nacheinander ab, hält der Versand an. Die übrigen Adressen bleiben offen; „Versand fortsetzen“ macht weiter. Die Cron-Adresse versucht es frühestens nach 15 Minuten wieder. Die abgelehnten zählen als nicht zugestellt und werden nicht wiederholt.
- Der Hintergrundlauf verschickt bis zu 100 E-Mails oder arbeitet 20 Sekunden je Schritt. `MailCampaignsPerCall` („E-Mails je Durchlauf“) begrenzt die Cron-Adresse je Aufruf und den Hintergrundlauf je Minute; gezählt werden alle Newsletter beider Wege zusammen.
- Wird ein Newsletter während des Versands zurückgenommen und neu freigegeben, endet die laufende Portion. Die Übrigen erhalten den neuen Text.
- Der Termin gilt in der Zeit von PHP, nicht in der der Datenbank.
- Gespeichert wird nur ein Hash der Adresse. Er wird mit dem Newsletter gelöscht. Beim Update werden die Empfänger angefangener Newsletter übernommen; für fertige ist die Zahl der Zustellungen nicht bekannt.
- Plugins: Die E-Mails entstehen weiter mit den öffentlichen Methoden von `Shopware_Controllers_Backend_Newsletter` (`getMailingEmails`, `getMailingUserByEmail`, `initTemplate`, `trackFilter` …), Hooks darauf laufen in beiden Wegen. Neu ist `fillMail()`. `s_campaigns_mailaddresses.lastmailing` wird weiter gesetzt.

## Öffnungen und Klicks

- Grundeinstellung „Öffnungen und Klicks zählen“ (`nuevo5NewsletterTracking`): bei neuen Installationen aus, nach einem Update an wie bisher.
- Aus: kein Zählbild, keine Kennung in den Links, Aufrufe mit alter Kennung zählen nicht. Bestellungen lassen sich dem Newsletter dann nicht zuordnen.
- Ob für das Zählen eine Einwilligung nötig ist, prüft der Betreiber. Backend und Einstellung weisen darauf hin.

## Hinweise

- `s_campaigns_mailings.groups` ist serialisiertes PHP. `NewsletterRecipients` liest und schreibt es im bisherigen Aufbau; Klassen werden beim Lesen nicht zugelassen.
- Von Hand hinzugefügte Empfänger sind als „nicht bestätigt“ gekennzeichnet. Das Datum der Bestätigung lässt sich nicht von Hand setzen.
- Emojis lassen sich in den Tabellen des Newsletters nicht speichern; das Formular meldet das am Feld.
- Prüfen von Hand: Newsletter an eine kleine Testgruppe freigeben, während des Versands zurücknehmen und erneut freigeben; jede Adresse erhält ihn genau einmal.
