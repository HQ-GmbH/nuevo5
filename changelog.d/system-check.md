# Systemprüfung: Listen und Bibliotheken

## CHANGELOG: Hinzugefügt
- **Systemprüfung: fehlende Bilder, nicht gefundene Seiten, Bibliotheken** (2026-12-22; neu `engine/Nuevo5/AdminApi/NotFound/`, `engine/Nuevo5/AdminApi/ImageCheck/`, `engine/Nuevo5/AdminApi/SystemInfo/LibraryList.php`, `SupportEnd.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/PluginFindings.php`, `engine/Nuevo5/AdminApi/Maintenance/ImageFilesTask.php`, `admin-app/src/features/not-found-pages/`, `admin-app/src/features/missing-images/`, `_sql/migrations/3218-not-found-pages-missing-images.php`; geändert `ArticleChecks.php`, `ServerChecks.php`, `PluginDependencies.php`, Systeminfo und Wartungsläufe): Listen der Varianten ohne Bild und der Bilder ohne Datei. Sammlung nicht gefundener Seiten ohne personenbezogene Daten mit Weiterleitung, ab Werk aus. Bibliotheken mit Version und Lizenz, Hinweise auf das Ende der Sicherheitsupdates von PHP und Datenbank, Prüfung der Plugins. Alles ohne externe Abfragen.
  *System check: lists of missing pictures and of pages not found with redirects, libraries with licences, end of support, plugin check.*

## FEATURELISTE: Backend
| Systemprüfung: Listen der Varianten ohne Bild und der Bilder ohne Datei, nicht gefundene Seiten (404) mit Weiterleitung | umgesetzt | Betreiber | 2026-12-22 | [Nicht gefundene Seiten](docs/handbuch/STICHPUNKTE.md#nicht-gefundene-seiten) |
| Systeminfo: verwendete Bibliotheken mit Version und Lizenz, Ende der Sicherheitsupdates von PHP und Datenbank | umgesetzt | Betreiber | 2026-12-22 | [Bibliotheken](docs/handbuch/STICHPUNKTE.md#bibliotheken-und-sicherheitsupdates) |

## HANDBUCH: Betreiberinnen und Betreiber
### Fehlende Bilder
- Was: Varianten ohne eigenes Bild und Bilder, deren Datei verschwunden ist, mit Verweis zum Artikel und Export. Wo: „Systemprüfung“ > „Shopdaten“ > „Fehlende Bilder“ oder Strg+K „Fehlende Bilder“.
- Varianten: Der Filter „Andere Varianten haben ein Bild“ zeigt, was wahrscheinlich vergessen wurde.
- Dateien: „Suche starten“ sieht im Hintergrund nach und ändert nichts. Danach Bilder beim Artikel neu hochladen und erneut suchen.
- Rechte: Ressource `article`: `read`; Suche starten: `performance`: `update`.

### Nicht gefundene Seiten
- Was: Adressen, die Besucher vergeblich aufgerufen haben, mit Anzahl und Herkunft. Wo: „Systemprüfung“ > „Shopdaten“ > „Nicht gefundene Seiten“ oder „Einstellungen“ > „Alle Einstellungen“.
- Ab Werk aus. Einschalten unter „Einstellungen“, dort auch die Frist zum Löschen (30 Tage).
- „Weiterleiten“ schickt Besucher und Suchmaschinen dauerhaft zu Artikel, Kategorie, Hersteller oder Shopseite.
- Datenschutz: keine IP-Adressen; E-Mail-Adressen, Suchbegriffe und Schlüssel werden entfernt. Namen mitten in einer Adresse erkennt der Shop nicht, solche Einträge löschen.
- Die Zahlen sind Mindestwerte.
- Rechte: Ressource `systeminfo`: `read`, `update`.

### Bibliotheken und Sicherheitsupdates
- Was: Programme anderer Projekte im Shop mit Version und Lizenz, dazu das Ende der Sicherheitsupdates für PHP und Datenbank. Wo: „Systeminfo“ > „Bibliotheken“.
- Die Termine gehören zur Shopversion und nennen ihren Stand. Hoster liefern manchmal länger Updates: nachfragen.
- Rechte: Ressource `systeminfo`: `read`.
