# Bestellungen: Stapelverarbeitung im Hintergrund

## CHANGELOG: Hinzugefügt
- **Stapelverarbeitung der Bestellungen im Hintergrund (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Order/OrderBatch*.php`, `CoreOrderBatchActions.php`, `engine/Nuevo5/AdminApi/Runs/RunUsers.php`, `RunAuth.php`, `engine/Nuevo5/AdminApi/Controller/OrderBatchRunController.php`, `_sql/migrations/3198-order-batch-runs.php`, `admin-app/src/features/orders/OrderBatchRunsView.vue`, `OrderBatchRunPanel.vue`): Läufe bis 5000 Bestellungen gehen auch nach dem Schließen des Browsers weiter, mit Fortschritt, Anhalten, Abbrechen und Ergebnis je Bestellung. Nach einer Unterbrechung wird kein Dokument und keine E-Mail wiederholt; Unklares wird zur Prüfung gemeldet. Rechte werden vor jeder Bestellung geprüft.
  *Batch processing of orders in the background (preview): up to 5000 orders per run, continues without the browser, nothing is sent or created twice after an interruption.*

## CHANGELOG: Geändert
- **Dokumente einer Bestellung nicht gleichzeitig erzeugen** (2026-12-22; `engine/Nuevo5/AdminApi/Order/OrderDocuments.php`, `engine/Nuevo5/AdminApi/Controller/OrderDocumentController.php`, `OrderBatchController.php`, `OrderStatusController.php`): Zwei gleichzeitige Anfragen der Admin-API legen für eine Bestellung kein zweites Dokument derselben Art mehr an.
  *Admin API: two requests at the same time no longer create the same document twice.*
- **Mail-Protokoll in lang laufenden Prozessen** (2026-12-22; `engine/Shopware/Bundle/MailBundle/Service/LogService.php`): Bereits geschriebene Einträge werden beim nächsten Schreiben nicht wiederholt.
  *Mail log: written entries are not written again by the next flush.*

## FEATURELISTE: Backend
| Stapelverarbeitung der Bestellungen im Hintergrund (Vorschau): Status, Dokumente und E-Mails für bis zu 5000 Bestellungen je Lauf, auch nach Schließen des Browsers; Fortschritt, Ergebnis je Bestellung, Anhalten, Fortsetzen, Abbrechen; keine doppelten Belege oder E-Mails nach einer Unterbrechung; auch über die Admin-API | umgesetzt | Betreiber | 2026-12-22 | [Stapelläufe](docs/handbuch/STICHPUNKTE.md#stapellaeufe) |

## HANDBUCH: Betreiberinnen und Betreiber
### Stapelläufe: Bestellungen im Hintergrund bearbeiten (Vorschau)
<a id="stapellaeufe"></a>

- Was: Die Stapelverarbeitung der Bestellungen (Status, Dokumente, E-Mails) läuft auf dem Server weiter, auch wenn der Browser geschlossen wird.
- Starten: in der Bestellliste Bestellungen wählen, „Stapelverarbeitung“, Schalter „Im Hintergrund ausführen“. Ab 11 Bestellungen ist er vorausgewählt; kleinere Mengen laufen sofort im Fenster wie bisher. Höchstens 5000 Bestellungen je Lauf.
- Ansehen: „Bestellungen (Vorschau)“ > „Stapelläufe“. Je Lauf Fortschritt und Ergebnis je Bestellung, „Nur Bestellungen mit Hinweisen“, vorbereitete E-Mails einzeln ansehen und senden, alle Dokumente als PDF (je 200 Bestellungen eine Datei).
- „Anhalten“ und „Lauf abbrechen“ wirken nach der Bestellung, die gerade bearbeitet wird. Ein angehaltener Lauf lässt sich fortsetzen, ein abgebrochener nicht. War der Server vorher mitten in einer Bestellung ausgefallen, steht sie nach dem Abbrechen bei den Hinweisen: vor einem neuen Lauf ansehen.
- „Unklar, bitte prüfen“: Wurde der Server mitten in einer Bestellung unterbrochen, steht manchmal nicht fest, ob eine E-Mail angekommen oder ein Dokument vollständig ist. Es wird dann nichts wiederholt, sonst bekäme ein Kunde zwei E-Mails oder eine Bestellung zwei Rechnungen. Im E-Mail-Protokoll oder am Dokument nachsehen; danach „Ist angekommen“ wählen oder die E-Mail von Hand senden.
- Ist ein Dokument „vielleicht unvollständig“, fehlt ihm nach der Unterbrechung vielleicht die Nummer oder die Datei. Vor dem Weitergeben öffnen. Bei Buchungsbelegen das weitere Vorgehen mit der Steuerberatung klären, denn die Nummer kann vergeben sein.
- Der Lauf arbeitet mit den Rechten des Benutzers, der ihn gestartet hat. Wird dieser gesperrt oder verliert das Recht „Bestellungen bearbeiten“, hält der Lauf an; ein anderer Benutzer mit diesem Recht kann ihn mit „Fortsetzen“ übernehmen.
- Nach drei E-Mails hintereinander mit Fehler hält der Lauf an: E-Mail-Einstellungen prüfen, dann „Fortsetzen“.
- Voraussetzung: Cronjob oder Worker der [Hintergrundverarbeitung](#hintergrundverarbeitung).
- Aufbewahrung: Die Ergebnisse werden nach der Frist der Mehrfachänderung gelöscht (Grundeinstellungen, Standard 90 Tage). Bestellungen, Dokumente und E-Mails bleiben.
- Rechte: „order“ bearbeiten zum Starten und Steuern, „order“ lesen für die Ergebnisse.
- Über die Admin-API: `/admin-api/v1/orders/batch/runs`; Einzelheiten: `docs/admin-api/orders.md`, Aufbau: `docs/backend/orders.md`.

### Hintergrundverarbeitung (Massenbearbeitung, Import, Export)
- Auch die Stapelverarbeitung der Bestellungen läuft darüber (Stand 22.12.2026), siehe [Stapelläufe](#stapellaeufe).
