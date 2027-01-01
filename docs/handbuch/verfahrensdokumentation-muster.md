<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Muster: Verfahrensdokumentation für den Onlineshop als Vorsystem der Finanzbuchhaltung

Das Muster beschreibt, wie im Onlineshop Belege entstehen, geschützt, an die Buchhaltung übergeben und aufbewahrt werden. Was nuevo5 macht, ist schon beschrieben; deine eigenen Abläufe ergänzt du. Es ist ausdrücklich **kein Handbuch für die gesamte Buchführung**: Kontierung im Buchhaltungsprogramm, Festschreibung der Buchungen, Auswertungen, Abschlüsse und Steuererklärungen gehören nicht hinein.

*English summary at the end.*

**Die Steuerberatung hat das Muster noch nicht geprüft.** Es ist keine Steuer- oder Rechtsberatung und erfüllt die GoBD nicht von selbst. Entscheidend ist, dass die Beschreibung zu deinen tatsächlichen Abläufen passt. Lass deine Fassung prüfen.

## So benutzt du das Muster

1. Kopiere den Text ab „Verfahrensdokumentation“ in ein eigenes Dokument.
2. Fülle alle Stellen in `[eckigen Klammern]` aus. Bei „☐“ kreuzt du an, was zutrifft.
3. Streiche, was du nicht nutzt, und ändere jeden Satz, der bei dir nicht stimmt.
4. Trage keine Passwörter oder Schlüssel ein. Nenne nur, wo sie verwahrt werden.
5. Lege die geprüfte Fassung mit Datum ab. Jede Änderung ist eine neue Fassung; die alten bewahrst du auf.

Beachte vorher (Stand 01.01.2027, Vorabversion):

- **Ältere Belege:** Bis zum 30.12.2026 ließen sich Belege im klassischen Backend löschen und überschreiben, solange sie nicht endgültig exportiert waren. Belege aus dieser Zeit haben keine Prüfsumme und stehen nicht mit ihrer Erstellung im Protokoll. Halte fest, seit wann du die neue Version einsetzt (Abschnitt 4.1).
- **Ältere Exporte:** Endgültige Exporte aus der Zeit vor dem Nachweis haben keinen gespeicherten Abgleich und keine Prüfsummen je Beleg. Die Seite „Nachweis“ sagt, was fehlt.
- **Ab Version 1.0:** Mehrere Teilstornos zu einer Rechnung (Abschnitt 3.3) gibt es erst ab dieser Version. Nutzt du eine ältere, streiche den Absatz.

---

# Verfahrensdokumentation

**Teilbereich:** Onlineshop als Vorsystem der Finanzbuchhaltung

| Angabe | Inhalt |
|---|---|
| Unternehmen | `[Name, Rechtsform, Anschrift]` |
| Steuernummer / USt-IdNr. | `[…]` |
| Shops und Adressen | `[z. B. www.beispiel.de]` |
| Fassung, Stand, gültig ab | `[1.0, TT.MM.JJJJ, TT.MM.JJJJ]` |
| Verantwortlich für dieses Dokument | `[Name, Funktion]` |
| Freigegeben von | `[Name, Datum]` |
| Steuerberatung | `[Kanzlei, Ansprechperson; geprüft am … / noch nicht geprüft]` |

## 1. Überblick

### 1.1 Zweck und Umfang

Dieses Dokument beschreibt den Weg von der Bestellung im Onlineshop bis zur Übergabe der Belege an die Buchhaltung und ihrer Aufbewahrung.

**Systemgrenze:** nuevo5 ist das vorgelagerte System der Finanzbuchhaltung. Es nimmt Bestellungen an, erstellt Rechnungen und Korrekturbelege, schützt sie vor Änderungen und übergibt sie. Der Shop führt keine Bücher. Übernahme, Prüfung, Zuordnung und Festschreibung der Buchungen, Finanzbuchhaltung, Auswertungen und Abschlüsse liegen außerhalb. Dafür gilt: `[Verfahrensdokumentation der Buchhaltung / Kanzlei]`.

