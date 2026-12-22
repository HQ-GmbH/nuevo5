# Blogseiten

## CHANGELOG: Geändert
- **Blogseiten beachten Anzeigedatum und Freigaben der Kategorie** (2026-12-22; neu `engine/Nuevo5/Components/Blog/BlogVisibility.php`; geändert `engine/Shopware/Controllers/Frontend/Blog.php`, `engine/Shopware/Models/Blog/Repository.php`, `engine/Shopware/Bundle/EmotionBundle/ComponentHandler/BlogComponentHandler.php`, `CategoryTeaserComponentHandler.php`, `engine/Shopware/Bundle/SitemapBundle/Provider/BlogUrlProvider.php`, `engine/Shopware/Components/SitemapXMLRepository.php`, `engine/Shopware/Components/HttpCache/UrlProvider/BlogProvider.php`, `engine/Shopware/Plugins/Default/Core/HttpCache/Bootstrap.php`): Liste, Detailseite, Kommentare, Einkaufswelten und Sitemap richten sich nach denselben Bedingungen. Andere Artikel beantwortet die Detailseite wie eine unbekannte Seite, statt auf die Startseite weiterzuleiten; ab dem Anzeigedatum sind sie sofort erreichbar.
  *Blog pages follow the display date and the releases of the category: listing, detail page, comments, emotions and sitemap use the same conditions.*

## CHANGELOG: Behoben
- **Artikelnummern an Blogartikeln** (2026-12-22; `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/BlogGateway.php`): `getProductNumbers()` nennt die Nummern der zugeordneten Artikel (Hauptvariante) und nicht mehr die anderer Varianten mit zufällig gleicher ID.
  *Blog structs return the numbers of the assigned articles.*
- **Übersetzte Blogartikel in der Sitemap** (2026-12-22; `engine/Shopware/Bundle/SitemapBundle/Provider/BlogUrlProvider.php`): Artikel mit einer Übersetzung ohne eigene Angabe zu „Aktiv“ fehlten.
  *Translated blog articles are part of the sitemap again.*
- **Links in Bannerbereichen** (2026-12-22; `themes/Frontend/Bare/widgets/emotion/components/component_banner.tpl`): Sonderzeichen in den Adressen stehen als gültiges HTML in der Seite, die Adressen bleiben gleich.
  *Links in banner areas are written as valid HTML; the addresses stay the same.*

## HANDBUCH: Betreiberinnen und Betreiber
### Blog im neuen Backend
- Sichtbarkeit: Der Shop zeigt einen Artikel, wenn er aktiv ist, sein Anzeigedatum erreicht ist und seine Kategorie für Shop und Kundengruppe freigegeben ist. Das gilt für Liste, Artikelseite, Kommentare, Einkaufswelten und Sitemap. Vorher ist auch die direkte Adresse nicht erreichbar.
