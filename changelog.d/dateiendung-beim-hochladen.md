# Medienverwaltung

## CHANGELOG: Behoben
- **Klassische Medienverwaltung: Meldung zu nicht erlaubten Dateien auf Deutsch** (2027-01-01; neu `snippets/backend/media_manager/problem.ini`, geändert `engine/Shopware/Controllers/Backend/MediaManager.php`): Beim Hochladen und Ersetzen einer Datei mit nicht erlaubter Endung steht dort jetzt derselbe Text wie im neuen Backend, in der Sprache des Benutzers. Die REST-API behält ihre englische Meldung.
  *Classic media manager: the message about file extensions that are not allowed is translated, with the words of the new backend.*
