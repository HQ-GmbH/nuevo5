# Eigenschaften

Modul `properties` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/properties.md`](../admin-api/properties.md).

## Begriffe

Das klassische Modul nennt die drei Ebenen „Set“, „Gruppe“ und „Option“, die Modelle heißen `Group`, `Option` und `Value`. Im neuen Backend heißen sie überall **Set** (z. B. „Kissen“), **Eigenschaft** („Farbe“) und **Wert** („rot“).

| Oberfläche | Admin-API, Datensatztyp | Modell | Tabelle | Übersetzung |
|---|---|---|---|---|
| Set | `property-set` | `Property\Group` | `s_filter` | `propertygroup` |
| Eigenschaft | `property-group` | `Property\Option` | `s_filter_options` | `propertyoption` |
| Wert | `property-value` | `Property\Value` | `s_filter_values` | `propertyvalue` |
| Zuordnung | `groupIds` des Sets | `Property\Relation` | `s_filter_relations` | – |

## Seiten

- `/properties`: Sets mit kurzer Erklärung der drei Begriffe, Umschalter zu den Eigenschaften.
- `/properties/groups`: Eigenschaften.
- `/properties/sets/{id}`, `/properties/sets/new`: Name, Sortierung der Werte, Artikelvergleich, Eigenschaften mit Reihenfolge, Vorschau im Shop, Freitextfelder, Übersetzung. Eine fehlende Eigenschaft lässt sich dort direkt anlegen.
- `/properties/groups/{id}`, `/properties/groups/new`: Name, Filter, Sets mit dieser Eigenschaft, Werte mit Bild, Freitextfeldern und Übersetzung, Reihenfolge der Werte.

## Vergleich mit dem Ext-JS-Modul

| Funktion | Neu |
|---|---|
| Sets und Gruppen suchen, anlegen, ändern, löschen | wie dort, dazu Sortierung, Filter, Spaltenwahl und Export |
| Gruppen einem Set zuordnen und sortieren | auf der Seite des Sets, gespeichert mit dem Set statt sofort |
| Werte einer Gruppe | eigene Liste mit Seiten und Suche statt aller Werte auf einmal |
| Bild eines Werts | auch beim Anlegen (dort wurde es dabei nicht übernommen) |
| Reihenfolge der Werte | ziehen oder mit Schaltflächen verschieben bis 200 Werte, alphabetisch oder als Zahl sortieren, bei mehr Werten einzelne auf einen Platz schieben |
| Neue Werte | mehrere auf einmal (ein Wert je Zeile), am Ende der Reihenfolge (dort alle auf Position 0) |
| Freitextfelder und Übersetzungen | wie dort |

## Entscheidungen

- **Löschen fragt mit Zahlen nach.** Ein Set lässt sich löschen, obwohl Artikel es haben (`resets`), wie im klassischen Modul; der Dialog nennt die Zahl der Artikel. Eigenschaften und Werte in Bedingungen von Product Streams lassen sich nicht löschen, weil der Stream sonst andere Artikel enthielte.
- **Übersetzungen werden mitgelöscht.** Das klassische Modul ließ sie stehen.
- **Doppelte Werte** werden mit einer Meldung am Feld abgelehnt. Verglichen wird in der Datenbank wie beim eindeutigen Schlüssel.
- **Reihenfolge und Wert haben getrennte Prüfungen auf gleichzeitige Änderungen**, damit das Sortieren kein offenes Fenster eines Werts ungültig macht.
- **Entfernte Eigenschaften:** Artikel behalten ihre Werte, wie im klassischen Modul. Kommt die Eigenschaft wieder in das Set, sind sie wieder da. Die Seite fragt nach, wenn Artikel des Sets Werte haben.
- **Artikelseite:** Die Karte „Eigenschaften“ sagt jetzt ebenfalls „Set“ statt „Eigenschaftengruppe“ und verweist auf dieses Modul. Spaltennamen im Artikelimport bleiben, damit gespeicherte Vorlagen weiter passen.
- **Suchindex:** `PropertyWriter` schreibt den Backlog selbst. Der Abonnent der Modelle speichert ihn erst am Ende der Dispatch-Schleife, die die Admin-API nicht durchläuft, und kennt weder Sets noch Zuordnungen und Reihenfolge.
- **HTTP-Cache:** Änderungen an Sets und Eigenschaften erneuern alle Seiten, weil Filter in jeder Liste stehen können; Änderungen an einem Wert nur die Seiten seiner Artikel.
