<!-- nuevo5 – Copyright (c) 2026 HQ GmbH and contributors – SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Muster: Verfahrensdokumentation für den Onlineshop

Eine Verfahrensdokumentation beschreibt, wie in einem Betrieb Belege entstehen, geprüft, weitergegeben und aufbewahrt werden. Die GoBD verlangen sie für Systeme, die steuerlich wichtige Daten verarbeiten. Dieses Muster deckt den Teil des Onlineshops ab. Was nuevo5 macht, ist schon beschrieben; deine eigenen Abläufe ergänzt du.

*English summary at the end.*

**Das Muster ist keine Steuer- oder Rechtsberatung.** Es ist nicht von einer Steuerberatung geprüft und macht einen Betrieb nicht von selbst GoBD-konform. Entscheidend ist, dass die Beschreibung zu deinen tatsächlichen Abläufen passt. Lass die fertige Fassung von deiner Steuerberatung prüfen.

## So benutzt du das Muster

1. Kopiere den Text ab „Verfahrensdokumentation“ in ein eigenes Dokument.
2. Fülle alle Stellen in `[eckigen Klammern]` aus. Bei „☐“ kreuzt du an, was zutrifft.
3. Streiche, was du nicht nutzt, zum Beispiel den DATEV-Export. Ändere jeden Satz, der bei dir nicht stimmt.
4. Trage keine Passwörter oder Zugangsschlüssel ein. Nenne nur, wo sie verwahrt werden.
5. Lege die geprüfte Fassung mit Datum ab. Bei jeder Änderung entsteht eine neue Fassung, die alten bewahrst du auf.

**Darauf solltest du vorher achten** (Stand 31.12.2026, Vorabversion):

- **Ältere Versionen:** Bis zum 30.12.2026 ließen sich Belege im bekannten Backend bis zum endgültigen DATEV-Export löschen und überschreiben. Stornorechnungen trugen ohne E-Rechnung die Nummer der Rechnung. Belege aus dieser Zeit haben keine Prüfsumme und stehen nicht mit ihrer Erstellung im Protokoll. Halte fest, seit wann du die neue Version einsetzt (Abschnitt 4.3).
- **Grenzen des Schutzes:** Der Shop verhindert Änderungen über beide Backends, die Schnittstellen und das Datenmodell. Plugins, die direkt in die Datenbank schreiben, und Personen mit Zugriff auf Server oder Datenbank kann er nicht aufhalten. Eine geänderte Datei fällt durch die Prüfsumme auf.
- **Protokoll der Belege:** Es wird ab Werk 10 Jahre nach dem Ende des Kalenderjahres gelöscht, wenn das Plugin „CronRefresh“ aktiv ist (Einstellung unter „Grundeinstellungen“ > „Log“). Stimme die Frist mit deiner Steuerberatung ab. Das Protokoll enthält Benutzernamen und gehört ins Verzeichnis der Verarbeitungstätigkeiten.
- **Backend-Protokoll:** Es wird ab Werk nach 30 Tagen gelöscht, wenn das Plugin „CronRefresh“ aktiv ist. Lege die Frist unter „Grundeinstellungen“ > „Log“ fest. Das Protokoll enthält personenbezogene Daten; die Frist gehört auch ins Verzeichnis der Verarbeitungstätigkeiten.
- **Archiv:** Der Shop ist kein revisionssicheres Archiv. Wer Zugriff auf den Server oder die Datenbank hat, kann Dateien ändern.

---

# Verfahrensdokumentation

**Teilbereich:** Onlineshop, Rechnungen und Übergabe an die Buchhaltung

| Angabe | Inhalt |
|---|---|
| Unternehmen | `[Name, Rechtsform, Anschrift]` |
| Steuernummer / USt-IdNr. | `[…]` |
| Shops und Adressen | `[z. B. www.beispiel.de]` |
| Fassung und Stand | `[1.0, TT.MM.JJJJ]` |
| Gültig ab | `[TT.MM.JJJJ]` |
| Verantwortlich für dieses Dokument | `[Name, Funktion]` |
| Freigegeben von | `[Name, Datum]` |
| Steuerberatung | `[Kanzlei, Ansprechperson]` |

## 1. Überblick

### 1.1 Zweck und Umfang

