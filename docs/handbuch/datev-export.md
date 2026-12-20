# DATEV-Export

Der DATEV-Export gibt Rechnungen, Gutschriften und Stornorechnungen eines Zeitraums als **Buchungsstapel im DATEV-Format** (Datei „EXTF“) aus. Die Datei geht an die Steuerberatung oder wird in DATEV importiert. Auf Wunsch kommen die PDFs der Belege und eine Liste der Kundenkonten dazu.

**Keine Steuerberatung:** Welche Konten und Steuerschlüssel richtig sind, legst du mit deiner Steuerberatung fest. Die Vorbelegung stammt aus den DATEV-Kontenrahmen 2026. Wo sie nicht eindeutig ist, steht „zu prüfen“ daran.

## Kurz

1. **Einschalten:** Neues Backend → „DATEV-Einstellungen“ → Allgemein → „DATEV-Export eingeschaltet“. Standard ist aus.
2. **Einstellungen:** Beraternummer, Mandantennummer und Kontenrahmen (SKR 03 oder SKR 04) eintragen. Die üblichen Konten werden dann vorbelegt. Mit der Steuerberatung prüfen.
3. **Vorschau:** „DATEV-Export“ → Zeitraum wählen → „Vorschau“. Du siehst die Summen je Konto, Steuerfall und Steuersatz, Belege mit Fehlern und Hinweisen sowie Lücken in den Belegnummern.
4. **Probeexport:** erzeugt die Dateien, schreibt aber nichts fest. Er ist gut zum Abstimmen mit der Steuerberatung.
5. **Endgültig exportieren:** erzeugt die Dateien und schreibt die Belege fest (siehe unten). Das geht nur für abgeschlossene Zeiträume, also mit Ende vor heute.
6. **Später:** Ein weiterer Export desselben Zeitraums enthält nur die Belege, die noch nicht endgültig exportiert sind, z. B. eine Gutschrift nach einer Rücksendung.

## Rechte

Die Ressource heißt „datev“ (Migration 3190). Administratoren haben alle Rechte.

| Recht | erlaubt |
|---|---|
| `read` | Einstellungen, Läufe, Protokoll und OSS-Stand ansehen |
| `settings` | Einstellungen ändern |
| `preview` | Vorschau starten |
| `export` | Probeexport starten, Dateien herunterladen, Läufe löschen |
| `finalize` | endgültig exportieren (festschreiben) |
| `unlock` | Festschreibung eines Exports aufheben |

## Einstellungen

An jedem Feld steht ein Info-Symbol mit einer kurzen Erklärung. Es lässt sich mit Maus, Tastatur (Tab, Enter, Escape) und Touch bedienen. Bildschirmleser lesen die Erklärung mit dem Feld vor.

- **Allgemein:**
  - Beraternummer: 4 bis 7 Ziffern.
  - Mandantennummer: 1 bis 5 Ziffern.
  - Beginn des Wirtschaftsjahres im Format MM-TT. Ein Stapel darf nicht über das Ende eines Wirtschaftsjahres gehen.
  - Sachkontenlänge: 4 bis 8; Debitoren haben eine Ziffer mehr.
  - Kontenrahmen, Diktatkürzel, Bezeichnung des Stapels.
- **Kontenrahmen wechseln:** Die Seite fragt nach. Entweder bleiben deine eigenen Angaben (Konten, die von der Vorbelegung abweichen), oder alle Konten werden ersetzt. Eigene Angaben sind mit „eigene Angabe“ markiert.
- **Debitoren:**
  - *Sammeldebitor:* alle Kunden auf ein Konto, z. B. 10000.
  - Zusätzlich je Land und je Kundengruppe ein eigenes Sammelkonto. Der Vorrang ist Land vor Kundengruppe vor Sammeldebitor.
  - *Je Kunde:* jeder Kunde bekommt ein eigenes Konto. Die Nummer ist die Kundennummer, wenn sie in den Bereich passt; sonst gilt Beginn des Bereichs plus interne Kunden-ID.
  - Der Bereich ist in den Kontenrahmen 10000 bis 69999 (SKR 03 S. 36).
