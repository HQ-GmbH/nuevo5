# DATEV-Export

Der DATEV-Export gibt Rechnungen, Gutschriften und Stornorechnungen eines Zeitraums als **Buchungsstapel im DATEV-Format** (Datei „EXTF“) aus. Die Datei geht an die Steuerberatung oder wird in DATEV importiert. Auf Wunsch kommen die Debitoren im DATEV-Format „Debitoren/Kreditoren“ und die Beleg-PDFs als Belegpaket für die XML-Schnittstelle von DATEV dazu; jede Buchung trägt dann den Link auf ihr Belegbild. **Jede Position eines Belegs ist eine eigene Buchung.** Eine lesbare Datei mit allen Positionen liegt jedem Export bei. E-Rechnungen, die nicht im PDF stecken, liegen als XML in einer eigenen ZIP-Datei.

**Vorsystem, keine Buchhaltung:** nuevo5 erstellt die Belege und übergibt sie. Import, Prüfung, Zuordnung und Festschreibung der Buchungen geschehen in der Buchhaltung. Der Shop hält fest, was er übergeben hat (siehe „Nachweis der Übergabe“).

**Alle Konten sind Vorschläge:** Die Vorbelegung folgt dem DATEV-Standardkontenrahmen 2026. Bitte stimme die Konten mit deiner Buchhaltung bzw. Steuerberatung ab; die Einstellungsseite weist oben darauf hin. Keine Steuerberatung.

Ein Muster für die Beschreibung deiner Abläufe: [Verfahrensdokumentation](./verfahrensdokumentation-muster.md).

## Kurz

1. **Einschalten:** Neues Backend → „DATEV-Einstellungen“ → Allgemein → „DATEV-Export eingeschaltet“. Standard ist aus.
2. **Einstellungen:** Beraternummer, Mandantennummer und Kontenrahmen (SKR 03 oder SKR 04) eintragen. Die üblichen Konten werden dann vorbelegt. Mit der Steuerberatung prüfen.
3. **Vorschau:** „DATEV-Export“ → Zeitraum wählen → „Vorschau“. Du siehst die Summen je Konto, Steuerfall und Steuersatz, Belege mit Fehlern und Hinweisen sowie fehlende Belegnummern.
4. **Probeexport:** erzeugt die Dateien, vermerkt aber keinen Beleg als übergeben. Er ist gut zum Abstimmen mit der Steuerberatung.
5. **Endgültig exportieren:** erzeugt die Dateien und vermerkt die Belege als übergeben (siehe „Endgültiger Export“). Das geht nur für abgeschlossene Zeiträume, also mit Ende vor heute.
6. **Später:** Ein weiterer Export desselben Zeitraums enthält nur die Belege, die noch nicht endgültig exportiert sind. Eine Gutschrift oder Stornorechnung nach einer Rücksendung trägt das Datum, an dem sie entsteht. Sie gehört also in den Export dieses Zeitraums, nicht in den der Rechnung.
7. **Nachweis:** Öffne beim endgültigen Export „Nachweis“, prüfe den Abgleich und gib das Übergabeprotokoll mit den Dateien weiter. Nach dem Import trägst du die Bestätigung der Buchhaltung ein.

## Rechte

Die Ressource heißt „datev“ (Migration 3190). Administratoren haben alle Rechte.

| Recht | erlaubt |
|---|---|
| `read` | Einstellungen, Läufe, Nachweis, Protokoll und OSS-Stand ansehen |
| `settings` | Einstellungen ändern |
| `preview` | Vorschau starten |
| `export` | Probeexport starten, Dateien und Übergabeprotokoll herunterladen, Import bestätigen, Läufe löschen (fertige endgültige Exporte nicht) |
| `finalize` | endgültig exportieren |
| `unlock` | endgültigen Export aufheben |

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
  - *Minderung der Erlöse (Standard):* auf das Erlöskonto des Steuerfalls, in Gegenrichtung (Haben statt Soll beim Debitor). So stehen Verkauf und Gutschrift auf demselben Konto.
  - *Eigene Konten (Erlösschmälerung):* auf die Konten „Gutschriften“ (z. B. 8720 bzw. 4720). Das Info-Symbol erklärt beide Wege.
- **Gutscheine:**
  - Mehrzweckgutscheine (§ 3 Abs. 15 UStG) sind bei der Einlösung eine Zahlung. Sie gehen auf das Gutscheinkonto, nicht in die Erlöse.
  - Einzweckgutscheine (§ 3 Abs. 14 UStG) haben ein eigenes Konto.
  - Welche Gutscheine welche sind, legst du über die Bestellnummern der Gutscheine fest. Auf Wunsch gelten alle steuerfreien Gutscheine als Mehrzweckgutscheine.
  - Das gilt nur für Gutscheine ohne festgelegte Art. Eine Rabattaktion ist immer ein Nachlass und mindert den Erlös, auch mit 0 % Steuer. Sie bekommt das Konto, das jeder andere Rabatt der Bestellung hat. Steht ihre Bestellnummer in einer der Listen, gibt die Vorschau einen Hinweis.
  - Maßgeblich ist die Art, die der Shop mit der Bestellung gespeichert hat. Bestellungen von vor dem Update haben keine; für sie gelten die Einstellungen wie bisher.
  - Ein Gutschein mit Steuer in der Bestellung wird als Rabatt gebucht, mit Hinweis.
- **Rundung:** Weicht der Belegbetrag um höchstens 10 Cent von der Summe der Positionen ab, wird die Differenz auf Rundungsertrag oder Rundungsaufwand gebucht. Größere Abweichungen sind ein Fehler; der Beleg geht dann nicht in den Export.
- **Inhalt des Exports:**
  - Beleg-PDFs als Belegpaket (siehe „Belegbilder“), dazu eigenständige E-Rechnungen in eigener ZIP-Datei (siehe „E-Rechnungen als XML“).
  - Beleglink in den Buchungen (Standard an): verknüpft jede Buchung mit ihrem Belegbild.
  - Debitoren im DATEV-Format (siehe „Debitoren“).
  - Nur neue oder geänderte Debitoren (Standard an).
  - Bankverbindung der Debitoren (Standard aus): IBAN und BIC aus der Zahlungsart der Bestellung, nur wenn vorhanden.
  - Leistungsdatum: Standard aus. Eingeschaltet wird das Bestelldatum in Feld 115 übergeben.
  - Aufbewahrung der Läufe in Tagen. Endgültige Exporte bleiben immer.
