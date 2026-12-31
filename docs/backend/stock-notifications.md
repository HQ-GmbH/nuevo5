# Benachrichtigungen bei Verfügbarkeit

Modul `stock-notifications` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/stock-notifications.md`](../admin-api/stock-notifications.md).

Seite: `/stock-notifications` mit den Reitern „Gewünschte Artikel“, „Anmeldungen“ und „Einstellungen“. Der Menüeintrag „E-Mail Benachrichtigung“ öffnet sie, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Ablauf

1. Eine Person trägt auf der Seite eines ausverkauften Artikels ihre Adresse ein und bestätigt sie über den Link in der E-Mail `sACCEPTNOTIFICATION`. Erst dann entsteht die Anmeldung (`s_articles_notification`).
2. Der Cronjob `notification` schickt die E-Mail `sARTICLEAVAILABLE`, sobald Artikel und Variante aktiv sind, der Artikel Benachrichtigungen erlaubt und der Bestand die Mindestabnahme erreicht. Die Liste nennt je Artikel, woran es liegt, wenn noch keine E-Mail hinausgeht.
3. Benachrichtigte Anmeldungen löscht der Shop nach der eingestellten Frist (`Nuevo5\AdminApi\StockNotification\NotificationRetention`, Einstellung `nuevo5NotificationRetentionDays`), nach jedem Lauf des Cronjobs. Neue Installationen: 30 Tage. Bestehende Shops: 0 (nie), die Seite empfiehlt eine Frist.

Die Startseite kann die gefragtesten ausverkauften Artikel als Kachel zeigen ([Startseite](dashboard.md#startseite)).

## Korrekturen im Shop

- Der Cronjob markierte nach der ersten E-Mail alle Anmeldungen zu dieser Artikelnummer als benachrichtigt, die übrigen bekamen nie eine. Jetzt gilt das je Adresse, mit Zeitpunkt (`sent_at`, Migration 3211). Wer sich mehrfach für denselben Artikel angemeldet hat, bekommt eine E-Mail; alle diese Anmeldungen gelten dann als benachrichtigt.
- Läuft der Cronjob schon, endet ein zweiter Start sofort (`ShopLock`). Wird eine Anmeldung während des Laufs gelöscht, geht keine E-Mail mehr hinaus.
- Lehnt der Mailserver eine Adresse ab, bricht der Lauf nicht mehr ab. Nach fünf Fehlern in Folge endet er, die übrigen folgen beim nächsten Mal; die Reihenfolge wechselt, damit einzelne unzustellbare Adressen niemanden aufhalten. Endet der Lauf vorzeitig oder geht wegen der Fehler gar keine E-Mail hinaus, zeigt das Backend den Cronjob als fehlgeschlagen; er bleibt eingeschaltet.
- Nach einem Tippfehler in der Adresse oder im Captcha kann man es erneut versuchen, ohne „bereits angemeldet“ zu lesen.
- Der Bestätigungslink nimmt nur Codes an, die für diese Anmeldung erzeugt wurden.
- „Bereits angemeldet“ wird für Varianten wieder erkannt; bisher führte die Prüfung zu einer Warnung im Protokoll.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden: Artikel mit Zahl der Anmeldungen, Anmeldungen je Artikel mit Kunde, Löschen.
- Neu: eine Liste aller Anmeldungen mit Suche nach Adresse, Grund für ausstehende E-Mails, Zeitpunkt der E-Mail, Zustand des Cronjobs, Aufbewahrung, Mehrfachauswahl, Export.
- Nicht vorhanden, wie im klassischen Modul: E-Mails von Hand auslösen. Dafür gibt es „Beim nächsten Aufruf ausführen“ beim Cronjob.
