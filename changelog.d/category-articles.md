# Kategorien: Artikel, Listing, Reihenfolge und Duplizieren

## CHANGELOG: Hinzugefügt
- **Kategorien im neuen Backend vollständig** (2026-12-22; neu `engine/Nuevo5/AdminApi/Category/` (`CategoryAssignments`, `CategoryCopies`, `CategoryListing`, `CategoryManualSorting`, `CategoryProductPages`), `engine/Nuevo5/AdminApi/Controller/CategoryArticleController.php`, `engine/Nuevo5/AdminApi/Controller/CategoryListingController.php`, `_sql/migrations/3203-category-copies.php`, `admin-app/src/features/category-articles/`, `docs/backend/category-articles.md`; geändert `admin-app/src/features/categories/`): Artikel zuordnen mit Suche und Mehrfachauswahl, Sortierungen und Filter je Kategorie samt Übertragen auf Unterkategorien, Reihenfolge der Artikel von Hand, Duplizieren ganzer Zweige mit Übersetzungen, große im Hintergrund. Suchindex und HTTP-Cache werden gezielt erneuert. Der Menüpunkt „Kategorien“ öffnet jetzt die neue Seite; das klassische Modul bleibt über den Link auf der Seite erreichbar.
  *New backend: articles, sortings and filters, manual sorting and duplicating of categories; the menu entry opens the new page.*

## FEATURELISTE: Backend
| Kategorien im neuen Backend: Artikel zuordnen, Sortierungen und Filter je Kategorie, Reihenfolge von Hand, Duplizieren mit Übersetzungen im Hintergrund | in Arbeit | Betreiber, Entwicklung | 2026-12-22 | [Kategorien](docs/handbuch/STICHPUNKTE.md#kategorien-artikel-sortierung-und-duplizieren) |

## HANDBUCH: Betreiberinnen und Betreiber
### Kategorien: Artikel, Sortierung und Duplizieren
- Was: Artikel zuordnen, Sortierungen und Filter der Artikelliste festlegen, Artikel von Hand sortieren, Kategorien duplizieren.
- Wo: „Artikel > Kategorien“, Kategorie öffnen, Reiter „Artikel“, „Sortierungen und Filter“ und „Reihenfolge“. Der Menüpunkt öffnet die neue Seite, das klassische Modul ist oben auf der Seite verlinkt.
- Artikel: nur in Kategorien ohne Unterkategorien und ohne Product Stream. Entfernen nimmt nur die Zuordnung weg, der Artikel bleibt.
- Sortierungen und Filter: Vorgabe des Shops oder eigene Auswahl. Die erste Sortierung gilt, bis Kundinnen und Kunden eine andere wählen. „Auf Unterkategorien übertragen“ ersetzt deren eigene Auswahl.
- Reihenfolge: ziehen, Schaltflächen oder Platz eintippen. Artikel davor behalten ihren Platz ebenfalls fest. Wirkt nur mit einer Sortierung nach Position (mitgeliefert: „Position“); steht sie nicht an erster Stelle, weist die Seite darauf hin.
- Duplizieren: im Baum oder unter „Weitere Aktionen“ der Kategorie. Kopiert Unterkategorien, Texte und Übersetzungen, auf Wunsch Artikel und Reihenfolge, nicht die Einkaufswelten. Große Zweige entstehen im Hintergrund (Cronjob der Hintergrundverarbeitung nötig) und werden erst am Ende sichtbar.
- Rechte: `category` mit `read` und `update`, zum Duplizieren `create`.

## HANDBUCH: Entwicklung und Betrieb
### Kategorien: Artikel und Duplizieren
- Endpunkte unter `/v1/categories/{id}/…`, siehe `docs/admin-api/category-articles.md`; Aufbau: `docs/backend/category-articles.md`.
- Läufe der Art `category_copy` in `s_nuevo5_category_copy_runs` und `s_nuevo5_category_copy_entries` (Migration 3203); abgeschlossene werden nach 30 Tagen beim nächsten Duplizieren gelöscht.