**Die Verantwortung des Shopbetriebs endet nicht mit dem Klick auf „Exportieren“.** Sie endet erst, wenn nachgewiesen ist, dass die Übergabe vollständig war und der Import geklärt ist (Abschnitt 6).

| Thema | nuevo5 (dieses Dokument) | Externe Buchhaltung |
|---|---|---|
| Bestellungen | ja | nein |
| Rechnungsstellung | ja | Übernahme |
| Belegkorrekturen | ja | buchhalterische Verarbeitung |
| Zahlungsstatus | ja | Zahlungsabgleich |
| DATEV-/Buchhaltungsexport | ja | Import |
| Vollständigkeit des Exports | ja | Importkontrolle |
| Festschreibung | Exportstatus dokumentieren | ja |
| Kontenrahmen | Exportzuordnung beschreiben | buchhalterische Freigabe |
| Jahresabschluss | nein | ja |
| Steuererklärungen | nein | ja |

Ebenfalls nicht beschrieben: `[z. B. Kasse, Einkauf, Lohn, eingehende Rechnungen]`.

### 1.2 Systeme

| Aufgabe | System | Anbieter / Betrieb |
|---|---|---|
| Onlineshop, Belege, Export | nuevo5 `[Version]` | `[Hosting-Anbieter, Standort]` |
| Zahlungen | `[PayPal, Mollie, …]` | `[…]` |
| Warenwirtschaft, Versand | `[Name oder „keine“]` | `[…]` |
| **Nachgelagert:** Buchhaltungsprogramm | `[z. B. DATEV]` | `[Kanzlei / selbst]` |
| Archiv | `[…]` | `[…]` |

Plugins, die Bestellungen, Belege oder Zahlungen verändern: `[Name, Version, Zweck]`.

### 1.3 Zuständigkeiten

| Aufgabe | Zuständig | Vertretung |
|---|---|---|
| Bestellungen, Rechnungen und Korrekturen | `[…]` | `[…]` |
| Export, Übergabe und Nachweis | `[…]` | `[…]` |
| Benutzer und Rechte im Shop | `[…]` | `[…]` |
| Updates, Datensicherung, Archiv | `[…]` | `[…]` |
| Import, Prüfung und Festschreibung der Buchungen (extern) | `[Kanzlei / Buchhaltung]` | `[…]` |

## 2. Bestellung, Steuer und Zahlung

**Bestellung.** Der Shop speichert Positionen, Preise, Steuersätze, Anschriften, Zahlungsart, Versandart und Zeitpunkt und vergibt eine Bestellnummer. Weitere Wege, auf denen Bestellungen entstehen: `[Telefon, Marktplatz, Schnittstelle oder „keine“]`.

**Preise und Steuer.** Preise und Steuersätze kommen aus dem Artikel, der Steuergruppe und den Steuerregeln je Land und Kundengruppe. Jede Position behält den Steuersatz, mit dem bestellt wurde. Die Steuersätze hat festgelegt und geprüft: `[Name, Datum]`; geprüft werden sie `[jährlich / bei Gesetzesänderungen]`.

Steuer auf Versandkosten bei mehreren Steuersätzen: `[Einstellung der Versandart]`.

Verkäufe an Privatkunden in anderen EU-Ländern: ☐ keine ☐ unter der Lieferschwelle mit deutscher Steuer ☐ mit der Steuer des Bestimmungslandes (OSS). Die Schwelle überwacht: `[Name, wie]`.

**Zahlung.** Der Shop führt den Zahlungsstatus. Den Abgleich mit Bank und Zahlungsanbietern macht die Buchhaltung.

| Zahlungsart | Wann gilt die Bestellung als bezahlt? | Wer prüft das? |
|---|---|---|
| `[Vorkasse]` | `[Eingang auf dem Bankkonto]` | `[…]` |
| `[PayPal]` | `[automatisch durch das Plugin]` | `[…]` |

Änderungen des Bestell- und Zahlungsstatus hält der Statusverlauf der Bestellung fest, wenn sie über den Shop erfolgen.

## 3. Rechnungen und Korrekturbelege

