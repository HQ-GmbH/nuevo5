# Belegvorlagen und PDF für Screenreader

Für Themes und Plugins, die Belege ändern oder selbst PDF erzeugen. nuevo5 gibt jeder PDF aus `shopware.pdf.html_renderer` eine Struktur mit: Rechnung, Lieferschein, Gutschrift, Stornorechnung, eigene Belegarten, SEPA-Mandat und Gewährleistungshinweis. Vorhandene Vorlagen laufen ohne Änderung weiter und sehen gleich aus.

## Was aus dem HTML wird

| HTML | In der PDF |
|---|---|
| `<h1>` bis `<h6>`, `role="heading"` | Überschrift. Die erste wird Ebene 1, Lücken zwischen den Ebenen schließt der Shop. |
| `<p>`, loser Text | Absatz |
| `<ul>`, `<ol>`, `<li>` | Liste mit Nummer oder Aufzählung |
| `<table>` mit Kopfzellen | Tabelle, auch über mehrere Seiten |
| `<table>` mit nur einer Zeile oder Spalte ohne Kopfzellen, `role="presentation"` | Anordnung, keine Tabelle |
| `<a href>` | Link mit seinem Text als Beschreibung |
| `<img alt="Text">` | Bild mit Alternativtext |
| `<img alt="">`, `aria-hidden="true"`, Linien, Rahmen, Hintergründe | Schmuck, wird nicht vorgelesen |
| `lang` | Sprache des Belegs oder eines Abschnitts |
| anderes, auch unbekannte Elemente | Der Inhalt gehört zum Element darum herum. |

Gelesen wird in der Reihenfolge des HTML, nicht nach der Lage auf dem Papier. Ausnahme: Bereiche mit `position: fixed` direkt im `<body>`. Die in der oberen Hälfte der Seite kommen zuerst, die in der unteren am Ende des Belegs.

## Was deine Vorlage braucht

- **Kopfzellen:** `<th>` oder `<td role="columnheader">` über jeder Spalte, `<th scope="row">` oder `<td role="rowheader">` am Anfang einer Zeile. Mit `<td role="…">` bleiben die Stile für `td` gültig. Überschreibst du einzelne Kopfzellen in `documents/index.tpl`, zum Beispiel `document_index_table_head_name`, übernimm `role="columnheader"`.
- **Gleich viele Spalten in jeder Zeile**, auch mit `colspan` und `rowspan`.
- **Alternativtext:** `alt="…"` für Bilder mit Inhalt, `alt=""` für Schmuck. Ausnahme: Das Logo aus dem Element `Logo` bekommt bei leerem oder fehlendem `alt` den „Text für das Logo“ (Vorgabe: Name des Shops); `role="presentation"` oder `aria-hidden="true"` verhindert das. Ein fehlendes `alt` ist ein Mangel.
- **Wiederholungen:** Kopf und Fuß stehen auf jeder Seite, vorgelesen werden sie einmal. Die mitgelieferten Vorlagen setzen ab der zweiten Seite `aria-hidden="true"`. Bei Kopien älterer Vorlagen erkennt der Shop die Bereiche `head_logo`, `header`, `head_right`, `head_bottom` und `footer`, wenn ihr Inhalt gleich bleibt.
- **Titel und Sprache:** Ohne `<title>` wird die erste Überschrift zum Titel. Ohne `lang` am `<html>` setzt der Shop die Sprache des Belegs ein.
- **Schriften:** nur TrueType-Schriften, die alle verwendeten Zeichen enthalten. Zeichen über U+FFFF, zum Beispiel Emojis, kann Dompdf nicht darstellen. `<pre>` und `<code>` brauchen `font-family: monospace`, sonst nimmt Dompdf eine Schrift, die nicht in der PDF steckt.
- **Farben:** RGB. Mit CMYK entsteht der Beleg mit Struktur, aber ohne Kennzeichnung.

## Kennzeichnung als PDF/UA

Der Shop prüft jede PDF beim Erzeugen auf Sprache, Titel, Alternativtexte, Kopfzellen, gleich lange Zeilen, Schriften und fehlende Zeichen. Nur ohne Fund steht „PDF/UA-1“ in den Metadaten. Sonst entsteht der Beleg genauso, und die Funde stehen mit der Stufe `info` im Log des Kerns („The PDF does not claim PDF/UA-1“).

Diese Prüfung und auch veraPDF finden nur, was ein Programm erkennen kann. Ob ein Alternativtext passt oder die Reihenfolge sinnvoll ist, müssen Menschen prüfen, am besten mit einem Screenreader. Aus der Kennzeichnung folgt nicht, dass ein Beleg alle gesetzlichen Anforderungen erfüllt.

So prüfst du eine eigene Vorlage mit [veraPDF](https://verapdf.org):

```bash
verapdf --flavour ua1 --format text beleg.pdf
```

## Eigene PDF aus einem Plugin

```php
use Nuevo5\Components\Pdf\DocumentLanguage;

$html = DocumentLanguage::declare($html, $shop->getLocale()->getLocale());
$pdf = $container->get('shopware.pdf.html_renderer')->render($html, ['format' => 'A4', 'margin_top' => 20]);
```

`declare()` ergänzt `lang`, wenn das HTML keines hat. Fehlt das `<html>` ganz, trägt es die Sprache in einem `<meta>` ein. Die übrigen Klassen in `Nuevo5\Components\Pdf` sind intern und können sich ändern.

## Wenn etwas nicht geht

- Verwendet eine Vorlage etwas, das PDF/A nicht erlaubt, zum Beispiel CMYK, versucht es der Shop ohne diese Regeln noch einmal. Misslingt auch das, entsteht der Beleg ohne Struktur wie früher. Beides steht als Warnung im Log.
- `'pdf' => ['accessible' => false]` in der `config.php` schaltet die Struktur ab. Mit `'renderer' => 'mpdf'` gibt es keine.
- ZUGFeRD: Die XML kommt direkt in die PDF des Shops, die Struktur bleibt. Bei PDF aus einer anderen Quelle, zum Beispiel aus einem Plugin, übernimmt wie bisher `atgp/factur-x` die Seiten; dabei geht die Struktur verloren, und das Log nennt den Grund.
- Schon ausgestellte Belege sind Dateien und bleiben, wie sie sind.