- **OSS-Lieferschwelle:** siehe unten.

## Konten der Vorbelegung

Quelle: DATEV-Kontenrahmen SKR 03 (Art.-Nr. 11174) und SKR 04 (Art.-Nr. 11175), gültig für 2026, Stand 01.01.2026 (datev.de). Seitenangaben beziehen sich auf diese Ausgaben. Alle Konten sind Vorschläge. Wo der Kontenrahmen kein Standardkonto hat, bleibt das Feld leer; die Vorschau warnt nur, wenn der Fall vorkommt. Bei Automatikkonten bleibt der BU-Schlüssel leer, weil DATEV die Steuer aus dem Konto rechnet. Längere Sachkonten werden rechts mit Nullen aufgefüllt.

| Kontenplatz | wofür | SKR 03 | SKR 04 | BU | Beleg im Kontenrahmen |
|---|---|---|---|---|---|
| `revenue.domestic.19` | Verkäufe im Inland mit 19 % | 8400 | 4400 | – | S. 27 / S. 15 |
| `revenue.domestic.7` | Verkäufe im Inland mit 7 % | 8300 | 4300 | – | S. 26 / S. 15 |
| `revenue.domestic.0` | steuerpflichtig mit 0 % (z. B. § 12 Abs. 3 UStG) | 8290 | 4290 | – | „Erlöse 0 % USt“ |
| `revenue.oss` | Verkäufe an Privatkunden in andere EU-Länder mit der Steuer des Bestimmungslandes | 8320 | 4320 | 10 | Fußnote 3: BU 10 mit EU-Land und Steuersatz |
| `revenue.intraCommunity` | steuerfreie innergemeinschaftliche Lieferung (§ 4 Nr. 1b UStG) | 8125 | 4125 | – | S. 26 / S. 14 |
| `revenue.export` | steuerfreie Ausfuhr (§ 4 Nr. 1a UStG) | 8120 | 4120 | – | S. 26 / S. 14 |
| `revenue.exempt` | steuerfreie Umsätze im Inland (§ 4 Nr. 8 ff. UStG) | 8100 | 4100 | – | „Steuerfreie Umsätze § 4 Nr. 8 ff. UStG“ |
| `revenue.reverseChargeEu` | sonstige Leistungen an Unternehmen in anderen EU-Ländern, Kunde schuldet die Steuer | 8336 | 4336 | – | S. 27 / S. 15 |
| `revenue.reverseChargeDomestic` | Umsätze nach § 13b UStG im Inland | leer | leer | – | kein Standardkonto; nur nötig, wenn der Fall vorkommt |
| `credit.domestic.19` | Gutschriften 19 %, nur bei „Eigene Konten“ | 8720 | 4720 | – | S. 28 / S. 16 |
| `credit.domestic.7` | Gutschriften 7 %, nur bei „Eigene Konten“ | 8710 | 4710 | – | S. 28 / S. 16 |
| `credit.oss` | Gutschriften zu OSS-Verkäufen, nur bei „Eigene Konten“ | 8727 | 4727 | 10 | Fußnote 3 |
| `credit.intraCommunity` | Gutschriften zu innergemeinschaftlichen Lieferungen, nur bei „Eigene Konten“ | 8724 | 4724 | – | S. 28 / S. 16 |
| `credit.export` | Gutschriften zu Ausfuhren, nur bei „Eigene Konten“ | 8705 | 4705 | – | S. 28 / S. 16 |
| `discount.domestic.19` | Rabatte 19 % | 8790 | 4790 | – | S. 28 / S. 16 |
| `discount.domestic.7` | Rabatte 7 % | 8780 | 4780 | – | S. 28 / S. 16 |
| `shipping.*` | Versandkosten | leer | leer | – | leer: Erlöskonto des Steuerfalls |
| `voucher.multiPurpose` | Mehrzweckgutscheine (Verkauf und Einlösung) | 1796 | 3786 | – | „Ausgegebene Geschenkgutscheine“, S. 11 / S. 13 |
| `voucher.singlePurpose` | Einzweckgutscheine | leer | leer | – | kein Standardkonto; nur nötig, wenn der Fall vorkommt |
| `rounding.income` | Rundungsertrag | 8603 | 4830 | – | „Sonstige betriebliche Erträge“ (kein eigenes Rundungskonto) |
| `rounding.expense` | Rundungsaufwand | 4900 | 6300 | – | „Sonstige betriebliche Aufwendungen“ (kein eigenes Rundungskonto) |

Die Vorschau meldet konkret, welches Konto für welchen Beleg fehlt. Die Einstellungsseite listet die leeren Konten, für die es eine Vorbelegung gibt.

## Wie gebucht wird

- **Belege:**
  - Es gehen Rechnungen, Gutschriften und Stornorechnungen mit Belegdatum im Zeitraum hinein.
  - Die Positionen sind die gespeicherten Positionen des Belegs, auch wenn die Bestellung später geändert wurde. Ältere Belege ohne gespeicherte Positionen nutzen wie bisher die Bestellung.
  - Jede Teilstornorechnung und jede Teilgutschrift ist ein eigener Beleg mit eigener Nummer.
  - Der Steuerfall wird nach denselben Regeln bestimmt wie bei der E-Rechnung (R3): steuerfreie Bestellung, USt-IdNr., Land, Reverse-Charge-Einstellungen.
- **OSS:**
  - Ein Beleg gilt als OSS-Fall, wenn das Lieferland in der EU liegt, nicht das Land des Verkäufers ist und der Shop für dieses Land eine aktive Steuerregel hat.
  - Es zählt der Stand beim Erstellen: Länder, USt-IdNr. und das Land, dessen Steuer berechnet wurde, sind mit dem Beleg gespeichert. Eine spätere Adressänderung oder neue Steuerregel ändert die Buchung nicht. Stornorechnungen und Gutschriften übernehmen die Werte ihrer Rechnung. Ältere Belege ohne diese Angaben richten sich nach der Bestellung und den heutigen Steuerregeln.
  - Ohne Steuerregel rechnet der Shop mit dem eigenen Steuersatz. Dann gilt der Beleg als Inland, und die OSS-Anzeige weist auf die fehlende Regel hin.
