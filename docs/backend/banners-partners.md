# Banner und Partnerprogramm

Modul `banners-partners` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/banners-partners.md`](../admin-api/banners-partners.md).

Seiten: `/banners`, `/banners/new` (mit `?copy=<id>` als Kopie, mit `?category=<id>` für eine Kategorie), `/banners/{id}`, `/partners`, `/partners/new`, `/partners/{id}` (mit `?tab=statistic`). Die Menüeinträge öffnen die neuen Seiten, die klassischen Module bleiben über den Link in der Kopfzeile erreichbar.

## Vergleich mit den Ext-JS-Modulen

- Banner: Alle Felder sind vorhanden (Beschreibung, Bild, Link, Fenster, Zeitraum, Kategorie, Freitextfelder). Statt eines Kategoriebaums mit Bannern je Kategorie gibt es eine Liste mit Filter nach Kategorie und Status. Die Kategorie lässt sich suchen oder im Baum wählen und nachträglich ändern.
- Neu bei Bannern: Einblendungen und Klicks je Tag als Diagramm, Kopieren, Export, Hinweise auf fehlende Bilder und auf mehrere Banner in derselben Kategorie.
- Partner: Alle Stammdaten sind vorhanden, dazu der Ansprechpartner und der fertige Link je Shop. Die Statistik hat ein Diagramm nach Monat oder Woche und eine Liste der Bestellungen mit Export als CSV und XLSX.
- Die Spalte `fix` (feste Provision) wertet der Shop nicht aus. Sie erscheint nicht und bleibt unverändert.

## Banner im Shop

- Der Shop zeigt das Banner auf der Seite der Kategorie selbst, bei der Hauptkategorie auf der Startseite, bei Blogkategorien im Blog. Bei mehreren aktiven Bannern wählt er zufällig eines.
- Er gibt nur Vorschaubilder aus. Fehlen sie, bleibt der Platz leer; `imageProblem` nennt den Grund. Das gilt auch für SVG-Dateien: Das klassische Modul nimmt sie an, der Shop zeigt sie aber nicht. Die neue Seite lehnt sie deshalb ab.
- Klicks laufen über den Shop und werden immer gezählt. Einblendungen zählt er nur beim Erzeugen der Seite, nicht bei Seiten aus dem HTTP-Cache. Deshalb gibt es keine Klickrate.
- Speichern und Löschen erneuern die Seiten der bisherigen und der neuen Kategorie im HTTP-Cache. Startseite, Kategorie- und Blogseiten laufen dort spätestens ab, wenn das nächste Banner der Kategorie beginnt oder endet (`Nuevo5\Components\HttpCache\BannerDate`).

## Partner im Shop

- `?sPartner=CODE` (oder `partner`) an einer beliebigen Seite merkt sich den Partner in der Sitzung und im Cookie `partner`. Unbekannte Codes und solche inaktiver Partner zählen nicht (`Nuevo5\Components\Partner\PartnerAttribution`), auch wenn der Partner erst nach dem Klick abgeschaltet wurde. Das gilt auch für die Partner-Kennung in Produktexporten. Bestellungen speichern den Code in `s_order.partnerID`, nicht die ID des Partners. Ein neuer Code trennt den Partner deshalb von seinen Bestellungen; die Seite warnt und fragt nach.
- Dauerhafte Zuordnung (`nuevo5PartnerPermanent`, Grundeinstellungen > Anmeldung / Registrierung, aus): Wer sich nach dem Klick auf einen Partnerlink registriert, gehört dauerhaft zum Partner (`s_user.affiliate`). Bestellungen ohne eigenen Partnerlink zählen dann für ihn, solange er aktiv ist. Die Einstellung wirkt nur bei der Registrierung; Zuordnungen bleiben beim Ausschalten bestehen. Codes nur aus Ziffern ordnet der Shop wie bisher auch ohne sie zu.
- Codes, die mit `sCampaign` beginnen, zählt der Shop als Klick auf einen Newsletter. Sie lassen sich für Partner nicht mehr vergeben.
- Die Tabelle erzwingt keine eindeutigen Codes. Beim Speichern prüft das der Server unter einer Sperre (`ShopLock`, `nuevo5_partner_save`), ebenso, dass ein Kundenkonto nur zu einem Partner gehört: Der Shop zeigt im Konto nur einen.

## Umsatzzahlen

| | bisheriges Modul | neues Backend |
|---|---|---|
| Umsatz | Rechnungsbetrag netto ohne Versandkosten | gleich |
| Währung in der Statistik | geteilt durch den Währungsfaktor | gleich |
| Währung in der Partnerliste | ohne Umrechnung zusammengezählt | geteilt durch den Währungsfaktor, wie in der Statistik |
| nicht gezählt | Bestellstatus -1 und 4 | gleich |
| Provision | aktueller Satz | gleich |

Hat der Shop Bestellungen in mehreren Währungen, weichen Monats- und Jahresumsatz in der Partnerliste also vom bisherigen Modul ab. Fehlt der Faktor (0), zählt der Betrag ohne Umrechnung.

## Hinweise

- Gespeichert wird über die Modelle `Shopware\Models\Banner\Banner` und `Shopware\Models\Partner\Partner`, Doctrine-Ereignisse von Plugins laufen weiter. Die Tabellen sind unverändert.
- `Nuevo5\AdminApi\Report\DayRange` (Zeitraum aus `from` und `to`, Tage, Wochen, Monate) und `Nuevo5\AdminApi\Form\TextInput` (Text prüfen) sind für andere Module nutzbar.
- Prüfen von Hand: Banner für eine Kategorie anlegen, Seite im Shop aufrufen und das Banner anklicken, danach die Zahlen prüfen. Partnerlink öffnen, bestellen, Statistik prüfen.