- **Erlöse, Versand, Rabatte, Gutschriften:** je ein Konto und BU-Schlüssel für jeden Steuerfall:
  - Inland je Steuersatz;
  - OSS, auch je Land;
  - innergemeinschaftliche Lieferung;
  - Ausfuhr;
  - steuerfrei im Inland;
  - Reverse Charge EU und Inland.

  Leere Konten bei Versand, Rabatten und Gutschriften fallen auf das Erlöskonto des gleichen Steuerfalls zurück. OSS je Land fällt auf das allgemeine OSS-Konto zurück. Weitere Steuersätze und OSS-Länder lassen sich hinzufügen.
- **Gutschriften buchen als:**
  - *Erlösschmälerung:* eigene Konten, Standard.
  - *Minderung der Erlöse:* auf die Erlöskonten.
- **Gutscheine:**
  - Mehrzweckgutscheine (§ 3 Abs. 15 UStG) sind bei der Einlösung eine Zahlung. Sie gehen auf das Gutscheinkonto, nicht in die Erlöse.
  - Einzweckgutscheine (§ 3 Abs. 14 UStG) haben ein eigenes Konto.
  - Welche Gutscheine welche sind, legst du über die Bestellnummern der Gutscheine fest. Auf Wunsch gelten alle steuerfreien Gutscheine als Mehrzweckgutscheine.
  - Ein Gutschein mit Steuer in der Bestellung wird als Rabatt gebucht, mit Hinweis.
- **Rundung:** Weicht der Belegbetrag um höchstens 10 Cent von der Summe der Positionen ab, wird die Differenz auf Rundungsertrag oder Rundungsaufwand gebucht. Größere Abweichungen sind ein Fehler; der Beleg geht dann nicht in den Export.
- **Inhalt des Exports:**
  - Beleg-PDFs als ZIP, Dateiname gleich Belegnummer.
  - Kundenliste als CSV.
  - Leistungsdatum: Standard aus. Eingeschaltet wird das Bestelldatum in Feld 115 übergeben.
  - Aufbewahrung der Läufe in Tagen. Endgültige Exporte bleiben immer.
- **OSS-Lieferschwelle:** siehe unten.

## Konten der Vorbelegung

Quelle: DATEV-Kontenrahmen SKR 03 (Art.-Nr. 11174) und SKR 04 (Art.-Nr. 11175), gültig für 2026, Stand 01.01.2026 (datev.de). Seitenangaben beziehen sich auf diese Ausgaben. Bei Automatikkonten bleibt der BU-Schlüssel leer, weil DATEV die Steuer aus dem Konto rechnet. Längere Sachkonten werden rechts mit Nullen aufgefüllt.