- **Buchungen je Beleg:**
  - **Eine Buchung je Position:** Artikel, Versandkosten, Rabatte, Zuschläge und Gutscheine, auch wenn Konto und Steuersatz gleich sind. Der Export fasst nichts zusammen; das lässt sich nicht umstellen.
  - Eine Rundungsdifferenz zum Betrag des Belegs ist eine eigene Buchung.
  - Der Betrag ist brutto. Das Konto ist der Debitor; Soll bei Rechnungen, Haben bei Gutschriften und Stornos.
  - **Beleglink (Feld 20):** `BEDI "<GUID>"`, wenn das Belegpaket dabei ist. Die GUID bleibt je Beleg gleich, auch in späteren Exporten.
  - Belegnummer, Belegdatum, Debitor und Beleglink stehen in jeder Buchung des Belegs.
  - **Steuer:** die Steuer der Position, wie sie bei der Erstellung mit dem Beleg gespeichert wurde (Brutto minus Netto). Der Export rechnet nicht neu. Beleg, E-Rechnung, Buchungen und Positionsdatei haben dieselben Beträge, auch bei Stornos und Gutschriften in Teilen.
  - **Mögliche Cent-Abweichung in DATEV (zu verifizieren):** Der Export übergibt je Buchung den Bruttobetrag. Bei Automatikkonten rechnet DATEV die Steuer aus Betrag und Konto selbst. Rundet DATEV je Buchungszeile, kann die Summe um einzelne Cent vom Beleg abweichen. Beispiel: 30 Positionen zu je 0,42 EUR netto, 19 %. Der Beleg nennt 2,39 EUR Steuer, je Zeile gerundet wären es 2,40 EUR. Wie dein Programm rundet und wie ihr Differenzen behandelt, kläre mit der Steuerberatung, am besten mit einem Probeexport.
  - **Ältere Belege ohne gespeicherte Positionen:** Hat die Bestellung noch den Betrag des Belegs, gelten ihre Positionen, mit denselben Beträgen wie bei einer Stornorechnung. Rechnung und Stornorechnung heben sich so auf jedem Konto auf. Wurde die Rechnung schon mit einer früheren Version exportiert, bleibt ihre Buchung, wie sie ist. Ihre Stornorechnung kann dann je Konto um einzelne Cent abweichen; die Summe stimmt.
  - **Ältere Belege ohne gespeicherte Positionen, Bestellung seither geändert:** Die Steuer wird je Steuersatz aus der Summe der Positionen der Bestellung gerechnet und auf die Positionen verteilt; die Summe stimmt auf den Cent. Übrige Cents bekommt die Position mit dem größten Rest hinter dem Komma. Eine Position kann deshalb um einen Cent, selten um mehr, von ihrer Anzeige auf dem Beleg abweichen. Heben sich Ware und Rabatt eines Steuersatzes (fast) auf, bekommt jede Position die Steuer ihres eigenen Betrags.
- **Positionen mit Betrag 0,00** (z. B. Gratisartikel): DATEV nimmt keine Buchung über 0,00 an. Sie werden nicht gebucht, stehen aber in der Datei „Positionen“ mit „nein“. Die Seite und die Konsole zeigen ihre Anzahl und die ersten 50. Ein Beleg nur mit solchen Positionen bekommt einen Hinweis und hält den Export nicht auf.
- **Belegfeld 1:**
  - Enthält die Belegnummer mit den von DATEV erlaubten Zeichen, höchstens 36.
  - Eine ältere Stornorechnung ohne eigene Nummer trägt die Rechnungsnummer, mit Hinweis.
- **Buchungstext:** „RE“, „GS“ oder „SR“, Belegnummer, Artikelnummer und Bezeichnung, höchstens 60 Zeichen; der Rest wird abgeschnitten. Zeichen, die das Format nicht kennt, ersetzt der Export durch ähnliche oder „?“. Der Kundenname steht nicht mehr im Text.
- **Menge und volle Bezeichnung:** stehen in der Datei „Positionen“, nicht im Buchungsstapel (siehe „Grenzen und offene Fragen“).
- **OSS-Felder:** OSS-Buchungen tragen in Feld 40 das Land und in Feld 41 den Steuersatz des Bestimmungslandes. Innergemeinschaftliche Lieferungen und Reverse Charge EU tragen in Feld 40 die USt-IdNr. des Kunden.
- **Fremdwährung:**
  - Betrag und Währung des Belegs; Feld 4 Kurs, Feld 5 Basisumsatz in Euro, Feld 6 „EUR“.
  - Der Kurs ist der Währungsfaktor der Bestellung (`s_order.currencyFactor`), also der Kurs, mit dem der Kunde bezahlt hat; nicht der Tageskurs der EZB. Entschieden am 20.12.2026.
  - **Sehr kleine Beträge:** Ist eine Position weniger als einen halben Cent wert, bekommt sie 0,01 Euro Basisumsatz, und eine andere Position desselben Belegs gibt den Cent ab. Die Summe des Belegs bleibt gleich. Geht das nicht, wird die Position nicht gebucht; der Beleg trägt dann einen Hinweis, und die Datei „Positionen“ nennt sie mit „nein“. Den Export hält das nicht auf. Die Summe der nicht gebuchten Beträge steht im Nachweis, je Währung und ohne Vorzeichen.
  - **Teilbelege:** Gibt eine Stornorechnung oder Gutschrift den Rest einer Position zurück, übernimmt sie auch den Rest ihres Euro-Betrags. Rechnung und Teilbelege ergeben zusammen 0,00 Euro. Beispiel: 9 × 1,00 USD, einzeln storniert. Das gilt nicht für Rechnungen und Teilbelege ohne gespeicherte Positionen und nicht, wenn die Konten zwischen den Exporten geändert wurden oder ein früherer Teilbeleg mit einer älteren Version exportiert wurde.
  - DATEV nimmt nur Kurse von 1 bis unter 10000 je Euro an. Bei einem Kurs unter 1 (z. B. Pfund) meldet die Vorschau den Beleg mit einem klaren Hinweis; er geht nicht in den Export und wird in DATEV von Hand gebucht.
