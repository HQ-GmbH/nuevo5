# Eigenschaften

## CHANGELOG: Geändert
- **Eigenschaften im neuen Backend ohne Vorschau** (2026-12-31; `admin-app/src/features/properties/`): Der Menüeintrag „Eigenschaften“ öffnet die neue Seite, die klassische erreichst du über den Link in der Kopfzeile.
  *Properties in the new backend are no preview any more: the menu entry opens the new page.*

## FEATURELISTE: Backend
<!-- ersetzt: Eigenschaften im neuen Backend (Vorschau) -->
| Eigenschaften im neuen Backend: Sets, Eigenschaften und Werte mit Bild, Sortierung, Übersetzung, Freitextfeldern und Export; Vorschau der Filter im Shop; Rückfrage mit Zahl der betroffenen Artikel vor dem Löschen | umgesetzt | Betreiber | 2026-12-31 | [Eigenschaften](docs/handbuch/STICHPUNKTE.md#eigenschaften) |

## HANDBUCH: Betreiberinnen und Betreiber
### Eigenschaften
<!-- ersetzt -->
<a id="eigenschaften"></a>
- Was: Merkmale von Artikeln, die der Shop auf der Artikelseite zeigt und in Listen als Filter anbietet, z. B. Farbe oder Material.
- Wo: neues Backend, „Eigenschaften“ unter „Artikel“. Das klassische Modul öffnet der Link in der Kopfzeile.
- Drei Begriffe: Ein **Set** (z. B. „Kissen“) fasst Eigenschaften zusammen, ein Artikel hat höchstens ein Set. Eine **Eigenschaft** (z. B. „Farbe“) kann in mehreren Sets stehen. Ein **Wert** (z. B. „rot“) gehört zu einer Eigenschaft. Im klassischen Modul heißen sie Set, Gruppe und Option.
- Einrichten: Eigenschaft anlegen, Werte eintragen, Set anlegen und die Eigenschaften hinzufügen, dann am Artikel das Set und die Werte wählen.
- Sortierung der Werte: gilt je Set. Alphabetisch (9 cm vor 10 cm), nach Zahlenwert (auch mit Komma) oder in eigener Reihenfolge. Die eigene Reihenfolge steht auf der Seite der Eigenschaft unter „Reihenfolge ändern“.
- Mehrere Werte auf einmal: ein Wert je Zeile.
- „Als Filter anbieten“: Ist der Schalter aus, steht die Eigenschaft nur auf der Artikelseite.
- Eigenschaft aus einem Set entfernen: Artikel behalten ihre Werte, der Shop zeigt sie nicht mehr. Nach dem erneuten Hinzufügen sind sie wieder da, außer die Eigenschaften des Artikels wurden inzwischen neu gespeichert.
- Löschen: Der Dialog nennt, wie viele Artikel und Sets betroffen sind. Ein gelöschtes Set fehlt danach bei seinen Artikeln, eine gelöschte Eigenschaft verliert alle Werte. Filtert ein Product Stream nach einem Wert, muss zuerst der Stream geändert werden.
- Rechte: Ressource `property` mit `read`, `create`, `update` und `delete`.
