# PDF-Belege

Modul `document-settings` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/document-settings.md`](../admin-api/document-settings.md).

Seiten: `/document-types` (alle Belegarten) und `/document-types/{id}`. Der Eintrag „PDF-Belege“ der Grundeinstellungen (Formular `Document`) öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Aufbau der Seite

Links stehen die Bereiche des Belegs, angeordnet wie auf dem Papier, darunter die Felder des gewählten Bereichs. Rechts steht die Vorschau, in der dieser Bereich umrandet ist. `documentTypes.ts` ordnet jedes Element des Kerns genau einem Bereich zu (`AREAS`); Elemente von Plugins stehen unter „Weitere Bereiche“.

- Das Logo ist ein Bild aus der Medienverwaltung mit einer Höhe. Steht im Bereich etwas anderes, erscheint der Texteditor, damit nichts verloren geht.
- Andere Texte bearbeitet der gemeinsame Editor (`HtmlEditor`). HTML mit Smarty und CSS zeigt nur die Zusatzansicht (`CodeField` mit Platzhaltern).
- Die Auswahl eines anderen Shops öffnet dessen Übersetzung. Je Text legt ein Schalter fest, ob der Shop einen eigenen hat. Der Kern kennt keinen Rückfall auf den übergeordneten Shop: Ohne eigenen Text erscheint der des Standardshops. Einen Text für einen Shop leeren geht deshalb nicht.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden sind: Anlegen, Ändern und Löschen von Belegarten, Name, technischer Name, Nummernkreis, Vorlagendatei, Ränder, Artikel je Seite, Inhalt und Stil aller Elemente, Übersetzung, Übertragen auf andere Belegarten, Vorschau als PDF, auch mit mehreren Seiten.
- Das Bild mit dem Aufbau des Belegs ist durch die anklickbaren Bereiche ersetzt.
- Die Vorschau erscheint sofort und enthält ungespeicherte Änderungen. Die PDF wird heruntergeladen, weil die Content-Security-Policy des Backends eingebettete PDFs nicht erlaubt.
- Übertragen wirkt auf die gewählten Bereiche und Belegarten, nicht auf alles, und fragt vorher nach. Elemente, die nur das Ziel hat, bleiben. Übersetzungen gehen auf Wunsch mit.
- Eine neue Belegart übernimmt auf Wunsch Texte, Gestaltung, Ränder und Übersetzungen einer vorhandenen.
- Nummernkreis und Vorlagendatei sind Auswahllisten. Die Seite nennt die nächste Nummer, andere Belegarten mit demselben Nummernkreis und Shops, deren Theme die Datei nicht hat.
- Fehler in Smarty-Texten fallen beim Speichern auf, mit Bereich und Zeile. Nach einer Rückfrage lassen sie sich trotzdem speichern. Bei Texten eines anderen Shops prüft die Seite das vor dem Speichern mit der Vorschau.

## Regeln in beiden Backends

`Nuevo5\Components\Document\DocumentTypes` enthält sie; auch das klassische Modul verwendet die Klasse:

- Der technische Name ist nach dem Anlegen fest, weil Shop, Plugins und E-Mail-Vorlagen (`document_<Name>`) die Belegart darüber finden. Nur eine alte Belegart ohne Namen bekommt einmalig einen.
- Rechnung, Lieferschein, Gutschrift und Stornorechnung lassen sich nicht löschen, ebenso Belegarten, zu denen es Belege gibt.
- Vorhandene Belege sind Dateien. Keine Einstellung ändert sie.

## Barrierefreiheit

Die Seite nennt bei der Vorlagendatei, was für Screenreader im Beleg steckt und was eigene Texte und Vorlagen dafür brauchen. Einzelheiten: [`../plugins/pdf-belege.md`](../plugins/pdf-belege.md). 

**Text für das Logo:** Das Feld steht unter der Liste der Belegarten und gilt je Shop für alle Belegarten (`nuevo5DocumentLogoText`, Migration 3360; `Nuevo5\Components\Document\LogoText`). Leer bedeutet: Name des Shops, in neuen wie in bestehenden Shops. Der Text kommt beim Erstellen des Belegs als `alt` an das erste Bild im Element `Logo`, im HTML und damit auch in der PDF. Gespeicherte Inhalte und eigene Vorlagen ändert das nicht. Es bleibt, wie es ist, wenn

- ein Bild im Element einen eigenen Alternativtext oder `aria-label` hat,
- neben dem Bild Text steht,
- das Bild als Schmuck gekennzeichnet ist (`aria-hidden="true"`, `role="presentation"`),
- eine eigene Vorlage das Logo selbst ausgibt, statt `{$Containers.Logo.value}` zu verwenden.

## Vorschau

`DocumentType\DocumentPreview` benutzt `Shopware_Components_Document` mit den Beispieldaten des Kerns, damit Ereignisse, Theme, Einstellungen und Übersetzung wie im Shop wirken. Der Kern bekommt dafür drei Angaben, die nur in der Vorschau gelten: `_previewShopId`, `_previewDraft` (ungespeicherte Werte) und `_previewElementRenderer`. In diesem Modus vergibt er keine Belegnummer und legt weder Datensatz noch Datei an; `DocumentTypeApiTest` prüft das.

- Texte der Elemente laufen mit den Regeln der Vorschau von E-Mail-Vorlagen (`MailPreviewEngine`, siehe [`mail-templates.md`](./mail-templates.md)). Einstellungen, die nicht auf Belege gehören, erscheinen als `[Name]`.
- Freitextfelder einer echten Kundin oder eines echten Kunden kommen nicht vor.
- Bilder anderer Server lädt die PDF nur, wenn der Server in `pdf.allowedRemoteHosts` steht. Die Vorschau nennt Bilder, die fehlen werden, und ruft dafür keine Adresse auf.
- Im Browser steht der Beleg in `SandboxPreview` auf Papierbögen (`paperDocument()`), mit den Schriftgrößen und Zeilenhöhen der PDF (`HtmlToPdfRenderer::screenHtml()`). Schriftart und Umbrüche können abweichen; verbindlich ist die PDF.

## Speichern

`changed` ist eine Prüfsumme über Belegart und Elemente, denn die Tabellen haben keine Änderungszeit. Gesendet werden nur geänderte Felder. Texte je Shop speichert `/v1/translations/document-type/…` getrennt davon.
