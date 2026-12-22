# Gemeinsame Admin-API

## CHANGELOG: Hinzugefügt
- **Admin-API: Datensatzsuche, Übersetzungen, Medien, Kategorien, Shops und Verwendungsprüfung für alle Module** (2026-12-21; neu `engine/Nuevo5/AdminApi/Entity/`, `Translation/`, `Usage/`, `Media/`, `Category/`, `Cache/`, `Form/ChangeGuard.php`, `Form/FieldCondition.php`, `Form/RecordFieldChecker.php`, `Http/QueryValue.php`, `Security/PrivilegeList.php`, `Security/RegisteredRights.php`, `Runs/RunProgress.php`, `Runs/RunProgressProvider.php`, `Controller/EntityController.php`, `TranslationController.php`, `UsageController.php`, `ShopListController.php`, `CategoryTreeController.php`, `MediaLibraryController.php`, `engine/Nuevo5/Components/Acl/EntityAccess.php`, `engine/Shopware/Components/DependencyInjection/admin-api/shared-records.xml`, `_sql/migrations/3199-shared-records-privileges.php`, `snippets/backend/shared_records/`; geändert `engine/Nuevo5/AdminApi/Controller/`, `Form/`, `Listing/`, `Runs/`, `ImportExport/`, `Article/MassEditRuns.php`, `engine/Nuevo5/Components/Datev/DatevBackgroundRunHandler.php`, `engine/Shopware/Bundle/MediaBundle/GarbageCollectorFactory.php`, `admin-api/*.xml`): neue Endpunkte `/v1/entities`, `/v1/translations`, `/v1/usages`, `/v1/media`, `/v1/categories`, `/v1/shops` und `/v1/background-runs/{type}/{id}`; `GET /v1/me` nennt die Rechte des Benutzers. Vorhandene Endpunkte bleiben gleich.
  - Jede Datensatzsuche prüft das Recht ihres Typs. Module und Plugins ergänzen eigene Typen über Dienst-Tags.
  - Übersetzungen werden mit dem gespeicherten Stand zusammengeführt; gleichzeitiges Speichern überschreibt keine anderen Zahlungsarten, Versandarten oder Länder.
  - Freitextfelder und Plugin-Einstellungen, die Medien oder Datensätze auswählen, liefert die Admin-API jetzt als `media` und `entity` statt unter `unsupported`.
  - Neues Recht `notification:delete`. Vorhandene Rollen bekommen es nicht, nur Rollen mit vollem Zugriff auf die Ressource. Schreibrechte, die ohne das Leserecht nichts nützen, setzen es in der Rechteverwaltung jetzt voraus.
  *Admin API: record search, translations, media, categories, shops, usage check and progress of runs for all modules; extensible by service tags. No change to existing endpoints.*

## FEATURELISTE: Backend
| Gemeinsame Admin-API des neuen Backends: Datensatzsuche mit Rechten je Typ, Übersetzungen, Medien, Kategorien, Shops, Prüfung der Verwendung vor dem Löschen; erweiterbar durch Plugins | in Arbeit | Entwicklung | 2026-12-21 | [Gemeinsame Admin-API](docs/handbuch/STICHPUNKTE.md#gemeinsame-admin-api) |

## HANDBUCH: Entwicklung und Betrieb
### Gemeinsame Admin-API
- Was: Endpunkte und Dienste, die alle Module des neuen Backends nutzen: Datensätze suchen und auflösen, Übersetzungen je Shop, Medien, Kategoriebaum, Shops, Verwendung vor dem Löschen, Fortschritt von Läufen, gezieltes Auffrischen von HTTP-Cache und SEO-Adressen.
- Wo: Endpunkte in `docs/admin-api/shared-records.md`, `media.md`, `categories.md`, `shops.md` und `background-runs.md`; eigene Typen für Module und Plugins in `docs/backend/shared-records.md`.
- Rechte: Das Recht hängt vom Typ ab. Katalog- und Stammdaten (z. B. Artikel, Hersteller, Länder) kann jeder angemeldete Backend-Benutzer zur Auswahl suchen, Kunden, Bestellungen, Gutscheine, Medien und Benutzer nur mit dem passenden Recht.
- Update: Migration `3199-shared-records-privileges.php` legt `notification:delete` an und ergänzt, welche Rechte das Leserecht voraussetzen. Rollen ändern sich nicht; wer Benachrichtigungen löschen soll, braucht das neue Recht.
