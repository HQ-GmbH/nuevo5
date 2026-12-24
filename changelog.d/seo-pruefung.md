# SEO-Prüfung der Storefront

## CHANGELOG: Behoben
- **Beschreibungen für Suchmaschinen und soziale Netzwerke** (2026-12-24; `engine/Shopware/Plugins/Default/Frontend/Seo/Bootstrap.php`; `themes/Frontend/Bare/frontend/`: `detail/header.tpl`, `listing/header.tpl`, `listing/manufacturer.tpl`, `blog/header.tpl`, `content_type/detail_header.tpl`, `content_type/listing_header.tpl`, `plugins/seo/index.tpl`): Umlaute und Sonderzeichen erscheinen in den Open-Graph- und Twitter-Beschreibungen nicht mehr als `&amp;uuml;`. Gekürzt wird nicht mehr mitten in einem Sonderzeichen. Zwischen Absätzen und Listenpunkten steht ein Leerzeichen. Fehler schon in Shopware 5.7.20.
  *Descriptions for search engines and social networks: special characters are no longer encoded twice, texts are no longer cut inside an entity, and paragraphs and list items are separated by a space. Already wrong in Shopware 5.7.20.*
- **Strukturierte Daten von Artikeln, Blogartikeln und Brotkrumen** (2026-12-24; `themes/Frontend/Bare/frontend/`: `detail/data.tpl`, `detail/block_price.tpl`, `plugins/index/delivery_informations.tpl`, `index/breadcrumb.tpl`, `blog/detail.tpl`): Ein ausverkaufter Abverkaufsartikel meldet `OutOfStock` statt `LimitedAvailability`; Staffelpreise melden dieselbe Verfügbarkeit wie der Artikel statt immer `InStock`. Die Brotkrumen zählen ab 1 statt ab 0. Anführungszeichen in Titel, Kurztext und Schlagworten eines Blogartikels schneiden die Angaben nicht mehr ab.
  *Structured data: a sold-out clearance product reports `OutOfStock`, graduated prices report the availability of the product, breadcrumb positions start at 1, and quotation marks no longer cut off the data of blog articles.*
- **Vorschau in sozialen Netzwerken und Feeds** (2026-12-24; `detail/header.tpl`, `content_type/detail_header.tpl`, `content_type/listing_header.tpl`, `blog/header.tpl`, `blog/rss.tpl`): Ohne Bild entfällt die leere Bildangabe. Der Preis steht mit Punkt (`product:price`), dazu neu `product:price:amount` und `product:price:currency`. Blogartikel verweisen nicht mehr auf leere RSS- und Atom-Adressen; ein `&` im Namen der Blogkategorie macht den RSS-Feed nicht mehr ungültig.
  *Previews in social networks and feeds: no empty image, price with a decimal point plus amount and currency, no empty RSS and Atom addresses on blog articles, valid RSS feed with an `&` in the category name.*
- **Bilder mit eigener Adresse** (2026-12-24; 14 Vorlagen unter `themes/Frontend/Bare/frontend/`: `blog/`, `content_type/`, `detail/`, `index/logo-container.tpl`, `listing/`): Bilder auf Artikel-, Listen-, Blog- und Inhaltstyp-Seiten, die nur `srcset` hatten, tragen zusätzlich `src` mit demselben Vorschaubild. Die weiteren Artikelbilder waren in den strukturierten Daten bisher leer.
  *Images on product, listing, blog and content type pages that only had `srcset` now also have `src` with the same thumbnail; the additional product images were empty in the structured data.*
- **Sitemap ohne Startseiten-Doppel und gesperrte Seiten** (2026-12-24; `engine/Shopware/Bundle/SitemapBundle/Provider/StaticUrlProvider.php`, `engine/Shopware/Bundle/SitemapBundle/DependencyInjection/services.xml`, `engine/Shopware/Components/SitemapXMLRepository.php`): Shopseiten, die auf eine andere Website oder auf JavaScript verweisen, standen als zweite Startseite in der Sitemap. Sie entfallen, ebenso Verweise auf Seiten mit `noindex` (Einstellung „Seiten, die nicht in Suchmaschinen sollen“), zum Beispiel Newsletter und Händlerregistrierung.
  *Sitemap: shop pages that link to another website or to JavaScript no longer appear as a second home page; links to pages with `noindex` are left out.*
- **hreflang: Shop für alle übrigen Sprachen** (2026-12-24; `engine/Shopware/Bundle/StoreFrontBundle/Service/Core/HrefLangService.php`): Die Auswahl wirkt auch, wenn sie als Text gespeichert ist. Der gewählte Shop trägt dann wie vorgesehen `x-default` statt seiner Sprache.
  *hreflang: the shop chosen for all other languages also takes effect if the value is stored as text; that shop then carries `x-default` instead of its language, as intended.*

## FEATURELISTE: Themes und Frontend
| Angaben für Suchmaschinen und soziale Netzwerke geprüft und berichtigt: Beschreibungen, Preis und Verfügbarkeit, Brotkrumen, Blogartikel, Bilder, Sitemap | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-24 | [Angaben für Suchmaschinen](docs/handbuch/STICHPUNKTE.md#angaben-fuer-suchmaschinen) |

## HANDBUCH: Betreiberinnen und Betreiber
### Angaben für Suchmaschinen
<a id="angaben-fuer-suchmaschinen"></a>

- Was: Meta-Angaben, strukturierte Daten (schema.org), Angaben für soziale Netzwerke und Sitemap der Storefront. Adressen, Canonical-Links und Robots-Angaben bleiben, wie sie unter Shopware 5.7.20 waren.
- Beschreibung: Der Shop nimmt die Meta-Beschreibung, sonst den Kurztext, sonst den Langtext, und kürzt auf die eingestellte Länge. Schreibe für wichtige Artikel und Kategorien eine eigene Meta-Beschreibung.
- Verfügbarkeit: `InStock` bei Bestand, `PreOrder` vor dem Erscheinungsdatum, `OutOfStock` bei einem ausverkauften Abverkaufsartikel, sonst `LimitedAvailability`.
- Bilder: Ohne Artikelbild bekommen soziale Netzwerke keine Bildangabe. Lege deshalb je Artikel mindestens ein Bild an und beschreibe es; die Beschreibung ist zugleich der Alternativtext.
- Sitemap: Shopseiten, die auf eine andere Website, auf JavaScript oder auf eine Seite mit `noindex` verweisen, stehen nicht darin. Nach dem Update die Sitemap einmal neu erzeugen („Wartungsläufe“).
- Sprachshops: Hast du unter „Shop für alle übrigen Sprachen“ einen Shop gewählt, steht er in den hreflang-Angaben mit `x-default` statt mit seiner Sprache. Bisher blieb die Auswahl wirkungslos, wenn sie als Text gespeichert war. Prüfe sie nach dem Update und leere sie, wenn du das nicht möchtest.
- Eigene Themes: Wer `detail/data.tpl`, `detail/block_price.tpl` oder die Kopfvorlagen vollständig ersetzt, behält seine Fassung; dort wirken die Korrekturen nicht. Blöcke sind unverändert.
- Eine Zusage über Platzierungen in Suchergebnissen ist damit nicht verbunden.

*English: the storefront's descriptions, structured data, social network data and sitemap were checked and corrected; addresses, canonical links and robots stay as in Shopware 5.7.20. Create the sitemap again after the update. A shop chosen for all other languages carries `x-default` instead of its language; check this setting after the update. Themes that replace the templates completely keep their own version. This is no promise about rankings.*
