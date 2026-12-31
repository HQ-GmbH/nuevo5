# Text für das Logo auf Belegen

## CHANGELOG: Hinzugefügt
- **PDF-Belege: Text für das Logo** (2026-12-31; neu `engine/Nuevo5/Components/Document/LogoText.php`, `engine/Nuevo5/AdminApi/Controller/DocumentLogoTextController.php`, `admin-app/src/features/document-settings/LogoTextSettings.vue`, Migration `3360-document-logo-text.php`; geändert `engine/Shopware/Components/Document.php`, `docs/admin-api/openapi/document-settings.yaml`): Screenreader lesen anstelle des Logos den Namen des Shops vor oder einen eigenen Text, einstellbar je Shop unter „PDF-Belege“. Ein eigener Alternativtext im Logo hat Vorrang. Aussehen, gespeicherte Inhalte, eigene Vorlagen und vorhandene Belege bleiben gleich.
  *PDF documents: screen readers read the name of the shop or an own text for the logo; an alternative text of the logo itself has priority.*

## FEATURELISTE: Backend
| PDF-Belege: Text für das Logo (Alternativtext) je Shop, Vorgabe Name des Shops | umgesetzt | Betreiber | 2026-12-31 | [Text für das Logo auf Belegen](docs/handbuch/STICHPUNKTE.md#beleg-logo-text) |

## HANDBUCH: Betreiberinnen und Betreiber
### Text für das Logo auf Belegen
<a id="beleg-logo-text"></a>
- Wo: neues Backend, „Einstellungen“ > „PDF-Belegerstellung“, unter der Liste der Belegarten. Je Shop, gilt für alle Belegarten.
- Was: Screenreader können ein Bild nicht lesen und lesen stattdessen diesen Text vor. Leer: Name des Shops. Das Aussehen der Belege ändert sich nicht.
- Vorrang hat ein eigener Alternativtext im Logo (Zusatzansicht der Belegart). Steht neben dem Logo Text oder gibt eine eigene Vorlage das Logo selbst aus, ändert sich dort nichts.
- Gilt für Belege, die danach entstehen. Vorhandene PDF-Dateien bleiben.
