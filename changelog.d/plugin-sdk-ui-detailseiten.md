# Plugin-SDK: Detailseiten

## CHANGELOG: Hinzugefügt
- **Reiter, Karten und Aktionen von Plugins** (2026-12-24; neu `admin-app/src/extensions/ExtensionTabs.vue`, `ExtensionCards.vue`, `ExtensionActions.vue`, `ExtensionPart.vue`, `actions.ts`, `recordParts.ts`; geändert `admin-app/src/features/{articles,categories,customers,orders}/`): Plugins können die Seiten von Kunden, Bestellungen, Artikeln und Kategorien um Reiter und Aktionen ergänzen, die ersten drei auch um Karten. Eingaben bleiben beim Wechsel des Reiters erhalten, vor dem Verlassen fragt das Backend auch bei ungespeicherten Eingaben eines Plugins. Ein Fehler in einem Teil betrifft nur diesen. Ohne solche Plugins ändert sich nichts.
  *Plugins can add tabs and actions to the pages of customers, orders, articles and categories, and cards to the first three. Input survives changing tabs, and an error stays within its part.*

## FEATURELISTE: Backend
| Plugin-SDK: Reiter, Karten und Aktionen von Plugins auf den Seiten von Kunden, Bestellungen, Artikeln und Kategorien | in Arbeit | Plugin-Anbieter | 2026-12-24 | [Teile auf Detailseiten](docs/handbuch/STICHPUNKTE.md#plugin-detailseiten) |

## HANDBUCH: Plugin-Anbieter
### Teile auf Detailseiten
<a id="plugin-detailseiten"></a>
- Was: `sdk.tabs.add()`, `sdk.cards.add()` und `sdk.actions.add({ place: 'record', … })` ergänzen die Seiten von Kunden, Bestellungen, Artikeln und Kategorien (Kategorien ohne Karten).
- Eigenschaften der Komponente: `recordId`, `changed` (Änderungszeit des Datensatzes) und `readonly`.
- Ereignisse: `dirty` mit `true` oder `false` für ungespeicherte Eingaben, `saved` nach dem Speichern, `reload` zum Neuladen des Datensatzes.
- Daten in `onMounted()` laden, nicht in `onActivated()`: Reiter bleiben im Speicher, sonst überschreibt die Rückkehr die Eingaben.
- Link auf einen Reiter: `?tab=<präfix>.<name>` an der Adresse des Datensatzes.
- Rechte an Reitern, Karten und Aktionen blenden nur aus. Prüfen muss die Route auf dem Server.