### 3.1 Entstehung

Auslöser: ☐ von Hand je Bestellung ☐ Stapelverarbeitung ☐ automatisch durch `[Plugin / Schnittstelle]`. Zeitpunkt: `[z. B. beim Versand]`. Die Vorschau prüft `[Name / Funktion]`: `[z. B. Anschrift, Steuersatz, Leistungsdatum]`.

Beim Erstellen geschieht in einem Zug:

1. Der Shop legt den Beleg mit Betrag und Zeitpunkt der Erstellung an. Kunde, Positionen, Preise und Steuer kommen aus der Bestellung.
2. Er vergibt die nächste Nummer aus dem Nummernkreis der Belegart.
3. Er schreibt das PDF und, falls eingeschaltet, die E-Rechnung (XML).
4. Er speichert die Positionen des Belegs mit Menge, Netto, Steuersatz und Brutto. Korrekturbelege und Export lesen diese Werte, auch wenn sich die Bestellung später ändert.
5. Er speichert die Prüfsummen (SHA-256) der Dateien und einen Eintrag im Protokoll der Belege.

**Datum auf dem Beleg:** Vorbelegt ist der Tag der Erstellung; wer den Beleg erstellt, kann ein anderes Datum wählen. Es steht auf dem PDF und in der E-Rechnung und wird mit dem Beleg gespeichert, bei uns seit `[Datum des Updates]`. Für den Exportzeitraum und die Buchung zählt immer der Tag der Erstellung. Weichen beide ab, weisen Vorschau und Export darauf hin. Bei uns gilt: ☐ Es wird kein anderes Datum gewählt. ☐ Ein anderes Datum ist erlaubt, wenn `[Fälle, abgestimmt mit der Steuerberatung]`; `[Name]` meldet es der Buchhaltung.

Scheitert ein Schritt, entsteht kein Beleg und die Nummer bleibt frei. Eine Vorschau verbraucht keine Nummer. Plugins, die Belege auf einem eigenen Weg erstellen, können davon abweichen: `[Plugin und Vorgehen oder „keine“]`.

Der Kunde erhält die Rechnung: ☐ per E-Mail ☐ im Kundenkonto ☐ in Papierform.

### 3.2 Nummernkreise

| Beleg | Nummernkreis | Beginn |
|---|---|---|
| Rechnung | `[…]` | `[…]` |
| Gutschrift | `[…]` | `[…]` |
| Stornorechnung | `[…]` | `[…]` |

Stornorechnungen haben immer eine eigene Nummer und nennen die stornierte Rechnung; das gilt bei uns seit `[Datum des Updates]`. Ohne Rechnung erstellt der Shop keine Stornorechnung. Ausnahme: ☐ Das Plugin `[Name]` erstellt Belege nach eigenen Regeln. ☐ Ältere Stornorechnungen ohne Rechnung: `[Nummern / keine]`. Das neue Backend lässt nicht zu, dass ein solcher Nummernkreis unter eine vergebene Nummer gesenkt wird. Fehlende Nummern zeigen Vorschau und Nachweis des Exports. Den Grund klärt `[Name]` und hält ihn fest in `[Ablageort]`.

### 3.3 Korrekturen

Ein ausgestellter Beleg wird nicht geändert und nicht gelöscht. Fehler und Rücksendungen werden mit einem neuen Beleg berichtigt.

| Fall | Vorgehen | Zuständig |
|---|---|---|
| Rechnung ist falsch | Stornorechnung, danach `[neue Bestellung mit neuer Rechnung / …]` | `[…]` |
| Ganze Bestellung wird rückgängig gemacht | Stornorechnung | `[…]` |
| Teil der Ware kommt zurück | `[Teilstorno / Teilgutschrift]` über die zurückgesandten Positionen und Mengen | `[…]` |
| Weitere Rücksendung zur selben Rechnung | weiterer Teilbeleg bis zur Obergrenze | `[…]` |

