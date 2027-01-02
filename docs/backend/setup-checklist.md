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
| `software-updates` | `swagupdate` / `read` | Updates aus dem Backend sind möglich, aber nicht eingeschaltet ([Updates](./software-updates.md)) | |

- Findet der Punkt selbst etwas, laufen seine Systemprüfungen nicht: Ohne Versandart wäre auch jedes Land ohne Versandart.
- Ein Punkt, der sich nicht lesen lässt, hat den Status `unknown`; die übrigen stimmen trotzdem.
- Shopseiten zählen je Shop: Eine Seite, die auf andere Shops beschränkt ist oder nur in abgeschalteten Gruppen wie „In Bearbeitung“ steht, gilt dort als nicht sichtbar. Shops in anderen Sprachen als Deutsch und Englisch bleiben dabei außen vor, solange es einen deutschen oder englischen gibt.
- Das Logo für Belege richtet sich nur nach der Rechnung. Wer es in einem anderen Bereich oder in einer eigenen Vorlage unterbringt, kennzeichnet den Punkt als nicht nötig.
- Eine Seite, die anders heißt, findet die Liste nicht. Dafür gibt es „nicht nötig“ mit Grund.

Neuer Punkt: in `SetupItems::all()` eintragen, Texte in `admin-app/src/features/setup-checklist/i18n.ts`, Ziel in `setup.ts`, Schlüssel in `openapi/setup-checklist.yaml`. `setupChecklist.test.ts` vergleicht Texte und Quelltext.

## Beispieldaten

Unter der Liste, kein Punkt davon: Beispieldaten sind freiwillig und zählen nicht zum Stand. Anlegen und Entfernen beginnen erst nach einer Rückfrage.

- `DemoDataSetup` liefert Stand und Rechte und startet den Lauf. Er gehört zu den [Wartungsläufen](./maintenance-runs.md) (Art `demo-data`), steht aber nicht auf deren Seite.
- `DemoDataTask` ruft `DemoDataInstaller` Schritt für Schritt auf, derselbe Code wie `nuevo5:demodata:install`. Danach leert er Caches, baut das Theme des Standardshops, die SEO-URLs und den Suchindex neu auf. SEO und Suche nehmen die Sperren ihrer eigenen Läufe.
- Jeder Schritt lässt sich wiederholen. Bleibt der Lauf stehen, geht er mit „Fortsetzen“ weiter, oder die angelegten Daten lassen sich entfernen. Ein wartender oder laufender Lauf lässt sich abbrechen.
- Der Lauf braucht die [Hintergrundverarbeitung](./background-runs.md). In einem neuen Shop ist oft noch kein Cronjob eingerichtet; dann wartet der Lauf, und die Seite sagt, was fehlt.
- Hat der Shop eigene Artikel oder Bestellungen, warnt die Seite, der Knopf tritt zurück, und der Server verlangt `acceptOwnData`.
- Konsole und Lauf überholen sich nicht: `nuevo5:demodata:install` hält die Sperre `MaintenanceKind::DEMO_DATA` bis zum Ende und lehnt ab, solange sie vergeben oder ein Lauf offen ist. Ein neuer Lauf entsteht nur unter dieser Sperre, sonst `409` mit `busy`.
- „Ergänzen“ gibt es, solange `DemoDataInstaller::isIncomplete()` etwas vermisst, „Entfernen“, solange es vermerkte Datensätze gibt (`hasData()`).

### Was das Entfernen löscht

1. **Herkunft**: Der Installer vermerkt jeden Datensatz, den er anlegt, in `s_nuevo5_demo_records` (Tabelle, ID, Fingerabdruck), in derselben Transaktion. Was es unter der Nummer oder dem Namen schon gab, bekommt keinen Vermerk.
2. **Unverändert**: Gelöscht wird nur, was vermerkt ist und noch denselben Fingerabdruck hat. Er umfasst alle Werte des Datensatzes und seiner Zeilen: Freitextfelder, Übersetzungen, Preise, Bilder samt Datei, Zuordnungen, Kommentare.
3. **Nicht benutzt**: Zeigt etwas darauf, das bleibt, bleibt der Datensatz auch. Im Zweifel bleibt er.
4. **Bestellt**: Unveränderte bestellte Artikel werden deaktiviert und verlieren Kategorien und Zuordnungen der Beispieldaten. Benutzt etwas sie, das bleibt, bleiben sie, wie sie sind.
5. **Noch einmal geprüft**: Das Löschen geht in kleinen Gruppen. Jede sperrt ihre Datensätze und prüft Fingerabdruck und Verweise in derselben Transaktion noch einmal. Was jemand während des Laufs ändert oder verwendet, bleibt deshalb.

Danach sind alle Vermerke gelöscht: Was geblieben ist, gehört dem Betreiber. Beispielartikel ohne Vermerk (ältere Stände) entfernt niemand mehr automatisch; die Seite sagt das (`unrecorded`).

| Klasse in `Nuevo5\DemoData` | Aufgabe |
|---|---|
| `DemoDataStructure` | welche Zeilen zu einem Datensatz gehören, auch fürs Löschen |
| `DemoDataRecords` | Vermerke und Fingerabdruck, Ausnahmen in `IGNORED` |
| `DemoDataReferences` | Suche nach Verweisen in der ganzen Datenbank |
| `DemoDataRemoval` | Entscheidung für Rückfrage, Lauf, Konsole und Ergebnis |

Nicht im Fingerabdruck:

