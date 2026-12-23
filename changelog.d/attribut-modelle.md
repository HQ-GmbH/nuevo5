# Attribut-Modelle

## CHANGELOG: Behoben
- **Fehler 500 direkt nach dem Leeren des Caches** (2026-12-23; `engine/Shopware/Components/Model/Generator.php`): Mehrere erste Aufrufe zur gleichen Zeit konnten mit einer `MappingException` enden, weil die Attribut-Modelle erst zum Teil erzeugt waren. Das Modell, an dem der Shop den fertigen Stand erkennt, entsteht jetzt zuletzt, und jede neue Datei erscheint vollständig.
  *Simultaneous first requests after clearing the cache no longer fail while the attribute models are being generated.*
