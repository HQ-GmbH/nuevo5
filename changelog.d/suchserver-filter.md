# Suchserver: Filter

## CHANGELOG: Behoben
- **Suchserver: Filter nach Freitextfeldern bei mehreren Listen auf einer Seite** (2027-01-02; `engine/Shopware/Bundle/SearchBundleES/FacetHandler/ProductAttributeFacetHandler.php`): Die Filter einer Suche blieben für die nächste im selben Aufruf erhalten. Ein Filter konnte doppelt erscheinen, oder die Seite brach ab, wenn dasselbe Feld in zwei Listen verschieden dargestellt wird.
  *Search server: filters for free text fields no longer carry over from one list to the next on the same page.*
