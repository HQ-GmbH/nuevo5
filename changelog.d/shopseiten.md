# Shopseiten: Banner, Sprachen, Blätterseiten, Blog

## CHANGELOG: Geändert
- **Banner beginnen und enden pünktlich im Seiten-Cache** (2026-12-31; neu `engine/Nuevo5/Components/HttpCache/BannerDate.php`; geändert `engine/Shopware/Components/HttpCache/services.xml`): Startseite, Kategorie- und Blogseiten bleiben höchstens bis zum nächsten Beginn oder Ende eines Banners ihrer Kategorie gespeichert.
  *Pages with banners stay in the page cache until the next banner of their category begins or ends at the latest.*
- **hreflang: Der Standard-Sprachshop behält seine Sprache** (2026-12-31; `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/HrefLangService.php`): Der unter „Shop für alle übrigen Sprachen“ gewählte Shop gibt `x-default` jetzt zusätzlich zu seiner eigenen Sprache aus, nicht mehr an ihrer Stelle. Das ändert die Ausgabe bestehender Shops mit dieser Einstellung, auch wenn die Auswahl als Text gespeichert ist. Für Plugins: Die Liste `$sHrefLinks` kann denselben Shop zweimal enthalten.
  *hreflang: the shop chosen for all other languages states `x-default` in addition to its own language. This changes the output of existing shops with this setting; `$sHrefLinks` can contain the same shop twice.*
- **Neue Shops: Suchmaschinen dürfen Kategorieseiten ab Seite 2 aufnehmen** (2026-12-31; neu `_sql/migrations/3365-paginated-categories-for-search-engines.php`; geändert `engine/Shopware/Controllers/Frontend/Listing.php`, `engine/Shopware/Plugins/Default/Frontend/Seo/Bootstrap.php`, `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/HrefLangService.php`): In neuen Installationen stehen `sPage` und `p` nicht mehr unter „Parameter, deren Seiten nicht in Suchmaschinen sollen“. Die Seiten haben `index,follow` und einen Canonical-Link auf sich selbst, auch bei Blog und Herstellern. Gefilterte und sortierte Listen bleiben gesperrt, auch im Blog (Datum, Autor, Schlagwort): Ihre Parameter stehen jetzt einzeln in der Liste. Selbst angelegte Filter richten sich in allen Shops nach dem Eintrag `sFilterProperties`. Die Sprachangaben (hreflang) späterer Blogseiten nennen dieselbe Seite der anderen Sprachen, wie bei Kategorien. Die Sitemap nennt weiter nur die erste Seite. Bestehende Shops und Umstiege behalten ihre Einstellung.
  *New shops: search engines may list category pages from page 2 on, with a canonical link to themselves. Filtered and sorted lists stay out of search engines, also in the blog. hreflang of later blog pages names the same page of the other languages. Filters the shop owner created follow the entry `sFilterProperties` in all shops. Existing shops and shops coming from Shopware 5 keep their setting.*
- **Einrichtung: Logo für Belege** (2026-12-31; `engine/Nuevo5/AdminApi/Setup/SetupItems.php`, `admin-app/src/features/setup-checklist/`, `admin-app/src/features/dashboard/i18n.ts`): Die Checkliste erinnert an das Logo der Rechnung. Der Punkt ist erledigt, sobald dort eines steht.
  *Setup checklist: reminds you of the logo of the invoice; the item is done as soon as there is one.*

## CHANGELOG: Behoben
- **Blog: je Sprache abgeschaltete Artikel** (2026-12-31; `engine/Nuevo5/Components/Blog/BlogVisibility.php`, `engine/Shopware/Models/Blog/Repository.php`, `engine/Shopware/Controllers/Frontend/Blog.php`, `engine/Shopware/Components/HttpCache/UrlProvider/BlogProvider.php`): Schaltet die Übersetzung einen Artikel ab, fehlt er in diesem Sprachshop jetzt auch in Übersicht, Seitenzahl, Filtern, RSS und Atom, in beiden Sitemaps, im Blog-Element und Kategorie-Teaser der Einkaufswelten und beim Aufwärmen des Caches. Bisher stand er dort, und seine Seite antwortete mit „nicht gefunden“.
  *Blog: an article switched off by its translation no longer appears in lists, page numbers, filters, feeds, sitemaps and shopping worlds of that language shop.*

