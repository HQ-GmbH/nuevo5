# Kategorien: Baum und Stammdaten

## CHANGELOG: Hinzugefügt
- **Kategorien im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Category/` (`CategoryArticles`, `CategoryDetails`, `CategoryInput`, `CategoryLock`, `CategoryPaths`, `CategoryRuns`, `CategoryWriter`), `engine/Nuevo5/AdminApi/Controller/CategoryController.php`, `_sql/migrations/3202-category-runs.php`, `admin-app/src/features/categories/`, `docs/backend/categories.md`; geändert `admin-app/src/composables/useDelete.ts`, `admin-app/src/components/RunProgress.vue`, `engine/Shopware/Models/Category/Category.php` (nur Typangaben)): Kategoriebaum mit Suche, Anlegen, Verschieben und Löschen mit Anzeige der Folgen; Kategorieseite mit Stammdaten, Bild, Texten, Angaben für Suchmaschinen samt Vorschau, Darstellung, Link, Sichtbarkeit und Freitextfeldern. Große Umzüge laufen im Hintergrund, Adressen der Unterkategorien werden mitgeschrieben. Das klassische Modul bleibt nutzbar.
  *New backend: category tree and master data of categories (preview), with moves of large branches in the background.*

## FEATURELISTE: Backend
| Kategorien im neuen Backend (Vorschau): Baum mit Suche, Anlegen, Verschieben und Löschen mit Folgenanzeige, Stammdaten mit Vorschau der Suche, Reparatur der Zuordnungen, große Umzüge im Hintergrund | in Arbeit | Betreiber, Entwicklung | 2026-12-22 | [Kategorien](docs/handbuch/STICHPUNKTE.md#kategorien-im-neuen-backend-vorschau) |

## HANDBUCH: Betreiberinnen und Betreiber
### Kategorien im neuen Backend (Vorschau)
- Was: Kategorien suchen, anlegen, verschieben, bearbeiten und löschen. Artikel zuordnen, Sortierungen und Filter der Liste, Sortieren von Hand und Duplizieren vorerst im klassischen Modul.
- Wo: Menü „Kategorien (Vorschau)“ unter „Artikel“; Einstieg für das klassische Modul oben auf der Seite.
- Verschieben: Eintrag mit der Maus ziehen oder die Schaltflächen rechts benutzen. Vor dem Wechsel in eine andere Kategorie wird gefragt. Unterkategorien und Artikel wandern mit, alte Adressen leiten weiter.
- Große Umzüge laufen im Hintergrund (Cronjob der Hintergrundverarbeitung nötig); die Seite zeigt den Stand. Hält ein Fehler den Lauf an, setzt „Zuordnungen reparieren“ auf der Kategorieseite ihn fort.
- Erste Unterkategorie: Sie übernimmt die Artikel der Kategorie darüber. Die Seite nennt vorher die Anzahl.
- Löschen: Die Rückfrage nennt Unterkategorien, Artikel und Einkaufswelten. Hauptkategorien von Shops sowie Kategorien mit Blogartikeln oder Produktexporten lassen sich nicht löschen.
- „Kategoriebaum reparieren“ (Menü oben rechts): wenn Artikel nach einem Import in Kategorien fehlen oder falsch erscheinen.
- Rechte: `category` mit `read`, `create`, `update` und `delete`.

## HANDBUCH: Entwicklung und Betrieb
### Kategorien: Admin-API und Läufe
- Endpunkte unter `/v1/categories`, siehe `docs/admin-api/categories.md`; Aufbau und eigene Reiter auf der Kategorieseite: `docs/backend/categories.md`.
- Läufe der Art `category_tree` in `s_nuevo5_category_runs` (Migration 3202); abgeschlossene werden nach 30 Tagen beim nächsten Lauf gelöscht.
