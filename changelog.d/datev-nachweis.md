# DATEV: Nachweis der Übergabe

## CHANGELOG: Hinzugefügt
- **Nachweis der Übergabe beim DATEV-Export** (2027-01-01; neu `engine/Nuevo5/Components/Datev/Export*.php`, `engine/Nuevo5/Commands/DatevProtocolCommand.php`, `admin-app/src/features/datev/DatevExportDetailView.vue`, `DatevLogTable.vue`, Migrationen 3395 bis 3397; geändert `DatevRuns.php`, `DatevLock.php`, `DatevSettingsStore.php`, `DatevStatus.php`, `DocumentLog.php`, `engine/Shopware/Components/Document.php`, `DatevController.php`, `DatevExportCommand.php`, `DatevExportView.vue`): Jeder endgültige Export speichert seine Dateien mit Prüfsummen, den Abgleich mit dem Shop je Belegart, nicht übergebene Belege und fehlende Nummern. Dazu Übergabeprotokoll (PDF) und Liste der Belege (CSV), Protokoll der Downloads und der gescheiterten Exporte, Importbestätigung mit Abweichung, Summe der nicht gebuchten Beträge, Hinweis bei abweichendem Datum auf dem Beleg, „Jetzt prüfen“ und `nuevo5:datev:protocol`.
  *DATEV export: proof of the handover with checksums, comparison with the shop, PDF/CSV protocol, download log and confirmation of the import.*

## CHANGELOG: Geändert
- **DATEV-Export: endgültig exportiert statt festgeschrieben** (2027-01-01; Texte in `admin-app/src/features/datev/i18n.ts`, `i18nPrivileges.ts`, `DatevUnlockCommand.php`): Der Shop vermerkt Belege als übergeben, die Buchungen schreibt die Buchhaltung fest. Rechte und API-Namen bleiben gleich. Ein fertiger endgültiger Export lässt sich nicht mehr löschen (`DELETE /v1/datev/runs/{id}` antwortet mit `409`, `final_kept`).
  *DATEV export: clearer wording; finished final exports can no longer be deleted.*
- **Muster für die Verfahrensdokumentation** (2027-01-01; `docs/handbuch/verfahrensdokumentation-muster.md`): neu gefasst für den Onlineshop als Vorsystem der Buchhaltung, mit Systemgrenze und Zuständigkeiten.
  *Template for the procedural documentation rewritten for the shop as the system before the accounting.*

## CHANGELOG: Behoben
- **DATEV-Export: Lücken in den Belegnummern** (2027-01-01; `engine/Nuevo5/Components/Datev/ExportReconciliation.php`): Die Prüfung sieht jetzt auch Lücken vor der ersten Nummer des Zeitraums. Schon exportierte Belege und gemeinsame Nummernkreise gelten nicht mehr als Lücke.
  *DATEV export: more reliable check for missing document numbers.*
- **DATEV-Export: Debitoren nach dem Aufheben** (2027-01-01; `DatevLock.php`, `DatevRuns.php`): Der nächste Export liefert die Debitoren eines aufgehobenen Exports wieder mit.
  *DATEV export: debtors of a reversed export are delivered again.*

