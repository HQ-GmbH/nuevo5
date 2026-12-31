# Steuern, Kundengruppen, Preisgruppen

Modul `taxes-customer-groups` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/taxes-customer-groups.md`](../admin-api/taxes-customer-groups.md).

Im klassischen Backend sind das drei Formulare der Grundeinstellungen ohne eigenen Menüeintrag. Im neuen Backend haben sie eigene Seiten, die über „Einstellungen → Grundeinstellungen“ erreichbar sind. Das klassische Modul bleibt daneben nutzbar. Rechte wie dort: Ressource `config` mit `read`, `create`, `update`, `delete`.

## Steuern

- **Regeln einzeln:** Jede Steuerregel hat eigene Endpunkte und behält ihre ID. Daran hängt die OSS-Vorbelegung (`s_nuevo5_datev_oss_rules`). Ein Steuersatz lässt sich speichern, ohne dass Regeln angefasst werden. Beim Löschen einer Regel verschwindet auch ihr OSS-Eintrag, beim Anlegen ein alter Eintrag mit derselben ID.
- **Aktiv sichtbar:** Das klassische Formular zeigt den Zustand einer Regel nicht gut erkennbar an. Hier steht er in der Tabelle, dazu die Kennzeichnung „OSS“.
- **Ort in einem Schritt:** Gewählt wird „Überall“, Zone, Land oder Bundesland. Der Server ergänzt Land und Zone selbst. Der Shop vergleicht alle drei Angaben; eine Regel für ein Land ohne dessen Zone verliert sonst gegen eine Regel für die Zone, und eine mit falscher Zone gilt nie. Solche alten Regeln werden gekennzeichnet (`issue`), neu Speichern behebt sie.
- **Keine doppelten aktiven Regeln:** Bei gleichen Bedingungen würde der Shop eine beliebige nehmen. Der Server lehnt das ab.
- **Prüfhilfe:** `TaxRuleResolver` wählt wie `TaxGateway::getAreaQuery`. Der Funktionstest vergleicht beide. Wer die Auswahl im Shop ändert, ändert sie auch dort.
- **OSS:** Das Panel des Moduls `datev` steht auf der Übersicht. Es braucht dessen Rechte und blendet sich sonst aus.

## Kundengruppen

- **Kürzel:** Kunden, Artikelpreise, Preise in Konfigurator-Vorlagen, Risikoregeln, Newsletter und E-Mail-Vorlagen speichern das Kürzel statt der ID. Sobald eines davon vorhanden ist, lässt es sich nicht mehr ändern (`CustomerGroupKeyUsage`); die Seite nennt den Grund. Das Kürzel der Standardgruppe (`EK` bzw. ID 1) steht immer fest. Neue Kürzel beginnen mit einem Buchstaben, weil PHP reine Ziffernfolgen als Array-Schlüssel in Zahlen umwandelt.
- **Warenkorbstaffel:** Gespeichert wird über die Ressource `customer_group` der REST-API, immer mit der vollständigen Staffel.
- **Löschen:** Gesperrt sind die Standardgruppe und Gruppen, die noch verwendet werden: Kunden (auch solche, die auf ihre Freischaltung warten), Shops, Versandarten, Gutscheine, Produktexporte, Risikoregeln, Customer Streams, nicht fertig versendete Newsletter. Mit gelöscht werden nach Rückfrage Artikelpreise, Preise in Konfigurator-Vorlagen, Steuerregeln, Preisgruppen-Rabatte und Ausschlüsse bei Artikeln und Kategorien. E-Mail-Vorlagen der Gruppe bleiben.
- **Kunden verschieben:** in Schritten zu 50 über die Kunden-Ressource, damit Ereignisse für Plugins laufen. Braucht `customer` / `update`.
- **Neue Gruppe und OSS:** Eine neue Gruppe hatte bisher keine der vorbelegten OSS-Regeln; ihre Bestellungen wären mit dem Inlandssatz berechnet worden. `OssTaxRules::addCustomerGroup()` legt sie an, aktiv nur, wenn OSS angewendet wird. Eigene Regeln der anderen Gruppen werden nicht kopiert, die Seite weist auf den Unterschied hin.

## Preisgruppen

- Rabatte je Kundengruppe ab einer Stückzahl. Hat der Artikel eigene Staffelpreise, gilt beides: Der Rabatt geht vom Staffelpreis für die bestellte Menge ab, z. B. 10 € ab 1 und 8 € ab 10 mit 10 % ab 10 ergeben 7,20 € ab 10 Stück. Kundengruppen ohne Rabatt behalten die Preise des Artikels.
- Diesen Preis rechnet der Warenkorb seit jeher (`sBasket`). Die Artikelseite führt die Mengengrenzen beider Staffeln zusammen (`GraduatedPricesService`) und rundet wie der Warenkorb: erst den Preis, dann den Preis mit Rabatt. Mengen unter der Mindestabnahme zeigt sie nicht. Listen, Filter und Sortierung zeigen weiter den Preis ab 1 Stück, mit „Staffelpreise in der Günstigsten Preis Berechnung berücksichtigen“ die letzte Staffel mit dem höchsten Rabatt.
- Listen runden nur einmal, in der Datenbank. In seltenen Fällen weicht der Preis dort um einen Cent ab.
- Artikel mit beidem nennt die Systemprüfung (`article-price-group-steps`).
- Zeilen mit gleicher Kundengruppe und Stückzahl behalten ihre ID. Erst werden entfallene Zeilen geschrieben, dann neue, weil die Datenbank jede Stückzahl nur einmal erlaubt.
- Löschen ist gesperrt, solange die Preisgruppe bei Artikeln eingeschaltet ist.

## Nach dem Speichern

- Der HTTP-Cache wird vollständig geleert (`ContentRefresh::everything()`), weil jede Änderung Preise auf allen Seiten betreffen kann. Das gilt auch für die OSS-Vorbelegung (`/v1/datev/oss/rules/…`), nicht für den Konsolenbefehl `nuevo5:datev:oss-rules`.
- Mit Elasticsearch/OpenSearch: Eine Änderung am Steuersatz kommt wie bisher über den Rückstand in den Index. Nach geänderten Steuerregeln, Kundengruppen oder Preisgruppen den Suchindex neu aufbauen, sonst zeigen Listen alte Preise.
- Der Preisverlauf für den niedrigsten Preis der letzten 30 Tage kennt Artikelpreise und berücksichtigt den Rabatt der Kundengruppe. Rabatte aus Preisgruppen kennt er nicht.

## Abweichungen vom klassischen Backend

- Prozentwerte nur von 0 bis 100, Beträge nicht negativ. Das prüft auch der Server.
- Stückzahlen in Preisgruppen sind ganze Zahlen.
- Das klassische Formular löscht weiterhin ohne Verwendungsprüfung.
- Die Ext-JS-App `backend/tax` war nirgends mehr eingebunden und ist entfernt.
