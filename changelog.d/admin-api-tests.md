# Testgrundlage für Module des neuen Backends

## CHANGELOG: Hinzugefügt
- **Testgrundlage für Module des neuen Backends** (2026-12-22; neu `tests/Functional/Traits/AdminApiBehaviour.php`, `tests/OpenApi/`, `tests/Unit/OpenApi/`, `tests/accessibility/backend-axe.mjs`, `backend-pages.mjs`, `.github/scripts/accessibility-backend.sh`, `tests/Functional/AdminApi/AdminApiBehaviourTest.php`; geändert `.github/workflows/ci.yml`, `tests/Functional/AdminApi/CustomerApiTest.php`, `CustomerLoginApiTest.php`, `docs/backend/README.md`, `docs/REFERENZ-TESTSET.md`, `docs/ROADMAP.md`, `docs/handbuch/STICHPUNKTE.md`):
  - Trait für Funktionstests der Admin-API: Anmeldung, Benutzer mit einzelnen Rechten, Anfragen; Datenbank, Sitzung und ACL werden nach jedem Test zurückgesetzt.
  - Jede Antwort dieser Tests wird gegen die OpenAPI-Beschreibung geprüft (Endpunkt, Status, Medientyp, Inhalt), mit einem eigenen Prüfer ohne neues Paket.
  - Der CI-Job für Barrierefreiheit öffnet zusätzlich jede Modulseite des neuen Backends im Browser und prüft sie mit axe-core; die Seiten ermittelt er aus den Modulen. Der Job heißt jetzt „Barrierefreiheit Storefront und Backend (axe-core)“.
  - Kunden als erstes Modul umgestellt.
  *Test basis for modules of the new backend: trait for functional tests, answers checked against OpenAPI, browser smoke test of every page with axe-core.*

## CHANGELOG: Behoben
- **Admin-API: leere Freitextfelder von Kunden und Adressen** (2026-12-22; `engine/Nuevo5/AdminApi/Controller/CustomerDetailController.php`, `CustomerAddressController.php`): Ohne Freitextfelder ist `attributes` jetzt wie beschrieben ein leeres Objekt (`{}`) statt einer leeren Liste (`[]`).
  *Admin API: "attributes" of customers and addresses is an object even without free text fields.*
- **Neues Backend: Hauptmenü und Kundenkommentar für Screenreader** (2026-12-22; `admin-app/src/components/MainMenu.vue`, `admin-app/src/layouts/ShellLayout.vue`, `admin-app/src/features/customers/CustomerDetailView.vue`): Menügruppen sind Schaltflächen und melden, ob sie auf- oder zugeklappt sind; das Kommentarfeld des Kunden hat einen Namen.
  *New backend: menu groups are buttons with their expanded state, the comment field of a customer has a name.*

## FEATURELISTE: Entwicklung und CI
<!-- ersetzt: CI-Job „Barrierefreiheit Storefront (axe-core)“ -->
| CI-Job „Barrierefreiheit Storefront und Backend (axe-core)“: WCAG 2.1 A/AA im Referenz-Testshop (14 Seiten bzw. Zustände inkl. Gast-Checkout und mobilem Menü), Bericht als Artefakt, Fehlschlag bei „critical“; seit 2026-12-19 zusätzlich Tastatur-, Formular- und Reflow-Prüfungen (Filter, Dialoge, Fokus, Beschriftungen, Fehlertexte, 320 px), Fehlschlag bei jeder fehlgeschlagenen Prüfung; Werkzeuge nur in der CI (`tests/accessibility/`) | umgesetzt (Stufe 1) | Entwicklung | 2026-12-18, 2026-12-19 | [Barrierefreiheitstest der Storefront](docs/handbuch/STICHPUNKTE.md#barrierefreiheitstest-der-storefront) |
| Testgrundlage für Module des neuen Backends: Funktionstests mit einzelnen Rechten, Prüfung der Antworten gegen OpenAPI, Browsertest aller Modulseiten mit axe-core | umgesetzt | Entwicklung | 2026-12-22 | [Tests für Module des neuen Backends](docs/handbuch/STICHPUNKTE.md#tests-für-module-des-neuen-backends) |

## HANDBUCH: Entwicklung und Betrieb
### Tests für Module des neuen Backends
- Was: Trait `AdminApiBehaviour` für Funktionstests der Admin-API (Anmeldung, Rolle mit einzelnen Rechten, Zurücksetzen), Prüfung jeder Antwort gegen `docs/admin-api/openapi.yaml`, Browsertest aller Modulseiten mit axe-core.
- Anleitung: `docs/backend/README.md`, Abschnitt „So testet ein Modul“. Vorbild: `tests/Functional/AdminApi/CustomerApiTest.php`.
- Browsertest: `.github/scripts/accessibility-backend.sh`, in der CI im Job „Barrierefreiheit Storefront und Backend (axe-core)“, Bericht im Artefakt `accessibility-report` unter `backend/`. Seiten kommen aus `admin-app/src/features/<modul>/module.ts`. Fehlschlag bei Fehlern der Seite und Befunden der Schwere „critical“.
- Grenzen: Dialoge, Reiter, Eingaben und Tastaturbedienung prüft der Browsertest nicht. Die übrigen Module nutzen den Trait noch nicht; ihre Antworten sind nicht gegen OpenAPI geprüft.
- Fundstellen: `tests/OpenApi/`, `tests/Unit/OpenApi/`, `tests/accessibility/backend-axe.mjs`, `tests/accessibility/backend-pages.mjs`.
