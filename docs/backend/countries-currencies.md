# Länder, Zonen, Währungen, Lokalisierungen, Einheiten, Nummernkreise

Modul `countries-currencies` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/countries-currencies.md`](../admin-api/countries-currencies.md).

Im klassischen Backend sind das sechs Formulare der Grundeinstellungen. Im neuen Backend haben sie eigene Seiten, die über „Einstellungen → Grundeinstellungen“ erreichbar sind. Das klassische Modul bleibt daneben nutzbar. Rechte wie dort: Ressource `config` mit `read`, `create`, `update`, `delete`.

## Verweise über Code und Name

Vieles hängt an der ID und übersteht eine Umbenennung. Nicht so diese Stellen:

| Stelle | Verweis | Bei einer Änderung |
|---|---|---|
| Risikoregeln für Länder (`LANDIS` …) | ISO-Code, auch als Muster wie `DE\|AT` | Code wird als ganzes Wort ersetzt; Muster, die den Code nur umschreiben, stehen unter „bitte prüfen“ |
| Risikoregeln für Zonen (`ZONEIS` …) | Name der Zone, Groß- und Kleinschreibung zählt | Name wird ersetzt |
| Risikoregeln für Währungen | Code | Code wird ersetzt |
| Länderaufschlag der Zahlungsarten (`DE:3;AT:5`) | ISO-Code | Code wird ersetzt |
| OSS-Vorbelegung (`s_nuevo5_datev_oss_rules`) | ID und ISO-Code | Code wird ersetzt, der Steuersatz bleibt und ist zu prüfen |
| Vorlagen aktiver Produktexporte (`shippingcost:"prepayment":"de"`) | ISO-Code | nur Hinweis; ohne Anpassung fehlen dort die Versandkosten |
| Land des Verkäufers (E-Rechnung, OSS) | ISO-Code in den Einstellungen | nur Hinweis |
| EU-Zugehörigkeit (`OrderInvoiceMapper::EU_COUNTRIES`) | ISO-Code | nur Hinweis |
| Steuerregeln eines Landes | ID des Landes **und** ID der Zone | wechselt das Land die Zone, zieht die Regel mit um; mit der alten Zone würde sie nie gelten |

`ReferenceReader` findet die Verweise, `ReferenceRenamer` ändert sie über die Models in derselben Transaktion, `ChangeConsequences` stellt sie für die Rückfrage zusammen. Kommt eine neue Stelle hinzu, gehört sie in alle drei.

## Länder

- **Bundesländer einzeln:** eigene Endpunkte, feste IDs. Daran hängen Adressen, Bestellungen und Steuerregeln. Speichern des Landes fasst sie nicht an.
- **Bundesland als Pflichtangabe** geht nur, wenn es angezeigt wird und mindestens ein aktives vorhanden ist. Das letzte aktive lässt sich dann nicht löschen oder abschalten. Sonst könnte niemand mehr eine Adresse in dem Land anlegen.
- **Letztes aktives Land** bleibt aktiv.
- **Versandarten** gelten nur für die dort gewählten Länder. Die Seite weist darauf hin, wenn keine aktive Versandart in ein Land liefert.
- **Zahlungsarten** ohne Länderauswahl gelten überall. Ein Land, das bei einer Zahlungsart als einziges gewählt ist, lässt sich deshalb nicht löschen; sonst gäbe es sie danach in allen Ländern.
- `taxfree_ustid_checked` hat im klassischen Formular kein Feld und hier auch nicht; der gespeicherte Wert bleibt.

## Zonen

- Das Model `Area` löscht beim Löschen seine Länder mit (`orphanRemoval`). Deshalb verlangt der Endpunkt eine leere Zone und sperrt sie während der Prüfung; wer ein Land in eine Zone setzt, wartet darauf.
- Der Shop liest den Namen nur bei aktiven Zonen. Risikoregeln für eine abgeschaltete Zone greifen nicht, Steuerregeln schon.
- Der gespeicherte Name wird angezeigt, wie er ist, mit großem Anfangsbuchstaben. Im Eingabefeld steht der genaue Wert.

## Währungen

- Bestellungen speichern den Code. Mit der ersten Bestellung steht er fest.
- Der Kurs der Standardwährung ist 1. Welche Währung Standard ist, lässt sich wie im klassischen Backend nicht ändern.
- Das Symbol wird im Shop als HTML ausgegeben (`&euro;`). Zeichen für HTML-Tags lehnt der Server ab.
- Kurse werden nicht automatisch abgerufen.

## Lokalisierungen

- Der Code steht fest, sobald Shop, Benutzer, Sprachauswahl des Backends oder Textbausteine daran hängen.
- Eine neue Lokalisierung bringt keine Textbausteine mit.
- Vorschläge für die Namen kommen aus dem Browser (`Intl.DisplayNames`).

## Nummernkreise

- Gespeichert ist die **zuletzt vergebene** Nummer. Die Seite zeigt deshalb immer auch die nächste.
- `NumberRanges` ordnet Belegarten ihren Nummernkreisen zu, mit `OrderDocuments::numberRange()` wie die Dokumenten-Komponente. Die Stornorechnung hat die Nummer der Rechnung und nur mit eingeschalteter E-Rechnung einen eigenen Nummernkreis (`doc_3`).
- **Regel** (`NumberRangeRule`): Senken unter vergebene Nummern ist bei aufzubewahrenden Belegen (alles außer Lieferschein, `OrderDocuments::isAccounting()`) nicht möglich, bei Bestellungen, Kunden und Lieferscheinen nach Rückfrage. Erhöhen auf einen Wert, der noch unter einer vergebenen Nummer liegt, verlangt ebenfalls eine Bestätigung. Bei Artikeln überspringt der Shop belegte Nummern.
- Nutzt eine Belegart den Nummernkreis der Bestellungen, zählen Bestellungen und Belege, und es gilt die strengere Regel.
- Gezählt werden Nummern aus Ziffern: Kundennummern auch aus Rechnungsadressen gelöschter Kunden, Artikelnummern mit dem Präfix der Grundeinstellungen. Gibt es andere, z. B. mit Buchstaben von einem Plugin, oder gehört der Nummernkreis einem Plugin, sind nicht alle Nummern bekannt (`complete: false`); Senken verlangt dann immer eine Bestätigung.
- **Gleichzeitige Vergabe:** Der Endpunkt sperrt dieselbe Zeile wie `NumberRangeIncrementer` und schreibt nur, wenn der Wert noch der gelesene ist. Eine Nummer, die der Shop schon vergeben, aber noch nicht mit Beleg oder Bestellung gespeichert hat, zählt die Prüfung nicht. Nummernkreise deshalb nicht senken, während Belege erstellt werden.
- **Protokoll:** Anlegen, Ändern und Löschen stehen in `s_core_log` (Schlüssel `Number range`) und im Core-Log, mit altem und neuem Wert und Benutzer.
- Nummernkreise des Kerns und solche, die eine Belegart braucht, lassen sich nicht löschen. Fehlt einer, bietet die Seite an, ihn anzulegen.

## Nach dem Speichern

- Der HTTP-Cache wird vollständig geleert (`ContentRefresh::everything()`), auch nach dem Übersetzen von Ländern und Bundesländern.
- Mit Elasticsearch/OpenSearch: Preiseinheiten kommen über den Rückstand in den Index. Nach geänderten Kursen den Suchindex neu aufbauen, sonst können Preisfilter und Sortierung alte Werte verwenden.

## Abweichungen vom klassischen Backend

- Codes werden geprüft und sind eindeutig. Unveränderte alte Werte bleiben speicherbar.
- Löschen prüft die Verwendung und räumt auf, was sonst übrig bliebe: Auswahl bei Versand- und Zahlungsarten, Steuerregeln, Länderaufschläge, OSS-Einträge, Textbausteine.
- Das klassische Formular prüft das alles weiterhin nicht, auch nicht bei Nummernkreisen.
