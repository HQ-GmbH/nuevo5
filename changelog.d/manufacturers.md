# Hersteller und Prämienartikel

## CHANGELOG: Hinzugefügt
- **Hersteller im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/ManufacturerController.php`, `ManufacturerDetailController.php`, `Form/ManufacturerInput.php`, `admin-app/src/features/manufacturers/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/manufacturers.xml`, `engine/Nuevo5/AdminApi/Http/JsonBody.php`, `engine/Nuevo5/AdminApi/Usage/`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`, `admin-app/src/components/AttributeForm.vue`, `admin-app/src/features/articles/`, `admin-app/src/features/gpsr/`): Liste mit Filtern und Export, Bearbeiten mit Logo, Suchmaschinenangaben, Freitextfeldern und Übersetzung, eigene Karte für die Pflichtangaben zur Produktsicherheit mit Vorschau. Löschen prüft auf dem Server Artikel, Gutscheine, Product Streams und Customer Streams. Artikelseite und Übersicht der fehlenden Herstellerangaben führen direkt zum Hersteller.
  *New backend: manufacturers (preview) with logo, SEO, free text fields, translation and a card for the GPSR details; deleting checks articles, vouchers, product streams and customer streams on the server.*
- **Prämienartikel im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/PremiumController.php`, `Form/PremiumInput.php`, `admin-app/src/features/manufacturers/`): Liste mit Hinweis auf fehlende Artikel und doppelte Einträge, Formular mit Artikelsuche und Zusammenfassung, Löschen mehrerer Einträge.
  *New backend: premium articles (preview); the list marks missing articles and duplicate entries.*

## CHANGELOG: Behoben
- **Prämienartikel in Fremdwährung und je Shop** (2026-12-22; `engine/Shopware/Core/sMarketing.php`, `engine/Shopware/Core/sBasket.php`): Bei mehreren Prämien rechnete der Shop den Mindestbestellwert ab der zweiten falsch um. Beim Einlösen verglich der Warenkorb mit dem nicht umgerechneten Betrag und ließ Prämien anderer Shops zu.
  *Premium articles: the minimum order value is converted correctly for every premium, and redeeming uses the same amount and checks the shop.*
- **Prämienartikel anlegen** (2026-12-22; `engine/Shopware/Models/Premium/Premium.php`): Mit Metadaten aus dem Cache konnte das Speichern eines neuen Eintrags fehlschlagen.
  *Creating premium articles no longer fails with cached metadata.*

## FEATURELISTE: Backend
| Hersteller im neuen Backend (Vorschau): Liste mit Export, Logo, Suchmaschinen, Freitextfelder, Übersetzung, Pflichtangaben zur Produktsicherheit mit Vorschau | in Arbeit | Betreiber | 2026-12-22 | [Hersteller](docs/handbuch/STICHPUNKTE.md#backend-hersteller) |
| Prämienartikel im neuen Backend (Vorschau): Liste mit Hinweis auf fehlende und doppelte Einträge, Formular mit Artikelsuche | in Arbeit | Betreiber | 2026-12-22 | [Prämienartikel](docs/handbuch/STICHPUNKTE.md#backend-praemienartikel) |

## HANDBUCH: Betreiberinnen und Betreiber
### Hersteller im neuen Backend
<a id="backend-hersteller"></a>
- Was: Hersteller und Marken pflegen: Name, Website, Beschreibung, Logo, Angaben für Suchmaschinen, Freitextfelder, Übersetzungen.
- Wo: Menüeintrag „Hersteller“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Pflichtangaben zur Produktsicherheit (Verordnung (EU) 2023/988): Die Karte sagt, was fehlt, und zeigt, wie der Shop die Angaben beim Artikel ausgibt. Sitzt der Hersteller außerhalb der EU, kommt die verantwortliche Person in der EU dazu. Fehlende Angaben verhindern das Speichern nicht.
- Löschen: nur möglich, wenn kein Artikel, Gutschein, Product Stream oder Customer Stream den Hersteller nutzt. Beim Löschen mehrerer Hersteller bleiben verwendete erhalten.
- Nach dem Speichern sind Artikel- und Herstellerseiten sowie Einkaufswelten mit einem Hersteller-Slider sofort aktuell.
- Rechte: Ressource `supplier`.
### Prämienartikel im neuen Backend
<a id="backend-praemienartikel"></a>
- Was: Artikel, die es ab einem Mindestbestellwert kostenlos dazu gibt. Je Prämie: Artikel, Shop (oder alle Shops), Mindestbestellwert und auf Wunsch eine abweichende Nummer in der Bestellung.
- Wo: Menüeintrag „Prämienartikel“ im neuen Backend.
- Inaktive Artikel sind erlaubt und üblich: So gibt es sie nur als Prämie.
- Die Liste kennzeichnet Einträge, deren Artikel es nicht mehr gibt, und doppelte Einträge desselben Shops.
- Fremdwährung: Der Shop rechnet den Mindestbestellwert um, in der Anzeige und beim Einlösen gleich.
- Rechte: Ressource `premium`.
