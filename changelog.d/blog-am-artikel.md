# Blogartikel auf der Artikelseite

## CHANGELOG: Hinzugefügt
- **Blogartikel auf der Artikelseite** (2026-12-22; neu `engine/Nuevo5/Components/Blog/`, `engine/Nuevo5/AdminApi/Blog/ProductBlogAssignments.php`, `engine/Nuevo5/AdminApi/Controller/ProductBlogController.php`, `themes/Frontend/Bare/frontend/detail/blog_articles.tpl`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/product-blog.less`, `snippets/frontend/detail/blog_articles.ini`, `_sql/migrations/3212-product-blog-articles.php`, `admin-app/src/features/articles/components/ArticleBlogTab.vue`; geändert `engine/Shopware/Controllers/Frontend/Detail.php`, `themes/Frontend/Bare/frontend/detail/content.tpl`, `engine/Nuevo5/AdminApi/Blog/BlogWriter.php`, `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`): Die Artikelseite zeigt auf Wunsch die Blogartikel, denen der Artikel zugeordnet ist, mit Anzahl und Reihenfolge je Shop. Standardmäßig aus. Die Zuordnung pflegst du am Blogartikel oder im neuen Backend am Artikel (`GET` und `PUT /v1/articles/{id}/blog-articles`).
  *The product page can show the blog articles a product is assigned to, with number and order per shop; off by default. The assignment is maintained in the blog article or, in the new backend, at the product.*

## CHANGELOG: Geändert
- **HTTP-Cache der Artikelseite** (2026-12-22; `engine/Shopware/Components/HttpCache/DynamicCacheTimeService.php`, `services.xml`, `engine/Shopware/Plugins/Default/Core/HttpCache/CacheIdCollector.php`, `Bootstrap.php`): Mit eingeschalteten Blogartikeln trägt die Seite die Kennungen der Blogkategorien und läuft zum nächsten geplanten Blogartikel ab. Für die Laufzeit einer Seite zählt jetzt der früheste Zeitpunkt aller Quellen, nicht mehr der erste gefundene.
  *HTTP cache of the product page: with blog articles switched on it carries the ids of the blog categories and expires with the next planned blog article. The earliest date of all providers counts, no longer the first one found.*

## FEATURELISTE: Themes und Frontend
| Blogartikel auf der Artikelseite: zugeordnete Beiträge mit Bild, Datum und Kurztext, Anzahl und Reihenfolge je Shop, standardmäßig aus | in Arbeit | Kunden, Betreiber | 2026-12-22 | [Blogartikel auf der Artikelseite](docs/handbuch/STICHPUNKTE.md#blog-am-artikel) |

## HANDBUCH: Betreiberinnen und Betreiber
### Blogartikel auf der Artikelseite
<a id="blog-am-artikel"></a>
- Was: Unter einem Artikel erscheinen die Blogartikel, die dazu passen, zum Beispiel Anleitungen oder Rezepte.
- Einschalten: Einstellungen, Formular „Blog“, „Anzeigen“. Die Einstellung gilt je Shop und ist zuerst aus.
- Anzahl: 1 bis 12, zuerst 3. Reihenfolge: neueste, älteste oder meistgelesene zuerst.
- Zuordnen am Blogartikel: Artikel unter „Artikel“ auswählen.
- Zuordnen am Artikel: Karte „Blogartikel“ auf der Artikelseite des neuen Backends. Beide Wege pflegen dieselbe Zuordnung.
- Sichtbar sind nur aktive Blogartikel, deren Anzeigedatum erreicht ist und die Shop und Kundengruppe sehen dürfen. Die Karte nennt inaktive und geplante.
- Ein geplanter Blogartikel erscheint zu seiner Zeit von selbst.
- Überschrift ändern: Textbaustein `ProductBlogTitle` im Namespace `frontend/detail/blog_articles`.
- Rechte: `blog` / `read` zum Ansehen, `blog` / `update` zum Zuordnen, dazu `article` / `read`.

## HANDBUCH: Entwicklung und Betrieb
### Blogartikel auf der Artikelseite: Themes
- Eigene Themes, die `frontend/detail/content.tpl` ganz ersetzen, übernehmen den Block `frontend_detail_index_blog_articles`. Aussehen: `frontend/detail/blog_articles.tpl` und `_modules/product-blog.less`.
- Nach dem Update die Themes neu kompilieren.