Dieses Dokument beschreibt den Weg von der Bestellung im Onlineshop bis zur Übergabe und Aufbewahrung der Belege. Nicht beschrieben sind hier: `[z. B. Kasse, Einkauf, Lohn, Finanzbuchhaltung]`. Dafür gelten: `[andere Dokumente]`.

### 1.2 Beteiligte Systeme

| Aufgabe | System | Anbieter / Betrieb |
|---|---|---|
| Onlineshop, Belege | nuevo5 `[Version]` | `[Hosting-Anbieter, Standort]` |
| Zahlungen | `[PayPal, Mollie, …]` | `[…]` |
| Warenwirtschaft | `[Name oder „keine“]` | `[…]` |
| Versand | `[…]` | `[…]` |
| Buchhaltung | `[z. B. DATEV]` | `[Kanzlei / selbst]` |
| Archiv | `[…]` | `[…]` |

Plugins, die Bestellungen, Belege oder Zahlungen verändern: `[Name, Version, Zweck]`.

### 1.3 Zuständigkeiten

| Aufgabe | Zuständig | Vertretung |
|---|---|---|
| Bestellungen prüfen und bearbeiten | `[…]` | `[…]` |
| Rechnungen, Gutschriften, Stornorechnungen erstellen | `[…]` | `[…]` |
| Zahlungen abgleichen | `[…]` | `[…]` |
| Übergabe an die Buchhaltung | `[…]` | `[…]` |
| Benutzer und Rechte im Shop | `[…]` | `[…]` |
| Updates, Datensicherung, Archiv | `[…]` | `[…]` |

## 2. Von der Bestellung bis zur Zahlung

### 2.1 Bestellung

Kunden bestellen im Onlineshop. Der Shop speichert Positionen, Preise, Steuersätze, Adressen, Zahlungsart, Versandart und Zeitpunkt und vergibt eine Bestellnummer aus dem Nummernkreis für Bestellungen. Der Kunde bekommt eine Bestätigung per E-Mail.

Weitere Wege, auf denen Bestellungen entstehen: `[Telefon, Marktplatz, Schnittstelle oder „keine“]`.

### 2.2 Steuersätze

Steuersätze und Steuerregeln je Land sind im Shop hinterlegt. Festgelegt und geprüft hat sie: `[Name, Datum]`. Geprüft werden sie `[jährlich / bei Gesetzesänderungen]`.

Verkäufe an Privatkunden in anderen EU-Ländern: ☐ keine ☐ unter der Lieferschwelle mit deutscher Steuer ☐ mit der Steuer des Bestimmungslandes (OSS). Die Schwelle überwacht: `[Name, wie]`.

### 2.3 Zahlung

| Zahlungsart | Wann gilt die Bestellung als bezahlt? | Wer prüft das? |
|---|---|---|
| `[Vorkasse]` | `[Eingang auf dem Bankkonto]` | `[…]` |
| `[PayPal]` | `[automatisch durch das Plugin]` | `[…]` |

Der Statusverlauf der Bestellung hält fest, wann sich der Bestell- oder Zahlungsstatus geändert hat.

## 3. Rechnungen

### 3.1 Erstellung

Rechnungen erstellt der Shop als PDF. Auslöser: ☐ von Hand je Bestellung ☐ Stapelverarbeitung ☐ automatisch durch `[Plugin / Schnittstelle]`. Zeitpunkt: `[z. B. beim Versand]`.

Die Rechnung übernimmt Kunde, Positionen, Preise und Steuern aus der Bestellung. Vor dem Versand prüft `[Name / Funktion]`: `[z. B. Anschrift, Steuersatz, Leistungsdatum]`.

Der Kunde erhält die Rechnung: ☐ per E-Mail ☐ im Kundenkonto ☐ in Papierform mit der Ware.

### 3.2 Nummernkreise

Rechnungen, Gutschriften und Stornorechnungen haben je einen eigenen Nummernkreis. Der Shop vergibt beim Erstellen die nächste Nummer. Eine Vorschau verbraucht keine Nummer; scheitert das Erstellen, bleibt die Nummer frei. Auf der Stornorechnung steht die Nummer der stornierten Rechnung.

Stornorechnungen haben eine eigene Nummer seit: `[Datum des Updates]`. Vorher trugen sie `[die Nummer der stornierten Rechnung / eine eigene Nummer, weil die E-Rechnung eingeschaltet war]`.

