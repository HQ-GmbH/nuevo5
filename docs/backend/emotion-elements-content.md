# Einkaufswelten: Formulare der Elemente

Modul `emotion-elements-content` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Einkaufswelten: [`emotions.md`](./emotions.md); Endpunkt: `GET /v1/emotions/components` in [`../admin-api/emotions.md`](../admin-api/emotions.md).

`Nuevo5\AdminApi\Emotion\EmotionFieldMapper` beschreibt die Formulare und prüft Rohwerte. Eigene Formulare gibt es hier für Text, Code, iFrame, YouTube und Video. Alle Elemente ohne eigenes Formular, auch die der Plugins, zeigt das allgemeine Formular des Designers.

## Formulare

- `elements.ts` meldet die Formulare an, `emotion-designer/coreElements.ts` registriert sie. Jedes lädt erst beim Öffnen eines Elements.
- `ContentFields.vue` ist die gemeinsame Hülle um `ConfigForm`: Reihenfolge und Gruppen (`FormLayout`), Hinweise und Texte für falsche Formate. Ein Feld, das die Anordnung nicht kennt, steht nach den Hauptfeldern und geht nie verloren.
- Bezeichnungen und Hilfetexte liefert der Server (`ComponentLibrary::SNIPPETS`, `snippets/backend/emotion/admin_api.ini`), damit Formular, Fehlerliste und Übersetzung dieselben Wörter zeigen.
- Hinweise wie „Autoplay ohne stumm“ verhindern das Speichern nicht.
- YouTube: „Erst nach Zustimmung laden“ ist nur bei neuen Elementen vorbelegt (`form.default`). Gespeicherte Werte zeigt das Formular, wie der Shop sie liest.
- YouTube: Eine eingefügte Adresse wird zur Video-ID. Dabei wird nichts abgerufen, auch keine Vorschau. Eine gespeicherte Adresse bleibt, bis jemand das Feld ändert.
- Code wird nur im Editor gezeigt, nie ausgeführt oder als HTML eingesetzt.

## Übersetzung

`ElementTranslations.vue` steht unter jedem Formular mit übersetzbaren Feldern, auch unter denen anderer Module und der Plugins. Es nutzt `TranslationDialog` mit eigener Quelle (`elementTranslations.ts`) und `GET`/`PUT /v1/emotions/{id}/elements/{elementId}/translations/{shopId}`.

- Nur für gespeicherte Elemente. Übersetzungen speichern sofort und gehören nicht zum Verlauf des Designers.
- Listen und Felder ohne Beschreibung lassen sich nicht übersetzen, der Dialog nennt sie. Ein Wert, den das Formular nicht lesen kann, fehlt im Dialog und bleibt unverändert.
- `null` entfernt die Übersetzung eines Feldes. „Nein“ wird als `0` gesendet, weil leer „keine Übersetzung“ heißt.

## Beschreibung der Felder

`describe()` ergänzt je Baustein `limits` und je Feld `form` und `reason`. `form` hat das Format von `ConfigFieldMapper`, dazu `code` (Programmcode, wird nur im Shop ausgeführt), `format`, `entityTypeFrom` und den Typ `json` für Listen mit eigenem Formular (`banner-areas`, `banner-slides`, `manufacturers`). `format` `banner-link` gilt für den Link eines Banners, siehe [`emotion-elements-catalog.md`](./emotion-elements-catalog.md#links).

- Bausteine des Kerns werden nur am `x_type` erkannt, ihre Felder am Namen. IDs und Anzeigenamen unterscheiden sich je Installation.
- Die meisten Vorgaben und alle Abhängigkeiten des Kerns stehen nur in den Ext-JS-Formularen. Der Mapper liefert sie, z. B. 500 ms Geschwindigkeit oder „Artikel nur bei Auswahl Ausgewählter Artikel“. Eine Bedingung gilt nur, wenn der Baustein das Feld hat, von dem sie abhängt.
- `required` in `form` weicht von der Datenbank ab: Ja/Nein-Felder sind nie Pflicht, abhängige Felder nur, wenn sie sichtbar sind, und das Vorschaubild von YouTube ist freiwillig, weil die Vorlage ohne auskommt.
- Zahlenfelder von Plugins sind Kommazahlen, denn das Feld sagt nicht, ob es ganze Zahlen verlangt.
- Plugins ändern `limits` und `form` ihrer eigenen Bausteine mit `EmotionElementDefinition`. `ElementDefinitions` hängt sie an, `ElementFields` prüft jede Änderung; bei einem Fehler gilt die ursprüngliche Beschreibung. Das gilt nur, solange das Plugin aktiv ist.
- Code aus einem Formular oder Store wird nie ausgeführt. Was sich nicht darstellen lässt, hat `form: null` mit `reason`; der Wert bleibt unverändert.

## Rohwerte

Gespeichert ist Text, bei `valueType` `json` eine JSON-Liste. `read()` rechnet ihn in den Formularwert um. Nicht lesbar heißt: Wert schreibgeschützt zeigen und nicht verändern.

| Typ | gespeichert | nicht lesbar |
|---|---|---|
| `boolean` | `1` an, leer aus; `true` und `0` werden gelesen | jeder andere Text; `false` wertet der Shop als an |
| `integer`, `float` | Dezimalzahl mit Punkt | alles andere; Kommazahlen in ganzzahligen Feldern bleiben lesbar |
| `date`, `time` | `Y-m-d`, `H:i` (Sekunden nur, wenn sie nicht 0 sind) | unmögliche Angaben |
| `select` | Wert der Option | Wert ohne Option |
| `media` | Pfad oder, wo erlaubt, Adresse eines anderen Servers; `0` heißt wie leer „kein Medium“ (Vorgabe der Datenbank beim Vorschaubild von YouTube) | ID eines Mediums |
| `entity` | ID oder Bestellnummer, mehrere als `\|a\|b\|` | ID, die keine Zahl ist |
| `json` | Liste von Zeilen, leer `[]` | alles andere |

`admin-app/tests/fixtures/shared/emotion-values.json` enthält dazu gemeinsame Testfälle für Server und Oberfläche: `raw`, `readable`, `value` (Formularwert) und `written` (Text, den die Oberfläche für den Formularwert schreibt).

## Prüfung

- `check()` prüft einen gesendeten Rohwert gegen das Formular und liefert den Fehlercode. Ein unveränderter Wert ist immer erlaubt, auch wenn er heute nicht mehr gültig wäre. Listen mit mehr als 100 Einträgen bleiben, dürfen aber nicht wachsen. Die Länge zählt in Bytes, weil die Datenbank sonst still abschneidet.
- `missing()` nennt fehlende Pflichtfelder für alle Werte eines Elements zusammen.
- `resolve()` setzt beim Baustein „Inhaltstyp“ den Typ der auswählbaren Einträge nach dem gewählten Inhaltstyp.
- Ob ein Datensatz oder Medium vorhanden ist und ausgewählt werden darf, prüft wie überall `RecordFieldChecker` mit `form`.
