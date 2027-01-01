# Admin-API: DATEV-Export

Modul `datev` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/datev.yaml`](./openapi/datev.yaml).

Export von Rechnungen, Gutschriften und Stornorechnungen als EXTF-Buchungsstapel; fachlich im Handbuch `docs/handbuch/datev-export.md`. Ressource `datev` mit den Rechten `read`, `settings`, `preview`, `export`, `finalize` und `unlock`. Für die Konsole gibt es `nuevo5:datev:export`, `nuevo5:datev:settings`, `nuevo5:datev:status`, `nuevo5:datev:unlock` und `nuevo5:datev:cleanup`.

## `GET /v1/datev/settings` – Einstellungen

Angemeldet, Recht `datev` / `read`. Liefert `settings`, die Vorbelegung beider Kontenrahmen (`defaults.SKR03`, `defaults.SKR04`; je Kontenplatz `account`, `taxKey`, `label`, `source`, `verify`, `note`), `missingSettings` und `missingAccounts`.

## `PUT /v1/datev/settings` – Einstellungen speichern

Mit `X-CSRF-Token`, Recht `datev` / `settings`. Fehlende Felder behalten ihren Wert. `applyChartDefaults: true` füllt leere Konten mit der Vorbelegung des Kontenrahmens, `replaceAccounts: true` ersetzt alle Konten. Fehler als `422` je Feld. Jede Änderung wird mit den geänderten Feldnamen protokolliert.

## `GET /v1/datev/status` – Stand

Angemeldet, Recht `datev` / `read`. Fehlende Angaben und Konten, OSS-Schwelle, offene Läufe und letzter endgültiger Export. Die Startseite zeigt daraus den OSS-Hinweis.

## `GET /v1/datev/oss` – Lieferschwelle für Fernverkäufe (§ 3c Abs. 4 UStG)

Angemeldet, Recht `datev` / `read`. Summen netto in Euro für das Vorjahr und das laufende Jahr aus den Belegen, `status` (`ok`, `warning`, `reached`, `previousYear`, `voluntary`), Prozent, Länder und Länder ohne Steuerregel im Shop. Ändert nichts an der Steuerberechnung.

## `GET /v1/datev/oss/rules` – Steuerregeln je EU-Land mit den mitgelieferten Sätzen vergleichen

Angemeldet, Recht `datev` / `read`. Je EU-Land (außer dem Land des Verkäufers) und Steuergruppe mit dem Regelsatz (`standard`) oder einem ermäßigten Satz (`reduced`) des Verkäuferlandes: mitgelieferter Satz (Quelle und Stand in `source`/`sourceDate`), Regeln des Shops je Kundengruppe (`prefilled`: als Vorschlag angelegt, sonst eigene Regel) und `status` (`ok`, `missing`, `incomplete`, `different`). Für ermäßigte Gruppen nur Vorschläge. `applied` ist `true`, solange alle vorbelegten Regeln aktiv sind („OSS anwenden“).

## `POST /v1/datev/oss/rules/apply` – Mitgelieferten Satz als Steuerregel übernehmen

Mit `X-CSRF-Token`, Recht `datev` / `settings`. Entweder `country`, `taxGroupId` und `rate` (ein mitgelieferter Satz des Landes; für die Regelsatz-Gruppe der Normalsatz) oder `allStandard: true` (Normalsatz für alle Länder). Legt vorbelegte Regeln für Kundengruppen ohne Regel an (aktiv nur, solange OSS angewendet wird) und ändert vorbelegte Regeln mit anderem Satz. Eigene Regeln bleiben immer unverändert. Antwort mit `result` (`created`, `updated`, `own`) und der neuen Übersicht.

## `PUT /v1/datev/oss/rules/applied` – OSS anwenden

Mit `X-CSRF-Token`, Recht `datev` / `settings`. `applied: true` legt fehlende vorbelegte Regeln der Regelsatz-Gruppe an und schaltet alle vorbelegten Regeln ein; `false` schaltet sie aus. Eigene Regeln bleiben unverändert. Ändert die Steuerberechnung des Shops für Bestellungen in andere EU-Länder.

## `GET /v1/datev/exports` – Protokoll der endgültigen Exporte

Angemeldet, Recht `datev` / `read`. Zeitraum, Benutzer, Anzahl Belege und Buchungen, Dateiname, SHA-256, als übergeben vermerkte Belege (`lockedDocuments`) und gegebenenfalls Aufhebung.

## `POST /v1/datev/exports/{id}/unlock` – endgültigen Export aufheben

Mit `X-CSRF-Token`, Recht `datev` / `unlock`. Pflichtfeld `reason`. Die Belege gehen mit dem nächsten Export erneut hinaus; ändern oder löschen lassen sie sich weiterhin nicht. Die Steuerberatung muss Bescheid wissen. `409` mit `unlock`, wenn der Export unbekannt oder schon aufgehoben ist.

## `GET /v1/datev/exports/{id}` – Nachweis eines endgültigen Exports

Angemeldet, Recht `datev` / `read`. `evidence` ist der mit dem Export gespeicherte Stand: Einstellungen, Dateien mit Größe und SHA-256, Abgleich je Belegart und Währung (`comparison`), Salden, Nummernkreise mit Lücken, Zähler der Hinweise und fehlenden Dateien. `evidenceIntact` sagt, ob er zu seiner Prüfsumme passt. Dazu `previousExports` und `laterExports` mit denselben Belegen, `uncertainExports` (Exporte, bei denen das nicht feststellbar ist, weil eine Liste der Belege fehlt), `log` mit `logTotal` (alle Einträge, aber höchstens die neuesten 200 Downloads) und `confirmations`. Bei Exporten von vor dem Nachweis ist `evidence` `null`, und `missing` nennt, was nicht bekannt ist (`documents`, `files`, `checksums`, `comparison`, `downloads`).

## `GET /v1/datev/exports/{id}/check` – Export mit dem heutigen Stand vergleichen

Angemeldet, Recht `datev` / `read`. `ok` und `findings` mit `code` und `name`: `no_evidence`, `evidence_changed`, `run_missing`, `list_changed`, `file_changed`, `file_missing`, `document_missing`, `document_changed`, `document_new`. Höchstens 50 Funde, `more` zählt die übrigen.

## `GET /v1/datev/exports/{id}/protocol` – Übergabeprotokoll herunterladen

Angemeldet, Recht `datev` / `export`. `format=pdf` (Standard) mit `lang=de` oder `en`, oder `format=csv` mit allen Belegen (immer deutsch). `404` bei der CSV, wenn die Liste der Belege eines älteren Exports gelöscht ist. Der Abruf steht im Protokoll.

## `POST /v1/datev/exports/{id}/confirmations` – Import bestätigen

Mit `X-CSRF-Token`, Recht `datev` / `export`. Pflicht sind `confirmedOn` (ab dem Tag des Exports bis heute), `confirmedBy` und mindestens `count` oder `sumCents`. `countKind` ist `documents` (Standard) oder `bookings`, `sumKind` `balance` (Standard), `debit` oder `credit`, `note` frei. Antwort `201` mit dem Nachweis; die Abweichungen stehen in `confirmations` (`countDifference`, `sumDifferenceCents`: gemeldet minus übergeben). Einträge lassen sich nicht ändern.

## `GET /v1/datev/log` – Protokoll

Angemeldet, Recht `datev` / `read`. `page`, `limit` (1–200). Neueste zuerst; `action` ist `settings`, `finalize`, `failed`, `cancelled`, `unlock`, `download` oder `confirmation`. `details` ist der Text auf Deutsch, `message` derselbe Inhalt als Code und Werte für andere Sprachen (`null` bei älteren Einträgen).

## `GET /v1/datev/runs` – Läufe

Angemeldet, Recht `datev` / `read`. Die letzten Läufe, neueste zuerst.

## `POST /v1/datev/runs` – Lauf anlegen

Mit `X-CSRF-Token`. `kind` ist `preview` (Recht `preview`), `trial` (Probeexport, Recht `export`) oder `final` (endgültiger Export, Recht `finalize`); dazu `from`, `to` und optional `pdfs` (Belegpaket und eigenständige E-Rechnungen; in der Vorschau nur die Prüfung, ob die Dateien da sind), `debtors` und `background`. Der Lauf legt seine Belege fest. Mit `background` (Standard `true`) setzt ihn der gemeinsame Hintergrund-Ausführer fort (Cronjob `Nuevo5BackgroundRuns`, Konsole `nuevo5:runs:work`); `GET …/runs/{id}` zeigt den Fortschritt, `GET /v1/background-runs/status`, ob ein Ausführer arbeitet. Mit `false` ruft das Skript `POST …/step` auf, bis `status` nicht mehr `open` ist. `409` mit `inactive`, `period`, `fiscal_year`, `settings_incomplete`, `period_open` (endgültig nur für abgeschlossene Zeiträume), `final_open`, `busy` oder `no_documents`.

## `GET /v1/datev/runs/{id}` – Lauf

Angemeldet, Recht `datev` / `read`. Fortschritt (`total`, `processed`), Summen je Konto, BU-Schlüssel, Steuerfall und Satz (`summary.accounts`), Positionen mit Betrag 0,00 (`summary.zeroPositions` mit `count` und den ersten 50 in `list`), Zähler je Zustand, eigenständige und fehlende E-Rechnungen (`summary.eInvoices` mit `files` und `missing`), Dateien und Meldung.

## `POST /v1/datev/runs/{id}/step` – nächsten Schritt ausführen

Mit `X-CSRF-Token`, Recht der Art des Laufs. `limit` 1–500 (Standard 100). Stattdessen `{"background": true}` übergibt den Lauf (wieder) dem Ausführer, `false` nimmt ihn heraus; dann ohne Schritt. Nach dem letzten Schritt vermerkt ein endgültiger Export seine Belege in einer Transaktion als übergeben und speichert den Nachweis, aber nur, wenn kein Beleg einen Fehler hat und keiner während des Laufs geändert wurde; sonst `status` `failed` und kein Beleg gilt als übergeben. `409` mit `closed` oder `busy`.

## `POST /v1/datev/runs/{id}/cancel` – Lauf abbrechen

Mit `X-CSRF-Token`, Recht der Art des Laufs. Dateien werden gelöscht, kein Beleg gilt als übergeben. Der Abbruch eines endgültigen Exports steht im Protokoll.

## `GET /v1/datev/runs/{id}/items` – Belege eines Laufs

Angemeldet, Recht `datev` / `read`. `state` (kommagetrennt aus `open`, `ok`, `warning`, `error`, `exported`, `left`; `left` sind Belege des Zeitraums, die ein endgültiger Export nicht enthält, mit `leftReason`, und stehen nur auf Anfrage in der Liste), `page`, `limit`. Je Beleg die Buchungen (eine je Position, `details[].position` nennt ihre Nummer), nicht gebuchte Positionen mit Betrag 0,00 (`zeroPositions`), Fehler und Warnungen (Text auf Deutsch; `warningCodes` nennt je Warnung Code und Werte für andere Sprachen oder `null`); `date` ist der gespeicherte Tag der Erstellung, `printedDate` das Datum auf dem Beleg (`null`, wenn nicht bekannt).

## `GET /v1/datev/runs/{id}/download/{file}` – Datei herunterladen

Angemeldet, Recht `datev` / `export`. `extf` (EXTF-Buchungsstapel, eine Buchung je Position; weitere Teile `extf_2`, `extf_3`, …), `positions` (CSV zum Lesen mit allen Positionen der Belege), `pdfs` (Belegpaket: ZIP mit den Beleg-PDFs und der `document.xml`; weitere Pakete `pdfs_2`, `pdfs_3`, …), `xmls` (ZIP mit den E-Rechnungen, die nicht im PDF stecken; weitere `xmls_2`, …) oder `debtors` (EXTF „Debitoren/Kreditoren“). `404`, solange der Lauf nicht fertig ist. Downloads endgültiger Exporte stehen im Protokoll.

## `DELETE /v1/datev/runs/{id}` – Lauf löschen

Mit `X-CSRF-Token`, Recht `datev` / `export`. Das Löschen eines offenen endgültigen Exports steht im Protokoll. `409` mit `final_kept` für einen fertigen endgültigen Export, `busy`, solange ein Schritt läuft.
