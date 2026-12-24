# Webhooks: Seite im Backend

## CHANGELOG: Hinzugefügt
- **Webhooks: Seite im Backend** (2026-12-24; neu `admin-app/src/features/webhooks/`, `admin-app/src/api/types/webhooks.ts`; geändert `admin-app/src/features/dashboard/dashboard.ts`, `docs/backend/webhooks.md`): Empfänger anlegen und ändern, Ereignisse wählen, Testnachricht senden, Geheimnis wechseln, Protokoll ansehen und Nachrichten erneut senden. Die Aufgabe „Webhooks prüfen“ der Startseite führt dorthin.
  *Webhooks: page in the backend for receivers, events, secret, test message and log.*

## FEATURELISTE: Backend
<!-- ersetzt: Webhooks: gespeicherte Änderungen signiert -->
| Webhooks: gespeicherte Änderungen signiert an andere Systeme melden, mit Seite im Backend; Nachrichten anderer Dienste für Plugins annehmen | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-24 | [Webhooks](docs/handbuch/STICHPUNKTE.md#webhooks) |

## HANDBUCH: Betreiberinnen und Betreiber
### Webhooks
<!-- ersetzt -->
<a id="webhooks"></a>
- Was: Der Shop meldet Änderungen an Bestellungen, Kunden, Artikeln, Herstellern und Einstellungen an ein anderes System, etwa eine Warenwirtschaft. Das holt sich die Einzelheiten mit einem Zugangsschlüssel.
- Wo: Einstellungen → Alle Einstellungen → Webhooks.
- Einrichten: „Neuer Webhook“, Name und Adresse des Empfängers eintragen, Ereignisse wählen, anlegen, das Geheimnis beim Empfänger eintragen. Danach Webhooks für den ganzen Shop einschalten und eine Testnachricht senden.
- Vorgabe: aus. Zum Einschalten, Anlegen und für eine neue Adresse ist das eigene Passwort nötig.
- Datenschutz: Übertragen werden IDs, Feldnamen, Statusnummern und Zeit, keine Namen oder E-Mail-Adressen. IDs von Kunden und Bestellungen lassen sich trotzdem auf Personen beziehen; prüfe, ob du mit dem Empfänger eine Vereinbarung brauchst.
- Geheimnis: erscheint nur einmal nach dem Anlegen. Verloren: auf der Seite des Webhooks ein neues erzeugen, das alte gilt noch 24 Stunden.
- Schreibt der Empfänger selbst in den Shop: beim Webhook seinen Zugangsschlüssel wählen, dann werden ihm seine eigenen Änderungen nicht gemeldet.
- Protokoll: zeigt, was gesendet wurde und was der Empfänger geantwortet hat. Gescheiterte Nachrichten ankreuzen und erneut senden.
- Achtung: Nimmt der Empfänger fünf Tage lang nichts an, schaltet der Shop den Webhook ab. Das steht auf der Startseite und in der Systemprüfung. Empfänger prüfen, testen, wieder einschalten. Änderungen aus dieser Zeit meldet der Shop nicht nachträglich.
- Nachrichten anderer Dienste an den Shop nimmt ein Plugin an; Adresse und Geheimnis stehen auf der Seite des Plugins.
- Voraussetzung: der Cronjob für Hintergrundläufe.
