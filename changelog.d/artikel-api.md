# Artikel über die REST-API

## CHANGELOG: Behoben
- **REST-API: Artikel ohne „mainDetail“** (2026-12-25; `engine/Shopware/Components/Api/Resource/Article.php`; Test `tests/Functional/Components/Api/ArticleTest.php`): Fehlten beim Speichern eines Artikels Angaben, die nicht nötig sind, schrieb PHP Warnungen ins Protokoll („Undefined array key“). Betroffen waren `mainDetail`, `isMain`, `cross`, Nummern verknüpfter Artikel und Gruppen des Konfigurators, beim Lesen auch Artikel ohne ähnliche oder zugehörige Artikel und fehlende Übersetzungen. Das Ergebnis der Aufrufe ist unverändert.
  *REST API: no more PHP warnings when an article is saved without optional values such as `mainDetail`, or read without related products or a translation. The result is unchanged.*
