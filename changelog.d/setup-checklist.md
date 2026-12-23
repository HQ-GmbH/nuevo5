# Einrichtung

## CHANGELOG: Hinzugefügt
- **Einrichtung im neuen Backend (Vorschau)** (2026-12-23; neu `engine/Nuevo5/AdminApi/Setup/`, `engine/Nuevo5/AdminApi/Controller/SetupChecklistController.php`, `engine/Nuevo5/AdminApi/Dashboard/ConditionalTile.php`, `engine/Nuevo5/AdminApi/Dashboard/Tile/SetupTile.php`, `admin-app/src/features/setup-checklist/`, `admin-app/src/features/dashboard/tiles/SetupTile.vue`, `docs/backend/setup-checklist.md`, `docs/admin-api/setup-checklist.md`; geändert `engine/Nuevo5/AdminApi/Controller/DashboardController.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/ShopSettings.php`, `admin-app/src/features/dashboard/`): Eine Checkliste zeigt nach Installation oder Umstieg, was dem Shop noch fehlt, erkennt Erledigtes aus den Daten und führt zur passenden Seite. Punkte lassen sich mit Grund als nicht nötig kennzeichnen. Die Kachel auf der Startseite verschwindet, wenn nichts mehr offen ist. Der klassische Erstassistent bleibt unverändert.
  *New backend: setup checklist (preview) that recognises by the data of the shop what is still missing.*

## CHANGELOG: Behoben
- **Fehlermeldungen in neuen Shops ohne Artikel** (2026-12-23; geändert `engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php`): Gleichzeitige Aufrufe konnten beim Aufbau des leeren Suchindex mit einem Datenbankfehler abbrechen.
  *Simultaneous requests in a new shop without articles no longer fail while the empty search index is built.*

## FEATURELISTE: Backend
| Einrichtung im neuen Backend (Vorschau): Checkliste mit zehn Punkten, Kachel auf der Startseite, „nicht nötig“ mit Grund | in Arbeit | Betreiber | 2026-12-23 | [Einrichtung](docs/handbuch/STICHPUNKTE.md#einrichtung-des-shops) |

## HANDBUCH: Betreiberinnen und Betreiber
### Einrichtung des Shops
- Was: Checkliste für neue und umgestellte Shops: Shopdaten, Rechtstexte, E-Mail-Absender, Logo, Steuern, Versand, Zahlung, erster Artikel, HTTPS, Cronjobs.
- Wo: neues Backend, Kachel „Einrichtung“ auf der Startseite oder „Alle Einstellungen“ > „Einrichtung“. Recht `config` / `read`, für „nicht nötig“ `config` / `update`.
- Erledigtes erkennt der Shop selbst, nach einer Änderung „Erneut prüfen“. Die Liste sagt nur, was fehlt oder noch aus der Auslieferung stammt. Ob Texte und Angaben rechtlich oder steuerlich stimmen, prüft sie nicht.
- „Nicht nötig“ verlangt einen Grund und gilt für alle Benutzer. Der Punkt lässt sich wieder aufnehmen.
- Fehlt später wieder etwas, erscheint die Kachel erneut.
- Der Assistent im klassischen Backend und `sw:firstrunwizard:disable` funktionieren weiter.
