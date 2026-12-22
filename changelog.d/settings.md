# Grundeinstellungen

## CHANGELOG: Hinzugefügt
- **Grundeinstellungen im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Settings/`, `engine/Nuevo5/AdminApi/Controller/SettingsController.php`, `admin-app/src/features/settings/`, `docs/admin-api/settings.md`, `docs/backend/settings.md`; geändert `admin-app/src/modules.ts`, `admin-app/src/api/client.ts`, `admin-app/src/components/ConfigForm.vue`): alle Bereiche mit Suche, Formulare je Shop mit Gruppen, Erklärungen und Vorschauen, Admin-API unter `/v1/settings/forms`. Module und Plugins hängen eigene Seiten ein. Bereiche mit eigener Maske (z. B. Steuern, Länder) bleiben im klassischen Backend.
  *New backend: settings of the shop (preview) with search, values per shop, explanations and previews; modules and plugins can add their own pages.*

## FEATURELISTE: Backend
| Grundeinstellungen im neuen Backend (Vorschau): alle Bereiche mit Suche, Formulare je Shop mit Erklärungen, Vorschauen und Rückfragen; Bereiche mit eigener Maske noch im klassischen Backend | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-22 | [Grundeinstellungen im neuen Backend](docs/handbuch/STICHPUNKTE.md#grundeinstellungen-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Grundeinstellungen im neuen Backend
<a id="grundeinstellungen-im-neuen-backend"></a>
- Was: Name und Anschrift des Shops, E-Mail-Versand, Anmeldung und Registrierung, Warenkorb und Kasse, Datenschutz, SEO und alle weiteren Grundeinstellungen.
- Wo: Neues Backend > Einstellungen > Grundeinstellungen (Vorschau). Das klassische Modul bleibt daneben verfügbar.
- Suchen: Ein Wort genügt, z. B. „Gutschein“ oder „Captcha“. Unter jedem Treffer stehen die gefundenen Felder.
- Mehrere Shops: Oben den Shop wählen. Felder ohne eigenen Wert übernehmen den des Hauptshops; „Zurücksetzen“ entfernt den eigenen Wert. Einige Felder gelten für alle Shops und sind nur beim ersten Shop änderbar.
- Vor folgenreichen Änderungen fragt das Backend nach, z. B. beim Wartungsmodus oder beim Abschalten der Widerrufsfunktion.
- Passwörter werden nie angezeigt. Leer lassen heißt: Das gespeicherte bleibt.
- „Shopseiten sofort aktualisieren“ leert den Seiten-Cache. Ohne Häkchen sehen Besucher Änderungen erst, wenn der Cache abläuft.
- Noch im klassischen Backend: Steuern, Länder, Währungen, Shops, Kundengruppen, Preisgruppen, Preiseinheiten, Nummernkreise, Lokalisierungen, Seitengruppen, PDF-Belege, Cronjobs, Suche sowie Filter und Sortierungen. Die Seite nennt den Weg dorthin.

## HANDBUCH: Entwicklung und Betrieb
### Seiten in die Einstellungen einhängen
- Dienst mit dem Tag `nuevo5.admin_api.settings_page_provider`, dazu `settingsPages` in `module.ts`. Texte, Auswahllisten und Sonderlogik beim Speichern haben eigene Tags. Anleitung mit Beispiel: `docs/backend/settings.md`.
- Über die Admin-API: `GET`/`PUT /admin-api/v1/settings/forms/{name}`, auch mit Zugangsschlüssel. Einzelheiten: `docs/admin-api/settings.md`.