| Beleg | Nummernkreis | Beginn |
|---|---|---|
| Rechnung | `[…]` | `[…]` |
| Gutschrift | `[…]` | `[…]` |
| Stornorechnung | `[…]` | `[…]` |

Das neue Backend lässt nicht zu, dass ein Nummernkreis für Rechnungen, Gutschriften oder Stornorechnungen unter eine vergebene Nummer gesenkt wird. Änderungen verlangen dort das Passwort und werden protokolliert.

Fehlt eine Nummer, klärt `[Name]` den Grund und hält ihn hier fest: `[Ablageort der Liste]`.

### 3.3 E-Rechnung

☐ Der Shop erstellt keine E-Rechnungen. ☐ E-Rechnungen sind eingeschaltet seit `[Datum]`.

Bei eingeschalteter E-Rechnung erstellt der Shop zu Rechnungen, Gutschriften und Stornorechnungen zusätzlich eine XML-Datei. Sie steckt im PDF (ZUGFeRD) oder liegt als eigene Datei vor, zum Beispiel als XRechnung für Behörden. Vor dem Schreiben prüft der Shop die Pflichtangaben. Fehlen Angaben, entsteht nur das PDF; `[Name]` prüft das `[wann / wie]` und ergänzt die Angaben.

**Aufbewahrt wird das Original mit der XML**, nicht nur ein Ausdruck oder ein PDF ohne XML. Siehe Abschnitt 7.

### 3.4 Eingehende Rechnungen

Rechnungen von Lieferanten, Zahlungsanbietern und Dienstleistern verarbeitet der Shop nicht. Sie gehen ein über `[E-Mail-Adresse, Portal]` und werden abgelegt in `[…]`.

## 4. Korrekturen und Unveränderbarkeit

### 4.1 Grundsatz

Ein ausgestellter Beleg wird nicht geändert und nicht gelöscht. Fehler werden mit einem neuen Beleg berichtigt.

### 4.2 Korrektur

| Fall | Vorgehen | Zuständig |
|---|---|---|
| Rechnung ist falsch | Stornorechnung, danach `[neue Bestellung mit neuer Rechnung / …]` | `[…]` |
| Teil der Ware kommt zurück | `[z. B. Gutschrift über den Teilbetrag]` | `[…]` |
| Ganze Bestellung wird rückgängig gemacht | `[Stornorechnung / Gutschrift]` | `[…]` |

Zu einer Rechnung sind mehrere Stornorechnungen und Gutschriften möglich, zum Beispiel wenn Ware nach und nach zurückkommt. Jede hat eine eigene Nummer und nennt die Rechnung. Der Shop lässt zusammen nie mehr zu, als berechnet wurde, und zeigt, was noch offen ist. Bei Rechnungen von vor dem `[Datum des Updates]` geht das nur, wenn die Bestellung noch genau den Rechnungsbetrag hat. Den Lagerbestand bucht `[Name, System]`; der Shop ändert ihn dabei nicht.

Der Grund der Korrektur steht: `[z. B. im internen Kommentar der Bestellung]`. Die Erstattung an den Kunden veranlasst: `[Name, System]`.

### 4.3 Schutz im Shop

- **Beide Backends:** Rechnungen, Gutschriften, Stornorechnungen und eigene Belegarten lassen sich ab dem Erstellen weder löschen noch ein zweites Mal erzeugen. Bestellungen mit solchen Belegen lassen sich nicht löschen. Das gilt bei uns seit `[Datum des Updates]`. Lieferscheine sind ausgenommen.
- **Fehlende Datei:** Fehlt die PDF-Datei eines Belegs, erstellt der Shop sie nicht neu, weil der Inhalt abweichen könnte. Sie wird aus einer Sicherung wiederhergestellt.
- **Prüfsumme:** Beim Erstellen speichert der Shop eine Prüfsumme (SHA-256) der PDF- und XML-Datei. Weicht eine Datei später davon ab, zeigt das neue Backend es an der Bestellung. Auch die Positionen jedes neuen Belegs speichert er mit einer Prüfsumme. Alle Belege auf einmal prüft `bin/console nuevo5:documents:verify`; das macht `[Name]` `[monatlich]`.
- **DATEV-Export:** Die Festschreibung eines DATEV-Exports lässt sich nur mit einem eigenen Recht oder an der Konsole des Servers aufheben, jeweils mit Angabe eines Grundes. Die Belege werden dann noch einmal exportiert, bleiben aber unverändert. Der Shop protokolliert das. Bei uns darf das nur `[Name]`, nach Absprache mit der Steuerberatung.
- **Vollständigkeit beim DATEV-Export:** Mit der Auswahl „Beleg-PDFs und E-Rechnungen“ gibt der Shop die PDFs als Belegpaket aus und eigenständige E-Rechnungen (XML) in einer eigenen ZIP-Datei. Fehlt eine Datei, melden Vorschau und Export den Beleg; der Export läuft trotzdem weiter. Die Meldungen prüft `[Name]` vor dem endgültigen Export.