| Spalten | Grund |
|---|---|
| IDs und die Spalte, die zum Datensatz gehört | kein Inhalt |
| `changetime`, `changed`, `modified`, `updated` | schreibt der Shop bei jedem Speichern, auch ohne Änderung |
| `dirty` an Textbausteinen und Übersetzungen | Merker für Im- und Export |
| `sales`, `impressions`, `views` | Zähler |
| `instock` | sinkt bei einer Testbestellung |
| `left`, `right` der Kategorien | Lage im Baum, ändert sich mit anderen Kategorien |
| Werte, die der Vorgabe der Spalte entsprechen | sonst gälte nach einem Update mit neuer Spalte alles als geändert |
| `s_articles_translations`, Vorschaukopien der Einkaufswelt | erzeugt der Shop selbst; werden mitgelöscht |

SEO-URLs, Suchindex und Miniaturbilder zählen ebenfalls nicht, sie entstehen aus den Datensätzen.

**Verweise**: Spalten mit IDs stehen in `DemoDataReferences::COLUMNS`. Fremdschlüssel liest die Klasse zur Laufzeit aus der Datenbank, auch die von Plugins. Dazu durchsucht die Klasse alle Textspalten nach Bestellnummer, Dateiname, SEO-URL und nach IDs, neben denen ein passender Name steht (`sArticle=5`, `{"categoryIds":[5]}`, Feld einer Einkaufswelt). Plugins können außerdem über `UsageCheck` widersprechen. Nicht durchsucht wird, was `LEFT_OUT` mit Grund nennt, z. B. Warenkörbe, Protokolle und Auswertungen.

**Links**: SEO-URLs mit mehreren Teilen (`kueche/topf`) zählen überall, einteilige (`garten`) nur als Link: nach `href`, `url`, `link`, nach einem Hostnamen oder als Pfad am Anfang eines Werts. Gesucht wird im Text, wie er ist, und ohne die Maskierungen von JSON, HTML und URLs.

**Tabellen von Plugins** sind alle, die nicht in `core-tables.php` stehen, auch die der Inhaltstypen. Über ihre Spalten ist nichts bekannt. Deshalb hält dort jede ganzzahlige Spalte, deren Name nach einem Verweis klingt (`id` am Ende, Artikel, Kategorie, Hersteller, Filter, Gruppe …), jeden Datensatz mit dieser ID, egal welcher Art. Ausgenommen sind die eigene Nummer der Zeile und Spalten mit Fremdschlüssel: Dort steht fest, was gemeint ist. So bleibt eher zu viel als zu wenig.

Neue Tabelle im Shop? In `core-tables.php` eintragen, `DemoDataReferencesTest` erinnert daran. Neue Spalte mit einer ID? `DemoDataReferencesTest` schlägt an, bis sie in `COLUMNS`, `NO_REFERENCE` oder `DemoDataStructure` steht.

Kopfzeile des Themes: Ist einer ihrer Werte geändert oder kam im Shop oder einem Sprachshop einer dazu, bleiben alle, ebenso bei einem eigenen Textbaustein der Kopfzeile in irgendeinem Shop. Sonst stünde dein Text da, aber die Zeile wäre abgeschaltet.

## Speicherung

„Nicht nötig“ liegt in `s_nuevo5_system_check_acknowledgements` unter dem Schlüssel `setup-<Punkt>`, mit den Klassen der Systemprüfung und deshalb ohne eigene Tabelle. Eine Systemprüfung darf nicht mit `setup-` beginnen.

## Kachel auf der Startseite

`SetupTile` (Recht `config` / `read`) steht vor „Zu erledigen“ und ist eine `ConditionalTile`: `GET /v1/dashboard` führt sie nur auf, solange ein Punkt offen ist. Danach verschwindet sie; die Seite bleibt über „Alle Einstellungen“ und die Suche erreichbar. Wird später wieder etwas offen, z. B. weil die letzte Zahlungsart abgeschaltet wurde, erscheint sie erneut. Wer sie nicht sehen will, blendet sie unter „Startseite anpassen“ aus.

## Vergleich mit dem klassischen Erstassistenten

| Klassisch | Im neuen Backend |
|---|---|
| Sprachpakete | nuevo5 bringt Deutsch und Englisch mit. Sprachen des Shops: „Lokalisierungen“, Texte: „Textbausteine“ |
| Beispieldaten | Knopf auf der Seite, siehe [Beispieldaten](#beispieldaten); der Assistent nennt nur den Befehl |
| Logo, Haupt- und Nebenfarbe | „Theme Manager“, für jedes Theme statt nur für „Responsive“ |
| Logo in PDF-Dokumenten und E-Mails | nicht mehr nebenbei: eigener Punkt „Logo für Belege“, führt zur „PDF-Belegerstellung“; E-Mails nehmen das Logo des Themes, solange die Kopfzeile nicht geändert wurde |
| Shopname, E-Mail, Anschrift, Bankverbindung, Firma | Einstellungen „Stammdaten“ |
| Empfohlene Plugins, Konto, Zahlungsanbieter | entfallen, im klassischen Assistenten bereits abgeschaltet |

Der klassische Assistent und `sw:firstrunwizard:enable` / `:disable` bleiben unverändert. Er startet nur im klassischen Backend, nie in einer eingebetteten Seite des neuen. Beide wissen nichts voneinander: Wer den Assistenten durchläuft, hat die Angaben danach auch in der Checkliste erledigt.
