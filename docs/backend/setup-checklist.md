# Modul „Einrichtung“

Modulname `setup-checklist`. Endpunkte: [`../admin-api/setup-checklist.md`](../admin-api/setup-checklist.md). Ersetzt im neuen Backend den Erstassistenten (`FirstRunWizard`) durch eine Checkliste: Sie zeigt nach Installation oder Umstieg, was noch fehlt, und führt zur passenden Seite.

## Grundsätze

- Der Stand steht nirgends. `SetupChecklist` liest ihn bei jedem Aufruf aus den Daten des Shops. Gespeichert ist nur „nicht nötig“ mit Grund, Benutzer und Zeit.
- Die Liste erkennt Fehlendes und Texte oder Werte aus der Auslieferung. Sie beurteilt nie, ob ein Text, ein Steuersatz oder eine Angabe richtig oder ausreichend ist. Die Seite sagt das.
- Was die [Systemprüfung](system-check.md) schon prüft, baut die Liste nicht nach: Sie wertet deren Prüfung aus und verweist darauf. Es zählen Warnungen und Fehler; als gewollt gekennzeichnete Funde zählen nicht.
- Die Liste betrifft die Einrichtung, die Systemprüfung den laufenden Betrieb. Stehen die Cronjobs seit einer Stunde still, meldet das nur die Systemprüfung.

## Punkte

| Schlüssel | Recht | Offen, wenn | Systemprüfung |
|---|---|---|---|
| `shop-data` | `config` / `read` | Shopname wie ausgeliefert oder leer, Firma oder Anschrift leer (je aktivem Shop) | |
| `legal-pages` | `site` / `read` | eine aktive Shopseite noch den Beispieltext enthält; in einem aktiven Shop heißt keine sichtbare Seite mit Inhalt wie Impressum, Datenschutz, AGB oder Widerruf (deutsch oder englisch) | |
| `mail` | `config` / `read` | Shop-Adresse leer, ungültig oder Beispieladresse; Versandart „Datei“; aktives Formular mit Beispieladresse | |
| `theme` | `theme` / `read` | ein Hauptshop zeigt das mitgelieferte Logo oder keines | |
| `document-logo` | `config` / `read` | der Bereich „Logo“ der Rechnung zeigt nichts: kein Bild, kein Text, kein Hintergrundbild (je aktivem Shop, ein eigenes Logo des Shops zählt) | |
| `taxes` | `config` / `read` | kein Steuersatz | |
| `shipping` | `shipping` / `read` | keine aktive Versandart, oder nur die der Installation mit ihrem Preis | `shipping-incomplete`, `country-without-shipping` |
| `payment` | `payment` / `read` | keine aktive Zahlungsart; Vorkasse aktiv ohne Bankverbindung oder mit „###“ in der Bestellbestätigung (Vorlage `sORDER` samt Übersetzungen) | `payment-unusable` |
| `articles` | `article` / `read` | kein Artikel, oder keiner ist aktiv | |
| `https` | `config` / `read` | | `https-shop` |
| `cronjobs` | `config` / `read` | noch nie ist ein Cronjob gestartet (mitgelieferte Startzeiten von 2010 zählen nicht), oder seit 30 Tagen keiner | |

- Findet der Punkt selbst etwas, laufen seine Systemprüfungen nicht: Ohne Versandart wäre auch jedes Land ohne Versandart.
- Ein Punkt, der sich nicht lesen lässt, hat den Status `unknown`; die übrigen stimmen trotzdem.
- Shopseiten zählen je Shop: Eine Seite, die auf andere Shops beschränkt ist oder nur in abgeschalteten Gruppen wie „In Bearbeitung“ steht, gilt dort als nicht sichtbar. Shops in anderen Sprachen als Deutsch und Englisch bleiben dabei außen vor, solange es einen deutschen oder englischen gibt.
- Das Logo für Belege richtet sich nur nach der Rechnung. Wer es in einem anderen Bereich oder in einer eigenen Vorlage unterbringt, kennzeichnet den Punkt als nicht nötig.
- Eine Seite, die anders heißt, findet die Liste nicht. Dafür gibt es „nicht nötig“ mit Grund.

Neuer Punkt: in `SetupItems::all()` eintragen, Texte in `admin-app/src/features/setup-checklist/i18n.ts`, Ziel in `setup.ts`, Schlüssel in `openapi/setup-checklist.yaml`. `setupChecklist.test.ts` vergleicht Texte und Quelltext.

## Speicherung

„Nicht nötig“ liegt in `s_nuevo5_system_check_acknowledgements` unter dem Schlüssel `setup-<Punkt>`, mit den Klassen der Systemprüfung und deshalb ohne eigene Tabelle. Eine Systemprüfung darf nicht mit `setup-` beginnen.

## Kachel auf der Startseite

`SetupTile` (Recht `config` / `read`) steht vor „Zu erledigen“ und ist eine `ConditionalTile`: `GET /v1/dashboard` führt sie nur auf, solange ein Punkt offen ist. Danach verschwindet sie; die Seite bleibt über „Alle Einstellungen“ und die Suche erreichbar. Wird später wieder etwas offen, z. B. weil die letzte Zahlungsart abgeschaltet wurde, erscheint sie erneut. Wer sie nicht sehen will, blendet sie unter „Startseite anpassen“ aus.

## Vergleich mit dem klassischen Erstassistenten

| Klassisch | Im neuen Backend |
|---|---|
| Sprachpakete | nuevo5 bringt Deutsch und Englisch mit. Sprachen des Shops: „Lokalisierungen“, Texte: „Textbausteine“ |
| Beispieldaten | `bin/console nuevo5:demodata:install`, wie im Assistenten; die Seite nennt den Befehl |
| Logo, Haupt- und Nebenfarbe | „Theme Manager“, für jedes Theme statt nur für „Responsive“ |
| Logo in PDF-Dokumenten und E-Mails | nicht mehr nebenbei: eigener Punkt „Logo für Belege“, führt zur „PDF-Belegerstellung“; E-Mails nehmen das Logo des Themes, solange die Kopfzeile nicht geändert wurde |
| Shopname, E-Mail, Anschrift, Bankverbindung, Firma | Einstellungen „Stammdaten“ |
| Empfohlene Plugins, Konto, Zahlungsanbieter | entfallen, im klassischen Assistenten bereits abgeschaltet |

Der klassische Assistent und `sw:firstrunwizard:enable` / `:disable` bleiben unverändert. Er startet nur im klassischen Backend, nie in einer eingebetteten Seite des neuen. Beide wissen nichts voneinander: Wer den Assistenten durchläuft, hat die Angaben danach auch in der Checkliste erledigt.
