# Suche und Listen

## CHANGELOG: Behoben
- **Variantenfilter: gezeigte Variante auf MySQL und MariaDB gleich** (2027-01-01; geändert `engine/Shopware/Bundle/SearchBundleDBAL/QueryBuilderFactory.php`, `engine/Shopware/Bundle/SearchBundleDBAL/VariantHelper.php`): Passen mehrere Varianten eines Artikels zu den Filtern, zeigt die Datenbanksuche immer die mit der niedrigsten ID, wie der Suchserver. Bisher hing die Auswahl davon ab, in welcher Reihenfolge die Datenbank die Tabellen las.
  *Variant filter: if several variants of a product match, the database search always shows the one with the lowest ID, on MySQL and MariaDB and like the search server.*
