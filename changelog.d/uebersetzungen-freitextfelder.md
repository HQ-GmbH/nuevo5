# Übersetzungen

## CHANGELOG: Behoben
- **Übersetzungen mit Emojis und Kopieren von Artikeln** (2026-12-22; `engine/Nuevo5/AdminApi/Translation/TranslationStore.php`, `engine/Nuevo5/AdminApi/Form/ArticleTranslationInput.php`, `engine/Shopware/Bundle/AttributeBundle/Service/DataPersister.php`): Emojis in Übersetzungen werden mit einer Meldung abgelehnt, statt die gespeicherte Übersetzung zu beschädigen. Artikel und Varianten mit übersetzten Freitextfeldern lassen sich wieder kopieren.
  *Emojis in translations are rejected instead of damaging the stored translation; products with translated free text fields can be copied again.*
