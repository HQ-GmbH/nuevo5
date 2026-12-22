# Eigenschaften

## CHANGELOG: Hinzugefügt
- **Eigenschaften im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Property/`, `engine/Nuevo5/AdminApi/Controller/PropertySetController.php`, `PropertyGroupController.php`, `PropertyValueController.php`, `admin-app/src/features/properties/`, `docs/backend/properties.md`; geändert `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`, `StreamConditionUsages.php`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`, `admin-app/src/features/articles/`): Sets, Eigenschaften und Werte anlegen, zuordnen, sortieren, übersetzen und löschen, mit Vorschau der Darstellung im Shop.
  - Die Begriffe heißen einheitlich Set, Eigenschaft und Wert; das klassische Modul nennt sie Set, Gruppe und Option.
  - Vor dem Löschen nennt der Dialog die betroffenen Artikel und Sets. Werte und Eigenschaften, nach denen ein Product Stream filtert, lassen sich nicht löschen.
  - Die Karte „Eigenschaften“ am Artikel nennt die „Eigenschaftengruppe“ jetzt ebenfalls „Set“ und verweist auf das Modul.
  - Mit einem Datensatz werden auch seine Übersetzungen gelöscht.
  *New backend: property sets, properties and values (preview), with preview of the shop, usage check before deleting and Admin API.*

## FEATURELISTE: Backend
| Eigenschaften im neuen Backend (Vorschau): Sets, Eigenschaften und Werte mit Bild, Sortierung, Übersetzung, Freitextfeldern und Export; Vorschau der Filter im Shop; Rückfrage mit Zahl der betroffenen Artikel vor dem Löschen | umgesetzt | Betreiber | 2026-12-22 | [Eigenschaften](docs/handbuch/STICHPUNKTE.md#eigenschaften) |

## HANDBUCH: Betreiberinnen und Betreiber
### Eigenschaften
<a id="eigenschaften"></a>
- Was: Merkmale von Artikeln, die der Shop auf der Artikelseite zeigt und in Listen als Filter anbietet, z. B. Farbe oder Material.
- Wo: neues Backend, „Eigenschaften (Vorschau)“ unter „Artikel“. Das klassische Modul bleibt erreichbar.
- Drei Begriffe: Ein **Set** (z. B. „Kissen“) fasst Eigenschaften zusammen, ein Artikel hat höchstens ein Set. Eine **Eigenschaft** (z. B. „Farbe“) kann in mehreren Sets stehen. Ein **Wert** (z. B. „rot“) gehört zu einer Eigenschaft. Im klassischen Modul heißen sie Set, Gruppe und Option.
- Einrichten: Eigenschaft anlegen, Werte eintragen, Set anlegen und die Eigenschaften hinzufügen, dann am Artikel das Set und die Werte wählen.
- Sortierung der Werte: gilt je Set. Alphabetisch (9 cm vor 10 cm), nach Zahlenwert (auch mit Komma) oder in eigener Reihenfolge. Die eigene Reihenfolge steht auf der Seite der Eigenschaft unter „Reihenfolge ändern“.
- Mehrere Werte auf einmal: ein Wert je Zeile.
- „Als Filter anbieten“: Ist der Schalter aus, steht die Eigenschaft nur auf der Artikelseite.
- Eigenschaft aus einem Set entfernen: Artikel behalten ihre Werte, der Shop zeigt sie nicht mehr. Nach dem erneuten Hinzufügen sind sie wieder da, außer die Eigenschaften des Artikels wurden inzwischen neu gespeichert.
- Löschen: Der Dialog nennt, wie viele Artikel und Sets betroffen sind. Ein gelöschtes Set fehlt danach bei seinen Artikeln, eine gelöschte Eigenschaft verliert alle Werte. Filtert ein Product Stream nach einem Wert, muss zuerst der Stream geändert werden.
- Rechte: Ressource `property` mit `read`, `create`, `update` und `delete`.