### 4.4 Arbeitsanweisung

Diese Regeln gelten für alle, die im Shop arbeiten:

1. Vor dem Erstellen wird die Vorschau geprüft. Ein falscher Beleg wird mit Stornorechnung oder Gutschrift berichtigt.
2. Positionen, Beträge und Anschriften einer Bestellung werden nach der Rechnung nicht mehr geändert. Der Shop verhindert das nicht; der Beleg bleibt dabei, wie er ist.
3. Das Recht zum Löschen von Dokumenten (`deleteDocument`) und von Bestellungen haben nur: `[…]`.
4. Dateien und Datenbank werden nicht direkt auf dem Server geändert. Ausnahmen dokumentiert `[Name]` in `[…]`.

Bekannt gegeben am `[Datum]`, bestätigt von: `[Namen / Ablageort der Bestätigungen]`.

## 5. Benutzer, Rechte und Protokolle

- Jede Person hat ein eigenes Benutzerkonto. Gemeinsame Konten gibt es nicht.
- Rechte werden über Rollen vergeben. Jede Person bekommt nur die Rechte, die sie braucht.
- Neue Benutzer und Rollen genehmigt: `[Name]`. Wer das Unternehmen verlässt, wird am letzten Arbeitstag deaktiviert.
- Die Rechte prüft `[Name]` `[einmal im Jahr]`.

| Rolle | Darf | Personen |
|---|---|---|
| `[Buchhaltung]` | `[Belege ansehen, DATEV-Export]` | `[…]` |
| `[Versand]` | `[Bestellungen bearbeiten, Lieferscheine]` | `[…]` |
| `[Administration]` | `[alles]` | `[…]` |

Protokolle im Shop:

| Protokoll | Inhalt | Aufbewahrung |
|---|---|---|
| Backend-Protokoll | wer was geändert hat, ohne die Werte | `[Tage]` |
| Protokoll der Belege | wer einen Beleg wann erstellt, versendet, geöffnet oder heruntergeladen und an DATEV exportiert hat; bei Lieferscheinen auch das Löschen | `[10]` Jahre ab Ende des Kalenderjahres |
| Statusverlauf der Bestellung | Änderungen des Bestell- und Zahlungsstatus | mit der Bestellung |
| DATEV-Protokoll | endgültige Exporte mit Zeitpunkt, Benutzer, Zeitraum, Anzahl und Prüfsumme der Datei, Aufhebungen mit Grund | dauerhaft im Shop |

Protokolle, die länger gebraucht werden, sichert `[Name]` `[wann, wohin]`.

## 6. Übergabe an die Buchhaltung

### 6.1 Weg

☐ DATEV-Export des Shops ☐ `[Plugin / Schnittstelle]` ☐ Belege einzeln oder als Sammel-PDF

Rhythmus: `[monatlich bis zum …]`. Zuständig: `[Name]`.

### 6.2 DATEV-Export

1. **Vorschau** für den abgeschlossenen Monat. Geprüft werden Belege mit Fehlern, Hinweise, Summen je Konto und Lücken in den Belegnummern. Die Lückenprüfung sieht nur Nummern ohne Buchstaben und nur den gewählten Zeitraum. Sie hält den Export nicht auf; Lücken klärt `[Name]`.
2. **Endgültiger Export.** Der Shop erzeugt den Buchungsstapel und auf Wunsch Debitoren und Belegpaket. Danach sind die enthaltenen Belege festgeschrieben. Ein späterer Export enthält nur neue Belege.
3. **Übergabe** an `[Kanzlei / DATEV Unternehmen online]` über `[Weg]`.
4. **Kontrolle:** `[Name]` vergleicht Anzahl und Summe der Belege im Shop mit den gebuchten Umsätzen.

