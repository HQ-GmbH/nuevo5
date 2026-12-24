# Einkaufswelten

Modul `emotions` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/emotions.md`](../admin-api/emotions.md); Formulare der Elemente: [`emotion-elements-content.md`](./emotion-elements-content.md).

Stand: Liste mit Status, Position und Löschen, Lesen, Anlegen, Speichern und Kopieren der ganzen Einkaufswelt, Übersetzungen der Elemente, Bausteine, Auswahl für die Einstellungen und die Verwaltung der Templates in der Admin-API. Dazu die [Oberfläche](#oberfläche) mit Liste, Einstellungen und Templates und der [Designer](./emotion-designer.md). Der Menüeintrag „Einkaufswelten“ öffnet die Liste; das klassische Modul bleibt über „Im klassischen Backend öffnen“ erreichbar.

## Ein Format für alle

`GET /v1/emotions/{id}` ist die einzige Darstellung einer Einkaufswelt. Einstellungen, Designer, Vorschau, Vorlagen und Export benutzen sie, damit jede Regel nur einmal vorkommt. `tests/Unit/AdminApi/Emotion/fixtures/emotion.json` ist das Muster dazu: Ein Test bildet es aus erfundenen Tabellenzeilen (`EmotionRows`) und prüft es gegen die OpenAPI-Beschreibung.

| Klasse (`engine/Nuevo5/AdminApi/Emotion/`) | Aufgabe |
|---|---|
| `EmotionReader` | Tabellenzeilen lesen (`raw()`, auf Wunsch gesperrt) und die Antwort zusammenstellen (`detail()`) |
| `EmotionFormat` | Zeilen in das Format der API umwandeln, Prüfwert `changed` bilden; ohne Datenbank |
| `EmotionValues` | Rohwert und API-Wert: dekodieren, für die Datenbank kodieren, unveränderte und leere Werte erkennen |
| `ComponentLibrary` | Bausteine und Felder mit Bezeichnungen in der Sprache des Benutzers |
| `EmotionFieldMapper` | Formular je Feld und Prüfung der Rohwerte |
| `EmotionFormOptions` | Auswahl und Vorgaben der Einstellungen |
| `EmotionInput` | gesendete Einkaufswelt gegen den gespeicherten Stand prüfen; liefert, was zu schreiben ist |
| `EmotionSettings`, `EmotionGrid`, `EmotionLists` | Regeln für Einstellungen, Raster und Listen in Elementen; ohne Datenbank |
| `EmotionWriter` | anlegen, speichern und kopieren über die Modelle, in einer Transaktion |
| `EmotionWarnings`, `EmotionRefresh` | Hinweise beim Lesen, nach dem Speichern und nach dem Umschalten; HTTP-Cache und SEO-Adressen nach jeder Änderung und nach dem Löschen |
| `ElementTranslations` | Übersetzungen der Elemente lesen und speichern |
| `EmotionTemplates`, `EmotionTemplateUsages` | Templates |
| `EmotionList` | Spalten, Filter und Zeilen der Liste |
| `EmotionStatus` | Status und Position aus der Liste ändern |
| `EmotionRemoval`, `EmotionUsages` | Löschen, Verwendungen |

## Regeln beim Lesen

- **Wie der Shop.** Ansichten und Werte werden über das Element gelesen, nicht über `emotionID` der Kindtabellen, weil diese Spalte im Bestand veraltet sein kann. Bei doppelten Werten eines Feldes gilt die letzte Zeile.
- **Nichts verschweigen.** Fehlende Bausteine, Werte ohne Feld und nicht lesbares JSON bleiben sichtbar, damit das Speichern sie unverändert lassen kann.
- **Prüfwert.** `EmotionFormat::fingerprint` erfasst alle Spalten von `s_emotion` außer Benutzer, Änderungszeit und Vorschau. Eine leere Wertzeile zählt wie eine fehlende, weil eine Übersetzung fehlende Zeilen anlegt; sonst meldete ein offener Designer danach einen falschen Konflikt.
- **Vorschaukopien** (`preview_id` gesetzt) sind keine eigenen Einkaufswelten und werden nicht gefunden und nicht mitgezählt.
- **Bezeichnungen** kommen aus den Textbausteinen des klassischen Moduls, da die Datenbank sie nur auf Deutsch enthält. Texte, die dort fehlen, stehen in `snippets/backend/emotion/admin_api.ini`. Bei Plugins gilt der gespeicherte Text.
- **Medien** liefert die Antwort gesammelt unter `media`. Welche Formularfelder Medien enthalten, ergänzen Plugins wie bisher über das Ereignis `Shopware_Plugin_Collect_MediaXTypes`.

## Regeln beim Speichern

- **Öffnen und Speichern ändert nichts.** Ohne Änderung bleibt außer dem Änderungsdatum jede Zeile gleich, auch der eingetragene Benutzer. `EmotionSaveOutputTest` vergleicht dazu Zeilen und HTML aller vorhandenen Einkaufswelten.
- **Gleich ist keine Änderung.** `EmotionInput` vergleicht jede Einstellung, Ansicht und jeden Wert mit dem gespeicherten Stand. Geprüft und geschrieben wird nur, was abweicht; alte Fehler im Raster oder in Werten verhindern das Speichern nicht und erscheinen als Hinweis.
- **Werte nach Feldname.** Geschrieben wird die Zeile, die auch der Shop liest. Bei Auswahlknöpfen wandert mit dem Wert die Feldnummer.
- **JSON.** Die API unterscheidet `{}` und `[]` nicht. `EmotionValues::toStorage()` bekommt deshalb den bisherigen Text und lässt leere Objekte von Plugins Objekte. Leere Listen werden als `[]` gespeichert, weil Slider an leerem Text scheitern.
- **Listen.** Neue Bilder im Slider brauchen ein vorhandenes Medium, Pfad und `mediaId` müssen zusammenpassen. Unveränderte Bilder behalten ihren gespeicherten Pfad. Neue und geänderte Links in Bannerbereichen prüft der Server wie `linkProblem()` im neuen Backend; beide Seiten testen dieselben Fälle aus `admin-app/tests/fixtures/shared/emotion-links.json`.
- **Raster.** Fehlt eine Ansicht, gilt wie im Shop die nächstkleinere, sonst die Grundposition. Kommt eine Ansicht dazu, stehen die Zeilen weiter von schmal nach breit (`EmotionGrid::viewRows()`), weil die Templates daraus die Bildgrößen ableiten. Überlappungen zählen nur, wenn eines der beiden Elemente geändert ist.
- **Sperren.** Zuerst wird die Zeile in `s_emotion` gesperrt, mit `parentId` zusammen mit der übergeordneten Landingpage, damit gleichzeitige Änderungen keine Kette bilden.
- **Cache.** Nach dem Commit erneuert `EmotionRefresh` immer die Einkaufswelt, bei Einstellungen zu Ort, Sichtbarkeit und Vollbild alte und neue Kategorien, bei Landingpages alte und neue übergeordnete und deren SEO-Adressen. Frühere Adressen leiten weiter. Damit das wirkt, trägt die Seite einer Landingpage (`frontend/campaign`) die Kennungen aller Einkaufswelten, die sie zeigt.

## Kopieren und Übersetzungen der Elemente

- **Kopieren** geht von den Tabellenzeilen aus, nicht vom Format der API: Auch doppelte Ansichten, Werte ohne Feld und Spalten von Plugins in `s_emotion` kommen mit. Geschrieben wird über die Modelle; Spalten, die das Model nicht kennt, ergänzt danach `copyColumns()`. Leeres JSON wird dabei zu `[]`.
- **Übersetzungen der Elemente** ordnet die Kopie nach ID zu. Zwei Elemente am selben Platz behalten so jeweils ihre eigenen Texte.
- **Element übersetzen.** Der Typ `emotionElement` ist unter `/v1/translations` gesperrt, weil Felder und Prüfung vom Baustein abhängen. `ElementTranslations` nutzt denselben Speicher (`TranslationStore`) und dieselbe Prüfung wie `EmotionInput`.
- **Fehlende Wertzeile.** Der Shop übersetzt nur Felder mit eigener Zeile in `s_emotion_element_value`. Beim Übersetzen wird sie deshalb leer angelegt; für `changed` der Einkaufswelt zählt sie wie eine fehlende.

## Automatisch gefüllte Flächen

`EmotionInput` prüft `autofill` mit `AutofillConfig::validate()` und `AutofillReferences`, geschrieben wird `AutofillConfig::toJson()`. Dieser Text ohne Leerzeichen ist Voraussetzung für die Suche nach Verwendungen: Product Streams, Kategorien samt Unterkategorien und Sortierungen lassen sich nicht löschen, solange eine Einkaufswelt sie als Quelle nennt. Ändert sich ein Product Stream, werden auch diese Einkaufswelten im HTTP-Cache erneuert.

## Liste, Status und Löschen

- **Zustand wie im Shop.** `state` vergleicht den Zeitraum mit der Uhrzeit der Datenbank, wie `DeviceConfiguration`.
- **Eigener Prüfwert.** `statusChanged` umfasst nur Status und Position. Wer in der Liste umschaltet, stört niemanden, der gerade Elemente bearbeitet. Ein geöffneter Designer meldet danach dagegen einen Konflikt, weil sein Wert `changed` beide Felder enthält.
- **Löschen in einer Transaktion.** Die Einkaufswelt wird gesperrt, danach die Verwendung geprüft und gelöscht. Elemente gehen über das Model, damit auch Ansichten mit veralteter `emotionID` verschwinden; Übersetzungen der Elemente löscht das Model nicht.
- **Mehrfachlöschen** löscht jede Einkaufswelt in ihrer eigenen Transaktion. Schließt ein Fehler beim Schreiben den EntityManager, geht es mit einem neuen auf derselben Verbindung weiter.
- **Ereignis** `Nuevo5_AdminApi_Emotion_Deleted` mit `emotionId`, nach dem Speichern. Ein Fehler darin steht im Protokoll und bricht nichts ab.
- **Einstellungen als Verwendung:** Werte von Einstellungen, deren Auswahl Landingpages sind, auch in Plugins, und `PageNotFoundDestination`. Eine Vorgabe zählt nur, solange der Hauptshop keinen eigenen Wert hat.
- **Links als Verwendung:** `LinkSearch` findet auch Links in übersetzten Elementen und in Bannern.
- **Vorschaukopien** zählen bei keiner Verwendung mit. Ausnahme sind Medien: Sie zählen für das Original, weil die offene Vorschau sie noch zeigt.

## Templates

Ein Template ist ein Name für eine Datei in `widgets/emotion/` des Themes. Der Name der Datei darf keinen Pfad enthalten; vorhandene Einträge mit Pfad bleiben gültig, bis sie jemand ändert. Fehlt die Datei in einem Theme eines aktiven Shops, nennt `missingIn` das Theme. Das ist nur ein Hinweis, denn Plugins können Vorlagen zur Laufzeit ergänzen. Template 1 und verwendete Templates lassen sich nicht löschen; das klassische Modul löscht auch verwendete.

Ändert sich die Datei eines Templates, erneuert `ContentRefresh` die Seiten der Einkaufswelten, die es verwenden, und ihrer übergeordneten Landingpages, bei mehr als 100 den ganzen HTTP-Cache.

## Oberfläche

`admin-app/src/features/emotions/`, Vorschau. Die Seiten sind über ihre Adresse erreichbar. `module.ts` meldet mit Absicht weder `classicPages` noch `navPages` an, sonst zeigte das Menü auf die neue Seite.

| Adresse | Seite |
|---|---|
| `/emotions` | Liste; Status und Position in der Zeile, Kopieren und Löschen auch für mehrere |
| `/emotions/new` | dieselbe Liste mit offenem Dialog zum Anlegen |
| `/emotions/<ID>/settings` | Einstellungen der Einkaufswelt oder Landingpage |
| `/emotions/<ID>/autofill` | [freie Flächen mit Artikeln füllen](./emotion-autofill.md#oberfläche) |
| `/emotions/templates` | Templates |

- **Nur Geändertes.** `settingsBody()` vergleicht mit dem geladenen Stand und sendet abweichende Einstellungen und Freitextfelder, nie die Elemente. Unbekannte gespeicherte Werte, z. B. ein gelöschtes Template, bleiben auswählbar.
- **Aufbau, Spalten, Abstand und Zeilenhöhe** stehen in den Einstellungen nur zum Lesen, weil Änderungen daran Elemente verschieben. Geändert werden sie im Designer mit Rückfrage und Rückgängig.
- **Zeiten** gelten in der Zeitzone des Servers und werden nicht in die des Browsers umgerechnet. Sekunden bleiben erhalten, solange niemand die Uhrzeit ändert. Ein Datum ohne Uhrzeit meint den ganzen Tag.
- **Eingaben während einer Anfrage** bleiben (`rebase()`), auch wenn „Deaktivieren“ oder „Für alle sichtbar machen“ für sich gespeichert wird.
- **Hinweise.** `hints.ts` macht aus `warnings` Texte für Liste, Einstellungen und Designer. Sie nennen andere Einkaufswelten und, wo die Seite sie kennt, Elemente. Ein neuer Code braucht einen Text in `i18n/hints.ts`, bis dahin erscheint ein allgemeiner Satz.
- **Leere Auswahl von Customer Streams.** Ist statt „keine“ ein leerer Text gespeichert, zeigt der Shop die Einkaufswelt niemandem. `StreamListEmpty.vue` bietet „Für alle sichtbar machen“ an und sendet nach einer Rückfrage `customerStreamIds: null`. Von selbst geschieht das nie, weil es die Ausgabe des Shops ändert.
- **„Gespeichert.“** und die Meldungen der Liste stehen oben auf der Seite. Ist der Platz weggescrollt oder verdeckt, wiederholt `useSavedNote()` sie unten im Fenster.
- **Vorlagen, Export und Import** ([eigenes Dokument](./emotion-transfer.md)) erreicht die Liste über den Seitenkopf, „Exportieren“ in der Zeile und „Beginnen mit“ beim Anlegen.
- **Nach dem Löschen** steht der Tastaturfokus auf „Löschen“ der nächsten Zeile (`useRemovalFocus()` in `focus.ts`).
- **Seite für nicht gefundene Adressen.** Ist die eingestellte Landingpage inaktiv, zeigt der Shop dort seine Startseite. Die Rückfrage zum Löschen nennt das neben „Deaktivieren“.
- **Mehrere löschen.** `deletePlan()` entscheidet vor der Rückfrage, was bleibt: Eine Hauptseite geht nur mit allen Unterseiten zusammen, Unterseiten zuerst. `force` bekommen nur die Einkaufswelten, deren Verwendung die Rückfrage nennt.
- `EmotionPages.vue` verbindet die Seiten einer Einkaufswelt; weitere kommen dort in die Liste `PAGES`. Die Zeile unter dem Namen liefert auf allen `pageSubtitle()`, und `part` am `PageHeader` unterscheidet sie in der Leiste der offenen Datensätze und im Titel des Browsers („Einstellungen: Winter“).
- **Dialoge mit Formular** fragen vor dem Schließen nur, wenn etwas eingegeben wurde (`useDialogClose()`). Ein korrigiertes Feld verliert seinen Fehler (`useErrorReset()`), nach einem abgelehnten Absenden steht der Fokus im ersten Feld mit Fehler (`focusFirstError()`).
