# Textbausteine

Modul `snippets` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/snippets.md`](../admin-api/snippets.md).

Seiten: `/snippets` (Liste) und `/snippets/import`. Der Menüeintrag „Textbausteine“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden: Baum der Bereiche als Filter, Auswahl von Shop und Sprache, Suche, nur leere Texte, Bearbeiten in der Liste, gemeinsames Bearbeiten der Auswahl, Übersetzen in alle Sprachen, Anlegen, Umbenennen, Löschen einzeln, mehrfach und als Bereich, Import und Export.
- Neu: Die Suche nach dem sichtbaren Text steht vorn, Bereiche haben verständliche Namen. Namespace und Name erscheinen nach dem Einschalten von „Technische Namen“; der Browser merkt sich das, nicht das Benutzerkonto. Dazu Filter für nicht übersetzte und eigene Texte, Entfernen eines eigenen Textes, Warnung bei fehlenden Platzhaltern, HTML-Vorschau, Schutz gegen gleichzeitiges Bearbeiten.
- Vor dem Speichern übersetzt Smarty den Text zur Probe. Fehler stehen mit Zeile am Feld. Kennt der Editor ein Tag eines Plugins nicht, stört das nicht, wenn der gespeicherte Text es schon enthält. Zeichen, die die Tabelle (`utf8`) nicht speichern kann, werden abgelehnt.
- Nach jeder Änderung leert das Backend den Template-Cache und bei Texten für den Shop auch den HTTP-Cache. Im klassischen Modul war das ein eigener Schritt.
- Export als XLSX oder CSV in UTF-8. Der Export als SQL-Datei und die CSV-Datei in ISO-8859-15 entfallen; dafür gibt es das klassische Modul und XLSX.
- Gemeinsames Bearbeiten gilt für die Auswahl (bis 100 Texte), nicht für alle Treffer.

## Regeln beim Speichern

- Gespeicherte Texte bekommen `dirty = 1`. Der `DatabaseWriter` überschreibt sie bei Updates nicht.
- Ein leerer Text außerhalb des Haupttextes (Shop 1, Sprache 1) entfernt den Eintrag; dann gilt der Text aus der Rückfallkette. Der Haupttext darf leer sein.
- Lesen mit Sperre, Prüfung auf fremde Änderungen und Schreiben laufen in einer Transaktion. Gespeichert wird über `Shopware\Models\Snippet\Snippet`, Doctrine-Ereignisse von Plugins laufen weiter. Nur das Löschen eines Bereichs läuft wie bisher direkt über SQL.
- Gelöschte mitgelieferte Texte: Die Vorlage legt den Eintrag beim nächsten Übersetzen mit ihrem Vorgabetext neu an. Der ist in fast allen Storefront-Vorlagen leer, die Stelle im Shop bleibt also leer, bis ein Update oder `bin/console sw:snippets:to:db` den Text wieder schreibt. Die Rückfragen sagen das.
- Ein Text darf andere Textbausteine enthalten (`{s name=…}`), aber nicht sich selbst, auch nicht über Umwege: Der Kern ersetzt sie ohne Ende.

## Import

- Aufbau wie die Export-Datei: `namespace`, `name` und je Auswahl `value-<Sprache>-<Shop>`. Leere Zellen ändern nichts, Spalten ohne passenden Shop werden genannt und übergangen, Spalten `dirty-…` werden nicht gelesen: Geänderte Texte gelten immer als eigene.
- Die Vorschau unterscheidet neu, geändert, unverändert und abgelehnt (mit Grund). Gespeichert wird erst nach Bestätigung; ein Text, den jemand nach der Vorschau geändert hat, bleibt.
- Läufe liegen in `s_nuevo5_article_mass_edit_runs` und `_items` (Art `snippet_import`). Rund acht Sekunden arbeitet die Anfrage selbst, danach übernimmt die [Hintergrundverarbeitung](background-runs.md).
- Hält ein Lauf vor dem Ende an (Pause, Fehler, Übergabe an den Hintergrund, Löschen), leert er die Caches für die schon gespeicherten Texte.
- CSV: UTF-8, Windows-1252 oder ISO-8859-15 (Datei „CSV für Excel“ des klassischen Moduls). Texte über 32.767 Zeichen passen in keine Excel-Zelle; die abgeschnittene Zelle lehnt der Import ab, statt den Text zu kürzen.
- Es gibt keine Rücknahme. Wer sicher gehen will, exportiert vorher und liest diese Datei wieder ein.

## Prüfen von Hand

1. Nach einem Text der Startseite suchen, ändern und die Startseite neu laden.
2. In einen Text `{$name` ohne schließende Klammer eintragen: Die Meldung steht am Feld, gespeichert wird nichts.
3. Exportieren, eine Zelle ändern, importieren: Die Vorschau zeigt genau einen geänderten Text.
4. Einen Text ändern und danach die Texte neu einlesen (`bin/console sw:snippets:to:db`): Der eigene Text bleibt.