**Mehrere Teilbelege (ab Version 1.0):** Kommt Ware nach und nach zurück, entsteht zu einer Rechnung je Rücksendung ein eigener Teilstorno oder eine eigene Teilgutschrift. Jeder Beleg hat eine eigene Nummer, nennt die Rechnung und enthält nur die betroffenen Positionen. **Obergrenze:** Alle Korrekturen zusammen ergeben nie mehr, als berechnet wurde. Der Shop zeigt, was noch offen ist. Bei Rechnungen von vor dem `[Datum des Updates]` geht das nur, wenn die Bestellung noch genau den Rechnungsbetrag hat. Den Lagerbestand bucht `[Name, System]`; der Shop ändert ihn dabei nicht.

Korrekturbelege gehören in den Export des Zeitraums, in dem sie erstellt werden, auch wenn auf dem Beleg ein anderes Datum gewählt wurde. Der Grund der Korrektur steht: `[z. B. im internen Kommentar der Bestellung]`. Die Erstattung veranlasst: `[Name, System]`.

### 3.4 E-Rechnung

☐ Der Shop erstellt keine E-Rechnungen. ☐ E-Rechnungen sind eingeschaltet seit `[Datum]`.

Die XML steckt im PDF (ZUGFeRD) oder liegt als eigene Datei vor, zum Beispiel als XRechnung. Vor dem Schreiben prüft der Shop die Pflichtangaben. Fehlen Angaben, entsteht nur das PDF; `[Name]` prüft das `[wann / wie]`.

## 4. Unveränderbarkeit der Shopbelege

### 4.1 Technischer Schutz

Der Schutz gilt ab dem Erstellen, unabhängig vom Export, bei uns seit `[Datum des Updates]`.

- **Kein Löschen, kein Überschreiben:** Rechnungen, Gutschriften, Stornorechnungen und eigene Belegarten lassen sich in beiden Backends weder löschen noch neu erzeugen. Eine Bestellung mit solchen Belegen lässt sich nicht löschen. Lieferscheine sind ausgenommen.
- **Plugins und Schnittstellen:** Das Datenmodell des Shops lehnt Löschen ab, ebenso Änderungen an Nummer, Datum, Betrag, Art, Bestellung, Kunde und Datei.
- **Prüfsummen:** Zu PDF, XML und Positionen ist die SHA-256-Prüfsumme vom Erstellen gespeichert. Weicht eine Datei ab, zeigt es die Bestellseite. Alle Belege mit Prüfsumme prüft `bin/console nuevo5:documents:verify`, ältere ohne Prüfsumme nicht; das macht `[Name]` `[monatlich]`.
- **Fehlende Datei:** Der Shop erstellt das PDF eines vorhandenen Belegs nicht neu. Es wird aus einer Sicherung wiederhergestellt.
- **Protokoll der Belege:** Es nennt, wer einen Beleg wann erstellt, versendet, geöffnet oder heruntergeladen und endgültig an DATEV exportiert hat.

**Grenze:** Wer direkten Zugriff auf Server oder Datenbank hat, kann Daten und Dateien ändern. Auch ein Plugin mit eigenen Datenbankbefehlen kann das. Der Shop verhindert und protokolliert das nicht; eine geänderte Datei fällt durch die Prüfsumme auf. Der Shop ist kein revisionssicheres Archiv (Abschnitt 7).

### 4.2 Arbeitsanweisung

1. Vor dem Erstellen wird die Vorschau geprüft, auch das Datum auf dem Beleg (Abschnitt 3.1). Ein falscher Beleg wird mit einem Korrekturbeleg berichtigt.
2. Positionen, Beträge und Anschriften einer Bestellung werden nach der Rechnung nicht mehr geändert. `[Ausnahmen]`
3. Dateien und Datenbank werden nicht direkt auf dem Server geändert. Ausnahmen dokumentiert `[Name]` in `[…]`.

Bekannt gegeben am `[Datum]`, bestätigt von: `[Namen / Ablageort]`.

## 5. Benutzer, Rechte und Protokolle

