# Backend-Inventar (Schritt C0)

Stand: 11.12.2026. Gemessen im Repository (Basis Shopware 5.7.20), Verzeichnis `themes/Backend/ExtJs/backend`. Grundlage für den Ersatz des Ext-JS-Backends nach [`ROADMAP.md`](./ROADMAP.md), Phase C.

## Gesamtbild

| Kennzahl | Wert | Messung |
|---|---|---|
| Backend-Apps | 52 | Unterverzeichnisse von `themes/Backend/ExtJs/backend` |
| JavaScript-Dateien | 1 700 | `*.js` in diesen Verzeichnissen |
| Zeilen JavaScript | 238 500 | Summe der Zeilen |
| Erweiterungspunkte (Smarty-Blöcke) | 1 775 | Vorkommen von `{block name=` |
| Dateien mit Freitextfeld-Anbindung | 116 | Dateien mit `Shopware.attribute` |
| Backend-Controller | 66 Klassen: 50 auf Basis `Shopware_Controllers_Backend_ExtJs`, 8 auf Basis `…_Backend_Application`, 6 auf Basis `Enlight_Controller_Action`, 2 weitere | `engine/Shopware/Controllers/Backend` |
| REST-API-Controller | 21 | `engine/Shopware/Controllers/Api` |
| ACL-Ressourcen / Menüeinträge | 40 / 62 | `_sql/install/latest.sql` |

Ob eine App viel genutzt wird, lässt sich ohne Nutzungsdaten nicht messen; das Projekt erhebt keine. Die Reihenfolge der Wellen folgt deshalb der fachlichen Bedeutung.

## Wie Plugins das Backend heute erweitern

| Mechanismus | Wo definiert | Folge für das neue Backend |
|---|---|---|
| Eigene Module (Backend-Controller + Ext-JS-App, oft mit den Backend-Komponenten `Shopware.grid.Panel`, `Shopware.window.Detail` usw. und `Shopware_Controllers_Backend_Application`) | `themes/Backend/ExtJs/backend/base` | Kompatibilitätsmodus (Legacy-Container); neu: SDK-Module |
| Erweitern von Kern-Modulen über Smarty-Blöcke (`{extends file="parent:…"}`, 1 775 Blöcke) und Ext-JS-`override` | in jeder App | wichtigster Bruch; im Kompatibilitätsmodus über die klassische Ansicht befristet; neu: deklarative Erweiterungspunkte (Tabs, Felder, Spalten, Aktionen) |
| Freitextfelder (Attribut-Verwaltung, `s_attribute_configuration`) | App `attributes`, Formular `Shopware.attribute.Form` | im neuen Backend generisch dargestellt, ohne Plugin-Code |
| Plugin-Konfiguration (`config.xml`, Schema `config.xsd`) | Plugin-Manager | generisch dargestellt |
| Menüeinträge (`menu.xml`, Schema `menu.xsd`) | `s_core_menu` | übernehmbar; Ziel entweder SDK-Modul oder Legacy-Container |
| ACL-Ressourcen | `s_core_acl_*` | unverändert weiterverwendet |
| Dashboard-Widgets | `index/view/widgets` (9 im Kern) | eigener Erweiterungspunkt im neuen Dashboard |
| Elemente für Einkaufswelten | `emotion/view/components` (15 im Kern) | eigener Erweiterungspunkt, kommt mit der letzten Welle |

Die Default-Plugins des Kerns bringen nur ein eigenes Backend-Modul mit (`SwagUpdate`, standardmäßig abgeschaltet).

## Module nach Wellen

Spalten: JS-Dateien, Zeilen, Erweiterungspunkte (Smarty-Blöcke), Dateien mit Freitextfeld-Anbindung, passende REST-API-Controller (Ausgangspunkt der Admin-API).


### Basis – C1/C2: durch Grundgerüst und generische Bausteine ersetzt, nicht 1:1 migriert

Summe: 9 Apps, 344 Dateien, 45 610 Zeilen, 220 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `base` | gemeinsame Komponenten, Stores, Modelle | 242 | 35969 | 132 | 44 | – |
| `index` | Hülle, Menü, Dashboard-Widgets | 45 | 6800 | 68 | 0 | – |
| `attributes` | Freitextfeld-Verwaltung | 13 | 1938 | 1 | 0 | – |
| `login` | Anmeldung | 6 | 541 | 2 | 0 | – |
| `_resources` | Ace-Editor u. a. | 37 | 219 | 0 | 0 | – |
| `app` | Start der Apps | 1 | 143 | 1 | 0 | – |
| `search` | globale Suche | 0 | 0 | 13 | 0 | – |
| `ext_js` | Ext-JS-Einbindung | 0 | 0 | 3 | 0 | – |
| `error` | Fehlerseite | 0 | 0 | 0 | 0 | – |

### Welle 1 – Kerngeschäft

Summe: 8 Apps, 360 Dateien, 65 088 Zeilen, 434 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `article` | Artikel-Detail, Varianten | 106 | 23116 | 144 | 6 | Articles, Variants |
| `order` | Bestellungen | 66 | 13387 | 83 | 5 | Orders |
| `customer` | Kunden, Kunden-Streams | 83 | 11329 | 93 | 26 | Customers, Addresses, CustomerGroups, CustomerStreams |
| `article_list` | Artikel-Übersicht, Mehrfachänderung | 39 | 8129 | 36 | 0 | Articles, Variants |
| `canceled_order` | Abbruch-Analyse | 28 | 3402 | 35 | 0 | – |
| `property` | Eigenschaften | 19 | 2683 | 22 | 1 | PropertyGroups |
| `supplier` | Hersteller | 10 | 1836 | 11 | 2 | Manufacturers |
| `translation` | Übersetzungen | 9 | 1206 | 10 | 0 | Translations |

