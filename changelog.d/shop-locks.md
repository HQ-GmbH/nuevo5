# Sperren je Shop

## CHANGELOG: Behoben
- **Mehrere Shops auf einem Datenbankserver blockieren sich nicht mehr** (2026-12-22; neu `engine/Nuevo5/Components/Dbal/ShopLock.php`; geändert `engine/Nuevo5/AdminApi/Runs/BackgroundRuns.php`, `Article/MassEditRuns.php`, `Article/MassEditRunCleaner.php`, `ImportExport/RunStore.php`, `ListExport/ListExportStore.php`, `Order/OrderBatchRuns.php`, `Order/OrderDocuments.php`, `engine/Nuevo5/Components/Datev/DatevRuns.php`): Sperren für Hintergrundläufe, Exporte, Stapel, Belege und DATEV gelten nur noch für die eigene Datenbank.
  *Named locks of background runs, exports, batches, documents and DATEV now belong to one database, so shops on the same database server no longer block each other.*
