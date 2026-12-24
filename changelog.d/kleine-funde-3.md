# Kleine Funde

## CHANGELOG: Behoben
- **Sonderzeichen in Namen** (2026-12-25; `themes/Frontend/Bare/frontend/`: `index/breadcrumb.tpl`, `index/header.tpl`, `blog/detail.tpl`): Brotkrumen, Seitentitel sowie Titel und Schlagworte von Blogartikeln zeigen Zeichen wie `<` und `&` als Text.
  *Special characters in names: breadcrumbs, page titles and the title and tags of blog articles show characters such as `<` and `&` as text.*
- **Übersetzungen von Ländern und Versandarten** (2026-12-25; `engine/Shopware/Core/sAdmin.php`, `engine/Shopware/Core/sOrder.php`): Bestellungen ohne Versandart und Adressen ohne Land bekommen nicht mehr die Übersetzungen aller Versandarten bzw. Länder. Teilweise übersetzte Länder lösen keine PHP-Warnung mehr aus.
  *Translations: orders without a shipping method and addresses without a country no longer get the translations of all of them; partly translated countries no longer cause PHP warnings.*
