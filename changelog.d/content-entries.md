# Inhaltstypen: Einträge

## CHANGELOG: Hinzugefügt
- **Einträge der Inhaltstypen im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/ContentEntry/`, `engine/Nuevo5/AdminApi/Controller/ContentEntryController.php`, `engine/Nuevo5/AdminApi/Usage/UsageProviderSource.php`, `admin-app/src/features/content-entries/`, `docs/admin-api/content-entries.md`, `docs/backend/content-entries.md`; geändert `engine/Nuevo5/AdminApi/Usage/UsageCheck.php`, `engine/Nuevo5/AdminApi/Attribute/ListExport.php`, `engine/Nuevo5/AdminApi/Controller/MenuController.php`, `admin-app/src/navigation.ts`, `admin-app/src/components/ConfigForm.vue`, `admin-app/src/components/ResourceList.vue`): Einträge suchen, filtern, anlegen, ändern, übersetzen, löschen und exportieren. Der Menüpunkt eines Inhaltstyps führt jetzt dorthin. Vor dem Löschen steht, wo ein Eintrag ausgewählt ist. Felder aus Plugins mit eigener Eingabe bleiben im klassischen Backend; ihre Werte bleiben erhalten. Jeder Inhaltstyp hat sein eigenes Recht, auch für Export und Übersetzung.
  *New backend: entries of the content types (preview) with search, filters, translations, export and a list of usages before deleting. Fields of plugins keep their values and are edited in the classic backend.*

## CHANGELOG: Behoben
- **Übersetzung von Artikelfeldern in Inhaltstypen** (2026-12-22; `engine/Nuevo5/AdminApi/Translation/ContentTypeTranslationTypes.php`): Das neue Backend speicherte in der Übersetzung die ID des Artikels statt der Bestellnummer, der Shop fand ihn dann nicht. Auswahllisten bietet die Übersetzung jetzt als Auswahl an.
  *Translations of article fields of content types were stored with the id instead of the order number, so the shop did not find the article.*
- **Zahl 0 in Pflichtfeldern von Inhaltstypen** (2026-12-22; `engine/Shopware/Bundle/ContentTypeBundle/Services/Repository.php`): Ein Pflichtfeld für eine Zahl galt mit dem Wert 0 als leer, das Speichern brach ab.
  *A required number field of a content type can be 0.*
- **SEO-Adresse einzelner Einträge von Inhaltstypen** (2026-12-22; `engine/Nuevo5/AdminApi/Cache/SeoUrls.php`): Vorlagen mit Angaben verknüpfter Datensätze, z. B. dem Namen eines Artikels, ergeben beim Speichern dieselbe Adresse wie beim Erneuern aller Adressen. Der übersetzte Name des Typs gilt nur für seinen Shop.
  *The SEO address of a single entry is the one the shop writes when it renews all addresses, also with linked records and translated type names.*
- **Felder von Inhaltstypen mit einem Namen nur aus Ziffern** (2026-12-22; `engine/Shopware/Bundle/ContentTypeBundle/Services/Repository.php`): Werte eines Feldes, das z. B. „2026“ heißt, wurden beim Speichern verworfen.
  *Values of content type fields whose name consists of digits were dropped when saving.*

## FEATURELISTE: Backend
| Einträge der Inhaltstypen im neuen Backend (Vorschau): suchen, pflegen, übersetzen, löschen mit Verwendungen, Export | in Arbeit | Betreiber | 2026-12-22 | [Einträge der Inhaltstypen](docs/handbuch/STICHPUNKTE.md#inhaltstypen-eintraege) |

## HANDBUCH: Betreiberinnen und Betreiber
### Einträge der Inhaltstypen im neuen Backend (Vorschau)
<a id="inhaltstypen-eintraege"></a>
- Wo: Menüpunkt des Inhaltstyps, z. B. Inhalte > FAQ, oder „Einträge öffnen“ unter Einstellungen > Inhaltstypen.
- Liste: Die Verwaltung legt fest, welche Felder zuerst zu sehen sind. Weitere blendest du über „Spalten“ ein; der Browser merkt sich die Auswahl. Der Export enthält die eingeblendeten Spalten.
- Speichern erneuert sofort die Seiten und die Adresse im Shop. Die Links unter „Im Shop ansehen“ zeigen den gespeicherten Stand.
- Übersetzen: Weltkugel am Feld oder „Übersetzen“ oben, erst nach dem ersten Speichern.
- Löschen: Die Rückfrage nennt andere Einträge, Einkaufswelten und Freitextfelder, in denen der Eintrag ausgewählt ist. Der Shop lässt ihn dort danach weg.
- „Felder aus einem Plugin“: Manche Plugins bringen eine eigene Eingabe mit. Solche Felder füllst du im klassischen Backend aus, der Link steht auf der Seite. Ihre Werte bleiben beim Speichern erhalten.
- Meldung „Zu lang“ bei einer Auswahl mehrerer Datensätze: Das Feld fasst 255 Zeichen. Weniger auswählen.
- Meldung, dass die Tabelle fehlt oder nicht passt: Inhaltstyp in der Verwaltung öffnen und dort reparieren.
- Rechte: Jeder Inhaltstyp hat eigene Rechte (Einstellungen > Rollen). Ohne „Lesen“ sind Menüpunkt und Seite nicht zu sehen.
