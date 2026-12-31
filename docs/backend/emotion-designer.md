# Einkaufswelten: Designer

Modul `emotion-designer` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md). Stand: Vorschau unter `/emotions/<ID>/designer`, ohne eigenen Eintrag im Menü; dorthin führt die Liste unter „Einkaufswelten“. Ansehen mit dem Recht `emotion:read`, ändern mit `emotion:update`, „Meine Fassung als Kopie“ mit `emotion:create`.

Alle Dateien liegen in `admin-app/src/features/emotion-designer/`. Der Rechenkern kennt weder Vue noch DOM und ändert seine Eingaben nie:

| Datei | Aufgabe | Tests in `admin-app/tests/` |
|---|---|---|
| `types.ts` | Typen: Ansichten, Raster, Ergebnis einer Aktion, Formularwerte | – |
| `layout.ts` | Raster: prüfen, verschieben, Größe, hinzufügen, kopieren, ausblenden, Zeilen, Spalten, Modus, Ansichten, Vorlesereihenfolge | `emotion-layout.test.ts`, `emotion-theme.test.ts` |
| `history.ts` | Rückgängig und Wiederholen, Stand nach dem Speichern | `emotion-history.test.ts` |
| `keyboard.ts` | Taste und Zustand ergeben eine Aktion; nächstes Element, Ziel beim Verschieben | `emotion-keyboard.test.ts` |
| `values.ts` | gespeicherter Rohwert und Formularwert, geänderte Werte, Pflichtfelder | `emotion-values.test.ts` |
| `registry.ts` | Elementtypen und Rastermodi, auch von Plugins | `emotion-registry.test.ts` |
| `document.ts` | Antwort der API in Stand und zurück in den Body, Felder und Kurztext eines Elements, fehlende Angaben, Zuordnung der Serverfehler | `emotion-document.test.ts` |
| `library.ts`, `overlays.ts`, `questions.ts` | Bausteinliste, Plätze ohne Element, Rückfragen | `emotion-document.test.ts` |

Die Oberfläche:

| Datei | Aufgabe |
|---|---|
| `useDesigner.ts` | Zustand der Seite: Laden, Ansichten, Aktionen mit Rückfragen, Verlauf, Speichern, Entwurf für die [Vorschau](./emotion-preview.md) (`emotionDesignerPage.test.ts`) |
| `useWorkspace.ts` | große Ansicht und die Spalten neben dem Raster (`emotion-workspace.test.ts`) |
| `useElementTexts.ts` | Art, Kurztext, Bild und Warnungen je Element; Namen von Datensätzen und Dateien gesammelt nachgeladen |
| `EmotionDesignerPage.vue` | Kopf, Meldungen, Ansichten, Spalten, Dialoge, Tasten außerhalb des Rasters |
| `DesignerGrid.vue`, `DesignerTable.vue` | Raster und gleichwertige Tabelle, unter 600 px als Karten |
| `ElementLibrary.vue`, `ElementForm.vue`, `ElementSummary.vue` | Bausteine, Formular (Fehler: `emotion-form-errors.test.ts`), Kurzfassung |
| `PositionDialog.vue`, `RowDialog.vue`, `ViewConnections.vue`, `GridSettings.vue`, `KeyboardHelp.vue`, `QuestionDialog.vue` | Position und Größe, Zeilen, verbundene Ansichten, Aufbau und Spalten, Tastenhilfe, Rückfragen |

## Raster

- Zeilen und Spalten zählen ab 1, das Ende gehört zum Element. Ansichten: `xs`, `s`, `m`, `l`, `xl` (Smartphone hoch bis Desktop).
- Eine Aktion gilt für alle genannten Ansichten oder für keine. Eine Ablehnung nennt Grund, Ansichten und die Elemente im Weg, ein Erfolg die Folgen (`effects`: ausgeblendet, gekürzt, verschoben, Zeilen behalten). Die Oberfläche zeigt sie vor dem Übernehmen: Aktion ausführen, `effects` anzeigen, Ergebnis erst nach der Bestätigung in den Verlauf geben.
- Ausgeblendete Elemente liegen auf Zeile 1, Spalte 1, weil der Shop sie in die Höhe einrechnet. Alte Positionen ausgeblendeter Elemente bleiben, bis sie geändert werden.
- Alte Überlappungen bleiben. `conflicts()` nennt sie, geprüft wird nur das bewegte Element.
- `setColumns()` und `setMode()` wirken auf alle fünf Ansichten. Beim Verkleinern rücken auch ausgeblendete Elemente aus den wegfallenden Spalten, sonst lehnt der Server sie ab.
- Die Grundposition vorhandener Elemente ändert nur `baseFromDesktop()`. Neue Elemente bekommen sie beim ersten Speichern: `baseFromDesktop(layout, neueSchlüssel)`.
- Höchstens 12 Spalten (mehr kennt das Theme nicht) und 1 000 Zeilen.