- Jede Person hat ein eigenes Benutzerkonto und nur die Rechte, die sie braucht. Neue Benutzer und Rollen genehmigt: `[Name]`.
- Wer das Unternehmen verlässt, wird am letzten Arbeitstag deaktiviert. Die Rechte prüft `[Name]` `[einmal im Jahr]`.

| Rolle | Darf | Personen |
|---|---|---|
| `[Buchhaltung]` | `[Belege ansehen, DATEV: Lesen, Exportieren, Endgültig exportieren]` | `[…]` |
| `[Versand]` | `[Bestellungen bearbeiten, Lieferscheine]` | `[…]` |
| `[Administration]` | `[alles]` | `[…]` |

Endgültige Exporte aufheben (Recht „Endgültige Exporte aufheben“) darf nur: `[Name]`.

| Protokoll | Inhalt | Aufbewahrung |
|---|---|---|
| Protokoll der Belege | wer einen Beleg wann erstellt, versendet, geöffnet, heruntergeladen und exportiert hat; bei Lieferscheinen auch das Löschen | `[10]` Jahre ab Ende des Kalenderjahres, mindestens 8 (Grundeinstellungen > Log) |
| Protokoll des DATEV-Exports | geänderte Einstellungen, endgültige, fehlgeschlagene, abgebrochene und vor dem Ende gelöschte Exporte, Downloads, Aufhebungen mit Grund, Importbestätigungen | wird vom Shop nicht gelöscht |
| Statusverlauf der Bestellung | Änderungen des Bestell- und Zahlungsstatus | mit der Bestellung |
| Backend-Protokoll | wer was geändert hat, ohne die Werte | `[Tage]`, ab Werk 30 (Grundeinstellungen > Log) |

Die Protokolle enthalten Benutzernamen und gehören ins Verzeichnis der Verarbeitungstätigkeiten.

## 6. Export und Übergabe

Dieser Abschnitt endet mit der Übergabe. Die Verarbeitung im Buchhaltungsprogramm beschreibt `[Dokument der Buchhaltung / Kanzlei]`.

### 6.1 Ablauf

Weg: ☐ DATEV-Export des Shops ☐ `[Plugin / Schnittstelle]`. Rhythmus: `[monatlich bis zum …]`. Zuständig: `[Name]`.

1. **Vorschau** für den abgeschlossenen Monat. `[Name]` klärt Belege mit Fehlern, Hinweise, fehlende Dateien und fehlende Belegnummern.
2. **Endgültiger Export.** Der Shop erzeugt den Buchungsstapel, die Datei mit allen Positionen und je nach Auswahl Debitoren, Belegpaket (PDF) und E-Rechnungen (XML). Er vermerkt die Belege als übergeben, damit kein späterer Export sie noch einmal enthält. Hat ein Beleg einen Fehler, scheitert der ganze Export und kein Beleg gilt als übergeben. Hinweise halten ihn nicht auf.
3. **Nachweis sichern.** `[Name]` öffnet „Nachweis“, prüft den Abgleich und legt Übergabeprotokoll (PDF) und Liste der Belege (CSV) ab in `[…]`.
4. **Übergabe** der Dateien an `[Kanzlei / DATEV Unternehmen online]` über `[Weg]`, zusammen mit dem Übergabeprotokoll.
5. **Importbestätigung.** Die Buchhaltung meldet Datum, Anzahl und Summe. `[Name]` trägt sie im Shop ein. Abweichungen klärt `[Name]` bis `[Frist]`.

**Jede Position einzeln:** Jede Bestellposition eines Belegs wird als eigene Buchung übergeben, ebenso Versandkosten, Rabatte, Zuschläge und Gutscheine. Der Shop fasst nichts zusammen. Die Beträge sind die mit dem Beleg gespeicherten. Die Datei `Positionen_<Zeitraum>.csv` enthält alle Positionen jedes Belegs. Positionen zu 0 Euro, zum Beispiel Gratisartikel, nimmt DATEV nicht als Buchung an; sie stehen nur in dieser Datei, gekennzeichnet mit „nein“.