Die Datei setzt das Festschreibungskennzeichen für DATEV nicht. In DATEV schreibt `[Steuerberatung / Buchhaltung]` fest, `[wann]`.

### 6.3 Konten

Der Kontenrahmen ist ☐ SKR 03 ☐ SKR 04. Die vorbelegten Konten sind Vorschläge. Freigegeben hat die Zuordnung: `[Kanzlei, Datum]`. Eine Aufstellung der Konten liegt bei als Anlage `[…]`. Änderungen werden vorher mit der Steuerberatung abgestimmt.

### 6.4 Zahlungsanbieter

Der DATEV-Export enthält nur Belege des Shops, keine Zahlungen, Auszahlungen oder Gebühren. Diese werden getrennt übergeben:

| Anbieter | Bericht | Rhythmus | Weg zur Buchhaltung |
|---|---|---|---|
| `[PayPal]` | `[Transaktionen und Gebühren]` | `[monatlich]` | `[…]` |
| `[Bank]` | `[Kontoauszug]` | `[…]` | `[…]` |

Den Abgleich von Bestellung, Zahlung und Auszahlung macht: `[Name, wie, wie oft]`. Differenzen werden geklärt durch: `[…]`.

## 7. Aufbewahrung

### 7.1 Fristen

| Unterlagen | Frist | Grundlage |
|---|---|---|
| Rechnungen und andere Buchungsbelege | 8 Jahre | § 147 Abs. 3 AO, § 14b Abs. 1 UStG |
| Bücher und Aufzeichnungen, Jahresabschlüsse sowie Arbeitsanweisungen und Organisationsunterlagen, die zu ihrem Verständnis nötig sind, auch diese Verfahrensdokumentation | 10 Jahre | § 147 Abs. 1 Nr. 1 und Abs. 3 AO |
| Geschäftsbriefe, auch E-Mails mit Kunden zu einem Auftrag | 6 Jahre | § 147 Abs. 3 AO |

Die Frist beginnt mit dem Ende des Kalenderjahres, in dem der Beleg entstanden ist. Sie läuft nicht ab, solange die Unterlagen für eine offene Steuerfestsetzung wichtig sind. Welche Frist für die exportierten Buchungsstapel gilt, legt die Steuerberatung fest: `[…]`.

### 7.2 Archiv

Belege und Exporte liegen zunächst im Shop. Die dauerhafte Aufbewahrung erfolgt in: `[DATEV Unternehmen online / Archivsystem]`. Schutz gegen Änderungen dort: `[…]`.

Das Protokoll der Belege liegt nur in der Datenbank des Shops. Gesichert wird es mit der Datenbank (Abschnitt 8). Beim Wechsel oder Abschalten des Shops wird es vorher exportiert nach: `[…]`.

| Was | Wer | Wann | Wohin |
|---|---|---|---|
| Rechnungen, Gutschriften, Stornorechnungen (PDF) | `[…]` | `[monatlich]` | `[…]` |
| Protokoll der Belege (Tabelle `s_nuevo5_document_log`), Prüfsummen (`s_nuevo5_documents`) und Positionen (`s_nuevo5_document_contents`, `s_nuevo5_document_positions`) | `[…]` | `[mit der Datenbanksicherung]` | `[…]` |
| Eigene XML-Dateien von E-Rechnungen | `[…]` | `[…]` | `[…]` |
| Buchungsstapel, Debitoren, Belegpaket | `[…]` | `[nach dem endgültigen Export]` | `[…]` |
| Berichte der Zahlungsanbieter | `[…]` | `[…]` | `[…]` |
| E-Mails mit Kunden | `[…]` | `[…]` | `[…]` |

Das Belegpaket enthält nur die PDF-Dateien. Eigene XML-Dateien von E-Rechnungen, etwa XRechnungen, gibt der DATEV-Export mit der Auswahl „Beleg-PDFs und E-Rechnungen“ in einer eigenen ZIP-Datei aus (Abschnitt 4.3). XML-Dateien zu Belegen, die schon vorher endgültig exportiert waren, laden wir einzeln aus dem Shop herunter.

`[Name]` prüft `[einmal im Jahr]` an Stichproben, ob archivierte Belege vollständig und lesbar sind.

### 7.3 Zugriff bei einer Prüfung

Bei einer Betriebsprüfung stellt `[Name]` die Daten bereit: `[Lesezugriff auf das Archiv, Export der Belege und Buchungsstapel]`.

