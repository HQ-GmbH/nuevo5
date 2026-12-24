# Kategorien: Baum und Stammdaten

Modul `categories` des neuen Backends, umgesetzt am 22.12.2026. Endpunkte: [`../admin-api/categories.md`](../admin-api/categories.md). Artikelzuordnung, Einstellungen der Liste, manuelle Sortierung und Duplizieren gehören zum Modul [`category-articles`](./category-articles.md). Der Menüpunkt öffnet die neue Seite; das klassische Modul bleibt über den Link oben auf der Seite vollständig nutzbar.

## Seiten

- **Baum** (`/categories`): suchen, anlegen, verschieben (Ziehen, Schaltflächen, Dialog „verschieben nach …“), löschen mit Folgen. Ein Wechsel der übergeordneten Kategorie wird vorher bestätigt, das Sortieren innerhalb der Ebene nicht.
- **Kategorie** (`/categories/{id}`, `/categories/new?parent=…`): Stammdaten in Gruppen, daneben Überblick, Vorschau der Suche und Einkaufswelten. Eingaben bleiben beim Wechsel des Reiters erhalten.

### Weitere Reiter aus anderen Modulen

Ein Modul ergänzt die Kategorieseite mit `admin-app/src/features/<modul>/categoryTabs.ts`, ohne Dateien dieses Moduls zu ändern:

```ts
import type { CategoryTab } from '../categories/categoryTabs';

export default [
  { key: 'articles', title: 'categoryArticles.tab.articles', order: 10, component: () => import('./CategoryArticlesTab.vue') },
] satisfies CategoryTab[];
```

Die Komponente bekommt `category` und meldet zwei Ereignisse:

- `changed`: Die Seite liest ihre Zahlen neu. Hat der Reiter die Kategorie selbst gespeichert, gibt er `{ from, to }` mit dem alten und neuen Zeitpunkt der Änderung an, sonst meldet das nächste Speichern der Stammdaten einen Konflikt.
- `dirty`: Es gibt ungespeicherte Eingaben. Die Seite fragt vor dem Verlassen nach.

Reiter bleiben im Speicher, während ein anderer offen ist (`KeepAlive`), und lesen ihre Daten deshalb in `onActivated()` neu. Die Komponente braucht genau ein Wurzelelement. Die Texte kommen aus der `module.ts` des Moduls. Blog-Kategorien zeigen den Reiter nur mit einer eigenen Funktion `visible`.

Reiter von Plugins stehen dahinter; sie kommen aus dem Plugin-SDK ([`plugin-sdk-ui.md`](./plugin-sdk-ui.md#seite-eines-datensatzes)).

## Server

| Klasse (`Nuevo5\AdminApi\Category`) | Aufgabe |
|---|---|
| `CategoryDetails`, `CategoryInput` | lesen, prüfen |
| `CategoryWriter` | anlegen, ändern, verschieben, löschen über das Model |
| `CategoryPaths` | Pfade und angezeigte Artikel (`s_articles_categories_ro`) eines Zweigs |
| `CategoryArticles` | Übernahme der Artikel durch die erste Unterkategorie |
| `CategoryRuns` | Folgearbeiten im Hintergrund, Art `category_tree`, Tabelle `s_nuevo5_category_runs` |

- Gespeichert wird über das Doctrine-Model, damit HTTP-Cache, Suchindex und Plugins wie bisher reagieren. Nur beim Verschieben ist der `CategorySubscriber` des Kerns für diesen einen Vorgang abgeschaltet: Er würde den ganzen Zweig in der Anfrage neu aufbauen, mit mehreren Abfragen je Artikel.
- `CategoryPaths` schreibt dasselbe Ergebnis wie `CategoryDenormalization`, aber je Kategorie mit wenigen Anweisungen in einer Transaktion. Eine Liste ist dadurch nie leer, während ein großer Zweig umzieht. `CategoryApiTest::testRepairMatchesTheCore` vergleicht beide.
- Bis 20 Kategorien und 20.000 Zuordnungen erledigt die Anfrage alles; darüber stimmen Baum und Pfade sofort, der Rest folgt im Hintergrund. Jeder Schritt lässt sich wiederholen. Die Einstellung `moveBatchModeEnabled` gilt nur noch für das klassische Modul.
- Ein Lauf führt nur zu Ende, was beim Start erlaubt war. Er prüft deshalb nicht erneut den Benutzer, sonst bliebe der Baum nach einer Sperre halb umgebaut.
- `CategoryLock` lässt immer nur eine Änderung am Baum zu, auch durch Läufe im Hintergrund: Sonst könnten zwei gleichzeitige Umzüge einen Kreis bilden, oder ein Lauf schriebe Pfade des alten Platzes.
- Hält der Worker einen Lauf nach einem Fehler an, führt „Zuordnungen reparieren“ ihn fort: Die Übernahme von Artikeln läuft weiter, alles andere erledigt die Reparatur neu.
- Vor dem Löschen werden die Pfade des Zweigs berichtigt, weil die Verwendungsprüfung nach Pfaden sucht. Ein falscher Pfad verdeckt so keine Hauptkategorie eines Shops.
- `sorting_ids`, `facet_ids`, `hide_sortings` und `hidefilter` speichert das Modul `category-articles`.

## Unterschiede zum klassischen Modul

| Klassisch | Neu |
|---|---|
| Die erste Unterkategorie übernimmt die Artikel ohne Hinweis | Rückfrage mit Anzahl, auch über die API |
| Hauptkategorien von Shops lassen sich verschieben und löschen | gesperrt, mit Namen der Shops |
| Übersetzungen, SEO-Kategorien der Artikel und weitere Zuordnungen gelöschter Kategorien bleiben in der Datenbank | werden mit gelöscht, auch für Unterkategorien |
| Adressen erst nach dem nächsten SEO-Lauf | Adressen der Kategorie und ihrer Unterkategorien sofort oder im Hintergrund |
| Link nur mit `http://` | auch `https://`; andere Protokolle abgelehnt |
| Gleichzeitiges Speichern überschreibt | Hinweis mit „Neu laden“ und „Trotzdem speichern“ |

Adressen von Artikeln, deren SEO-Vorlage den Kategorienamen enthält, schreibt weiterhin der SEO-Lauf des Shops.
