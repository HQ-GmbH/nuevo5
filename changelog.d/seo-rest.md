# Suchmaschinen und Bilder

## CHANGELOG: Behoben
- **Seiten für Suchmaschinen** (2026-12-26; `engine/Shopware/Controllers/Frontend/{Blog,Listing,SitemapXml}.php`, `engine/Shopware/Bundle/SitemapBundle/Controller/Frontend/SitemapIndexXml.php`, `engine/Shopware/Plugins/Default/{Core/Router,Frontend/Seo}/Bootstrap.php`, `engine/Shopware/Components/Compatibility/LegacyStructConverter.php`, `themes/Frontend/Bare/frontend/plugins/seo/index.tpl`, `themes/Frontend/Bare/frontend/{blog,content_type,listing,sitemap}/`, `themes/Frontend/Responsive/frontend/_public/src/js/jquery.listing-actions.js`): Seiten hinter der letzten von Blog und Hersteller antworten mit 404 wie bei Kategorien. Die Seite „nicht gefunden“ hat immer `noindex` und weder Canonical noch `hreflang`, auch wenn der Shop dort die Startseite oder eine Landingpage zeigt. Die HTML-Sitemap hat einen Canonical. `/sitemap.xml` leitet mit 301 statt 302 weiter, `/shopware.php/<alte Adresse>` mit einer statt zwei Weiterleitungen. Links zur ersten Seite haben kein `?p=1` mehr; Ausnahmen sind Kategorien mit Einkaufswelt und gefilterte Blog-Seiten.
  *Pages for search engines: 404 behind the last page of the blog and of a manufacturer, noindex without canonical and hreflang for "not found", canonical for the HTML sitemap, 301 for /sitemap.xml, a single redirect for old addresses behind /shopware.php/ and links to page 1 without a parameter.*
- **Angaben für soziale Netzwerke und strukturierte Daten** (2026-12-26; `themes/Frontend/Bare/frontend/{index/header,index/breadcrumb,custom/header,forms/header,campaign/index,blog/header,blog/detail,blog/comment/entry,listing/manufacturer,detail/image,detail/content/header,detail/content/buy_container,detail/tabs/description}.tpl`, `snippets/frontend/index/header.ini`, `_sql/migrations/3341-copyright-year.php`): Shopseiten, Formulare und Landingpages nennen ihren eigenen Titel und ihre Adresse statt des Shopnamens, die Blog-Übersicht Adresse und Bild. Herstellerseiten sind kein `product` mehr. Blog-Kommentare haben den Typ `Comment` und gehören zum Artikel. `copyrightYear` ist das laufende Jahr statt 2014. Artikel geben `mpn` und das Gewicht mit Einheit an, das Platzhalterbild gilt nicht mehr als Artikelbild. Der Titel des Herstellerlinks ist nicht mehr doppelt kodiert.
  *Social networks and structured data: shop pages, forms and landing pages state their own title and address, manufacturer pages are no products, blog comments are of the type Comment and belong to the article, the copyright year is the current one, products state mpn and the weight with its unit, and the placeholder is no product image.*
- **Bildergalerie lud alle Bilder auf einmal** (2026-12-26; `themes/Frontend/Responsive/frontend/_public/src/js/jquery.image-gallery.js`, `themes/Frontend/Responsive/frontend/_public/src/js/jquery.image-slider.js`): Beim Öffnen einer Artikelseite lud der Browser trotz `loading="lazy"` sofort alle Galerie- und Vorschaubilder. Jetzt sind es das sichtbare und die nächsten, der Rest folgt beim Blättern oder beim Öffnen der Großansicht.
  *The image gallery loaded all images of a product at once in spite of loading="lazy". Now it loads the visible one and the next ones, the others when they are needed.*

## CHANGELOG: Hinzugefügt
- **Name der Seite als Überschrift (H1), wenn eine fehlt** (2026-12-26; neu `_sql/migrations/3340-page-headline.php`, `themes/Frontend/Bare/frontend/_includes/page-headline.tpl`; `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`, `themes/Frontend/Bare/frontend/{home/index,campaign/index,listing/index,listing/customer_stream/layout,blog/listing}.tpl`): Einstellung für Startseite, Landingpages, Blog-Übersichten und Kategorien ohne eigene Überschrift. Neue Installationen: an, vorhandene Shops: aus.
  *New setting: the name of the page as an invisible H1 if a page has no heading. On for new shops, off for existing ones.*