## Übereinstimmung mit dem Shop

`admin-app/tests/fixtures/shared/emotion-theme.json` enthält Einkaufswelten und Bannerbereiche mit dem, was der Shop daraus macht. `tests/Unit/Bundle/EmotionBundle/ShopOutputTest.php` rendert die Templates des Themes und vergleicht mit der Datei, `emotion-theme.test.ts` vergleicht damit das Ergebnis des Designers. Ändert sich ein Template, schlägt eine der beiden Seiten fehl.

| Im Shop | Fundstelle | Im Designer |
|---|---|---|
| Position je Ansicht aus `start-row-<ansicht>-N`, `row-…`, `start-col-…`, `col-…`, ausgeblendet `is--hidden-<ansicht>` | `themes/Frontend/Bare/widgets/emotion/index.tpl` | `views` |
| Höhe einer Ansicht: letzte Zeile aller Elemente, auch der ausgeblendeten; `s_emotion.rows` wird nicht verwendet | ebenda, `data-rows` | `lastRowOf()` |
| Reihenfolge im HTML nach Grundposition | `EmotionElementGateway::getQuery()` | `readingOrder()` |

**Nicht gespeicherte Ansichten.** Einkaufswelten aus alten Vorlagen oder Plugins haben nicht immer alle fünf Ansichten.

- Die Breiten in `emotions.less` gelten von klein nach groß. Fehlt eine Ansicht, gilt deshalb die nächstkleinere weiter. Gibt es keine kleinere, gilt die Grundposition, nie eine größere Ansicht. `normalize()` ergänzt genauso und merkt sich die Ansicht in `filled`.
- Für Zeilen gibt es dieses Weiterreichen im Shop nicht: `jquery.emotion.js` (`initState()`) nimmt nur Klassen der aktuellen Ansicht oder, wenn kein Element sie hat, die Grundposition. Hat eine kleinere Ansicht eigene Angaben, ist der allgemeine Höhengeber zusätzlich ausgeblendet, und die Einkaufswelt hat in den Modi `fluid` und `resize` keine Höhe. Der Designer übernimmt hier Zeilen und Sichtbarkeit der kleineren Ansicht; nach dem ersten Verschieben erscheint die Einkaufswelt auch im Shop so.
- Sobald ein Element eine Ansicht speichert, richtet sich der Shop für alle Elemente danach. `changedPlaces()` nennt deshalb bei der ersten Änderung auch alle Elemente mit ergänzten Ansichten. Würde nur das geänderte gespeichert, lägen die übrigen übereinander in der ersten Zeile.

## Verlauf und Speichern

`record()` nimmt einen neuen Stand mit Textschlüssel auf, höchstens 100 Schritte. Eingaben im selben Feld mit weniger als einer Sekunde Pause ergeben einen Schritt. Nach dem Speichern `mapStates(verlauf, (stand) => afterSaving(stand, …))` aufrufen: Neue Elemente bekommen in allen Schritten ihre ID, gelöschte werden zu neuen Elementen. Holt „Rückgängig“ ein solches zurück, trägt es `restored`; seine Übersetzungen und Werte ohne Feld sind verloren, davor warnt die Oberfläche.

„Geändert“ ergibt sich aus dem Vergleich mit dem gespeicherten Stand (`changedPlaces()`, `changedRaw()`), nicht aus der Zahl der Schritte.

Ablauf in `useDesigner.save()`:

1. `findProblems()` prüft neue Elemente und geänderte Angaben. Lücken alter Elemente verhindern das Speichern nicht, sie stehen als Hinweis am Element.
2. Enthält der Stand zurückgeholte Elemente (`restored`), fragt die Seite nach.
3. `prepareChange()` setzt die Grundposition neuer Elemente (`baseFromDesktop()`) und baut den Body: alle Elemente, aber nur geänderte Werte. Plätze gehen mit allen fünf Ansichten mit, sobald sich einer geändert hat. Ohne Änderung enthält der Body weder Werte noch Ansichten noch Einstellungen.
4. `afterSaving()` läuft über alle Schritte des Verlaufs. Eingaben während der Anfrage bleiben.
5. Bei `409` nennt die Meldung, wer wann geändert hat (`loadOtherChange()`, Feld `modifiedBy`), sofern das bekannt ist und die Rolle Benutzer sehen darf. Es gibt drei Wege: neu laden, eigene Fassung als inaktive Kopie anlegen, trotzdem speichern. Trotzdem speichern sendet den ganzen eigenen Stand, sonst entstünde eine Mischung aus beiden. In einer Kopie gilt jedes Element als neu. Der Server lehnt dort auch ab, was im Original bleiben darf, z. B. Lücken, Überlappungen, Elemente inaktiver Plugins oder Einstellungen mit gelöschten Datensätzen. Die Seite nennt diese Angaben und bietet die Kopie ohne sie an. Alte, heute nicht mehr erlaubte Links verhindern die Kopie nicht: Der Server leert sie (`emptyOldLinks`), und die Kopie nennt beim Öffnen die Elemente und ihre bisherigen Links.
6. Bei `422` ordnet `elementProblems()` die Fehler über den Index im Body den Elementen zu. Hat jemand anderes ein Element entfernt (`unknown`), bietet die Seite an, es neu anzulegen.