| Kontenplatz | wofür | SKR 03 | SKR 04 | BU | Stand |
|---|---|---|---|---|---|
| `revenue.domestic.19` | Verkäufe im Inland mit 19 % | 8400 | 4400 | – | belegt (S. 27 / S. 15) |
| `revenue.domestic.7` | Verkäufe im Inland mit 7 % | 8300 | 4300 | – | belegt (S. 26 / S. 15) |
| `revenue.domestic.0` | steuerpflichtig mit 0 % (z. B. § 12 Abs. 3 UStG) | 8290 | 4290 | – | zu prüfen |
| `revenue.oss` | Verkäufe an Privatkunden in andere EU-Länder mit der Steuer des Bestimmungslandes | 8320 | 4320 | 10 | belegt (Fußnote 3: BU 10 mit EU-Land und Steuersatz) |
| `revenue.intraCommunity` | steuerfreie innergemeinschaftliche Lieferung (§ 4 Nr. 1b UStG) | 8125 | 4125 | – | belegt (S. 26 / S. 14) |
| `revenue.export` | steuerfreie Ausfuhr (§ 4 Nr. 1a UStG) | 8120 | 4120 | – | belegt (S. 26 / S. 14) |
| `revenue.exempt` | steuerfreie Umsätze im Inland (§ 4 Nr. 8 ff. UStG) | 8100 | 4100 | – | zu prüfen |
| `revenue.reverseChargeEu` | sonstige Leistungen an Unternehmen in anderen EU-Ländern, Kunde schuldet die Steuer | 8336 | 4336 | – | belegt (S. 27 / S. 15) |
| `revenue.reverseChargeDomestic` | Umsätze nach § 13b UStG im Inland | – | – | – | kein Standardkonto, zu prüfen |
| `credit.domestic.19` | Gutschriften und Stornos 19 % (Erlösschmälerung) | 8720 | 4720 | – | belegt (S. 28 / S. 16) |
| `credit.domestic.7` | Gutschriften und Stornos 7 % | 8710 | 4710 | – | belegt (S. 28 / S. 16) |
| `credit.oss` | Gutschriften zu OSS-Verkäufen | 8727 | 4727 | 10 | belegt (Fußnote 3) |
| `credit.intraCommunity` | Gutschriften zu innergemeinschaftlichen Lieferungen | 8724 | 4724 | – | belegt (S. 28 / S. 16) |
| `credit.export` | Gutschriften zu Ausfuhren | 8705 | 4705 | – | belegt (S. 28 / S. 16) |
| `discount.domestic.19` | Rabatte 19 % | 8790 | 4790 | – | belegt (S. 28 / S. 16) |
| `discount.domestic.7` | Rabatte 7 % | 8780 | 4780 | – | belegt (S. 28 / S. 16) |
| `shipping.*` | Versandkosten | – | – | – | leer: Erlöskonto des Steuerfalls |
| `voucher.multiPurpose` | Mehrzweckgutscheine (Verkauf und Einlösung) | 1796 | 3786 | – | Konto belegt („Ausgegebene Geschenkgutscheine“); Verwendung zu prüfen |
| `voucher.singlePurpose` | Einzweckgutscheine | – | – | – | kein Standardkonto, zu prüfen |
| `rounding.income` | Rundungsertrag | 8603 | 4830 | – | Vorschlag („Sonstige betriebliche Erträge“), zu prüfen |
| `rounding.expense` | Rundungsaufwand | 4900 | 6300 | – | Vorschlag („Sonstige betriebliche Aufwendungen“), zu prüfen |

Die Vorschau meldet konkret, welches Konto für welchen Beleg fehlt. Die Einstellungsseite listet die leeren Konten, für die es eine Vorbelegung gibt.

## Wie gebucht wird

- **Belege:**
  - Es gehen Rechnungen, Gutschriften und Stornorechnungen mit Belegdatum im Zeitraum hinein.
  - Die Positionen kommen aus derselben Quelle wie PDF und E-Rechnung (Versandkosten als Position).
  - Der Steuerfall wird nach denselben Regeln bestimmt wie bei der E-Rechnung (R3): steuerfreie Bestellung, USt-IdNr., Land, Reverse-Charge-Einstellungen.
- **OSS:**
  - Ein Beleg gilt als OSS-Fall, wenn das Lieferland in der EU liegt, nicht das Land des Verkäufers ist und der Shop für dieses Land eine aktive Steuerregel hat.
  - Ohne Steuerregel rechnet der Shop mit dem eigenen Steuersatz. Dann gilt der Beleg als Inland, und die OSS-Anzeige weist auf die fehlende Regel hin.
- **Buchungen je Beleg:**
  - Eine Buchung je Gegenkonto, BU-Schlüssel, Steuerfall, Land und Steuersatz.
  - Der Betrag ist brutto. Das Konto ist der Debitor; Soll bei Rechnungen, Haben bei Gutschriften und Stornos.
  - Die Steuer wird je Steuersatz aus den Positionen gerechnet und auf die Buchungen verteilt; die Summe stimmt auf den Cent.
- **Belegfeld 1:**
  - Enthält die Belegnummer mit den von DATEV erlaubten Zeichen, höchstens 36.
  - Eine Stornorechnung ohne eigene Nummer trägt die Rechnungsnummer, mit Hinweis.
- **Buchungstext:** „RE“, „GS“ oder „SR“, Nummer und Kundenname, höchstens 60 Zeichen.
- **OSS-Felder:** OSS-Buchungen tragen in Feld 40 das Land und in Feld 41 den Steuersatz des Bestimmungslandes. Innergemeinschaftliche Lieferungen und Reverse Charge EU tragen in Feld 40 die USt-IdNr. des Kunden.
- **Fremdwährung:**
  - Betrag und Währung des Belegs; Feld 4 Kurs, Feld 5 Basisumsatz in Euro, Feld 6 „EUR“.
  - Der Kurs ist der Währungsfaktor der Bestellung, nicht der Tageskurs der EZB (offene Frage, siehe unten).