## CHANGELOG: Geändert
- **Bilder in Bannern, Einkaufswelten, Blog und Inhaltstypen** (2026-12-26; `themes/Frontend/Bare/frontend/{listing/banner,blog/images}.tpl`, `themes/Frontend/Bare/frontend/content_type/`, `themes/Frontend/Bare/widgets/emotion/`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/listing.less`): Kategoriebanner und die Banner der Einkaufswelten geben `width` und `height` an und halten ihren Platz frei. Weitere Bilder eines Banner-Sliders, Elemente weit unten in Einkaufswelten, Blog-Vorschaubilder und Bilder in Inhaltstypen laden erst, wenn sie in die Nähe kommen. Das erste Banner einer Einkaufswelt lädt bevorzugt.
  *Banners of categories and shopping worlds reserve their place. Further slides, elements far down in shopping worlds, thumbnails of the blog and images of content types load late, the first banner of a shopping world first.*

## FEATURELISTE: Themes und Frontend
| Name der Seite als Überschrift (H1) für Seiten ohne eigene Überschrift, einstellbar je Shop | fertig | Betreiber | 2026-12-26 | [Überschrift (H1) für Seiten ohne Überschrift](docs/handbuch/STICHPUNKTE.md#ueberschrift-h1) |

## HANDBUCH: Betreiberinnen und Betreiber
### Überschrift (H1) für Seiten ohne Überschrift
<a id="ueberschrift-h1"></a>
- Was: Startseite, Landingpages, Blog-Übersichten und Kategorien ohne „Überschrift“ hatten keine Hauptüberschrift. Mit der Einstellung erhalten sie ihren Namen als H1, die Startseite den Shopnamen. Suchmaschinen und Vorlesegeräte sehen sie, das Aussehen ändert sich nicht.
- Wo: Einstellungen → SEO → „Name der Seite als Überschrift (H1), wenn eine fehlt“, je Shop einstellbar. Danach den Cache leeren.
- Voreinstellung: an bei neuen Shops, aus bei vorhandenen.
- Vor dem Einschalten prüfen: Enthalten deine Einkaufswelten oder dein Theme schon eine H1? Dann ausgeschaltet lassen, sonst gibt es zwei.
- Kategorien mit eigener Überschrift behalten diese als H1. Zeigt eine solche Kategorie eine Einkaufswelt, ist ihre Überschrift nicht zu sehen; dann gilt der Name.

### Suchmaschinen: Adressen und Angaben
- Jahr des Urheberrechts in den strukturierten Daten: Der Textbaustein `IndexMetaCopyrightYear` (`frontend/index/header`) gibt das laufende Jahr aus. Ein eigener Wert bleibt.
- „Seite nicht gefunden“ hat immer `noindex`, auch wenn dort die Startseite oder eine Landingpage erscheint. Die Einstellung für den HTTP-Status gilt weiter.
- Links zur ersten Seite haben kein `?p=1`. Bei Kategorien mit Einkaufswelt bleibt es: Ohne den Parameter erscheint dort die Einkaufswelt, mit ihm die Artikelliste.

## HANDBUCH: Entwicklung und Betrieb
### Metadaten in Themes
- Neue Blöcke in `frontend/index/header.tpl`: `frontend_index_header_meta_title_og`, `frontend_index_header_meta_title_twitter`, `frontend_index_header_meta_url_og`. Vorhandene Blöcke behalten Namen und Platz; Themes, die `frontend_index_header_meta_tags_opengraph` ersetzen, geben weiter ihre eigenen Angaben aus.
- `$SeoPageNotFound` ist auf der Seite „nicht gefunden“ gesetzt. Dort bleiben Canonical und `og:url` leer.
- `$sCategoryContent.firstPageParams`: Parameter der ersten Seite einer Kategorie oder eines Herstellers für `{url params=…}`; `sPage` ist nur mit Einkaufswelt enthalten.
- Der Link zur ersten Seite trägt `data-first-page-link="true"` statt `data-action-link="true"`. Eine ältere Kopie von `jquery.listing-actions.js` in einem Theme folgt ihm als gewöhnlichem Link, gewählte Filter gehen dabei verloren.
- Überschrift: `{include file="frontend/_includes/page-headline.tpl" headline=$name}`. Blöcke `frontend_home_index_headline`, `frontend_listing_index_headline`, `frontend_blog_listing_headline`.

### Bilder in Themes
- `{imageSize}` steht jetzt auch am Kategoriebanner. Gibt ein Theme dem Banner nur eine feste Höhe oder `max-height`, bleibt das Bild wie bisher unverzerrt und links ausgerichtet (`object-fit: contain`); für eine andere Ausrichtung `object-position`, zum Füllen `object-fit: cover` setzen. Themes ohne die Stile von „Responsive“ brauchen eine dieser Angaben selbst.
- Einkaufswelten setzen je Element `$imageLoading` (`lazy`, wenn es auf allen Geräten mindestens 900 Pixel unter dem Anfang beginnt; im Modus `resize`, der das Raster auf dem Handy verkleinert, 3300) und `$imagePriority` (`high` für das erste Banner in der ersten Zeile).
- Slider mit eigener Kopie von `jquery.image-slider.js`: Die weiteren Bilder eines Banner-Sliders haben `loading="lazy"` und brauchen eine Höhe, sonst lädt der Browser sie nicht. Dafür stehen `width` und `height` am Bild; das Theme-CSS darf die Höhe nicht auf 0 setzen.
- Die Bildergalerie kopiert ihre Bilder in ein Dokument, das nicht angezeigt wird: Eine Kopie mit `.clone()` lädt der Browser auch mit `loading="lazy"` sofort.
