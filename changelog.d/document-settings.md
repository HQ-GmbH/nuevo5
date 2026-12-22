# PDF-Belege

## CHANGELOG: Hinzugefügt
- **PDF-Belege im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/DocumentTypeController.php`, `DocumentTypePreviewController.php`, `Form/DocumentTypeInput.php`, `engine/Nuevo5/AdminApi/DocumentType/`, `engine/Nuevo5/Components/Document/DocumentTypes.php`, `admin-app/src/features/document-settings/`; geändert `engine/Shopware/Components/Document.php`, `engine/Shopware/Models/Document/Order.php`, `engine/Shopware/Components/Pdf/HtmlToPdfRenderer.php`, `admin-app/src/api/client.ts`, `admin-app/src/html.ts`, `admin-app/src/htmlExtensions.ts`): Bereiche des Belegs wie auf dem Papier angeordnet, daneben sofort die Vorschau mit erfundenen Daten je Shop, auch als PDF. HTML und CSS nur in einer Zusatzansicht. Eigene Belegarten, Übertragen einzelner Bereiche auf andere Belegarten, Texte je Shop, Fehlerprüfung vor dem Speichern. Die Vorschau verbraucht keine Belegnummer und speichert nichts.
  *New backend: layout of the PDF documents with live preview (preview).*

## CHANGELOG: Geändert
- **Belegarten: technischer Name fest, Löschen nur ohne Belege** (2026-12-22; `engine/Shopware/Controllers/Backend/Config.php`, `engine/Nuevo5/Components/Document/DocumentTypes.php`, `snippets/backend/config/view/document.ini`): Auch im klassischen Backend lässt sich der technische Name nach dem Anlegen nicht mehr ändern. Mitgelieferte Belegarten und solche mit vorhandenen Belegen lassen sich nicht löschen. Die Fußzeile neuer Belegarten enthält keinen Testtext mehr.
  *Document types: the technical name is permanent; types in use cannot be deleted.*
- **Mitgelieferte Belegarten ohne Testtext** (2026-12-22; `_sql/install/latest.sql`): Bei neuen Installationen steht in der Fußzeile kein Rest eines Testtexts mehr. Vorhandene Shops behalten ihre Fußzeile; dort lässt er sich unter „PDF-Belege“ entfernen.
  *New installations no longer have a leftover test text in the footer of the document types.*

## FEATURELISTE: Backend
| PDF-Belege im neuen Backend (Vorschau): Bereiche des Belegs mit Vorschau je Shop, eigene Belegarten, Logo aus der Medienverwaltung, Übertragen auf andere Belege, Übersetzung, Fehlerprüfung | in Arbeit | Betreiber | 2026-12-22 | [PDF-Belege](docs/handbuch/STICHPUNKTE.md#backend-pdf-belege) |

## HANDBUCH: Betreiberinnen und Betreiber
### PDF-Belege im neuen Backend
<a id="backend-pdf-belege"></a>
- Was: Aussehen und Texte von Rechnung, Lieferschein, Gutschrift, Stornorechnung und eigenen Belegarten.
- Wo: Grundeinstellungen, Eintrag „PDF-Belege“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Bearbeiten: links den Bereich wählen, z. B. Logo oder Fußzeile. Rechts zeigt die Vorschau das Ergebnis, auch vor dem Speichern.
- Vorschau: enthält erfundene Daten, verbraucht keine Belegnummer und speichert nichts. „Als PDF herunterladen“ zeigt den Beleg genau so, wie ihn der Shop erzeugt.
- Vorhandene Belege ändern sich nie. Änderungen gelten für Belege, die danach entstehen.
- Logo: Bild aus der Medienverwaltung mit Höhe in Millimetern. Bilder von fremden Servern fehlen in der PDF, solange der Server nicht in `pdf.allowedRemoteHosts` steht; die Seite weist darauf hin.
- Platzhalter wie `{config name=bankAccount}` setzen Angaben aus den Grundeinstellungen ein.
- Zusatzansicht: zeigt HTML und CSS des Bereichs.
- Texte je Shop: oben einen anderen Shop wählen und „Eigener Text für diesen Shop“ einschalten. Ein leeres Feld zeigt den Text des Standardshops.
- Übertragen: „Auf andere Belege übertragen“ ersetzt gewählte Bereiche in gewählten Belegarten, z. B. überall dieselbe Fußzeile.
- Eigene Belegart: braucht meist einen eigenen Nummernkreis, damit in den Rechnungsnummern keine Lücken entstehen. Der technische Name lässt sich danach nicht mehr ändern.
- Löschen: geht nur bei eigenen Belegarten, zu denen es keine Belege gibt.
- Rechte: Ressource `config`.