**Endgültig heißt nicht festgeschrieben:** Der Shop hält nur den Stand des Exports fest. Die Buchungen schreibt `[Kanzlei / Buchhaltung]` im Buchhaltungsprogramm fest, `[wann]`. Die Datei setzt das Festschreibungskennzeichen für DATEV nicht (Wert 0).

### 6.2 Nachweis der Übergabe

| Frage | Wo steht die Antwort im Shop? |
|---|---|
| Welche Daten und Belege wurden exportiert? | „DATEV-Export“ > „Nachweis“; jeder Beleg mit Nummer, Tag der Erstellung, Datum auf dem Beleg, Betrag und Prüfsummen der übergebenen Dateien in der Liste der Belege (CSV) |
| Wann wurde exportiert? | Nachweis, „Was wurde wann übergeben?“, mit Benutzer; Downloads im Protokoll |
| Welcher Zeitraum war betroffen? | Nachweis und Liste „Endgültige Exporte“ |
| Welche Dateien wurden erzeugt? | Nachweis, „Welche Dateien wurden erzeugt?“, mit Name, Größe und SHA-256 |
| Gab es Fehler oder fehlende Belege? | Nachweis, „Gab es Hinweise oder fehlende Dateien?“ und „Nicht übergeben“; fehlgeschlagene Exporte im Protokoll der Seite „DATEV-Export“ |
| Wurde ein Export wiederholt oder aufgehoben? | Nachweis, „Wurde der Export wiederholt oder aufgehoben?“, mit Grund und Verweis auf den vorigen und den erneuten Export; fehlt die Liste eines älteren Exports, steht dort „nicht feststellbar“ |
| Wie lässt sich die Vollständigkeit der Übergabe nachweisen? | Nachweis, „Ist alles dabei?“: im Shop vorhanden = dieser Export + früher übergeben + nicht übergeben, je Belegart mit Anzahl und Summe, dazu fehlende Belegnummern; Gegenprobe durch die Importbestätigung |

Der Nachweis wird mit dem Export gespeichert und ändert sich danach nicht. „Jetzt prüfen“ vergleicht ihn mit den Exportdateien sowie Nummer, Datum und Betrag der Belege von heute. Grenzen: Ein Download im Protokoll belegt nicht, dass die Datei angekommen ist. Nummern mit Buchstaben und gemeinsam genutzte Nummernkreise prüft der Shop nicht auf Lücken; das macht `[Name, wie]`. Eigene Belegarten, zum Beispiel Anzahlungsrechnungen, übergibt der Export nicht; der Nachweis nennt sie unter „Nicht übergeben“. Sie gehen zur Buchhaltung über `[Weg]`.

### 6.3 Aufheben und erneut übergeben

Einen endgültigen Export hebt nur auf, wer das Recht dazu hat, und nur mit Grund. Die Belege bleiben unverändert und gehen mit dem nächsten Export erneut hinaus. Vorher spricht `[Name]` mit der Buchhaltung ab, was mit dem ersten Import geschieht, sonst wird doppelt gebucht: `[Vorgehen]`.

### 6.4 Exportzuordnung

Der Shop ordnet jedem Steuerfall ein Konto zu, ☐ SKR 03 ☐ SKR 04. Die vorbelegten Konten sind Vorschläge. Buchhalterisch freigegeben hat die Zuordnung: `[Kanzlei, Datum, Anlage]`. Änderungen werden vorher abgestimmt.

### 6.5 Zahlungen

Der Export enthält **keine Zahlungen**, Auszahlungen oder Gebühren. Die Buchhaltung erhält sie getrennt:

| Anbieter | Bericht | Rhythmus | Weg zur Buchhaltung |
|---|---|---|---|
| `[PayPal]` | `[Transaktionen und Gebühren]` | `[monatlich]` | `[…]` |
| `[Bank]` | `[Kontoauszug]` | `[…]` | `[…]` |

## 7. Aufbewahrung und Archivierung der Shopbelege

Dieser Abschnitt gilt für Belege, Protokolle und Exporte des Shops. Bücher, Buchungen und Abschlüsse bewahrt die Buchhaltung nach eigenen Regeln auf.

