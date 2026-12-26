# Admin-API: Prüfbericht zum Umstieg

Modul `migration-report` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar mit allen Feldern: [`openapi/migration-report.yaml`](./openapi/migration-report.yaml). Regeln: [`../backend/migration-report.md`](../backend/migration-report.md).

## `GET /v1/migration-report` – Bericht

Angemeldet, Recht `config` / `read`. Ändert nichts.

- `migration`: Version und Beginn des Umstiegs; `null` ohne Umstiegs-Assistenten oder nach dem Löschen der Sicherung. Dann sind `figures`, `coreFiles` und `notes` leer.
- `findings[]`: `code`, `severity` (`problem` oder `hint`), `names`. `no_article`, `no_shipping`, `no_payment`, `payment_without_plugin` verhindern Bestellungen, `payment_unclear` nennt aktive Zahlungsarten ohne Plugin-Zuordnung, solange ein Plugin abgeschaltet ist, `active_plugins` nennt eingeschaltete Plugins, `leftover_assistant`, `leftover_package`, `leftover_backup` sind liegengebliebene Dateien.
- `orders`: Bestellungen seit dem Umstieg.
- `figures[]`: Kennzahl vor dem Umstieg und jetzt, `result` ist `same`, `more` (von nuevo5 ergänzt), `different` oder `unknown`.
- `plugins[]`: beim Umstieg abgeschaltete Plugins mit Ergebnis der Prüfung, Lizenz, Gründen und heutigem Zustand; ohne Assistenten die installierten, nicht aktiven Plugins.
- `coreFiles[]`: geänderte und zusätzliche Kerndateien des alten Shops, höchstens 200.
- `notes[]` und `reasons[]` stammen aus dem Assistenten und sind deutsch.

## `POST /v1/migration-report/shops/check` – Startseiten aufrufen

Angemeldet, Recht `config` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Der Server ruft die Startseiten der aktiven Shops auf, höchstens 20 und höchstens 45 Sekunden lang. `problem` ist `null` oder ein Grund wie bei den [Wartungsläufen](./maintenance-runs.md), dazu `not_checked`. `theme` sagt, ob das Theme kompiliert ist; bei Sprachshops `null`.
