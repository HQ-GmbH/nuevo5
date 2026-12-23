# Kleinigkeiten im neuen Backend

## CHANGELOG: Hinzugefügt
- **Widerrufe als bearbeitet markieren** (2026-12-23; neu `_sql/migrations/3225-withdrawal-processed.php`; geändert `engine/Nuevo5/Components/Withdrawal/WithdrawalService.php`, `engine/Nuevo5/AdminApi/Controller/OrderWithdrawalController.php`, `OrderController.php`, `engine/Nuevo5/AdminApi/Dashboard/Task/WithdrawalsTask.php`, `admin-app/src/features/orders/`): Schaltfläche an jedem Widerruf auf der Bestellseite, `PUT /v1/orders/{id}/withdrawals/{withdrawalId}`, Filter „Widerruf: offen“ und „bearbeitet“ in der Bestellliste (`openWithdrawal`, `processedWithdrawal`).
  *Withdrawals can be marked as processed; the order list filters open and processed ones.*

## CHANGELOG: Geändert
- **Offene Widerrufe auf der Startseite** (2026-12-23; `engine/Nuevo5/AdminApi/Dashboard/Task/WithdrawalsTask.php`, `OrderController.php`): Als bearbeitet markierte Widerrufe zählen nicht mehr mit, ebenso im Filter `openWithdrawal`. Nach dem Update ist noch kein Widerruf markiert, die Zahl bleibt also zunächst gleich.
  *Processed withdrawals no longer count as open.*
- **Frage nach ungespeicherten Änderungen für die ganze Artikelseite** (2026-12-23; neu `admin-app/src/composables/useDirtyParts.ts`; geändert `useUnsavedChanges.ts`, `admin-app/src/features/articles/`): auch für Kategorien, Bilder, Eigenschaften, Cross-Selling, Blogartikel, rechtliche Angaben, Übersetzungen, Downloads und Varianten. Gefragt wird beim Verlassen, beim Neuladen nach einem Konflikt, beim Blättern, Sortieren und Suchen in den Varianten, vor Aktionen, die Varianten neu laden (Hauptvariante, Löschen, Erzeugen, Mehrfachbearbeitung), und beim Wechsel des Downloads.
  *The article page asks before it drops unsaved input of any card.*
- **Nur lesbare Schalter, Kästchen und Auswahlpunkte** (2026-12-23; `admin-app/src/styles/backend.css`, neu `admin-app/src/readonlyControls.ts`): grau und ohne Reaktion auf die Maus, damit sie nicht bedienbar aussehen. Screenreader melden sie als schreibgeschützt.
  *Read-only switches, checkboxes and radio buttons look read-only.*
- **Anrede „du“** (2026-12-23; `admin-app/src/features/*/i18n.ts`, `admin-app/src/i18n/`, `engine/Nuevo5/AdminApi/Performance/PerformanceFields.php`, `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`, `engine/Nuevo5/AdminApi/SearchSettings/SearchFormTexts.php`): Aufforderungen wie „Bitte prüfe die markierten Felder.“ statt „Bitte … prüfen.“
  *German prompts address the user directly.*

## CHANGELOG: Behoben
- **Namen der Themes** (2026-12-23; neu `engine/Nuevo5/AdminApi/Theme/ThemeNames.php`; geändert `ShopReader.php`, `ShopController.php`, `ShopThemeConfigController.php`, `ThemeCatalog.php`, `PluginManagementController.php`, `PluginRecords.php`): Shops, Theme-Manager und Plugins zeigen den übersetzten Namen, sonst den Ordner, nie mehr `__theme_name__`.
  *Themes are shown with their translated name, never with the placeholder.*
- **Datumsangaben** (2026-12-23; `admin-app/src/features/datev/DatevExportView.vue`, `admin-app/src/features/articles/`, `admin-app/src/features/settings/`): DATEV-Export, Dateiauswahl, Massenbearbeitung und Einstellungen zeigen Tage in der Schreibweise der Oberfläche.
  *Dates follow the language of the backend.*
- **Einstellungsformulare** (2026-12-23; `admin-app/src/components/ConfigForm.vue`): Die Beschriftung des ersten Feldes einer Gruppe klebt nicht mehr an der Überschrift.
  *Space between the heading of a group and its first field.*
- **Name des Shops in „SEO und Vorschau“ und „Übersetzungen“ des Artikels** (2026-12-23; `ArticleSeoTab.vue`, `ArticleTranslationsTab.vue`, `useShops.ts`): dieselbe Bezeichnung wie in den übrigen Auswahlen.
  *The article page names shops as the rest of the backend does.*

## FEATURELISTE: Backend
| Widerrufe als bearbeitet markieren und danach filtern (neues Backend, Vorschau) | in Arbeit | Betreiber | 2026-12-23 | [Widerrufsfunktion](docs/handbuch/STICHPUNKTE.md#widerrufsfunktion) |

## HANDBUCH: Betreiberinnen und Betreiber
### Widerrufsfunktion
- Bearbeitungsstand (seit 2026-12-23): Auf der Bestellseite markierst du jeden Widerruf mit „Als bearbeitet markieren“; Zeitpunkt und Name stehen daneben, „Wieder öffnen“ nimmt es zurück. Nötig ist das Recht, Bestellungen zu ändern. Bestell- und Zahlungsstatus, Erstattung und E-Mails bleiben davon unberührt.
- Bestellliste: Filter „Widerruf“ mit „offen“ und „bearbeitet“. Als bearbeitet gelten auch Widerrufe stornierter oder gutgeschriebener Bestellungen. Hat eine Bestellung mehrere Widerrufe, ist sie offen, bis alle bearbeitet sind. Die Aufgabe auf der Startseite zählt genauso.
