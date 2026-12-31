# Admin-API: Hintergrundverarbeitung der Läufe

Modul `background-runs` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/background-runs.yaml`](./openapi/background-runs.yaml).

Massenbearbeitung, Import und Export laufen seit dem 20.12.2026 im Hintergrund, unabhängig vom Browser: Der Cronjob `Nuevo5BackgroundRuns` (jede Minute, Arbeitszeit je Aufruf Grundeinstellung `nuevo5BackgroundRunsCronSeconds`, Formular „Hintergrundverarbeitung“, Standard 45 Sekunden) oder der Worker `bin/console nuevo5:runs:work` (für Supervisor oder systemd; `--time`, `--max-runtime`, `--memory-limit`, `--sleep`, `--once`) setzen jeden Lauf mit `background` `true` in Schritten fort, reihum, immer nur ein Worker zugleich (Sperre). Ein Lauf, den der Worker nicht fortsetzen kann (z. B. `409` mit `operations_invalid`, unerwarteter Fehler `error`, kein Fortschritt `stalled`, PHP mehrmals hintereinander beendet `aborted`), wird angehalten; der Grund steht in `backgroundError`. Die Schritt-Endpunkte bleiben für Skripte; ein Lauf, an dem der Worker gerade arbeitet, antwortet dort `409` mit `busy`.

## `GET /v1/background-runs/status` – Stand der Hintergrundverarbeitung

Angemeldet. `lastStartedAt`, `lastFinishedAt` und `via` (`cron` oder `console`) des Workers, der zuletzt gearbeitet hat, `pending` (Läufe mit Arbeit im Hintergrund) und `stale` (`true`, wenn Läufe warten und seit `staleSeconds` kein Worker gearbeitet hat; das neue Backend zeigt dann einen Hinweis, den Cronjob einzurichten).

Weitere Arten von Läufen (z. B. ein Export der Belege) melden sich über das Interface `Nuevo5\AdminApi\Runs\BackgroundRunHandler` (Dienst mit dem Tag `nuevo5.background_run_handler`, eigener Wert der Spalte `type` in `s_nuevo5_article_mass_edit_runs`); Einzelheiten in [`docs/backend/background-runs.md`](../backend/background-runs.md).

## `GET /v1/background-runs/{type}/{id}` – Fortschritt eines Laufs

Angemeldet; das Recht hängt von der Art ab: `mass_edit` `articlelist` / `read`, `import` `articlelist` / `import`, `export` `articlelist` / `export`, `datev` `datev` / `read`. Einheitlich für alle Arten: `type`, `id`, `status` (Status des Moduls), `done`, `total` (`null`, solange der Umfang nicht feststeht), `background`, `backgroundError`, `finished` (es wird nicht mehr gearbeitet, auch wenn ein Import nach dem Testlauf auf eine Entscheidung wartet), `result` (vom Modul, ohne Personendaten, oder `null`), `startedAt` und `finishedAt`. `404` bei unbekannter Art, unbekanntem Lauf und Arten ohne diese Auskunft. Den Fortschritt von `emotion_import` und `plugin_migration` sieht nur, wer den Lauf gestartet hat (derselbe Benutzer oder Zugriffsschlüssel); für alle anderen ist er `404`.