| Unterlagen | Frist | Grundlage |
|---|---|---|
| Rechnungen und andere Buchungsbelege | 8 Jahre | § 147 Abs. 3 AO, § 14b Abs. 1 UStG |
| Arbeitsanweisungen und Organisationsunterlagen, auch diese Verfahrensdokumentation | 10 Jahre | § 147 Abs. 1 Nr. 1 und Abs. 3 AO |
| Geschäftsbriefe, auch E-Mails mit Kunden zu einem Auftrag | 6 Jahre | § 147 Abs. 3 AO |
| Buchungsstapel, Übergabeprotokoll, Liste der Belege | `[legt die Steuerberatung fest]` | `[…]` |

Die Frist beginnt mit dem Ende des Kalenderjahres, in dem die Unterlage entstanden ist. Sie läuft nicht ab, solange die Unterlagen für eine offene Steuerfestsetzung wichtig sind.

**Personenbezogene Daten:** Jeder Beleg behält Rechnungs- und Lieferanschrift in der Datenbank, wie sie beim Erstellen waren. Wird das Kundenkonto gelöscht, bleiben sie mit dem Beleg bis zum Ende der Aufbewahrungsfrist. Im Verzeichnis der Verarbeitungstätigkeiten und im Löschkonzept nennen.

**Archiv:** Belege und Exporte liegen zunächst im Shop; der Shop löscht Buchungsbelege und endgültige Exporte nicht von selbst. Dauerhaft aufbewahrt werden sie in `[Archivsystem / DATEV Unternehmen online]`, Schutz gegen Änderungen dort: `[…]`.

| Was | Wer | Wann | Wohin |
|---|---|---|---|
| Rechnungen, Gutschriften, Stornorechnungen (PDF) und eigene XML-Dateien. Bei E-Rechnungen ist die XML das Original. | `[…]` | `[monatlich]` | `[…]` |
| Exportdateien, Übergabeprotokoll, Liste der Belege | `[…]` | `[nach jedem endgültigen Export]` | `[…]` |
| Protokoll der Belege, Prüfsummen, Positionen und Anschriften (`s_nuevo5_document_log`, `s_nuevo5_documents`, `s_nuevo5_document_contents`, `s_nuevo5_document_positions`), Protokoll und Nachweise des Exports (`s_nuevo5_datev_*`) | `[…]` | `[mit der Datenbanksicherung; vor dem Abschalten des Shops eigener Export]` | `[…]` |
| E-Mails mit Kunden | `[…]` | `[…]` | `[…]` |

`[Name]` prüft `[einmal im Jahr]` an Stichproben, ob archivierte Belege vollständig und lesbar sind und zur Prüfsumme im Übergabeprotokoll passen. Bei einer Betriebsprüfung stellt `[Name]` die Daten bereit: `[wie]`. Nach Ablauf der Frist entscheidet `[Name]` über die Löschung, siehe `[Löschkonzept]`.

## 8. Technischer Betrieb

| Datensicherung | Wie oft | Wohin | Aufbewahrt |
|---|---|---|---|
| Datenbank | `[täglich]` | `[anderer Standort]` | `[…]` |
| Dateien mit Belegen und Exporten (`files/`, `var/datev/`) | `[…]` | `[…]` | `[…]` |
| Konfiguration und Schlüsseldatei (`config.php`, `config_secrets.php`) | `[…]` | `[getrennt und geschützt]` | `[…]` |

- Datenbank und Dateien stammen vom selben Zeitpunkt. Die Wiederherstellung wurde zuletzt geprüft am `[Datum, von wem]`. Eine Datensicherung ersetzt das Archiv nicht.
- Zugang zu Server und Datenbank haben: `[Namen / Dienstleister]`. Zugangsdaten sind verwahrt in `[Passwortverwaltung]`, Verträge in `[…]`.
- Exporte laufen im Hintergrund über `[Cronjob / Worker]`. Fällt Shop oder Export aus, gilt: `[Vorgehen, Ansprechperson]`. Störungen, die Belege betreffen, werden festgehalten in `[…]`.

