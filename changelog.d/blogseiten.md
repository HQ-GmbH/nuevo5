# Blogseiten

## CHANGELOG: Geändert
- **Blogseiten beachten Anzeigedatum und Freigaben der Kategorie** (2026-12-22; neu `engine/Nuevo5/Components/Blog/BlogVisibility.php`; geändert `engine/Shopware/Controllers/Frontend/Blog.php`, `engine/Shopware/Models/Blog/Repository.php`, `engine/Shopware/Bundle/EmotionBundle/ComponentHandler/BlogComponentHandler.php`, `CategoryTeaserComponentHandler.php`, `engine/Shopware/Bundle/SitemapBundle/Provider/BlogUrlProvider.php`, `engine/Shopware/Components/SitemapXMLRepository.php`, `engine/Shopware/Components/HttpCache/UrlProvider/BlogProvider.php`, `engine/Shopware/Plugins/Default/Core/HttpCache/Bootstrap.php`): Liste, Detailseite, Kommentare, Einkaufswelten, Sitemap und die Blogtreffer der Enterprise Suche (`custom/project/HQGmbHEnterpriseSearch/Bundle/SearchBundleES/BlogSearch.php`) richten sich nach denselben Bedingungen. Andere Artikel beantwortet die Detailseite wie eine unbekannte Seite, statt auf die Startseite weiterzuleiten; ab dem Anzeigedatum sind sie sofort erreichbar.
  *Blog pages follow the display date and the releases of the category: listing, detail page, comments, emotions, sitemap and search use the same conditions.*

## CHANGELOG: Behoben
- **Artikelnummern an Blogartikeln** (2026-12-22; `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/BlogGateway.php`): `getProductNumbers()` nennt die Nummern der zugeordneten Artikel (Hauptvariante) und nicht mehr die anderer Varianten mit zufällig gleicher ID.
  *Blog structs return the numbers of the assigned articles.*
- **Übersetzte Blogartikel in der Sitemap** (2026-12-22; `engine/Shopware/Bundle/SitemapBundle/Provider/BlogUrlProvider.php`): Artikel mit einer Übersetzung ohne eigene Angabe zu „Aktiv“ fehlten.
  *Translated blog articles are part of the sitemap again.*
- **Blogliste im HTTP-Cache** (2026-12-22; `engine/Shopware/Components/HttpCache/InvalidationDate/BlogListingDate.php`): Die Liste läuft zum nächsten Anzeigedatum ab, auch bei mehreren geplanten Artikeln und Artikeln aus Unterkategorien. Bisher zählte nur das späteste Datum der eigenen Kategorie.
  *Cached blog listings expire at the next display date, including articles of subcategories.*
- **Links in Bannerbereichen und Banner-Slidern** (2026-12-22; `themes/Frontend/Bare/widgets/emotion/components/component_banner.tpl`, `component_banner_slider.tpl`, `engine/Shopware/Plugins/Default/Core/PostFilter/Bootstrap.php`): Sonderzeichen in den Adressen stehen als gültiges HTML in der Seite, die Adressen bleiben gleich.
  *Links in banner areas and banner sliders are written as valid HTML; the addresses stay the same.*

## HANDBUCH: Betreiberinnen und Betreiber
### Blog im neuen Backend
- Sichtbarkeit: Der Shop zeigt einen Artikel, wenn er aktiv ist, sein Anzeigedatum erreicht ist und seine Kategorie für Shop und Kundengruppe freigegeben ist. Das gilt für Liste, Artikelseite, Kommentare, Einkaufswelten, Suche und Sitemap. Vorher ist auch die direkte Adresse nicht erreichbar.