- **Festschreibungskennzeichen (Kopf, Feld 21) = 0:** Die Datei setzt das Kennzeichen nicht. Festgeschrieben wird im Shop. In DATEV legt die Steuerberatung fest, wann die Buchungen festgeschrieben werden.

## Festschreibung

- **Wann:** Der endgültige Export schreibt nach dem letzten Schritt **in einer Transaktion** fest. Das passiert nur, wenn kein Beleg einen Fehler hat und keiner während des Laufs geändert oder gelöscht wurde (Nummer, Datum, Betrag). Sonst endet der Lauf mit „fehlgeschlagen“ und nichts ist festgeschrieben.
- **Protokoll:** Zeitpunkt, Benutzer, Zeitraum, Anzahl der Belege und Buchungen, Dateiname und SHA-256 der EXTF-Datei. Siehe „Endgültige Exporte“ auf der Exportseite und `bin/console nuevo5:datev:unlock`.
- **Schutz der festgeschriebenen Belege:**
  - Sie lassen sich nicht neu erzeugen. Shopware 5 würde dabei Datum und Betrag überschreiben.
  - Sie lassen sich nicht löschen, im klassischen Backend ebenso wenig wie im neuen.
  - Eine Bestellung mit solchen Belegen lässt sich nicht löschen.
  - Korrekturen gehen nur mit Gutschrift oder Stornorechnung.
  - Der Schutz bleibt, wenn der DATEV-Export ausgeschaltet wird.
- **Nur abgeschlossene Zeiträume:** Neue Belege bekommen im Shop immer das heutige Datum. Deshalb kann in einem abgeschlossenen Zeitraum kein neuer Beleg mehr entstehen.
- **Aufheben:** nur mit dem Recht `unlock` und einem Grund, der protokolliert wird. Die Belege lassen sich danach wieder ändern und gehen mit dem nächsten Export erneut hinaus. Die Steuerberatung muss davon wissen, sonst wird doppelt gebucht.

## Hintergrundläufe

- **Ablauf:**
  - Vorschau, Probeexport und endgültiger Export sind Läufe.
  - Ein Lauf legt beim Start seine Belege fest und verarbeitet sie in Schritten (Standard 100 Belege je Schritt).
  - Die Dateien werden dabei fortlaufend geschrieben; der Speicherbedarf bleibt gleich, egal wie viele Belege es sind.
  - Die Seite zeigt den Fortschritt und kann abbrechen. Ein offener Lauf lässt sich über „Letzte Läufe“ fortsetzen.
- **Gleichzeitigkeit:** An einem Lauf arbeitet immer nur eine Anfrage. Es gibt höchstens einen offenen endgültigen Export.
- **Aufräumen:** Vorschauen, Probeexporte, abgebrochene und fehlgeschlagene Läufe werden nach der Aufbewahrungszeit gelöscht, durch den Cronjob „DATEV export: delete old runs“ oder `nuevo5:datev:cleanup`. Endgültige Exporte bleiben mit ihren Dateien.
- **Dateien:** Die Dateien liegen unter `var/datev/runs/<Lauf>/`.
- **Speicher:** gemessen mit 20 000 Belegen (Buchungen bilden und EXTF schreiben in Blöcken zu 500): 1,0 s, Spitze 10,9 MB, ohne Anstieg nach dem ersten Block.

## Konsole

```bash
bin/console nuevo5:datev:settings                      # Einstellungen als JSON
bin/console nuevo5:datev:settings --chart SKR04 --set active=true --set consultantNumber=1234567 --set clientNumber=10001
bin/console nuevo5:datev:export --month 2026-11 --preview -v --show-errors
bin/console nuevo5:datev:export --month 2026-11 --copy-to /pfad   # Probeexport
bin/console nuevo5:datev:export --month 2026-11 --final           # endgültig, mit Festschreibung
bin/console nuevo5:datev:status [--json]               # Stand und OSS; Exit-Code 2 ab der Warnstufe
bin/console nuevo5:datev:unlock                        # Liste der endgültigen Exporte
bin/console nuevo5:datev:unlock 12 --reason "…"        # Festschreibung aufheben
bin/console nuevo5:datev:cleanup [--days N] [--force]
```