**Versionen:** Vor Updates des Shops und der Plugins wird gesichert und `[in einem Testshop]` geprüft.

| Datum | Änderung (von Version, auf Version) | Geprüft | Freigegeben von |
|---|---|---|---|
| `[…]` | `[…]` | `[Rechnung, Korrektur, Export]` | `[…]` |

## 9. Interne Kontrollen

| Kontrolle | Hilfe im Shop | Wer | Wie oft | Nachweis |
|---|---|---|---|---|
| Zu jeder ausgelieferten Bestellung gibt es eine Rechnung | Bestellliste | `[…]` | `[monatlich]` | `[…]` |
| Datum auf dem Beleg und Tag der Erstellung stimmen überein oder die Abweichung ist geklärt | Hinweise in Vorschau und Nachweis | `[…]` | `[monatlich]` | `[…]` |
| Belegnummern sind lückenlos oder Lücken geklärt | Vorschau, Nachweis | `[…]` | `[monatlich]` | `[…]` |
| Dateien der Belege passen zu den Prüfsummen | `nuevo5:documents:verify` | `[…]` | `[monatlich]` | `[…]` |
| Jeder Monat ist endgültig exportiert, Anzahl und Summe stimmen überein | Nachweis | `[…]` | `[monatlich]` | Übergabeprotokoll |
| Nicht übergebene Belege sind auf anderem Weg übergeben | Nachweis, „Nicht übergeben“ | `[…]` | `[monatlich]` | `[…]` |
| Import ist bestätigt, Abweichungen sind geklärt | Nachweis, „Ist der Import bestätigt?“ | `[…]` | `[monatlich]` | Eintrag im Shop |
| Exportdateien sowie Nummer, Datum und Betrag der übergebenen Belege sind unverändert | „Jetzt prüfen“ oder `nuevo5:datev:protocol <Nr.> --check` | `[…]` | `[jährlich]` | `[…]` |
| Aufgehobene Exporte sind erneut übergeben und abgesprochen | Protokoll | `[…]` | `[monatlich]` | `[…]` |
| Rechte im Shop passen noch | Benutzer und Rollen | `[…]` | `[jährlich]` | `[…]` |
| Wiederherstellung einer Sicherung | – | `[…]` | `[jährlich]` | `[…]` |

Den Abgleich von Zahlungen, offenen Posten und gebuchten Umsätzen macht die Buchhaltung.

## 10. Änderungshistorie

| Fassung | Datum | Änderung | Von |
|---|---|---|---|
| 1.0 | `[…]` | Erste Fassung | `[…]` |

**Anlagen:** `[Exportzuordnung mit Freigabe]`, `[Muster von Rechnung, Gutschrift und Stornorechnung]`, `[Muster eines Übergabeprotokolls]`, `[Benutzer und Rollen]`, `[Handbuch des Shops in der eingesetzten Version]`, `[Verträge mit Dienstleistern]`.

---

## Quellen

- § 147 AO und § 14b UStG (gesetze-im-internet.de, gelesen am 27.12.2026).
- „Grundsätze zur ordnungsmäßigen Führung und Aufbewahrung von Büchern, Aufzeichnungen und Unterlagen in elektronischer Form sowie zum Datenzugriff (GoBD)“, Schreiben des Bundesministeriums der Finanzen vom 28.11.2019 in der jeweils geltenden Fassung, Abschnitt „Verfahrensdokumentation“. Die Gliederung ist ein eigener Vorschlag; der Abgleich mit der geltenden Fassung durch eine Steuerberatung steht aus (**zu verifizieren**).
- Funktionen des Shops: [DATEV-Export](./datev-export.md), [Handbuch](./STICHPUNKTE.md), [Belege](../backend/documents.md).

## English summary

Template in German for the procedural documentation that the German tax rules for electronic records (GoBD) ask for. It covers the online shop as the system before the accounting: orders, invoices, corrections, protection of documents, permissions, logs, export and handover with proof, retention, backups and controls. Importing, checking and finalising the bookings, financial statements and tax returns are outside. It has not been reviewed by a tax adviser and is not tax or legal advice.