Hinweise des Servers (`warnings`) stehen nach dem Speichern in der Meldung und nennen Elemente und andere Einkaufswelten. Die leere Auswahl von Customer Streams hat eine eigene Meldung mit Schaltfläche (`StreamListEmpty.vue`, [`emotions.md`](./emotions.md#oberfläche)); `streamsRemoved()` übernimmt danach nur Prüfwert, Hinweise und Streams, der Verlauf bleibt. Ist der Platz der Meldung weggescrollt oder vom Formular verdeckt, erscheint sie zusätzlich unten im Fenster.

## Raster, Tabelle und Formular

- Eine Aktion gilt für die gezeigte und alle verbundenen Ansichten. Eine leere Einkaufswelt beginnt mit verbundenen Ansichten, sonst ist nur Desktop aktiv. Verbinden einer anders aufgebauten Ansicht fragt vorher. Macht „Rückgängig“ das Verbinden rückgängig, trennt sich die Ansicht wieder.
- Rückfragen berechnen die Änderung nach der Antwort neu, weil ein laufendes Speichern inzwischen IDs vergeben haben kann. Der Wechsel von einem unbekannten Aufbau fragt immer, auch wenn sich kein Element ändert.
- Für Tastatur und Screenreader ist das Raster ein `listbox` mit einem Tabstopp. Griffe, Zeilennummern und die Vorschau des Ziels sind ausgeblendet, weil Tasten, Schaltflächen und „Position und Größe“ dasselbe leisten. Ansagen laufen über einen gemeinsamen Live-Bereich der Seite.
- Mit dem Finger verschieben nur die Griffe, damit sich die Seite über dem Raster scrollen lässt.
- Inhalte der Elemente erscheinen nur als Text, nie als HTML. Ohne Text steht der Dateiname des Bildes da; ist die Datei nicht zu finden, ein Platzhalter.
- Eingaben im Formular wirken sofort auf Raster und Verlauf. „Abbrechen“ stellt den Stand beim Öffnen wieder her, „Übernehmen“ prüft die Pflichtfelder und schließt.
- **Große Ansicht:** Ab 760 Pixeln Fensterbreite öffnet sich der Designer ohne Menü und offene Vorgänge ([`useWholeWindow`](shell.md#ganzes-fenster)). „Navigation einblenden“ stellt die normale Ansicht her. Die Werkzeuge stehen nebeneinander, soweit der Platz reicht, „Elemente“ und „Eigenschaften“ klappen die Spalten neben dem Raster ein und aus. Die Wahl bleibt im Browser gespeichert (`localStorage`).
- In der großen Ansicht erscheint die Spalte „Eigenschaften“ erst, wenn ein Element gewählt ist, und zwar 500 ms danach und nie, während die Maus ein Element hält: Käme sie mit dem ersten Klick, träfe der zweite eines Doppelklicks eine andere Stelle. Eingeklappt öffnen Doppelklick und Eingabetaste sie für dieses Mal. Ein Klick neben die Elemente hebt die Auswahl auf.
- Sind neben dem Menü 1100 Pixel frei, steht das Formular neben dem Raster, sonst in einem Dialog. Solange ein Dialog darüber offen ist, wechselt die Anordnung nicht (`useSteady.ts`), sonst gingen dessen Eingaben beim Drehen des Tablets verloren.
- Ist die Meldung nach dem Speichern aus dem Bild gescrollt oder vom Formular verdeckt, erscheint sie zusätzlich unten rechts. Nach „Als Kopie speichern“ und „Neu laden“ steht der Tastaturfokus auf der Meldung oder der Überschrift, weil die Schaltfläche weg ist. Liegt ein Dialog über der Seite, etwa eine Übersetzung, wirken die Tastenkürzel des Designers nicht.
- Das allgemeine Formular zeigt Felder mit Beschreibung über `ConfigForm`. Listen (`json`) ohne eigenes Formular, Felder ohne Beschreibung und nicht lesbare Werte stehen als Text darunter. Nicht lesbare Werte, Felder ohne Beschreibung und Einträge, deren Inhaltstyp es nicht mehr gibt, stehen auch unter eigenen Formularen, die sie deshalb nicht behandeln müssen. Einen nicht lesbaren Wert ersetzt nur „Wert ersetzen“. Ist das Plugin eines Elements nicht aktiv, sind seine Werte nur lesbar; Lage und CSS-Klasse bleiben änderbar. Elemente, deren Pflichtfeld sich hier nicht ausfüllen lässt, sind in der Bausteinliste gesperrt.
- Vorlagen: `insertPreset()` setzt eine Vorlage als einen Schritt in eine leere Einkaufswelt ein, gespeichert wird nichts. `unsavedChange()` liefert den Bearbeitungsstand für „Als Vorlage speichern“. `?preset=<ID>` in der Adresse setzt eine Vorlage nach dem Laden ein (`emotion-transfer.md`).
- `DesignerGrid` und `DesignerTable` nehmen über `overlays` Plätze ohne Element an (`GridOverlay`: Ansicht, Platz, Text, Bild, `name` als kurzer Text für schmale Kacheln) und haben den Slot `autofill` für Bedienelemente darunter. So erscheinen die [automatisch gefüllten Flächen](./emotion-autofill.md#oberfläche). Reichen sie weiter nach unten als das Raster, zeigt es zusätzliche Zeilen, ohne die Zeilenzahl zu ändern.

## Werte

`readValue()` liefert den Formularwert oder „nicht lesbar“. Nicht lesbare Werte zeigt die Oberfläche als Text und lässt sie unverändert. `editedValue()` gibt den gespeicherten Rohwert zurück, solange das Formular dasselbe zeigt, damit seine Schreibweise bleibt. Alle Formate mit Beispielen stehen in `admin-app/tests/fixtures/shared/emotion-values.json`; Server und Oberfläche müssen jeden Rohwert gleich lesen. Datensätze mit Schlüssel `id` sind im Formular Zahlen, Bestellnummern und Pfade Text. Felder ohne Beschreibung (`form: null`) sind nie lesbar, auch Listen nicht. Hat ein Feld ein `format`, prüft `hasFormat()` neue und geänderte Texte wie der Server; gespeicherte bleiben erlaubt. Für `missingValues()` bei nicht lesbaren Werten den Rohtext übergeben, sonst gelten sie als fehlend.

## Elementtypen und Modi

Die 13 Elementtypen des Kerns melden ihr Formular in `coreElements.ts` mit `addCoreType()` an, je Modul eine Liste, mit derselben Beschreibung wie Plugins. Typen von Plugins liest `registry.ts` aus `extensions/registry.ts` (`sdk.emotion.addElement()`, Anleitung: [`../plugins/einkaufswelt-elemente.md`](../plugins/einkaufswelt-elemente.md)). Kerntypen und bereits angemeldete Typen lassen sich nicht ersetzen. Um jedes Formular liegt [`ExtensionBoundary`](./admin-app-components.md#extensionboundary): Lädt es nicht oder scheitert es, übernimmt das allgemeine Formular mit Meldung und „Erneut versuchen“; Seite und Eingaben bleiben, weil sie im Zustand des Designers liegen. Scheitert `summary` oder `validate`, gilt es als nicht vorhanden; die Meldung in der Konsole nennt nur den Typ, nie Werte. `validate(values, saved)` bekommt auch die gespeicherten Werte (`null` bei neuen Elementen, bei Kopien die der Vorlage): Was sich nicht geändert hat, muss gültig bleiben. Ein eigenes Formular bekommt nur Felder mit lesbarem Wert (`EmotionFormProps`), die übrigen zeigt der Designer darunter als Text. In `media` stehen die Dateien der Einkaufswelt nach gespeichertem Pfad; `initialMedia()` macht daraus die Vorgabe für `ConfigForm`. Für einen unbekannten Rastermodus liefert `rules()` `null`: Raster nur anzeigen, Modus unverändert lassen.