- **Festschreibungskennzeichen (Kopf, Feld 21) = 0:** Die Datei setzt das Kennzeichen nicht. Der Shop vermerkt nur, was er übergeben hat. Wann die Buchungen in DATEV festgeschrieben werden, legt die Steuerberatung fest.

### Beispiel

Rechnung 1001 vom 10.02.2026 mit zwei Artikeln, einem Gratisartikel, Versand und Rabatt, alles 19 %, SKR 03, Sammeldebitor 10000. Auszug aus den Feldern 1, 2, 7, 8, 10, 11 und 14:

| Umsatz | S/H | Konto | Gegenkonto | Datum | Belegfeld 1 | Buchungstext |
|---|---|---|---|---|---|---|
| 119,00 | S | 10000 | 8400 | 1002 | 1001 | RE 1001 SW10001 Regal |
| 23,80 | S | 10000 | 8400 | 1002 | 1001 | RE 1001 SW10002 Halterung |
| 5,00 | S | 10000 | 8400 | 1002 | 1001 | RE 1001 Versandkosten |
| 11,90 | H | 10000 | 8790 | 1002 | 1001 | RE 1001 RABATT10 Gutschein |

Der Gratisartikel fehlt hier und steht in der Datei „Positionen“ mit „nein“.

## Datei mit allen Positionen

- **Name:** `Positionen_<Zeitraum>.csv`, bei jedem Probeexport und endgültigen Export dabei. Sie ist zum Lesen und Abstimmen da und wird nicht in DATEV importiert.
- **Spalten:** Belegart, Belegnummer, Datum, Bestellnummer, Zu Rechnung, Position, Position der Rechnung, Artikelnummer, Bezeichnung, Menge, Netto, Steuersatz, Steuer, Brutto, Währung, Konto (Gegenkonto der Buchung), gebucht (ja/nein).
- **Inhalt:** alle Positionen aller lesbaren Belege des Laufs, auch mit Betrag 0,00. „nein“ steht außerdem bei allen Positionen eines Belegs mit Fehlern, weil der Beleg nicht im Buchungsstapel ist. Rundungsdifferenzen haben eine Zeile ohne Positionsnummer. Die Zeilen mit „ja“ entsprechen damit genau den Buchungen.
- **Stornos und Gutschriften in Teilen:** nur die Positionen und Mengen dieses Belegs. „Zu Rechnung“ und „Position der Rechnung“ nennen, was berichtigt wird. Alle Teilbelege zusammen ergeben höchstens die Rechnung.
- **Beträge:** in der Währung des Belegs und mit dem Vorzeichen des Belegs; bei Gutschriften und Stornorechnungen also nicht umgedreht.
- **Format:** UTF-8, Semikolon, Dezimalkomma. Texte, die ein Tabellenprogramm als Formel lesen würde, beginnen mit einem Apostroph.

## Große Exporte

- Nach höchstens 90 000 Buchungen beginnt eine neue Datei (`…_Teil1.csv`, `…_Teil2.csv`). Jede Teil-Datei ist ein eigener Buchungsstapel mit eigenem Kopf; ab der zweiten endet die Bezeichnung mit „Teil 2“ usw. Importiere alle Teile.
- Geteilt wird nur zwischen Belegen, nie mitten in einem Beleg.
- Die 90 000 sind eine eigene, vorsichtige Grenze von nuevo5. Die hier genannten DATEV-Quellen enthalten keine geprüfte Obergrenze; kläre sie mit der Steuerberatung, wenn du so große Stapel hast.
- Nachweis, Übergabeprotokoll und DATEV-Protokoll nennen alle Teile und die Datei mit allen Positionen mit Größe und SHA-256. „Jetzt prüfen“ vergleicht sie alle.

## Debitoren

- **Format:** DATEV-Format „Debitoren/Kreditoren“ (Kopf `EXTF`, Version 700, Kategorie 16, Formatversion 5, 254 Felder), Datei `EXTF_Debitoren_<Zeitraum>.csv`. Import in DATEV wie der Buchungsstapel.
- **Inhalt je Debitor:**
  - Konto wie in der Kontierung (Sammeldebitor, je Land, je Kundengruppe oder je Kunde).
  - Je Kunde: Firma (Adressatentyp 2) oder Name und Vorname (Typ 1), Kurzbezeichnung, Anschrift der Rechnung (Straße, PLZ, Ort, Land), USt-IdNr. getrennt in Land und Nummer, E-Mail, Kundennummer.
  - Sammelkonten tragen nur eine Bezeichnung („Sammeldebitor“, „Sammeldebitor AT“, „Sammeldebitor Kundengruppe H“), keine personenbezogenen Daten.
  - Bankverbindung (IBAN, BIC) nur mit der Einstellung „Bankverbindung der Debitoren“ (Standard aus), nur bei Konten je Kunde und nur, wenn die Zahlungsart der Bestellung eine gültige IBAN hat.
- **Welche Debitoren:** die Debitoren der Belege des Laufs. Mit „Nur neue oder geänderte Debitoren“ (Standard an) fehlen Debitoren, deren Daten seit dem letzten endgültigen Export gleich sind. Gemerkt wird das erst mit dem endgültigen Export. Wird er aufgehoben, liefert der nächste Export seine Debitoren wieder.
- **Prüfungen:** Feldlängen nach der Formatbeschreibung; zu lange Angaben werden gekürzt und als Hinweis „Debitor: …“ gemeldet. Eine PLZ mit Buchstaben steht vor dem Ort, weil das Feld nur Ziffern erlaubt.
- **Quelle:** DATEV Developer Portal, DATEV-Format, Seiten „Header“, „Debitoren/Kreditoren“ und „Anhang > Format-Kategorie“ (developer.datev.de, gelesen am 20.12.2026).

## Belegbilder