### 7.4 Löschen

Nach Ablauf der Frist entscheidet `[Name]` über die Löschung. Personenbezogene Daten ohne Aufbewahrungspflicht werden früher gelöscht, siehe `[Löschkonzept]`.

## 8. Technischer Betrieb

### 8.1 Datensicherung

| Was | Wie oft | Wohin | Aufbewahrt |
|---|---|---|---|
| Datenbank | `[täglich]` | `[anderer Standort]` | `[…]` |
| Dateien mit Belegen und Exporten (`files/`, `var/datev/`) | `[…]` | `[…]` | `[…]` |
| Konfiguration und Schlüsseldatei (`config.php`, `config_secrets.php`) | `[…]` | `[getrennt und geschützt]` | `[…]` |

Datenbank und Dateien stammen vom selben Zeitpunkt. Die Wiederherstellung wurde zuletzt geprüft am: `[Datum, von wem]`. Eine Datensicherung ersetzt das Archiv nicht.

### 8.2 Schutz

Zugang zum Server haben: `[Namen / Dienstleister]`. Zugangsdaten sind verwahrt in: `[Passwortverwaltung]`. Verträge mit Dienstleistern liegen in: `[…]`.

### 8.3 Updates und Änderungen

Updates des Shops und der Plugins werden vorher gesichert, `[in einem Testshop]` geprüft und hier festgehalten:

| Datum | Änderung (von Version, auf Version) | Geprüft | Freigegeben von |
|---|---|---|---|
| `[…]` | `[…]` | `[Rechnung, Gutschrift, Export getestet]` | `[…]` |

### 8.4 Störungen

Fällt der Shop oder der Export aus, gilt: `[Vorgehen, Ansprechperson]`. Störungen, die Belege betreffen, werden mit Datum, Ursache und Lösung festgehalten in: `[…]`.

## 9. Interne Kontrollen

| Kontrolle | Wer | Wie oft | Nachweis |
|---|---|---|---|
| Zu jeder ausgelieferten Bestellung gibt es eine Rechnung | `[…]` | `[monatlich]` | `[…]` |
| Belegnummern sind lückenlos oder Lücken geklärt | `[…]` | `[monatlich]` | `[…]` |
| Dateien der Belege stimmen mit den Prüfsummen überein | `[…]` | `[monatlich]` | `[…]` |
| Umsätze im Shop, Zahlungen und Buchhaltung stimmen überein | `[…]` | `[monatlich]` | `[…]` |
| Rechte im Shop passen noch | `[…]` | `[jährlich]` | `[…]` |
| Wiederherstellung einer Sicherung | `[…]` | `[jährlich]` | `[…]` |

## 10. Änderungen an diesem Dokument

| Fassung | Datum | Änderung | Von |
|---|---|---|---|
| 1.0 | `[…]` | Erste Fassung | `[…]` |

## Anlagen

- `[Kontenzuordnung, freigegeben von der Steuerberatung]`
- `[Muster einer Rechnung, Gutschrift und Stornorechnung]`
- `[Liste der Benutzer und Rollen]`
- `[Handbuch des Shops in der eingesetzten Version]`
- `[Verträge mit Hosting-Anbieter und Zahlungsanbietern]`

---

## Quellen

- § 147 AO und § 14b UStG (gesetze-im-internet.de, gelesen am 27.12.2026).
- „Grundsätze zur ordnungsmäßigen Führung und Aufbewahrung von Büchern, Aufzeichnungen und Unterlagen in elektronischer Form sowie zum Datenzugriff (GoBD)“, Schreiben des Bundesministeriums der Finanzen vom 28.11.2019 in der jeweils geltenden Fassung, Abschnitt „Verfahrensdokumentation“. Die Gliederung dieses Musters ist ein eigener Vorschlag, der Abgleich mit der geltenden Fassung durch eine Steuerberatung steht aus (**zu verifizieren**).
- Funktionen des Shops: [DATEV-Export](./datev-export.md), [Handbuch](./STICHPUNKTE.md).

## English summary

Template in German for the procedural documentation that the German tax rules for electronic records (GoBD) require. It covers the part of the online shop: orders, invoices, corrections, permissions, DATEV export, retention and backups. What nuevo5 does is already described; operators fill in their own processes. It has not been reviewed by a tax adviser and is not tax or legal advice.