Der Export läuft auf der Konsole ohne Zeitlimit. Mit `-v` zeigt er den Fortschritt und den Speicher je Schritt.

## OSS-Lieferschwelle

- **Gesetz:** § 3c Abs. 4 UStG (gesetze-im-internet.de, gelesen am 20.12.2026).
  - Verkäufe an Privatkunden in andere EU-Länder bleiben im Land des Verkäufers steuerpflichtig, solange die Summe dieser Umsätze im Vorjahr 10.000 Euro nicht überschritten hat und im laufenden Jahr nicht überschreitet.
  - Danach gilt die Steuer des Bestimmungslandes, meist über den One-Stop-Shop (OSS).
  - Auf die Schwelle kann man verzichten (Satz 2). Der Verzicht bindet mindestens zwei Kalenderjahre (Satz 3).
- **Einstellungen:**
  - Schwelle in Euro: Standard 10.000; nur ändern, wenn die Steuerberatung es sagt.
  - Warnstufe in Prozent: Standard 80.
  - „OSS freiwillig angewendet“.
- **Gemessen:**
  - Aus den Belegen: Rechnungen minus Gutschriften und Stornos.
  - Nur Bestellungen, die nicht steuerfrei sind und in ein anderes EU-Land geliefert werden.
  - Netto in Euro, je Kalenderjahr, für Vorjahr und laufendes Jahr.
  - Firmenkunden ohne USt-IdNr. zählen mit, weil der Shop sie nicht von Privatkunden unterscheiden kann. Elektronische Dienstleistungen werden nicht getrennt gezählt.
- **Warnung:** ab der Warnstufe, beim Überschreiten und wenn das Vorjahr über der Schwelle lag.
  - Sie erscheint in der Vorschau bzw. auf der Exportseite, auf der Einstellungsseite mit Balken und Zahl und auf der Startseite des neuen Backends, solange der DATEV-Export eingeschaltet ist.
  - Dazu kommt `bin/console nuevo5:datev:status`.
- **Steuerberechnung:** Der Shop ändert nichts an der Steuerberechnung. Die Sätze der Bestimmungsländer kommen aus den Steuerregeln je Land (Einstellungen > Steuern). Fehlt für ein Land mit Umsätzen die Regel, weist die Anzeige darauf hin.

## Quellen

- DATEV Developer Portal (developer.datev.de), DATEV-Format:
  - Einstieg;
  - Musterdatei `EXTF_Buchungsstapel.csv`: Kopf mit 31 Feldern, Version 700, Kategorie 21, Formatversion 13;
  - Dok.-Nr. 1003221 „Formatbeschreibung Buchungsstapel“: 125 Felder, Zeichensatz, Feldlängen, Belegfeld 1, Kurs, Leistungsdatum.
- DATEV-Kontenrahmen SKR 03 (Art.-Nr. 11174) und SKR 04 (Art.-Nr. 11175), gültig für 2026 (datev.de).
- § 3c UStG (Ort der Lieferung beim Fernverkauf), § 3 Abs. 13 bis 15 UStG (Gutscheine), § 13b UStG (Reverse Charge Inland).

## Grenzen und offene Fragen

- **Nicht enthalten:** keine Finanzbuchhaltung im Shop; keine direkte Übertragung an DATEV; Zahlungen und Verrechnung mit Zahlungsanbietern sind nicht enthalten.
- **Kundenliste:** Sie ist eine einfache CSV-Datei, kein DATEV-Format „Debitoren/Kreditoren“.
- **Belegbilder:** Sie liegen als ZIP mit PDFs bei, ohne Beleglink im Stapel.
- **Mit der Steuerberatung zu klären:**
  - die als „zu prüfen“ markierten Konten;
  - Gutschriften als Erlösschmälerung oder auf Erlös;
  - Kurs bei Fremdwährung;
  - Reverse Charge Inland;
  - steuerfreie Umsätze im Inland;
  - das Leistungsdatum.
