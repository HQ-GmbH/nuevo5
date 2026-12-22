# Fehlende Bilder

Modul `missing-images` des neuen Backends. Endpunkte: [`../admin-api/missing-images.md`](../admin-api/missing-images.md). Seite: `/missing-images`, erreichbar über die Systemprüfung, Reiter „Shopdaten“. Das klassische Backend hat dafür nichts.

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
| Liste der Varianten, auch gefiltert oder mit Suche | 3,5 bis 3,9 |
| dieselbe Liste, nach Artikel sortiert | 4,1 |
| Bilder ohne Datei | 0,6 |
| Prüfung `article-variant-image` | 1,7 |

Davon entfällt knapp die Hälfte auf das Zählen aller Treffer.