## FEATURELISTE: Backend
<!-- ersetzt: Einrichtung im neuen Backend: Checkliste mit zehn Punkten -->
| Einrichtung im neuen Backend: Checkliste mit elf Punkten, Kachel auf der Startseite, „nicht nötig“ mit Grund | umgesetzt | Betreiber | 2026-12-31 | [Einrichtung](docs/handbuch/STICHPUNKTE.md#einrichtung-des-shops) |

## HANDBUCH: Betreiberinnen und Betreiber
### Einrichtung des Shops
- Logo für Belege (seit 31.12.2026): eigener Punkt der Checkliste. Er ist erledigt, sobald die Rechnung im Bereich „Logo“ etwas zeigt.

### Banner im neuen Backend
<!-- ersetzt -->
<a id="banner"></a>
- Was: ein Bild oben auf der Seite einer Kategorie, mit oder ohne Link. Wo: Marketing > Banner.
- Startseite: die Hauptkategorie des Shops wählen. Unterkategorien brauchen eigene Banner.
- Bild: am besten aus dem Album „Banner“. Der Shop zeigt nur Bilder, für die es Vorschaubilder gibt; fehlen sie, steht ein Hinweis auf der Seite.
- Beschreibung: sagt, was das Bild zeigt. Sie ist der Text für Suchmaschinen und Screenreader.
- Mehrere aktive Banner in einer Kategorie: Der Shop zeigt zufällig eines.
- Zeitraum: mit Uhrzeit. Speichert der Shop fertige Seiten zwischen (HTTP-Cache), laufen die Seiten genau zu Anfang und Ende ab.
- Zahlen: Klicks zählen immer, Einblendungen nur, wenn der Shop die Seite neu erzeugt.
- Rechte: `banner` mit `read`, `create`, `update`, `delete`.

### Blog im neuen Backend
- Artikel je Sprache abschalten: In der Übersetzung „aktiv“ ausschalten. Der Artikel verschwindet in diesem Sprachshop überall, auch aus Übersicht, RSS, Sitemap und Einkaufswelten.

### Suchmaschinen: Adressen und Angaben
- Kategorieseiten ab Seite 2: Neue Shops geben sie für Suchmaschinen frei, vorhandene nicht. Umstellen: Einstellungen → SEO → „Erweitert“ → „Parameter, deren Seiten nicht in Suchmaschinen sollen“, danach den Cache leeren.
  - Sperren: `sPage` und `p` eintragen.
  - Freigeben: Die Liste der neuen Shops einsetzen und eigene Einträge behalten, nicht nur `sPage` und `p` entfernen. Sonst kommen auch gefilterte Seiten in die Suchmaschinen: `sPerPage,sSupplier,sFilterProperties,n,s,f,sSort,o,priceMin,min,priceMax,max,shippingFree,free,immediateDelivery,delivery,categoryFilter,cf,variants,var,rating,minWeight,maxWeight,minWidth,maxWidth,minHeight,maxHeight,minLength,maxLength,sFilterDate,sFilterAuthor,sFilterTags`.
  - Selbst angelegte Filter brauchen keinen Eintrag, sie richten sich nach `sFilterProperties`. Filter aus Plugins mit eigenen Parametern bei Bedarf ergänzen.
- Mehrere Sprachen: Der „Shop für alle übrigen Sprachen“ steht mit seiner eigenen Sprache und zusätzlich mit `x-default` in den Sprachangaben (hreflang).