- **Format:** Belegpaket für die XML-Schnittstelle online von DATEV: ZIP ohne Unterordner mit den Beleg-PDFs und einer `document.xml` (Namespace `http://xml.datev.de/bedi/tps/document/v06.0`, Version 6.0). Je Beleg ein Eintrag `document` mit GUID und Dateiname.
- **Verknüpfung:** Die GUID steht in der Buchung als Beleglink (Feld 20). DATEV ordnet so jedem Buchungssatz sein Belegbild zu.
- **Hochladen:** Das Paket wird mit der DATEV-App „Belegtransfer“ übertragen; der Buchungsstapel wie gewohnt importiert.
- **Dateinamen:** `RE_<Belegnummer>_<ID>.pdf` usw., nur ASCII.
- **Grenzen:** höchstens 4999 Belege (XML-Schema) und 100 MB je Paket (DATEV empfiehlt 100 MB, erlaubt 465 MB), höchstens 20 MB je Datei. Größere Exporte bekommen mehrere Pakete (`Belege_<Zeitraum>_Teil2.zip` usw.). Fehlt ein PDF oder ist es zu groß, melden Vorschau und Export den Beleg (Auswahl „Beleg-PDFs“ eingeschaltet); die Buchung geht ohne Beleglink hinaus.
- **Belegkreis:** Jeder Beleg trägt `type="2"` (Belegkreis Rechnungsausgang), weil Rechnungen, Gutschriften und Stornorechnungen Ausgangsbelege sind.
- **Nicht genutzt:** `processID` und `repository`. Mit `processID` 1 landen die Bilder im Posteingang von Belege online; dort kann DATEV Buchungsdaten vorschlagen, und neben dem Buchungsstapel würde doppelt gebucht. Mit 2 braucht es einen Ablageort des Mandanten, und die Bilder werden festgeschrieben. Ohne beides liegen die Bilder unter ihrer GUID für den Beleglink bereit. Wer einen festen Ablageort möchte, klärt das mit der Steuerberatung.
- **Prüfung gegen das XML-Schema:** Die document.xml ist gegen `Document_v060.xsd` geprüft (Stand der Schema-Dateien: Download „XSD“ auf der Seite „XML-Schnittstelle online“, gelesen am 20.12.2026). Das Schema liegt nicht im Repository: Die Nutzungsbedingungen des DATEV Developer Portals erlauben die Weitergabe der Portalinhalte nicht. Der Test prüft gegen das Schema, wenn `DATEV_XSD_DIR` auf ein Verzeichnis mit den Schema-Dateien zeigt; sonst wird er übersprungen.
- **Quelle:** DATEV Developer Portal, „XML-Schnittstelle online“, Abschnitte Document-Package und document.xml (developer.datev.de, gelesen am 20.12.2026).

## E-Rechnungen als XML

- **Im PDF (ZUGFeRD):** Die XML steckt im PDF und ist damit im Belegpaket. Das PDF bleibt unverändert, eine zweite XML-Datei gibt es nicht. Fehlt das PDF oder ist es zu groß, kommt die im Shop gespeicherte XML in die eigene ZIP-Datei; fehlt auch sie, wird der Beleg als fehlende E-Rechnung gemeldet.
- **Eigenständig:** Andere E-Rechnungen kommen unverändert in die Datei `E-Rechnungen_<Zeitraum>.zip` neben dem Belegpaket. Das sind XRechnungen, E-Rechnungen bei ausgeschaltetem ZUGFeRD und solche, deren Einbetten ins PDF fehlgeschlagen ist. Die XML ist hier das Original; ein PDF des Belegs liegt zusätzlich im Belegpaket.
- **Auswahl:** dieselbe wie für die Beleg-PDFs. Ohne sie enthält der Export weder PDF noch XML.
- **Dateinamen:** wie das PDF, mit der Endung `.xml`, z. B. `RE_1001_5.xml`. Große Exporte werden geteilt (`_Teil2` usw.).
- **Fehlende Originale:** Vorschau und Export melden jeden Beleg, dessen XML fehlt, nicht lesbar ist oder beim Erstellen des Belegs nicht erzeugt wurde. Die Zahl steht oben beim Lauf. Der Hinweis hält den Export nicht auf; prüfe ihn vor dem endgültigen Export.
- **Warum nicht im Belegpaket:** Das XML-Schema lässt in der `document.xml` jeden Dateinamen zu. Es beschreibt diese Dateien aber als Belegbilder und verweist für die erlaubten Formate auf die Programmhilfe von Belege online. Ob DATEV dort eine XRechnung annimmt, ist damit nicht belegt und **noch nicht mit DATEV hochgeladen**.
- **Übergabe:** Kläre mit der Steuerberatung, wie sie die XML-Dateien bekommt, und archiviere sie selbst.
- **Schon exportierte Belege:** Endgültige Exporte von früher bekommen die XML nicht nachträglich. Lade sie bei Bedarf einzeln aus dem Shop herunter.

## Endgültiger Export

Der endgültige Export hält im Shop fest, dass Belege übergeben sind, damit sie nicht doppelt hinausgehen. Die Festschreibung der Buchungen geschieht in der Buchhaltung.

