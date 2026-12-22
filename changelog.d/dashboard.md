# Startseite und globale Suche

## CHANGELOG: Hinzugefügt
- **Startseite im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Dashboard/`, `engine/Nuevo5/AdminApi/Controller/DashboardController.php`, `admin-app/src/features/dashboard/`, entfernt `admin-app/src/views/HomeView.vue`): Kacheln für offene Aufgaben, Umsatz, letzte Bestellungen, Notizzettel, Besucher, Bewertungen, OSS-Lieferschwelle und News, je Benutzer wählbar und sortierbar; Plugins können Kacheln und Aufgaben ergänzen.
  *New backend: start page with tiles chosen and sorted by each user, extensible by plugins.*
- **Globale Suche im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/GlobalSearch/`, `engine/Nuevo5/AdminApi/Controller/SearchController.php`, `admin-app/src/searchRecords.ts`, `_sql/migrations/3216-search-indexes.php`): Seiten, Funktionen, Bestellungen, Artikel, Kunden und Einstellungen in einem Feld, auch mit den Menünamen des klassischen Backends.
  *New backend: global search over pages, functions, orders, products, customers and settings.*
- **Händlerfreischaltung in der Kundenliste** (2026-12-22; neu `engine/Nuevo5/AdminApi/Customer/MerchantRequests.php`, `engine/Nuevo5/AdminApi/Controller/MerchantRequestController.php`): Filter, Freischalten und Ablehnen mit E-Mail an den Kunden. Lässt sich die E-Mail nicht verschicken, bleibt die Anfrage offen.
  *New backend: approve or reject merchant requests in the customer list.*
- **Neue Listenfilter** (2026-12-22; `engine/Nuevo5/AdminApi/Controller/OrderController.php`, `ArticleController.php`, `CustomerController.php`, `engine/Nuevo5/AdminApi/Article/ArticleFilterFields.php`): Bestellungen mit offenem Widerruf, Artikel unter dem Lagermindestbestand, Kunden mit offener Händleranfrage.
  *New list filters: open withdrawal, below minimum stock, open merchant request.*
- **Kachel „Suche ohne Treffer“** (2026-12-22; neu `custom/project/HQGmbHEnterpriseSearch/AdminApi/Dashboard/EmptySearchesTile.php`): Suchbegriffe der letzten 30 Tage ohne Ergebnis.
  *HQ Enterprise Search: tile with searches without results.*

## FEATURELISTE: Backend
| Startseite im neuen Backend mit wählbaren Kacheln und offenen Aufgaben | in Arbeit | Betreiber | 2026-12-22 | [Startseite](docs/handbuch/STICHPUNKTE.md#startseite) |
| Globale Suche im neuen Backend über Seiten, Bestellungen, Artikel, Kunden und Einstellungen | in Arbeit | Betreiber | 2026-12-22 | [Globale Suche](docs/handbuch/STICHPUNKTE.md#globale-suche) |
| Händlerfreischaltung in der neuen Kundenliste | in Arbeit | Betreiber | 2026-12-22 | [Händlerfreischaltung](docs/handbuch/STICHPUNKTE.md#haendlerfreischaltung) |

## HANDBUCH: Betreiberinnen und Betreiber
### Startseite des neuen Backends
<a id="startseite"></a>
- Was: Überblick über den Tag. „Zu erledigen“ zeigt bezahlte Bestellungen für den Versand, Bestellungen zur Klärung, offene Widerrufe, Artikel unter dem Lagermindestbestand, neue Bewertungen und Händleranfragen, jeweils mit Anzahl und Link zur passenden Liste. Aufgaben ohne Einträge sind ausgeblendet.
- Kacheln wählen: „Startseite anpassen“, Kacheln an- und abhaken, mit den Pfeilen oder der Maus sortieren, speichern. Die Auswahl gilt nur für das eigene Benutzerkonto. „Auf Standard zurücksetzen“ stellt die ursprüngliche Auswahl her.
- Umsatz: Bruttobeträge aller Shops, umgerechnet in die Standardwährung, ohne stornierte Bestellungen.
- Notizzettel: dieselbe Notiz wie im klassischen Backend, nur für das eigene Konto sichtbar. Mit „Notiz speichern“ sichern.
- Findet die Systemprüfung Fehler, stehen Cronjobs still oder ist der Shop geschlossen, erscheint das über den Kacheln mit Link zur Systemprüfung.
- Zeigt eine Kachel einen Fehler, funktionieren die anderen weiter. „Erneut versuchen“ lädt nur diese Kachel.
- Rechte: wie bei den bisherigen Widgets (Ressource `widgets`), für Aufgaben das Leserecht des jeweiligen Bereichs. Ohne Recht erscheint die Kachel nicht.

### Globale Suche
<a id="globale-suche"></a>
- Was: ein Suchfeld in der Kopfzeile (Strg+K) für Seiten, Funktionen, Bestellungen, Artikel, Kunden und Einstellungen.
- Suchen lässt sich nach dem Anfang von Bestellnummer, Artikelnummer, Kundennummer, E-Mail-Adresse, Nachname und Firma, nach „Vorname Nachname“ und nach Wörtern im Artikelnamen.
- Die Namen aus dem klassischen Backend funktionieren weiter, zum Beispiel „Plugin Manager“. Unter dem Treffer steht dann der bisherige Ort.
- Tastatur: Pfeiltasten wählen, Enter öffnet, Escape schließt.
- Rechte: Treffer erscheinen nur für Bereiche, die die Rolle sehen darf.

### Händlerfreischaltung
<a id="haendlerfreischaltung"></a>
- Was: Kunden, die sich als Händler registriert haben, einer Händlergruppe zuordnen oder ablehnen.
- Wo: Kunden > Filter „Händleranfrage offen“, oder auf der Startseite „Händler freischalten“.
- So geht es: „Freischalten“ oder „Ablehnen“ öffnet die vorbereitete E-Mail aus der Vorlage der Kundengruppe. Text prüfen, bei Bedarf ändern, senden. Erst wenn die E-Mail verschickt ist, ändert sich der Kunde.
- Rechte: `customer` / `read` und `widgets` / `swag-merchant-widget`.
