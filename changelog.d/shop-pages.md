# Shopseiten und Seitengruppen

## CHANGELOG: Hinzugefügt
- **Shopseiten im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/ShopPage/`, `engine/Nuevo5/AdminApi/Controller/ShopPageController.php`, `PageGroupController.php`, `admin-app/src/features/shop-pages/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/shop-pages.xml`, `engine/Nuevo5/AdminApi/Usage/Usage.php`, `UsageCheck.php`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`, `admin-app/src/html.ts`): Seiten nach Gruppen mit Verschieben und Unterseiten, Liste mit Suche im Inhalt und Export, Bearbeiten mit Editor, Vorschau, Suchmaschinenangaben, Freitextfeldern und Übersetzung. Löschen und Deaktivieren nennen Textbausteine, Texte und Einstellungen, die auf die Seite verlinken, z. B. AGB und Widerruf im Bestellabschluss. Menüs und SEO-URL sind sofort aktuell.
  *New backend: shop pages by group with moving, search in the content, preview, SEO and translation; deleting and deactivating name the snippets, texts and settings that link to the page.*
- **Seitengruppen im neuen Backend** (2026-12-22; `engine/Nuevo5/AdminApi/ShopPage/PageGroups.php`, `admin-app/src/features/shop-pages/`): Name, Sichtbarkeit, Ersatz einer anderen Gruppe in einzelnen Shops und Kürzel für Vorlagen auf einer Seite.
  *New backend: page groups with visibility, replacement for single shops and key for templates on one page.*

## FEATURELISTE: Backend
| Shopseiten im neuen Backend: Baum je Gruppe, Verschieben, Unterseiten, Suche im Inhalt, Export, Editor mit Vorschau, Suchmaschinen, Übersetzung, Hinweis auf Links vor dem Löschen | in Arbeit | Betreiber | 2026-12-22 | [Shopseiten](docs/handbuch/STICHPUNKTE.md#backend-shopseiten) |
| Seitengruppen im neuen Backend: Menüs des Shops mit eigenem Menü je Shop | in Arbeit | Betreiber | 2026-12-22 | [Shopseiten](docs/handbuch/STICHPUNKTE.md#backend-shopseiten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Shopseiten im neuen Backend
<a id="backend-shopseiten"></a>
- Was: Seiten wie Impressum, AGB, Datenschutz oder „Über uns“ und die Menüs, in denen sie stehen.
- Wo: Menüeintrag „Shopseiten“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Gruppen: Jede Gruppe ist ein Menü im Shop, z. B. eine Spalte der Fußzeile. Eine Seite kann in mehreren stehen. „In Bearbeitung“ ist die Ablage für Seiten, die in keinem Menü stehen sollen.
- Unterseiten: Sie erscheinen im Menü nur, wenn die übergeordnete Seite in derselben Gruppe steht. Die Übersicht kennzeichnet Seiten, die deshalb fehlen.
- Link statt Inhalt: Mit einem Linkziel führt der Menüpunkt dorthin, z. B. zum Kontaktformular. Der Inhalt bleibt gespeichert.
- Rechtstexte: AGB, Versandkosten, Datenschutz und Widerruf sind aus dem Bestellabschluss und anderen Texten verlinkt. Vor dem Löschen oder Deaktivieren nennt das Backend diese Stellen. Den Inhalt kannst du jederzeit ändern.
- Andere Menüs je Shop: Eine Gruppe kann eine andere in ausgewählten Shops ersetzen.
- Nach dem Speichern sind Seite, Menüs und Adresse sofort aktuell.
- Rechte: Ressource `site`; für ein anderes Kürzel einer Gruppe zusätzlich `config` / `update`.