- **Wann:** Der Vermerk entsteht nach dem letzten Schritt **in einer Transaktion**, zusammen mit dem Nachweis. Das passiert nur, wenn kein Beleg einen Fehler hat und keiner während des Laufs geändert oder gelöscht wurde (Nummer, Datum, Betrag). Sonst endet der Lauf mit „fehlgeschlagen“ und kein Beleg gilt als übergeben.
- **Schreibfehler und Abbruch:** Lässt sich eine Datei nicht vollständig schreiben (z. B. kein Speicherplatz), schlägt der Lauf fehl; starte ihn danach neu. Das gilt auch für einen endgültigen Export, der vor dem Update auf den Nachweis begonnen wurde. Die Dateien eines fehlgeschlagenen oder abgebrochenen Laufs löscht der Shop sofort. Bricht ein Schritt mittendrin ab (z. B. Neustart des Servers), wird er beim Fortsetzen vollständig wiederholt.
- **Wirkung:** Übergebene Belege gehen in keinen weiteren endgültigen Export ein.
- **Schutz der Belege:** Rechnungen, Gutschriften, Stornorechnungen und eigene Belegarten lassen sich schon ab dem Erstellen weder löschen noch neu erzeugen, im klassischen Backend ebenso wenig wie im neuen. Eine Bestellung mit solchen Belegen lässt sich nicht löschen. Korrekturen gehen nur mit Gutschrift oder Stornorechnung. Der Schutz hängt nicht vom DATEV-Export ab.
- **Nur abgeschlossene Zeiträume:** Der Shop speichert zu jedem Beleg den Tag der Erstellung. Deshalb kommt in einem abgeschlossenen Zeitraum normalerweise kein Beleg dazu.
- **Datum auf dem Beleg:** Beim Erstellen lässt sich ein anderes Datum wählen. Es steht auf dem PDF und in der E-Rechnung. Für Zeitraum, Buchung und Nachweis gilt trotzdem der Tag der Erstellung: Eine im Januar mit Datum 31.12. erstellte Rechnung geht in den Export für Januar. Vorschau und Export weisen bei jedem solchen Beleg darauf hin, und die Liste der Belege (CSV) nennt beide Daten. Kläre mit der Steuerberatung, ob und wann ihr ein abweichendes Datum nutzt. Bei Belegen, die vor diesem Update erstellt wurden, kennt der Shop das Datum auf dem Beleg nicht; die CSV sagt dann „unbekannt“.
- **Aufheben:** nur mit dem Recht `unlock` und einem Grund, der protokolliert wird. Die Belege gehen mit dem nächsten Export erneut hinaus; ändern oder löschen lassen sie sich weiterhin nicht. Die Buchhaltung muss davon wissen, sonst wird doppelt gebucht.
- **Löschen:** Ein fertiger endgültiger Export lässt sich nicht löschen, auch kein aufgehobener.

## Vor dem Update

Schließe offene DATEV-Läufe vor dem Update ab oder brich sie ab. Einen endgültigen Export, der vorher begonnen wurde, lehnt der Shop am Ende ab; kein Beleg gilt dann als übergeben, und du startest ihn neu. Eine Vorschau oder ein Probeexport läuft weiter, kann aber alte und neue Buchungen mischen und enthält keine Datei mit allen Positionen. Starte auch sie neu.

## Nachweis der Übergabe

„DATEV-Export“ → „Endgültige Exporte“ → „Nachweis“.

| Frage | Antwort auf der Seite |
|---|---|
| Was wurde wann übergeben, für welchen Zeitraum? | Zeitraum, Zeitpunkt, Benutzer, Anzahl der Belege und Buchungen, Soll, Haben und Saldo. Jeder Beleg mit Nummer, Datum, Betrag und Prüfsumme steht in der Liste der Belege (CSV). |
| Welche Dateien wurden erzeugt? | Name, Größe und SHA-256 jeder Datei |
| Ist alles dabei? | je Belegart und Währung mit Anzahl und Summe: im Shop vorhanden = dieser Export + früher übergeben + nicht übergeben. Was nicht übergeben wurde, steht mit Nummer und Grund darunter, dazu fehlende Belegnummern. |
| Gab es Hinweise oder fehlende Dateien? | Anzahl und Meldungen je Beleg, fehlende PDF und E-Rechnungen |
| Wurde der Export wiederholt oder aufgehoben? | Grund der Aufhebung, Verweis auf den vorigen und den erneuten Export. Fehlt bei einem älteren Export die Liste der Belege, steht dort „nicht feststellbar“. |
| Passt noch alles zusammen? | „Jetzt prüfen“ vergleicht die Exportdateien sowie Nummer, Datum und Betrag der Belege mit dem Stand der Übergabe. Die PDF und XML der Belege im Shop prüft `nuevo5:documents:verify`. |
| Ist der Import bestätigt? | was die Buchhaltung gemeldet hat, mit Abweichung |

- **Übergabeprotokoll (PDF):** Teil A zeigt den Stand der Übergabe. Er stammt nur aus dem gespeicherten Nachweis und bleibt gleich, egal wann du das PDF abrufst. Teil B zeigt mit Datum, was seither geschah: Downloads, Aufhebung, erneuter Export, Importbestätigung. Im PDF stehen höchstens 500 Belege, alle stehen in der CSV. Namen von Kunden enthält es nicht.
- **Liste der Belege (CSV):** immer deutsch, Trennzeichen Semikolon, UTF-8. Ihre Prüfsumme steht im Protokoll. Auch nicht übergebene Belege stehen darin, gekennzeichnet mit „nein“.
- **Belegbetrag und Buchung:** Trägt ein Beleg den Nettobetrag (Kundengruppe mit Nettopreisen), weicht die Buchung davon ab, weil sie brutto ist. Der Nachweis zählt solche Belege.
- **Belegnummern:** geprüft ab der letzten Nummer vor dem Zeitraum bis zur höchsten im Zeitraum. Als vorhanden gilt eine Nummer auch mit Datum außerhalb. Nummern mit Buchstaben und Nummernkreise, die auch Bestellungen, Kunden oder Artikel nutzen, lassen sich nicht prüfen; die Seite nennt ihre Anzahl. Eine Lücke hält den Export nicht auf.
- **Eigene Belegarten** (z. B. Anzahlungsrechnungen) enthält der Export nicht. Der Nachweis nennt sie unter „Nicht übergeben“.
- **Geändertes PDF:** Weicht die Datei eines Belegs beim Export von der Prüfsumme beim Erstellen ab, steht ein Hinweis beim Beleg. Übergeben wird die vorhandene Datei.
- **Importbestätigung:** Datum und Name, dazu Anzahl (Belege oder Buchungen) oder Summe (Saldo, Soll oder Haben) und eine Bemerkung. Einträge lassen sich nicht ändern; zum Berichtigen trägst du einen neuen ein.
- **Protokoll:** geänderte Einstellungen, endgültige, fehlgeschlagene, abgebrochene und vor dem Ende gelöschte Exporte, Downloads (auch Übergabeprotokoll und Liste der Belege), Aufhebungen und Importbestätigungen mit Zeit und Benutzer. Es steht unten auf der Seite „DATEV-Export“, je Export auch im Nachweis; dort und im PDF stehen höchstens die neuesten 200 Downloads, mit Hinweis. „Heruntergeladen“ heißt, dass der Download begonnen hat; ob die Datei angekommen ist, weiß der Shop nicht. Probeexporte werden nicht protokolliert.
- **Ältere Exporte:** Für endgültige Exporte von vor dem 01.01.2027 gibt es keinen gespeicherten Abgleich und keine Prüfsummen je Beleg. Seite und Protokoll zeigen, was noch da ist, und sagen, was fehlt.
- **Grenze:** Wer direkten Zugriff auf Datenbank oder Server hat, kann auch den Nachweis ändern. „Jetzt prüfen“ erkennt einzelne Änderungen, ist aber kein Ersatz für ein Archiv. Lege das Übergabeprotokoll deshalb außerhalb des Shops ab.

