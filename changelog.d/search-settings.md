# Suche, Filter und Sortierungen

## CHANGELOG: Hinzugefügt
- **Suche, Filter und Sortierungen im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/SearchFieldController.php`, `SearchFacetController.php`, `SearchSortingController.php`, `engine/Nuevo5/AdminApi/SearchSettings/`, `engine/Shopware/Components/DependencyInjection/admin-api/search-settings.xml`, `_sql/migrations/3203-search-index-runs.php`, `admin-app/src/features/search-settings/`; geändert `engine/Nuevo5/AdminApi/Usage/StreamConditionUsages.php`, `admin-app/src/features/settings/`): Suchfelder mit Relevanz, Neuaufbau des Suchindex im Hintergrund, Filter und Sortierungen mit Erklärungen, Reihenfolge und Vorschau. Filter aus Plugins bleiben unverändert erhalten. Beim Löschen werden Kategorien und Sucheinstellungen aufgeräumt; Hersteller, Kategorien, Eigenschaften und Product Streams in kombinierten Filtern gelten als verwendet. Leere Felder, die nur als Ganzes gefunden werden, kommen nicht mehr als leeres Stichwort in den Suchindex (`engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php`), und das Theme maskiert die Namen der Sortierungen (`themes/Frontend/Bare/frontend/listing/actions/action-sorting.tpl`).
  *New backend: search fields and index, filters and sortings with a live preview.*

## FEATURELISTE: Backend
| Suche, Filter und Sortierungen im neuen Backend: Relevanz der Suchfelder, Suchindex, Filter nach Freitextfeld oder Bedingungen, Sortierungen, Reihenfolge, Vorschau | umgesetzt | Betreiber | 2026-12-22 | [Suche, Filter und Sortierungen](docs/handbuch/STICHPUNKTE.md#suche-filter-und-sortierungen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Suche, Filter und Sortierungen
- Was: festlegen, was Besucher finden, womit sie Artikellisten eingrenzen und wie sie sie sortieren.
- Wo: neues Backend, Menü „Suche und Filter“; auch über die Grundeinstellungen erreichbar.
- Suchfelder: Je höher die Relevanz, desto weiter oben stehen Artikel mit einem Treffer in diesem Feld. 0 schließt das Feld aus. Nach einem neuen Feld den Suchindex neu aufbauen, am besten zu einer ruhigen Zeit: Währenddessen findet die Suche weniger.
- Filter: gelten für Kategorien und Suche. In Kategorien erscheinen sie sofort, wenn „In Kategorien anzeigen“ an ist und die Kategorie keine eigene Auswahl hat. In der Suche erst, wenn sie auf der Seite „Suche“ gewählt sind.
- Eigene Filter: nach einem Freitextfeld (z. B. Material) oder kombiniert aus Bedingungen oder einem Product Stream (z. B. „Reduzierte Ware bis 50 Euro“).
- Mitgelieferte Filter lassen sich abschalten, nicht löschen.
- Vorschau: zeigt vor dem Speichern, was Besucher sehen. Bleibt sie leer, passt kein Artikel, und der Shop blendet den Filter aus.
- Sortierungen: Mehrere Kriterien gelten nacheinander, z. B. erst Lagerbestand, dann Preis. Product Streams mit dieser Sortierung folgen der Änderung.
- Mitgelieferte Beschriftungen übersetzt der Shop selbst. Wer sie ändert, übersetzt sie über das Übersetzungssymbol.
- Mit der HQ Enterprise Suche und OpenSearch gelten Relevanz und Suchindex dieser Seite nicht.
