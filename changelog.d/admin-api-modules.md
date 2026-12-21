# Admin-API je Modul

## CHANGELOG: Geändert
- **Admin-API und Doku nach Modulen aufgeteilt** (2026-12-21; `engine/Shopware/Components/DependencyInjection/admin-api.xml`, neu `admin-api/<modul>.xml`; neu `docs/admin-api/openapi/`, `docs/admin-api/<modul>.md`, `docs/backend/`, `changelog.d/`, `tools/admin-api/`, `tools/changelog/`, `tests/Unit/AdminApi/AdminApiModules.php`, `tests/Unit/AdminApi/routes/`; geändert `docs/admin-api/openapi.yaml`, `docs/admin-api/README.md`, `docs/BACKEND-ARCHITEKTUR.md`, `CONTRIBUTING.md`, `.github/PROGRAMMIERANWEISUNGEN.md`, `.gitattributes`, `.github/scripts/check-export-archive.sh`): Dienste, Routentabelle, OpenAPI-Teil und Doku stehen je Modul in eigenen Dateien; ein neues Modul ändert gemeinsame Dateien nicht mehr von Hand. Dienste, Routen und Inhalt der OpenAPI-Beschreibung sind unverändert.
  - `php tools/admin-api/openapi.php` führt die OpenAPI-Teile zu `docs/admin-api/openapi.yaml` zusammen und schreibt die Endpunktliste in `docs/admin-api/README.md`; ein Test meldet ein veraltetes Ergebnis.
  - Einträge für Changelog, Featureliste und Handbuch kommen als Fragment nach `changelog.d/`; `php tools/changelog/transfer.php` überträgt sie.
  - Der Routentest prüft jetzt für jede Route Methode, Pfad und Recht, vorher fehlte das Recht bei 14 von 224 Routen, und dass keine Anfrage auf zwei Routen passt.
  - Release-Archive enthalten die Seiten der Admin-API-Doku je Modul (bisher stand alles in `docs/admin-api/README.md`).
  *Admin API: services, route tables, OpenAPI parts and documentation split into one file per module, change notices as fragments; no change in behaviour.*

## FEATURELISTE: Entwicklung und CI
| Module des neuen Backends mit eigenen Dateien für Dienste, Routen, OpenAPI und Doku; Befehl zum Zusammenführen der OpenAPI-Beschreibung; Fragmente für Changelog, Featureliste und Handbuch | umgesetzt | Entwicklung | 2026-12-21 | [Module der Admin-API und Fragmente](docs/handbuch/STICHPUNKTE.md#module-der-admin-api-und-fragmente) |

## HANDBUCH: Entwicklung und Betrieb
### Module der Admin-API und Fragmente
- Was: Jedes Modul des neuen Backends hat eigene Dateien für Dienste, Routentabelle, OpenAPI-Teil, Anleitung, Beschreibung und Einträge für Changelog, Featureliste und Handbuch. Gleichzeitige Pull Requests stören sich dadurch nicht.
- Wo: `engine/Shopware/Components/DependencyInjection/admin-api/<modul>.xml`, `tests/Unit/AdminApi/routes/<modul>.php`, `docs/admin-api/openapi/<modul>.yaml`, `docs/admin-api/<modul>.md`, `docs/backend/<modul>.md`, `changelog.d/<modul>.md`. Liste der Module und Regeln: `docs/backend/README.md`.
- Befehle (ohne installierten Shop, nicht in Release-Archiven):
  - `php tools/admin-api/openapi.php` schreibt `docs/admin-api/openapi.yaml` aus den Teilen und die Endpunktliste in `docs/admin-api/README.md` aus den Titeln der Seiten, `--check` vergleicht nur. Doppelte Schlagwörter, Pfade und Bausteine brechen ab.
  - `php tools/changelog/transfer.php` überträgt die Fragmente nach `CHANGELOG.md`, `FEATURELISTE.md` und in dieses Handbuch und löscht sie; `--check` prüft nur, `--none` meldet offene Fragmente vor einem Release. Ist ein Fragment ungültig, wird nichts geändert.
- Neues Modul ohne vorbereitete Datei: zusätzlich eine Importzeile in `admin-api.xml` (der Lader des Kerns kennt keine Platzhalter) und eine Zeile in der Modulliste in `docs/backend/README.md`. Fehlt eine davon, schlagen `RoutingTest` oder `OpenApiDocumentationTest` fehl.
- Release-Archive: enthalten die Dienstdateien, die Seiten `docs/admin-api/*.md` und noch nicht übertragene Fragmente (Änderungsvermerk nach AGPLv3 § 5 a), nicht `tools/admin-api/` und `tools/changelog/`. Geprüft mit `.github/scripts/check-export-archive.sh`.
- Fundstellen: `tests/Unit/AdminApi/AdminApiModules.php`, `RoutingTest.php`, `OpenApiDocumentationTest.php`, `tests/Unit/Tools/OpenApiMergerTest.php`, `EndpointListTest.php`, `ChangelogFragmentsTest.php`, `tools/admin-api/`, `tools/changelog/`, `.gitattributes`.