## Hintergrundläufe

- **Ablauf:**
  - Vorschau, Probeexport und endgültiger Export sind Läufe.
  - Ein Lauf legt beim Start seine Belege fest und verarbeitet sie in Schritten zu 100 Belegen.
  - Bearbeitet werden die Läufe von der gemeinsamen Hintergrundverarbeitung des Shops, wie Massenbearbeitung, Import und Export von Artikeln: vom Cronjob „Nuevo5BackgroundRuns“ (jede Minute) oder vom Worker `bin/console nuevo5:runs:work`. Der Browser muss dafür nicht offen bleiben.
  - Die Dateien werden dabei fortlaufend geschrieben; der Speicherbedarf bleibt gleich, egal wie viele Belege es sind.
  - Die Seite zeigt den Fortschritt und kann abbrechen. Arbeitet seit drei Minuten kein Cronjob und kein Worker, weist sie darauf hin.
  - Hält die Hintergrundverarbeitung einen Lauf an, nennt die Seite den Grund; „Im Hintergrund fortsetzen“ versucht es erneut.
- **Gleichzeitigkeit:** An einem Lauf arbeitet immer nur ein Schritt zugleich (Seite, Konsole oder Hintergrund). Es gibt höchstens einen offenen endgültigen Export.
- **Aufräumen:** Vorschauen, Probeexporte, abgebrochene und fehlgeschlagene Läufe werden nach der Aufbewahrungszeit gelöscht, durch den Cronjob „DATEV export: delete old runs“ oder `nuevo5:datev:cleanup`. Endgültige Exporte bleiben mit ihren Dateien.
- **Dateien:** Die Dateien liegen unter `var/datev/runs/<Lauf>/`.
- **Speicher und Laufzeit:** gemessen am 01.01.2027 mit 20 000 Belegen zu je 8 Positionen (160 000 Buchungen bilden, Buchungsstapel und Datei „Positionen“ schreiben, ohne Datenbank): 6,1 s, Spitze 9,5 MB. Der Buchungsstapel war 31 MB groß, die Datei „Positionen“ 17 MB. Mit einer Position je Beleg: 1,3 s, 9,6 MB. Der Speicher wächst nicht mit der Zahl der Belege.

## Konsole

```bash
bin/console nuevo5:datev:settings                      # Einstellungen als JSON
bin/console nuevo5:datev:settings --chart SKR04 --set active=true --set consultantNumber=1234567 --set clientNumber=10001
bin/console nuevo5:datev:export --month 2026-11 --preview -v --show-errors
bin/console nuevo5:datev:export --month 2026-11 --copy-to /pfad   # Probeexport
bin/console nuevo5:datev:export --month 2026-11 --final           # endgültig
bin/console nuevo5:datev:status [--json]               # Stand und OSS; Exit-Code 2 ab der Warnstufe
bin/console nuevo5:datev:unlock                        # Liste der endgültigen Exporte
bin/console nuevo5:datev:unlock 12 --reason "…"        # endgültigen Export aufheben
bin/console nuevo5:datev:protocol 12 --copy-to /pfad [--lang en]   # Übergabeprotokoll (PDF) und Liste der Belege (CSV)
bin/console nuevo5:datev:protocol 12 --check           # Dateien und Belege vergleichen; Exit-Code 2 bei Abweichung
bin/console nuevo5:datev:cleanup [--days N] [--force]
bin/console nuevo5:datev:oss-rules [--json]            # Steuerregeln je EU-Land mit dem mitgelieferten Stand vergleichen
bin/console nuevo5:datev:oss-rules --apply standard    # Normalsatz für alle Länder übernehmen (nur vorbelegte Regeln)
bin/console nuevo5:datev:oss-rules --country AT --tax-group 4 --rate 10   # einen Satz übernehmen
bin/console nuevo5:datev:oss-rules --on | --off        # OSS anwenden bzw. nicht mehr anwenden
```

Auf der Konsole wird der Lauf ebenfalls der Hintergrundverarbeitung übergeben; der Befehl arbeitet ihn dann selbst mit dem gemeinsamen Ausführer ab, ohne Zeitlimit, und wartet, solange ein anderer Ausführer arbeitet. Mit `-v` zeigt er den Fortschritt und den Speicher. `--no-wait` legt den Lauf nur an; fertig wird er dann durch Cronjob oder `nuevo5:runs:work`.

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
  - Nur Belege, die nicht steuerfrei sind und in ein anderes EU-Land geliefert wurden. Es zählt das mit dem Beleg gespeicherte Land, bei älteren Belegen das der Bestellung.
  - Netto in Euro, je Kalenderjahr, für Vorjahr und laufendes Jahr.
  - Firmenkunden ohne USt-IdNr. zählen mit, weil der Shop sie nicht von Privatkunden unterscheiden kann. Elektronische Dienstleistungen werden nicht getrennt gezählt.
- **Warnung:** ab der Warnstufe, beim Überschreiten und wenn das Vorjahr über der Schwelle lag.
  - Sie erscheint in der Vorschau bzw. auf der Exportseite, auf der Einstellungsseite mit Balken und Zahl und auf der Startseite des neuen Backends, solange der DATEV-Export eingeschaltet ist.
  - Dazu kommt `bin/console nuevo5:datev:status`.
- **Steuerberechnung:** Die Anzeige allein ändert nichts an der Steuerberechnung. Die Sätze der Bestimmungsländer kommen aus den Steuerregeln je Land (Einstellungen > Steuern). Fehlt für ein Land mit Umsätzen die Regel, weist die Anzeige darauf hin.

## OSS-Steuerregeln