### Welle 2 – Stammdaten und Einstellungen

Summe: 14 Apps, 442 Dateien, 59 642 Zeilen, 504 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `config` | Grundeinstellungen | 132 | 11694 | 160 | 9 | Shops, Countries, PaymentMethods (teilweise) |
| `plugin_manager` | Plugin-Manager | 54 | 9540 | 54 | 0 | – |
| `category` | Kategorien | 35 | 6700 | 40 | 2 | Categories |
| `media_manager` | Medienverwaltung | 24 | 6361 | 27 | 1 | Media |
| `shipping` | Versandkosten | 29 | 4852 | 33 | 1 | – |
| `user_manager` | Benutzer und Rechte | 26 | 3667 | 31 | 1 | Users |
| `theme` | Theme-Manager | 37 | 3297 | 34 | 0 | – |
| `snippet` | Textbausteine | 18 | 2690 | 21 | 0 | – |
| `mail` | E-Mail-Vorlagen | 14 | 2378 | 16 | 1 | – |
| `form` | Formulare | 13 | 2091 | 15 | 1 | – |
| `risk_management` | Risikomanagement | 16 | 1799 | 20 | 0 | – |
| `site` | Shopseiten | 15 | 1678 | 18 | 1 | – |
| `payment` | Zahlungsarten | 13 | 1570 | 15 | 1 | PaymentMethods |
| `tax` | Steuern (unbenutzt, am 2026-12-22 entfernt; Steuern liegen in `config`) | 16 | 1325 | 20 | 0 | – |

### Welle 3 – Marketing, Inhalte, Auswertungen, System

Summe: 18 Apps, 438 Dateien, 49 229 Zeilen, 505 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `analytics` | Statistiken | 76 | 7422 | 79 | 0 | – |
| `performance` | Caches und Performance | 53 | 7136 | 67 | 0 | Caches (teilweise) |
| `newsletter_manager` | Newsletter | 31 | 4881 | 41 | 1 | – |
| `product_stream` | Produkt-Streams | 50 | 4760 | 51 | 2 | – |
| `blog` | Blog | 29 | 4343 | 37 | 2 | – |
| `product_feed` | Produktexporte | 27 | 2984 | 32 | 1 | – |
| `voucher` | Gutscheine | 18 | 2888 | 23 | 1 | – |
| `partner` | Partnerprogramm | 19 | 2546 | 24 | 1 | – |
| `content_type_manager` | Inhaltstypen (Verwaltung) | 20 | 1855 | 20 | 0 | – |
| `systeminfo` | Systeminfo | 21 | 1764 | 26 | 0 | – |
| `log` | Logs | 15 | 1567 | 18 | 0 | – |
| `banner` | Banner | 9 | 1438 | 10 | 2 | – |
| `premium` | Prämienartikel | 10 | 1195 | 10 | 0 | – |
| `notification` | Benachrichtigungen | 10 | 1177 | 12 | 0 | – |
| `vote` | Bewertungen | 13 | 1070 | 15 | 0 | – |
| `mail_log` | E-Mail-Log | 21 | 1069 | 23 | 0 | – |
| `overview` | Übersicht | 6 | 666 | 7 | 0 | – |
| `content_type` | Inhaltstypen (Daten) | 10 | 468 | 10 | 0 | – |

### Zuletzt – aufwendigster Editor

Summe: 1 Apps, 83 Dateien, 14 468 Zeilen, 83 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `emotion` | Einkaufswelten | 83 | 14468 | 83 | 4 | – |

### Prüfen – ggf. entfallen oder neu zuschneiden

Summe: 2 Apps, 33 Dateien, 4 463 Zeilen, 29 Erweiterungspunkte.

| App | Inhalt | Dateien | Zeilen | Erw.-Punkte | Freitext | REST-API |
|---|---|---:|---:|---:|---:|---|
| `first_run_wizard` | Einrichtungsassistent (Store-Teile abgeschaltet) | 27 | 3920 | 28 | 0 | – |
| `update_wizard` | Update-Assistent (SwagUpdate abgeschaltet) | 6 | 543 | 1 | 0 | – |


## Folgerungen für die Architekturentscheidung

1. **Die Admin-API ist der größte Einzelposten.** Für Welle 1 gibt es mit `Orders`, `Customers` und `Articles` eine REST-Basis. Für Wellen 2 und 3 fehlen die meisten Endpunkte; sie entstehen dort aus den vorhandenen Backend-Controllern.
2. **`base` (rund 36 000 Zeilen) wird nicht migriert**, sondern durch das Grundgerüst und die Vue-Komponenten ersetzt.
3. **Erweiterungspunkte:** Die 1 775 Smarty-Blöcke lassen sich nicht 1:1 übertragen. Das neue Backend bietet je Modul eine kleine Zahl deklarativer Erweiterungspunkte (Tabs, Felder, Spalten, Aktionen), dokumentiert im SDK.
4. **Freitextfelder** sind bereits in 116 Dateien angebunden, vor allem in Kunden, Artikeln und Bestellungen. Die generische Darstellung im neuen Backend deckt damit einen großen Teil heutiger Plugin-Anpassungen ab.
5. **Externe Verbindungen:** In den Backend-Dateien stehen externe URLs nur in Kommentaren (`@link`) und in Code-Vorlagen des Ace-Editors, nicht als Abrufe. Das neue Backend lädt nichts von fremden Servern.

Offen und erst mit Plugin-Herstellern zu klären: welche Erweiterungspunkte verbreitete Plugins tatsächlich nutzen. Das Projekt hat keinen Zugriff auf deren Code; der Plugin-Importer liefert diese Angaben später je Plugin.
