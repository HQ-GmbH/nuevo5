# Suchindex während des Neuaufbaus

## CHANGELOG: Behoben
- **Suche während des Neuaufbaus** (2027-01-01; `engine/Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php`): Der Index war leer, bis der Neuaufbau fertig war. Besucher finden jetzt bis zum Ende den bisherigen Stand, auch wenn der Neuaufbau abbricht.
  *While the search index is rebuilt, and if the rebuild is interrupted, the former index stays in use.*