Der Shop rechnet nicht von selbst mit den Sätzen anderer Länder. Die Steuerregeln je Land pflegt der Betreiber. Damit das leicht geht, sind sie mit dem aktuellen Stand vorbelegt.

- **Was vorbelegt ist (Migration 3192):**
  - Für jedes EU-Land außer Deutschland eine Steuerregel mit dem Normalsatz des Landes.
  - Für jede Steuergruppe mit 19 % und jede Kundengruppe. Name „OSS-Vorbelegung <Land>“.
  - **Zunächst ausgeschaltet.** Die Steuerberechnung ändert sich dadurch nicht.
  - Wo es schon eine Regel gibt (Land, Steuergruppe, Kundengruppe, ohne Bundesland), wird nichts angelegt.
- **OSS anwenden:** Schalter auf der Einstellungsseite (Abschnitt OSS, mit Rückfrage und Info-Symbol) oder `nuevo5:datev:oss-rules --on`. Er legt fehlende vorbelegte Regeln an und schaltet alle vorbelegten Regeln ein. Ausschalten stellt den deutschen Satz wieder her. Jede Änderung steht im DATEV-Protokoll.
- **Eigene Regeln** werden nie geändert oder geschaltet. Als vorbelegt gelten nur Regeln, die die Migration oder dieser Abschnitt angelegt hat.
- **Vergleich:** Die Tabelle auf der Einstellungsseite und `nuevo5:datev:oss-rules` zeigen je Land und Steuergruppe den mitgelieferten Satz, die Regeln des Shops je Kundengruppe (eigene, ausgeschaltete) und den Status: entspricht dem Stand, keine Regel, nicht für alle Kundengruppen, weicht ab. „Übernehmen“ setzt den mitgelieferten Satz bei den vorbelegten Regeln und legt fehlende an.
- **Ermäßigte Steuergruppe (7 %):** Hier gibt es keinen einheitlichen Satz; welche Waren ermäßigt sind, regelt jedes Land selbst. Die ermäßigten Sätze des Landes stehen nur als Vorschlag in einer Auswahl mit dem Hinweis „je Ware prüfen“. Nichts wird ohne deine Auswahl gesetzt.
- **Was du prüfen musst:**
  - ermäßigte Sätze je Ware und Land;
  - Sonderfälle: regionale Sätze (z. B. Azoren, Madeira, Kanaren, Åland), Waren mit Sondersätzen, Firmenkunden;
  - Satzänderungen: Der mitgelieferte Stand ändert sich nur mit einem Update des Shops. Bitte die Sätze regelmäßig prüfen und bei Änderungen selbst anpassen.
- **Quelle der Sätze:** Europäische Kommission, „Your Europe“, Seite „VAT rules and rates“, Tabelle der Mehrwertsteuersätze der EU-Länder, Stand „Last checked: 13/07/2026“, gelesen am 20.12.2026 (europa.eu). Die Datenbank TEDB der Kommission war am 20.12.2026 nicht erreichbar. Griechenland heißt dort EL, im Shop GR. Die Tabelle liegt im Code (`OssVatRates`), mit Quelle und Stand.
- **Keine Steuerberatung:** Ob und ab wann OSS gilt und welche Sätze für deine Waren richtig sind, klärst du mit deiner Steuerberatung.

## Quellen

- DATEV Developer Portal (developer.datev.de), DATEV-Format:
  - Einstieg;
  - Musterdatei `EXTF_Buchungsstapel.csv`: Kopf mit 31 Feldern, Version 700, Kategorie 21, Formatversion 13;
  - Dok.-Nr. 1003221 „Formatbeschreibung Buchungsstapel“: 125 Felder, Zeichensatz, Feldlängen, Belegfeld 1, Kurs, Leistungsdatum, Beleglink;
  - Formatbeschreibung „Debitoren/Kreditoren“ (Kategorie 16, Formatversion 5, 254 Felder) und „Anhang > Format-Kategorie“;
  - „XML-Schnittstelle online“: Document-Package, document.xml, Beleglink.
- DATEV-Kontenrahmen SKR 03 (Art.-Nr. 11174) und SKR 04 (Art.-Nr. 11175), gültig für 2026 (datev.de).
- Europäische Kommission, Your Europe, „VAT rules and rates“ (Stand 13.07.2026): Mehrwertsteuersätze der EU-Länder.
- § 3c UStG (Ort der Lieferung beim Fernverkauf), § 3 Abs. 13 bis 15 UStG (Gutscheine), § 13b UStG (Reverse Charge Inland).

## Grenzen und offene Fragen

- **Zusatzfelder:** Menge, Artikelnummer und volle Bezeichnung stehen nicht in eigenen Feldern des Buchungsstapels. Namen und Plätze der Felder „Zusatzinformation“ und „Stück“ sind bekannt, ihre Längen und Regeln aber nicht belegt; ein falscher Wert könnte den Import verhindern.
- **Nicht enthalten:** keine Finanzbuchhaltung im Shop; keine direkte Übertragung an DATEV; Zahlungen und Verrechnung mit Zahlungsanbietern sind nicht enthalten.
- **Belegpaket:** gegen das XML-Schema geprüft, aber noch nicht mit DATEV Belegtransfer hochgeladen; bitte den ersten Upload mit der Steuerberatung testen.
- **E-Rechnungen (XML):** eigene ZIP-Datei; noch nicht mit DATEV hochgeladen. Ob eine XRechnung im Belegpaket angenommen, angezeigt und mit der Buchung verknüpft wird, ist offen.
- **OSS-Steuerregeln:** nur der Normalsatz ist vorbelegt; ermäßigte Sätze, regionale Sätze und Satzänderungen pflegt der Betreiber.
- **Mit der Steuerberatung abzustimmen:**
  - die Konten (alle sind Vorschläge), besonders Einzweckgutscheine und Reverse Charge Inland, falls sie vorkommen;
  - ob eine Buchung je Position und der Buchungstext ohne Kundennamen so passen;
  - ob Gutschriften auf das Erlöskonto (Standard) oder auf eigene Konten gehen;
  - steuerfreie Umsätze im Inland;
  - das Leistungsdatum (Standard aus, dann gilt das Belegdatum);
  - ab wann OSS angewendet wird und welche Sätze für die eigenen Waren gelten.
