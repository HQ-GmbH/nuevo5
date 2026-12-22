# Inhaltstypen: Verwaltung

## CHANGELOG: Hinzugefügt
- **Inhaltstypen im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/ContentType/`, `engine/Nuevo5/AdminApi/Schema/SchemaChange.php`, `engine/Nuevo5/AdminApi/Controller/ContentTypeController.php`, `admin-app/src/features/content-types/`, `docs/admin-api/content-types.md`, `docs/backend/content-types.md`; geändert `engine/Nuevo5/AdminApi/FreeText/FieldSchema.php`, `engine/Nuevo5/AdminApi/Cache/SeoUrls.php`, `engine/Shopware/Components/DependencyInjection/admin-api/content-types.xml`): Inhaltstypen anlegen, ändern und löschen, mit Erklärungen zu jeder Art von Feld, Vorschau des Formulars und der Adresse, Auswahl des Menüsymbols. Jede Änderung an den Feldern zeigt vorher, welche Spalten und wie viele Werte betroffen sind; gehen Werte verloren, sind der Name des Typs und das Passwort nötig. Eine unterbrochene Änderung lässt sich auf der Seite reparieren. Typen aus Plugins sind nur lesbar.
  *New backend: management of content types (preview), with a preview of every change of the table, confirmation with password before values get lost, and repair of an interrupted change.*

## CHANGELOG: Behoben
- **Inhaltstypen mit kurzem Text, Auswahlliste oder Verweis ließen sich nicht anlegen** (2026-12-22; `engine/Shopware/Bundle/ContentTypeBundle/Services/SynchronizerService.php`): Seit DBAL 4 fehlte der Spalte die Länge, das Speichern brach ab, auch bei Typen aus Plugins. Sie ist wieder 255.
  *Content types with short text, choice or link fields could not be created since DBAL 4 because the column had no length.*
- **Inhaltstypen löschen** (2026-12-22; `engine/Shopware/Bundle/ContentTypeBundle/Services/ContentTypeCleanupService.php`): Die SEO-Adresse der Übersicht wird mit entfernt; ein `_` im Namen trifft keine Adressen anderer Typen mehr.
  *Deleting a content type also removes the SEO URL of its overview and no longer those of types with a similar name.*
- **Inhaltstypen aus Plugins am Server geschützt** (2026-12-22; `engine/Shopware/Bundle/ContentTypeBundle/Controller/Backend/ContentTypeManager.php`): Das klassische Backend sperrte Ändern und Löschen nur in der Oberfläche.
  *The classic backend now refuses to change or delete content types of plugins on the server, too.*

## FEATURELISTE: Backend
| Inhaltstypen im neuen Backend (Vorschau): anlegen, ändern, löschen, mit Vorschau der Folgen und Reparatur | in Arbeit | Betreiber | 2026-12-22 | [Inhaltstypen](docs/handbuch/STICHPUNKTE.md#inhaltstypen-neues-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Inhaltstypen im neuen Backend (Vorschau)
<a id="inhaltstypen-neues-backend"></a>
- Wozu: eigene Inhalte mit eigenen Feldern, z. B. FAQ, Rezepte, Filialen. Wo: Einstellungen > Inhaltstypen. Die Einträge pflegst du über den Menüpunkt des Typs, vorerst im klassischen Backend.
- Anlegen: Name, Menüpunkt mit Symbol, dann die Felder. Rechts zeigt die Seite, wie das Formular aussieht. Der technische Name steht nach dem Anlegen fest.
- Im Shop zeigen: braucht je ein Feld für Titel, Text und Bild. Die Seite zeigt eine Beispieladresse und warnt, wenn alle Einträge dieselbe bekämen. Ändert sich die Vorlage, bekommen vorhandene Einträge ihre neue Adresse mit dem nächsten SEO-Index.
- Rechte: Benutzer ohne Administratorrechte sehen den neuen Menüpunkt erst, wenn ihre Rolle das Recht dafür hat.
- Felder ändern: Vor dem Speichern steht, welche Spalten sich ändern und wie viele Werte verloren gehen. Dann sind Name des Typs und Passwort nötig; vorher die Datenbank sichern.
- Löschen entfernt auch alle Einträge, Übersetzungen, Rechte und Adressen. Gesperrt, solange ein anderer Inhaltstyp darauf verweist.
- Meldung „Die Tabelle passt nicht zum Inhaltstyp“: „Reparieren“ gleicht sie an und fragt, bevor Werte verloren gehen.
- Meldung, dass der Cache nicht geleert wurde: erst Cache leeren, dann Plugins installieren.
- Zwei Inhaltstypen dürfen nicht gegenseitig aufeinander verweisen, weil der Shop beim Laden sonst kein Ende findet.
- Menüsymbole eigener CSS-Klassen bleiben erhalten; das neue Backend zeigt dafür ein allgemeines Symbol.
