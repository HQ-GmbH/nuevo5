# PDF mit Struktur für Screenreader

## CHANGELOG: Hinzugefügt
- **PDF-Belege mit Struktur für Screenreader** (2026-12-25; neu `engine/Nuevo5/Components/Pdf`, `docs/plugins/pdf-belege.md`, `tests/Unit/Components/Pdf/AccessiblePdfTest.php`, `tests/Unit/Components/Pdf/PdfOutline.php`, `tests/Functional/Components/Pdf/AccessibleDocumentsTest.php`; geändert `HtmlToPdfRenderer`, `ZugferdPdfWriter`, `GuaranteeNoticeAttachment`, `GuaranteeNoticeDocument`, `SepaPaymentMethod`, `Document.php`, `Default.php`, `services.xml`, `documents/index.tpl`, `documents/index_sr.tpl`, `sepa/email.tpl`, `.github/scripts/check-pdfa.sh`, `ci.yml`, Seite „PDF-Belege“ des neuen Backends): Rechnung, Lieferschein, Gutschrift, Stornorechnung, SEPA-Mandat und Gewährleistungshinweis enthalten Überschriften, Tabellen mit Kopfzellen, Listen, Links, Alternativtexte, Sprache und Titel. ZUGFeRD-PDFs behalten die Struktur. Das Aussehen bleibt gleich, nur die Beschriftungen im SEPA-Mandat sind dunkler (Kontrast 4,7:1 statt 2,8:1). Ausgestellte Belege ändern sich nicht. Abschalten: `pdf.accessible` in der `config.php`.
  *PDF documents with a structure for screen readers: headings, tables with header cells, lists, links, alternative texts, language and title, also in ZUGFeRD PDFs. The layout stays the same, only the labels of the SEPA mandate are darker. Issued documents do not change. Switch off with `pdf.accessible`.*

## FEATURELISTE: PDF und Belege
| PDF-Belege mit Struktur für Screenreader (Überschriften, Tabellen, Listen, Links, Alternativtexte, Sprache), auch als ZUGFeRD; Kennzeichnung als PDF/UA-1 nur nach eigener Prüfung ohne Fund; Einstellung `pdf.accessible` | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-25 | [PDF-Belege für Screenreader](docs/handbuch/STICHPUNKTE.md#pdf-belege-für-screenreader) |

## HANDBUCH: Betreiberinnen und Betreiber
### PDF-Belege für Screenreader

- Was (seit 25.12.2026): Neue PDF des Shops enthalten eine Struktur, mit der Screenreader sie vorlesen können: Überschriften, Absätze, Tabellen mit Kopfzellen auch über mehrere Seiten, Listen, Links, Alternativtexte, Sprache und Titel. Kopf und Fuß, die sich auf jeder Seite wiederholen, werden einmal vorgelesen, der Fuß am Ende des Belegs. Das ersetzt die Angaben „nicht getaggt“ und „Seiten werden mit FPDI übernommen“ in den Abschnitten zum Gewährleistungshinweis und zu ZUGFeRD.
- Wofür: Rechnung, Lieferschein, Gutschrift, Stornorechnung, eigene Belegarten, SEPA-Mandat, Gewährleistungshinweis zur Bestellbestätigung und ZUGFeRD-PDFs.
- Nichts zu tun: Die Funktion ist an. Aussehen, Nummern, Buchungen und die Regeln für Stornos bleiben gleich. Schon ausgestellte Belege sind Dateien und bleiben unverändert.
- Eigene Texte und Vorlagen: Bilder brauchen einen Alternativtext, Tabellen Kopfzellen. Fehlt etwas, entsteht der Beleg trotzdem, trägt aber keine Kennzeichnung „PDF/UA-1“; den Grund nennt das Log (`corelogger`, Stufe `info`). Einzelheiten: [`docs/plugins/pdf-belege.md`](../plugins/pdf-belege.md).
- Gewährleistungshinweis: Die Mitteilung der EU ist ein Bild. Vorgelesen wird der Text aus der Einstellung `nuevo5GuaranteeNoticeAlt`, sonst nur der Titel. Trage dort den vollständigen Text der Mitteilung ein.
- Grenzen: Die automatische Prüfung erkennt nur technische Mängel. Ob Reihenfolge und Alternativtexte verständlich sind, zeigt nur ein Test mit einem Screenreader. Die Kennzeichnung sagt nicht aus, dass ein Beleg alle gesetzlichen Anforderungen erfüllt. Keine Rechtsberatung.
- Kontrast der mitgelieferten Vorlagen: Text auf Weiß mit mindestens 4,7:1 (WCAG AA verlangt 4,5:1). Die Fußzeile ist mit etwa 5,8 Punkt klein; WCAG schreibt keine Mindestgröße vor. Größer geht es unter „PDF-Belege“ im Bereich „Fußzeile“.
- Dateigröße: eine Seite wächst um etwa 10 KB, eine Rechnung mit 400 Positionen von 113 auf 478 KB.
- Abschalten: `'pdf' => ['accessible' => false]` in der `config.php`.
- Wenn etwas schiefgeht: Lässt sich ein Beleg nicht mit Struktur erzeugen, entsteht er wie früher ohne, mit einer Warnung im Log. ZUGFeRD fällt ebenso auf den bisherigen Weg mit FPDI zurück.
- Fundstellen: `engine/Nuevo5/Components/Pdf` (`TaggedCanvas`, `TaggedCpdf`, `PageStructure`, `StructureTree`, `StructureCheck`), `HtmlToPdfRenderer::renderTagged()`, `ZugferdPdfWriter`, `.github/scripts/check-pdfa.sh`.

## HANDBUCH: Plugin-Anbieter
### Belegvorlagen und PDF für Screenreader

- Vorhandene Vorlagen, Smarty-Blöcke und Ereignisse funktionieren weiter; `HtmlToPdfRenderer::render()` hat dieselbe Signatur.
- Überschreibst du Kopfzellen in `documents/index.tpl`, übernimm `role="columnheader"`, in der Summentabelle `role="rowheader"`. Sonst fehlt dem Beleg nur die Kennzeichnung PDF/UA-1.
- Eigene PDF: `Nuevo5\Components\Pdf\DocumentLanguage::declare($html, 'de_DE')` ergänzt die Sprache.
- Anleitung: [`docs/plugins/pdf-belege.md`](../plugins/pdf-belege.md).

## HANDBUCH: Entwicklung und Betrieb
### Prüfung der PDF-Belege mit veraPDF

- `.github/scripts/check-pdfa.sh` prüft alle PDF aus den Funktionstests: jede auf PDF/UA-1, ZUGFeRD zusätzlich auf PDF/A-3b. Jeder Bericht zu jeder Datei zählt, und jeder angegebene Standard braucht einen.
- Mit `VERAPDF=<Pfad>` nimmt das Skript ein vorhandenes veraPDF, statt es herunterzuladen.
- Die Klassen in `engine/Nuevo5/Components/Pdf` erweitern geschützte Methoden von Dompdf 3.1. Deshalb nennt `composer.json` genau eine Version. Vor einem Update von Dompdf `AccessiblePdfTest` mit der neuen Version ausführen: Eine geänderte Signatur kann PHP nicht abfangen, dann entstünde kein Beleg.
