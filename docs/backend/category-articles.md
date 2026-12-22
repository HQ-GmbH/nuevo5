# Kategorien: Artikel, Listing, Reihenfolge und Duplizieren

Modul `category-articles` des neuen Backends, umgesetzt am 22.12.2026. Es ergänzt die Seiten von [`categories.md`](./categories.md) um drei Reiter und das Duplizieren; damit ersetzt die neue Kategorieseite das klassische Modul im Menü. Das klassische Modul bleibt über den Link oben auf der Seite erreichbar. Endpunkte: [`../admin-api/category-articles.md`](../admin-api/category-articles.md).

## Oberfläche

- **Artikel**: zugeordnete Artikel mit Suche und Mehrfachauswahl, „Artikel hinzufügen“ öffnet die Auswahl der übrigen. Hat die Kategorie Unterkategorien oder einen Product Stream, erklärt die Seite, warum sich nichts zuordnen lässt.
- **Sortierungen und Filter**: Vorgabe des Shops oder eigene Auswahl in eigener Reihenfolge, Ausblenden, Übertragen auf alle Unterkategorien. Die Sortierungen und Filter selbst werden an anderer Stelle verwaltet.
- **Reihenfolge**: Liste oder Kacheln, Ziehen, Schaltflächen, Eingabe des Platzes, mehrere Artikel zugleich, Lösen und Zurücksetzen. Ein Hinweis erscheint, wenn der Shop die Reihenfolge nicht verwendet, weil die voreingestellte Sortierung der Kategorie eine andere ist.
- **Duplizieren**: im Baum und im Menü der Kategorieseite.
- Tastatur: Der Fokus bleibt nach dem Verschieben am Artikel. Pfeile blättern am Seitenende mit; wandert ein Artikel durch Eintippen auf eine andere Seite, geht der Fokus zum nächsten.

## Server

| Klasse (`Nuevo5\AdminApi\Category`) | Aufgabe |
|---|---|
| `CategoryAssignments` | zuordnen und entfernen über das Artikel-Model |
| `CategoryListing` | Sortierungen und Filter lesen, speichern, übertragen über das Kategorie-Model |
| `CategoryManualSorting` | Positionen über `ProductLoader` und `PositionService` des Kerns |
| `CategoryCopies` | Duplizieren, Läufe der Art `category_copy` |
| `CategoryProductPages` | Suchindex (Backlog) und HTTP-Cache nach Änderungen an Artikeln |

- Alle Änderungen laufen über `CategoryLock`, damit sie sich nicht mit Umzügen und deren Hintergrundläufen überschneiden. Ausnahme ist das Speichern des Listings einer einzelnen Kategorie; es sperrt nur ihre Zeile.
- Nach dem Zuordnen und Entfernen werden die Artikel in den Suchindex gestellt und die Seiten der Artikel, der Kategorie und aller Kategorien darüber erneuert. Das gilt auch für Lösen und Zurücksetzen von Positionen und für kopierte Zuordnungen.
- Die Reihenfolge gilt aus Sicht des Hauptshops, wie im klassischen Modul. Artikel ohne Position folgen der gewählten Sortierung. Eine Sortierung, die nur nach Positionen geht, ordnet sie nicht; sie steht deshalb nur zur Wahl, wenn es keine andere gibt.
- Der `PositionService` hält beim Setzen eines Platzes alle Artikel davor fest. Plätze hinter dem letzten Artikel lehnt die API ab.

### Duplizieren

- Tabellen `s_nuevo5_category_copy_runs` und `s_nuevo5_category_copy_entries` (Migration 3203). Der Zweig wird beim Start festgehalten, Eltern zuerst. Eine Kopie innerhalb des eigenen Zweigs kopiert sich deshalb nicht selbst.
- Bis 20 Kategorien und 20.000 Zuordnungen erledigt die Anfrage alles. Sonst entsteht sofort die oberste Kopie, den Rest erledigt der Hintergrundlauf in Schritten von zehn Kategorien. Jeder Schritt lässt sich wiederholen.
- Die oberste Kopie ist bis zum Ende inaktiv, damit im Shop kein halber Zweig erscheint. `GET /v1/categories/{id}` nennt den offenen Lauf in `copyRunId`; die Seite der Kopie zeigt ihn deshalb auch nach erneutem Öffnen, samt Hinweis bei einem angehaltenen Lauf.
- Kopiert werden Einstellungen, Texte, Freitextfelder, gesperrte Kundengruppen und Übersetzungen, auf Wunsch Artikelzuordnungen und Positionen. Bekommt die Kopie einen neuen Namen, entfallen ihre übersetzten Namen; die übrigen Übersetzungen bleiben.
- Nicht kopiert werden Einkaufswelten, Banner, Blogartikel sowie Zuordnungen von Versandarten und Produktexporten.
- Kategorien, die während des Laufs gelöscht werden, lässt er mit allem darunter aus. Hält ein Fehler den Lauf an, bleibt die Kopie inaktiv; sie lässt sich löschen und neu erstellen.
- Artikel, die dem Ziel direkt zugeordnet sind, bleiben dort. Anders als beim Anlegen der ersten Unterkategorie wandern sie nicht in die Kopie.

## Unterschiede zum klassischen Modul

| Klassisch | Neu |
|---|---|
| Lösen und Zurücksetzen aktualisieren weder Suchindex noch Cache | beides wird erneuert |
| Positionen bleiben zurück, wenn ein Artikel die Kategorie verlässt | werden gelöscht, soweit der Artikel nicht mehr erscheint |
| Eine Kategorie ohne aktive Sortierung führt zu einem Fehler | Hinweis auf der Seite |
| Übertragen und Duplizieren schreiben direkt in die Datenbank, ohne Cache | Übertragen über das Model, betroffene Seiten werden erneuert |
| Übersetzungen fehlen in der Kopie | werden mitkopiert |
| Gleicher Name am selben Platz möglich, die Kopie übernimmt die Adresse der Vorlage | anderer Name nötig |
| Die Kopie ist sofort sichtbar, auch halb fertig | erst nach dem letzten Schritt |
| Duplizieren braucht ein offenes Fenster | läuft im Hintergrund weiter |
