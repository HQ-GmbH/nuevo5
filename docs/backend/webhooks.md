# Webhooks

Modul `webhooks` (24.12.2026). Der Shop meldet gespeicherte Änderungen signiert an andere Systeme und nimmt signierte Nachrichten für Plugins an. Endpunkte: [`../admin-api/webhooks.md`](../admin-api/webhooks.md). Aufbau der Nachrichten: [`../plugins/webhooks.md`](../plugins/webhooks.md). Die Seite im Backend folgt; bis dahin geht alles über die Admin-API.

## Einschalten

Vorgabe ist **aus**, der Shop sendet dann nichts. Eingeschaltet wird mit bestätigtem Passwort (Einstellung `nuevo5Webhooks`). Dann verlassen Daten den Shop: Art und Zeitpunkt der Änderung, IDs, Feldnamen, Statusnummern. Namen, E-Mail-Adressen, Bestellnummern und Werte sind nie dabei. IDs von Kunden und Bestellungen lassen sich trotzdem auf Personen beziehen. Ob mit dem Empfänger eine Vereinbarung zur Auftragsverarbeitung nötig ist, klärt der Betreiber.

In der `config.php`:

```php
'nuevo5_webhooks' => [
    'enabled' => true,                       // false verbietet Webhooks für die ganze Installation
    'allow_internal' => ['erp.local:8080'],  // Ziele im eigenen Netz, dort auch http
],
```

Voraussetzung ist der Cronjob für [Hintergrundläufe](background-runs.md).

## Vom Speichern zum Empfänger

1. **Eintragen:** `ChangeCollector` gibt gesammelte Änderungen direkt vor dem äußersten Commit an `WebhookOutbox`. Ereignis und Einträge liegen in derselben Transaktion wie die Änderung: Beides steht in der Datenbank oder nichts. Ohne Transaktion wird direkt danach eingetragen, im Checkout am Ende des Sammelabschnitts.
2. **Senden:** `WebhookRuns` läuft im Hintergrund, ein Lauf je Webhook. Ein Schritt sendet höchstens zehn Nachrichten und beginnt nach fünf Sekunden keine weitere. Ein langsamer Empfänger hält andere Läufe so je Schritt rund 15 Sekunden auf; dazu kommt die Zeit, die das System zum Auflösen des Namens braucht.
3. **Zusammenfassen:** Wartende Änderungen desselben Typs mit gleicher Herkunft und ohne Statuswechsel werden eine Nachricht mit bis zu 100 IDs. 10.000 einzeln gespeicherte Artikel ergeben rund 100 Aufrufe.

Schlägt das Eintragen fehl, steht das im Core-Log und das Speichern geht weiter. Nur wenn die Datenbank die Transaktion schon verworfen hat (Deadlock, Zeitüberschreitung einer Sperre), scheitert auch das Speichern.

Ohne aktiven Webhook sammelt der Shop nichts und stellt beim Speichern keine zusätzliche Abfrage. Lang laufende Prozesse sehen alle 30 Sekunden nach, ob sich etwas geändert hat.

## Wenn der Empfänger nicht annimmt

- Erfolg ist nur ein Status von 200 bis 299.
- Wiederholt wird nach 1, 5 und 30 Minuten, 2, 6, 12 und 24 Stunden, je bis zu 10 % später. Danach ist die Nachricht `failed` und lässt sich von Hand erneut senden.
- Ist der Empfänger nicht erreichbar oder antwortet er mit `429` oder `5xx`, pausiert der ganze Webhook, höchstens eine Stunde.
- Fünf Tage ohne Erfolg bei mindestens zehn Versuchen, oder einmal `410`: Der Shop schaltet den Webhook ab und verwirft, was wartet. Das zeigen die Systemprüfung und die Aufgaben der Startseite. Was sich bis zum Einschalten ändert, meldet er nicht nachträglich.
- Von Hand ausgeschaltet bleiben wartende Nachrichten liegen und gehen nach dem Einschalten hinaus.

Aufbewahrt werden angenommene Nachrichten 14 Tage, alle übrigen 30 Tage. Das Aufräumen hängt am täglichen Cronjob `Nuevo5MassEditCleanup`.

## Sicherheit

- **Ziele:** `WebhookTarget` erlaubt nur `https`, Port 443 oder über 1023, und nur Adressen im Internet. `Nuevo5\Components\Http\PublicAddress` löst den Namen vor jedem Senden auf, prüft alle Adressen und verbindet mit genau der geprüften. Ein geänderter DNS-Eintrag oder eine Umleitung führt so nicht ins eigene Netz. Derselbe Schutz gilt für den Bilddownload des Artikelimports.
- **Geheimnis:** steht lesbar in `s_nuevo5_webhook`, weil der Shop damit signiert. Keine Route gibt es zurück, `LogRedactor` macht es in Logs unkenntlich. Datenbanksicherungen enthalten es.
- **Zugangsschlüssel** können Webhooks lesen, aber nicht ändern: Ein gestohlener Schlüssel soll die Meldungen nicht umleiten können.
- **Antwort des Empfängers:** höchstens 4 kB gelesen, nichts davon gespeichert, nur Status und ein eigener Fehlerschlüssel.

## Eingehend

`IncomingWebhookGuard` steht vor Routen mit dem Attribut `IncomingWebhook`: Größe, Bremse, Signatur, Zeit, Wiederholung, in dieser Reihenfolge. Die Tabelle `s_nuevo5_webhook_received` merkt sich angenommene Nachrichten einen Tag als Hash und falsche Signaturen je Adresse und Minute eine Stunde als gesalzenen Hash. Ein Attribut mit unzulässigen Werten kostet nur die Route des Plugins. Öffentliche schreibende Routen ohne Attribut nennt `bin/console nuevo5:extension:check`.

## Bausteine

| Klasse in `Nuevo5\AdminApi\Webhook\` | Aufgabe |
|---|---|
| `Webhooks`, `WebhookSettings` | Empfänger, Schalter |
| `WebhookOutbox` | Eintragen beim Speichern |
| `WebhookDeliveries` | Einträge, Zusammenfassen, Aufräumen |
| `WebhookRuns`, `WebhookSender`, `WebhookSchedule` | Senden, Wiederholung, Pause, Abschalten |
| `WebhookClient`, `WebhookTarget` | eine Anfrage, erlaubte Ziele |
| `WebhookChecks`, `DisabledWebhooksTask` | Systemprüfung, Startseite |

Tests: `WebhookApiTest`, `WebhookSendingTest` (gestellte Uhr), `WebhookOutboxTest` (echte Commits), `CheckoutWebhookTest`, `IncomingWebhookTest`, `WebhookClientTest` und `WebhookWorkerTest` (Empfänger auf dem eigenen Rechner). Kein Test sendet nach außen.
