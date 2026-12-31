# Fehlende Bilder

Modul `missing-images` des neuen Backends. Endpunkte: [`../admin-api/missing-images.md`](../admin-api/missing-images.md). Seite: `/missing-images`, im Menü unter „Artikel“ für Rollen mit dem Recht `article` `read`, auch erreichbar über die Systemprüfung, Reiter „Shopdaten“. Das klassische Backend hat dafür nichts.

## Varianten ohne eigenes Bild

Aktive Varianten von aktiven Artikeln mit Konfigurator, denen kein vorhandenes Bild zugeordnet ist. Maßgeblich sind die Zeilen in `s_articles_img` mit `article_detail_id`, wie der Shop sie liest. Viele Shops zeigen absichtlich für alle Größen dasselbe Bild. Deshalb zählt die Prüfung `article-variant-image` der Systemprüfung nur Varianten, bei denen andere desselben Artikels ein eigenes Bild haben, und nur als Hinweis.

## Bilder ohne Datei

- Das Medium wurde gelöscht: steht immer in der Liste, ohne Suche.
- Die Datei fehlt: findet der Wartungslauf `image-files` (`Nuevo5\AdminApi\Maintenance\ImageFilesTask`). Er fragt den Medienspeicher nach dem Original jedes Bildes, das zu einem Artikel gehört, in Schritten von höchstens 500 Bildern oder 5 Sekunden, und merkt sich fehlende in `s_nuevo5_missing_media` (Migration 3218). Er ändert keine Bilder. Vorschaubilder prüft er nicht.

Der Lauf startet nur von Hand, weil er bei Speicher im Netz sehr viele Anfragen stellt. Die Prüfung `article-image-file` weist darauf hin, wenn er noch nie lief.

Dass Varianten zu einem gelöschten Bild gehören, erkennt die Liste der Varianten; fehlt nur die Datei, gilt die Variante dort als versorgt.

## Große Bestände

Gemessen auf MariaDB 10.11 mit 100.000 Artikeln, 300.000 Varianten und 250.000 Treffern:

| Aufruf | Sekunden |
|---|---|
| Liste der Varianten, auch gefiltert (je Seite 0,1, der Rest zählt die Treffer) | 1,7 bis 1,8 |
| dieselbe Liste mit Suche oder nach Artikel sortiert | 3,6 |
| Bilder ohne Datei | 0,6 |
| Prüfung `article-variant-image` | 1,8 |

Zwei Vorgaben an die Datenbank sind dafür nötig und dürfen nicht entfallen:

- `STRAIGHT_JOIN` in den Bedingungen von `MissingImages`: Sie beginnen beim Index der Variante oder des Artikels. Sonst kann die Datenbank bei veralteten Statistiken für jede Variante mit allen Medien beginnen, das dauert Minuten.
- `STRAIGHT_JOIN` in der Liste, solange sie nach Varianten geordnet ist und niemand sucht: Die Datenbank hört nach einer Seite auf, statt für jede Seite alles neu zu sortieren. Das macht vor allem den Export schnell.
