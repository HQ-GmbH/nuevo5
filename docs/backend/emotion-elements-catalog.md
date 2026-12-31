# Einkaufswelten: Banner, Artikel, Kategorien, Hersteller, Blog

Modul `emotion-elements-catalog` des neuen Backends. Grundlagen: [`emotion-designer.md`](./emotion-designer.md). Stand: Formulare für Banner mit klickbaren Flächen, Banner-Slider, Artikel, Artikel-Slider, Kategorie-Teaser, Hersteller-Slider, Blog und Inhaltstyp.

`bannerTypes.ts` und `elements.ts` nennen die Formulare und die Prüfung vor dem Speichern, `emotion-designer/coreElements.ts` meldet sie an. Texte: `i18n/banner.ts`. Felder ohne eigene Bedienung zeigt `ConfigForm` (`formFields.ts`), auch solche, die ein Plugin am Element ergänzt hat; nicht lesbare zeigt der Designer.

## Klickbare Bereiche eines Banners

`admin-app/src/features/emotion-elements-catalog/bannerAreas.ts`, Tests in `admin-app/tests/emotion-banner-areas.test.ts` und `emotion-theme.test.ts`.

- Ein Bereich ist das gespeicherte Objekt selbst, in Pixeln des Originalbilds. Unveränderte Bereiche bleiben dasselbe Objekt: Zahlen als Text, unbekannte Schlüssel und ihre Reihenfolge ändern sich nicht. Geänderte Bereiche bekommen ganze Zahlen.
- Die Oberfläche rechnet nur Eingaben um (`toImage()`, `boxFromShown()`), nie gespeicherte Zahlen beim Anzeigen. `percentOf()` ist die Rechnung aus `component_banner.tpl`; damit lassen sich Bereiche ohne Umrechnung über ein Bild beliebiger Breite legen. `ShopOutputTest` prüft beides am Template.
- Mindestgröße 10 Pixel, ein neuer Bereich hat 100 × 100, höchstens Bildgröße. Neue Bereiche bekommen die nächste freie Nummer (`resizerIndex`).
- Anderes Bild: `needsDecision()` sagt, ob gefragt werden muss, `adjustAreas()` passt anteilig an. Benachbarte Bereiche bleiben benachbart.

### Links

Was der Shop daraus macht, bestimmt `BannerComponentHandler`:

| Link | `linkKind()` | Im Shop |
|---|---|---|
| `/angebote` | `page` | Adresse des Shops davor |
| `shopware.php?…` | `page` | unverändert |
| `https://…`, `http://…`, `mailto:…` | `external` | unverändert |
| alles ohne `/` am Anfang und ohne `://` | `article` | Suche nach der Bestellnummer |
| `javascript:…`, `data:…`, `tel:…`, `ftp://…` | `other` | unverändert, wenn keine passende Bestellnummer existiert |

`linkProblem()` lässt für neue Links nur zu, was der Shop als Link versteht. Vorhandene Links bleiben und werden von `checkAreas()` nur gemeldet. Titel und Link sind für neue Bereiche Pflicht, bei alten gibt es eine Warnung.

`shopware.php?sViewport=cat&sCategory=…` und `…sViewport=detail&sArticle=…` ersetzt der Shop bei der Ausgabe durch die SEO-Adresse. Für Banner und Slider gelten eigene Regeln (`bannerLinks.ts`, am Server `EmotionLists::isBannerLink()` und `isSlideLink()`, gemeinsame Beispiele in `admin-app/tests/fixtures/shared/emotion-links.json`):

| | Kategorie | Artikel | Seite im Shop | Andere Website |
|---|---|---|---|---|
| Banner | `shopware.php?…` | `shopware.php?…` | `/…` | `http(s)://`, `mailto:` |
| Fläche | `shopware.php?…` | Bestellnummer | `/…` | `http(s)://`, `mailto:` |
| Bild im Slider | nein | nein | `/…` | `http(s)://` in Kleinbuchstaben |

Beim Slider setzt der Shop seine Adresse vor alles andere, `shopware.php?…` bekäme dort keine SEO-Adresse. Deshalb gibt es keine Auswahl von Datensätzen. Ein gespeicherter Link, der nicht in die Tabelle passt, erscheint als „Bisherige Angabe“ und bleibt speicherbar, bis ihn jemand ändert. Der Server vergleicht dafür mit dem gespeicherten Element, bei Kopien mit der Vorlage. „Meine Fassung als Kopie“ leert solche Links und nennt sie. Bilder im Slider haben keine Nummer: Jeder gespeicherte Link zählt für ein Bild, zuerst für das mit derselben Datei.