## FEATURELISTE: PDF und Belege
<!-- ersetzt: DATEV-Export: Rechnungen, Gutschriften und Stornorechnungen als EXTF-Buchungsstapel -->
| DATEV-Export: Rechnungen, Gutschriften und Stornorechnungen als EXTF-Buchungsstapel mit Debitoren im DATEV-Format und Belegpaket mit Beleglink, abschaltbar (Standard aus); Einstellungen mit Vorbelegung SKR 03/04 und Erklärung an jedem Feld, Vorschau, Probeexport und endgültiger Export als Hintergrundlauf, Belege danach als übergeben vermerkt, OSS-Lieferschwelle mit Warnung, vorbelegte OSS-Steuerregeln je EU-Land (Schalter „OSS anwenden“), Admin-API und Konsole | in Arbeit | Betreiber | 2026-12-20 | [DATEV-Export](docs/handbuch/datev-export.md) |
| DATEV-Export: Nachweis der Übergabe mit Prüfsummen, Abgleich mit dem Shop, Übergabeprotokoll (PDF/CSV), Protokoll der Downloads und Importbestätigung | umgesetzt | Betreiber | 2027-01-01 | [DATEV-Export](docs/handbuch/datev-export.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### DATEV-Export
<!-- ersetzt -->

- Was: nuevo5 ist das Vorsystem der Buchhaltung und übergibt Rechnungen, Gutschriften und Stornorechnungen eines Zeitraums als DATEV-Buchungsstapel (EXTF, Version 700, Kategorie 21), optional mit den Debitoren im DATEV-Format „Debitoren/Kreditoren“ und den Beleg-PDFs als Belegpaket mit Beleglink je Buchung. Import, Prüfung und Festschreibung der Buchungen geschehen in der Buchhaltung. Ausführlich: [`datev-export.md`](./datev-export.md). Stand 2027-01-01 (in Arbeit, Vorschau).
- Standardmäßig aus. Einschalten im neuen Backend unter „DATEV-Einstellungen“. Rechte: Ressource `datev` mit `read`, `settings`, `preview`, `export`, `finalize`, `unlock` (Migration 3190).
- Einstellungen: Berater- und Mandantennummer, Wirtschaftsjahr, Sachkontenlänge, Kontenrahmen SKR 03 oder SKR 04 mit Vorbelegung aus den DATEV-Kontenrahmen 2026 (alle Konten sind Vorschläge mit Quelle; Hinweis oben auf der Seite, mit der Steuerberatung abzustimmen), Debitoren (Sammeldebitor, je Land, je Kundengruppe oder je Kunde), Konten je Steuerfall für Erlöse, Versand, Rabatte und Gutschriften, Mehrzweck- und Einzweckgutscheine, Rundung. Gutschriften standardmäßig als Minderung des Erlöskontos, wahlweise eigene Konten. An jedem Feld ein Info-Symbol mit Erklärung.
- Ablauf: Vorschau (Summen je Konto und Steuersatz, Fehler, Hinweise, fehlende Belegnummern), Probeexport, endgültiger Export. Alle drei laufen in Schritten in der gemeinsamen Hintergrundverarbeitung (Cronjob „Nuevo5BackgroundRuns“ oder `nuevo5:runs:work`) mit Fortschritt, Abbrechen und Hinweis, wenn kein Ausführer arbeitet; auf der Konsole ohne Zeitlimit (`nuevo5:datev:export`).
- Endgültiger Export: vermerkt die Belege als übergeben, damit sie nicht doppelt hinausgehen; in einer Transaktion, nur ohne Fehler und nur für abgeschlossene Zeiträume. Aufheben nur mit Recht `unlock` und Grund im Protokoll. Feld 21 des Kopfs (Festschreibung in DATEV) bleibt 0. Ein fertiger endgültiger Export lässt sich nicht löschen.
- Nachweis (seit 2027-01-01): beim endgültigen Export auf „Nachweis“. Er zeigt Dateien mit Prüfsummen, den Abgleich mit dem Shop je Belegart, nicht übergebene Belege, fehlende Nummern, Hinweise, aufgehobene und erneute Exporte und wer was heruntergeladen hat. Übergabeprotokoll als PDF, alle Belege als CSV; der Stand der Übergabe ändert sich später nicht. „Jetzt prüfen“ vergleicht Exportdateien sowie Nummer, Datum und Betrag der Belege mit heute.
- Datum auf dem Beleg: Es lässt sich beim Erstellen wählen. Für Zeitraum und Buchung gilt der Tag der Erstellung; Vorschau und Export weisen auf Abweichungen hin.
- Importbestätigung: Trage im Nachweis ein, was die Buchhaltung nach dem Import meldet. Abweichungen zeigt der Shop.
- OSS-Lieferschwelle (§ 3c Abs. 4 UStG): Summe aus den Belegen für Vorjahr und laufendes Jahr, einstellbare Schwelle und Warnstufe, Option „OSS freiwillig angewendet“; Warnung auf Export- und Einstellungsseite, auf der Startseite und in `nuevo5:datev:status`. Die Anzeige ändert die Steuerberechnung nicht.
- OSS-Steuerregeln: für jedes EU-Land außer Deutschland mit dem Normalsatz vorbelegt (EU-Kommission, Stand 13.07.2026), zunächst ausgeschaltet. Schalter „OSS anwenden“ mit Rückfrage; Tabelle mit Abweichungen und „Übernehmen“; ermäßigte Sätze nur als Vorschlag („je Ware prüfen“); eigene Regeln bleiben unverändert. Konsole `nuevo5:datev:oss-rules`.
- Keine Steuerberatung: Konten und Steuerfälle mit der Steuerberatung abstimmen.
- E-Rechnungen (seit 2026-12-31): Mit den Beleg-PDFs kommen eigenständige XML-Dateien, z. B. XRechnungen, in `E-Rechnungen_<Zeitraum>.zip`. ZUGFeRD-PDFs enthalten die XML bereits; fehlt so ein PDF, kommt die gespeicherte XML mit. Fehlende PDFs und XML melden Vorschau und Export am Beleg. Noch nicht mit DATEV hochgeladen; die Übergabe klärst du mit der Steuerberatung.

### Verfahrensdokumentation
<!-- ersetzt -->

- Was: Muster für die Beschreibung, wie im Onlineshop als Vorsystem der Buchhaltung Belege entstehen, geschützt, korrigiert, übergeben und aufbewahrt werden: [`verfahrensdokumentation-muster.md`](./verfahrensdokumentation-muster.md). Es ist kein Handbuch für die gesamte Buchführung.
- So geht es: kopieren, Angaben in eckigen Klammern ausfüllen, Unpassendes streichen, von der Steuerberatung prüfen lassen.
- Wichtig: Das Muster hat noch keine Steuerberatung geprüft, und es erfüllt die GoBD nicht von selbst. Belege gehören zusätzlich in ein unveränderbares Archiv.
