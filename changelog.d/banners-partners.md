# Banner und Partnerprogramm

## CHANGELOG: Hinzugefügt
- **Banner im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Banner/`, `engine/Nuevo5/AdminApi/Controller/BannerController.php`, `engine/Nuevo5/AdminApi/Report/DayRange.php`, `engine/Nuevo5/AdminApi/Form/TextInput.php`, `admin-app/src/features/banners-partners/`; geändert `admin-app/src/navigation.ts`): Liste mit Filter und Export, Bild, Link, Kategorie, Zeitraum, Freitextfelder, Einblendungen und Klicks je Tag.
  *New backend: banners with period, picture, link, views and clicks.*
- **Partnerprogramm im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Partner/`, `engine/Nuevo5/AdminApi/Controller/PartnerController.php`, `PartnerStatisticController.php`): Partner mit Tracking-Code, Provision, Kundenkonto und fertigem Link, Umsatz und Provision als Diagramm, Bestellungen mit Export.
  *New backend: partner program with tracking code, commission, statistics and export.*

## CHANGELOG: Geändert
- **Umsätze in der Partnerliste** (2026-12-22): Bestellungen in anderen Währungen werden in die Standardwährung umgerechnet, wie bisher schon in der Statistik.
  *Partner list: turnover is converted to the default currency.*
- **Prüfungen bei Partnern** (2026-12-22): Tracking-Codes mit `sCampaign` am Anfang sind für Newsletter reserviert; ein Kundenkonto gehört zu höchstens einem Partner.
  *Partners: reserved prefix of tracking codes, one partner per customer account.*

## FEATURELISTE: Backend
| Banner im neuen Backend: Kategorie, Zeitraum, Bild, Link, Einblendungen und Klicks | in Arbeit | Betreiber | 2026-12-22 | [Banner](docs/handbuch/STICHPUNKTE.md#banner) |
| Partnerprogramm im neuen Backend: Tracking-Code, Provision, Statistik mit Diagramm und Export | in Arbeit | Betreiber | 2026-12-22 | [Partnerprogramm](docs/handbuch/STICHPUNKTE.md#partnerprogramm) |

## HANDBUCH: Betreiberinnen und Betreiber
### Banner im neuen Backend
<a id="banner"></a>
- Was: ein Bild oben auf der Seite einer Kategorie, mit oder ohne Link. Wo: Marketing > Banner.
- Startseite: die Hauptkategorie des Shops wählen. Unterkategorien brauchen eigene Banner.
- Bild: am besten aus dem Album „Banner“. Der Shop zeigt nur Bilder, für die es Vorschaubilder gibt; fehlen sie, steht ein Hinweis auf der Seite.
- Beschreibung: sagt, was das Bild zeigt. Sie ist der Text für Suchmaschinen und Screenreader.
- Mehrere aktive Banner in einer Kategorie: Der Shop zeigt zufällig eines.
- Zeitraum: mit Uhrzeit. Speichert der Shop fertige Seiten zwischen (HTTP-Cache), greifen Anfang und Ende erst nach Ablauf der Cache-Zeit.
- Zahlen: Klicks zählen immer, Einblendungen nur, wenn der Shop die Seite neu erzeugt.
- Rechte: `banner` mit `read`, `create`, `update`, `delete`.

### Partnerprogramm im neuen Backend
<a id="partnerprogramm"></a>
- Was: Partner werben mit einem eigenen Link, der Shop rechnet ihre Provision aus. Auszahlen musst du sie selbst. Wo: Marketing > Partnerprogramm.
- So geht es: Firma, Tracking-Code und Provision eintragen, speichern, den angezeigten Link kopieren und dem Partner schicken.
- Tracking-Code: später möglichst nicht ändern. Bestellungen hängen am Code und zählen sonst nicht mehr für den Partner.
- „Link gilt“: wie lange der Browser sich den Partner merkt. Das geschieht mit einem Cookie; erwähne ihn in der Datenschutzerklärung.
- Kundenkonto: Damit sieht der Partner im Shop seine eigene Statistik.
- Statistik: Netto-Umsatz ohne Versandkosten in der Währung des Hauptshops, ohne stornierte Bestellungen. Die Provision rechnet immer mit dem aktuellen Satz, auch für alte Bestellungen.
- Aufhören: Partner auf inaktiv schalten statt löschen, dann bleibt die Statistik. Der Browser merkt sich den Link dann nicht mehr; Bestellungen im selben Besuch nach dem Klick auf den Link zählen weiter.
- Rechte: `partner` mit `read`, `create`, `update`, `delete`, `statistic`. Kundennamen in der Statistik nur mit Leserecht für Kunden oder Bestellungen.
