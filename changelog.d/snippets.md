# Textbausteine

## CHANGELOG: Hinzugefügt
- **Textbausteine im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Snippet/` (`SnippetCaches`, `SnippetImportRuns`, `SnippetList`, `SnippetSets`, `SnippetTable`, `SnippetTextCheck`, `SnippetWriter`), `engine/Nuevo5/AdminApi/Controller/SnippetController.php`, `SnippetImportController.php`, `admin-app/src/features/snippets/`, `docs/backend/snippets.md`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/snippets.xml`): Suche nach dem im Shop sichtbaren Text, Bearbeiten in der Liste, in allen Sprachen oder für eine Auswahl, Bereiche mit verständlichen Namen, Import mit Vorschau und Export als XLSX oder CSV. Vor dem Speichern prüft Smarty jeden Text, danach leert das Backend die nötigen Caches. Eigene Texte bleiben bei Updates erhalten. Das klassische Modul bleibt nutzbar.
  *New backend: text snippets with search for the visible text, editing in the list, in all languages or for a selection, import with preview and export; every text is checked by Smarty before it is saved.*

## FEATURELISTE: Backend
| Textbausteine im neuen Backend: Suche nach dem sichtbaren Text, Bearbeiten in der Liste und in allen Sprachen, Prüfung vor dem Speichern, Import mit Vorschau, Export als XLSX oder CSV | in Arbeit | Betreiber, Entwicklung | 2026-12-22 | [Textbausteine](docs/handbuch/STICHPUNKTE.md#textbausteine-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Textbausteine im neuen Backend
- Was: Alle Texte des Shops ändern und übersetzen, zum Beispiel auf Schaltflächen, in Hinweisen und auf Belegen.
- Wo: Menü „Textbausteine“ unter „Einstellungen“; das klassische Modul erreichst du über den Link oben auf der Seite.
- Finden: Shop und Sprache wählen, dann den Text eingeben, den du im Shop siehst. Links lässt sich ein Bereich wählen, zum Beispiel „Warenkorb und Kasse“.
- Ändern: Text anklicken, ändern, speichern. Der Shop zeigt ihn sofort. Platzhalter in geschweiften Klammern müssen bleiben, sie stehen für Namen oder Zahlen.
- Übersetzen: Symbol „Text in allen Sprachen“. Ein leeres Feld bedeutet, dass der Shop den Text darunter zeigt. Was noch fehlt, zeigt „Nur nicht übersetzte“.
- Updates: Eigene Texte bleiben erhalten. „Eigenen Text entfernen“ holt bei Übersetzungen den Standardtext zurück.
- Löschen: Nur für eigene Textbausteine und Reste entfernter Plugins sinnvoll. Löschst du einen mitgelieferten Text, bleibt seine Stelle im Shop meist leer, bis das nächste Update ihn wieder einspielt.
- Mit einer Datei arbeiten: „Zum Übersetzen exportieren“, in Excel bearbeiten, „Importieren“. Vor dem Speichern zeigt eine Vorschau, was neu, geändert, unverändert oder abgelehnt ist. Exportiere vorher, denn ein Import lässt sich nicht zurücknehmen. Große Dateien brauchen den Cronjob der Hintergrundverarbeitung.
- Rechte: `snippet` mit `read`, `create`, `update` und `delete`; der Import braucht `create` und `update`.

## HANDBUCH: Entwicklung und Betrieb
### Textbausteine: Admin-API und Import
- Endpunkte unter `/v1/snippets`, siehe `docs/admin-api/snippets.md`; Regeln beim Speichern: `docs/backend/snippets.md`.
- „Technische Namen“ in der Liste zeigt Namespace und Name und erlaubt Umbenennen und Löschen ganzer Bereiche, zum Beispiel nach dem Entfernen eines Plugins.
- Importe laufen als Art `snippet_import` der Hintergrundverarbeitung und nutzen deren vorhandene Tabellen, keine Migration nötig.