`LinkField.vue` merkt sich je Ziel die letzte Eingabe und ergänzt fehlendes `/` und `https://`.

## Formular „Banner“

- Ein anderes Bild und die Entscheidung über die Flächen werden zusammen übernommen: ein Schritt für „Rückgängig“. Abbrechen lässt beides, wie es war. Anteilig anpassen geht nur, wenn beide Größen bekannt sind.
- Die Größe kommt aus der Medienverwaltung, ersatzweise aus der Datei. Der Shop rechnet mit der Größe aus der Datenbank; fehlt sie dort, stimmen die Flächen im Shop nicht.
- Vektorgrafiken können keine Flächen und keinen Bildausschnitt haben.

## Bereichseditor

`BannerAreaEditor.vue`, Zustand ohne DOM in `areaList.ts`. Nichts verlässt den Dialog vor „Übernehmen“; ohne Änderung wird nichts gemeldet. Wer die Seite mit nicht übernommenen Bereichen verlässt, wird gefragt.

| Taste auf einer Fläche | Wirkung |
|---|---|
| Tabulator | nächste Fläche |
| Pfeiltasten | 1 Pixel verschieben |
| Umschalt + Pfeiltasten | 10 Pixel |
| Alt + Pfeiltasten | Größe ändern, mit Umschalt 10 Pixel |
| Entf | Fläche entfernen |
| Esc | Ziehen abbrechen, sonst Dialog schließen (mit Rückfrage bei Änderungen) |

Alles geht auch über die Tabelle und die Zahlenfelder. Ohne Bildgröße bleiben nur diese, neue Flächen sind dann nicht möglich.

## Formular „Banner-Slider“

`bannerSlides.ts`: Unveränderte Bilder bleiben dasselbe Objekt. Neu nummeriert wird nur, wenn sich die Reihenfolge oder Anzahl ändert. Der Shop ordnet Texte und Links über die Datei zu; deshalb lässt sich jedes Bild nur einmal hinzufügen, vorhandene Doppelte werden gemeldet.

## Artikel, Kategorien, Hersteller, Blog und Inhaltstypen

Sechs Elementtypen teilen sich ein Formular. `elements.ts` beschreibt sie, `emotion-designer/coreElements.ts` meldet sie an, `CatalogForm.vue` zeigt sie. Die Regeln ohne Oberfläche stehen in `catalogForm.ts`. Tests: `admin-app/tests/emotion-catalog-elements.test.ts`, `tests/Functional/AdminApi/EmotionCatalogElementApiTest.php`.

- Reihenfolge und Paare legt `ROWS` fest, Felder von Plugins folgen am Ende. Bezeichnungen und Hinweise liefert der Server (`snippets/backend/emotion/admin_api.ini`).
- Ausgeblendete Werte bleiben gespeichert. Gelöschte Datensätze stehen als „nicht mehr vorhanden“ in der Liste, Hersteller mit ihrem gespeicherten Namen, und bleiben, bis jemand sie entfernt. Nicht lesbare Werte zeigt der Designer unter dem Formular.
- „Höchstens“ gilt beim Artikel-Slider nicht für ausgewählte Artikel und Varianten: Der Shop zeigt sie alle.

| Element | Besonderheit |
|---|---|
| Artikel-Slider | Ohne Kategorie zeigt der Shop nichts, das klassische Modul speicherte trotzdem. Pflicht ist sie für neue Elemente und sobald sich ein Wert des Elements ändert, nicht beim Verschieben. Diese Prüfung liegt in der Oberfläche; die API meldet die alte Lücke als Warnung `value_missing`. |
| Hersteller-Slider | Gespeichert sind Zeilen `{position, name, supplierId}`, bedient werden sie als Auswahl von Datensätzen. Der Name wird beim Hinzufügen übernommen und danach nie still erneuert. Unbekannte Schlüssel und Zeilen ohne Hersteller bleiben, `position` folgt der Reihenfolge. |
| Inhaltstyp | Ein anderer Typ leert die Auswahl. Sind Einträge gewählt, fragt das Formular vorher. |
