# Admin-API: Kunden

Modul `customers` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/customers.yaml`](./openapi/customers.yaml).

## `GET /v1/customers` – Kunden

Angemeldet, Recht `customer` / `read` (wie die Kundenübersicht im Ext-JS-Backend). Liste nach dem Listen-Schema mit den Spalten der Kundenübersicht: `id`, `active`, `number`, `email`, `salutation`, `title`, `company`, `firstname`, `lastname`, `zipcode`, `city`, `countryId`, `country`, `customerGroupId`, `customerGroup`, `shopId`, `shop`, `firstLogin`, `lastLogin`, `guest`, `newsletter`, `lockedUntil`, `birthday`, `requestedGroup` (Name der angefragten Händlergruppe; Filter dazu: `merchantRequest`). Firma, Postleitzahl, Ort und Land stammen aus der Standard-Rechnungsadresse. `firstLogin` und `birthday` sind Daten (`YYYY-MM-DD`), die übrigen Zeitangaben ISO 8601; leere Daten sind `null`. Suche in Kundennummer, E-Mail-Adresse, Vor- und Nachname, Firma, Postleitzahl und Ort. Standardsortierung `-id` (neueste zuerst). Passwörter und Passwort-Hashes liefert die API nie.

## `GET /v1/customers/schema` – Spalten der Kundenliste

Angemeldet, Recht `customer` / `read`. Spalten mit Sortierung, Filtern und Suche (siehe „Listen“).

## `GET /v1/customers/filter-options` – Auswahl für die Filter der Kundenliste

Angemeldet, Recht `customer` / `read`. `customerGroups` und `shops` mit `id` und `name`, `countries` mit `id`, `name` und `active` (aktive Länder zuerst, dann nach Name), wie im Filterbereich der Kundenübersicht im Ext-JS-Backend. Gefiltert wird in der Liste mit `filter[customerGroupId]`, `filter[shopId]` und `filter[countryId]`.

## `DELETE /v1/customers/{id}` – Kunde löschen

Angemeldet, Recht `customer` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht über die Kunden-Ressource der REST-API (Doctrine-Ereignisse wie bisher) und entfernt wie das Ext-JS-Backend auch die Zuordnungen zu Kunden-Streams und den Eintrag im Kunden-Suchindex. Adressen werden mit dem Kunden gelöscht. Antwort `204`, `404` bei unbekannter ID.

## `POST /v1/customers/delete` – mehrere Kunden löschen

Wie `DELETE /v1/customers/{id}`, für bis zu 100 Kunden (`{"ids": [1, 2]}`). Antwort `{"deleted": [...], "notFound": [...]}`; unbekannte IDs sind kein Fehler.

## `GET /v1/customers/form-options` – Auswahl und Einstellungen für das Kundenformular

Angemeldet, Recht `customer` / `read`. Kundengruppen (`key`, `name`), Shops, Länder mit Bundesländern (`stateRequired`: Bundesland Pflicht), Anreden aus der Grundeinstellung `shopsalutations` mit Bezeichnung in der Sprache des Benutzers, Einstellungen (`salutationRequired`, `managedNumbers` = Kundennummern vergibt der Shop, `minPasswordLength`, Telefon und Adresszusätze anzeigen bzw. Pflicht), Zahlungsarten (`payments` mit `kind`: `sepa`, `debit` oder `null` je nach Bankdaten; Name in der Sprache des Benutzers), `paymentSettings` (BIC anzeigen bzw. Pflicht laut Grundeinstellungen) und die Freitextfelder von `s_user_attributes` (wie `GET /v1/attributes/{table}`).

## `GET /v1/customers/{id}` – Kunde

Angemeldet, Recht `customer` / `detail` (wie das Kundenfenster des Ext-JS-Backends). Stammdaten, Sprach-Shop (`languageShopId`) und Shop, `guest` (Schnellbesteller ohne Konto), `lockedUntil` (nur wenn noch gesperrt), Erst- und Letztlogin, `changed` (Zeitpunkt der letzten Änderung, für `PUT`), Kennzahlen `stats` (Bestellungen ohne Status −1 und 4, deren Umsatz, Betrag der Bestellungen mit Zahlungsstatus 16 „Zahlungsausfall“), zugeordnete Customer Streams, Standard-Rechnungs- und Lieferadresse, Zahlungsart (`paymentId`), gespeicherte Bankdaten je Zahlungsart (`paymentData`: SEPA und Lastschrift) und die Freitextfelder (`attributes`), dazu `canLoginAs` (seit C3a8: Recht `customer` / `perform_order` und Anmeldung mit Sitzung). Das Passwort wird nie ausgegeben. `404` bei unbekannter ID.

## `PUT /v1/customers/{id}` – Kunde ändern

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder werden geändert: `email`, `active`, `customerGroupKey`, `languageShopId`, `number` (nicht änderbar, wenn der Shop die Kundennummern vergibt), `salutation`, `title`, `firstname`, `lastname`, `birthday` (`JJJJ-MM-TT` oder `null`), `internalComment`, `newPassword` (mindestens so lang wie in der Grundeinstellung `minpassword`), `attributes` (Objekt mit Freitextfeldern).

`changed` ist Pflicht: der Wert aus dem letzten Lesen. Wurde der Kunde inzwischen gespeichert, antwortet die API mit `409` (`code: changed`, aktueller Wert in `changed`); mit `"force": true` wird trotzdem gespeichert („Änderungen überschreiben?“ im Ext-JS-Backend). Gespeichert wird über die Kunden-Ressource der REST-API, die Kunde und Standardadressen auf dem Server prüft. Wie im Ext-JS-Backend: Beim Aktivieren eines Kunden ohne Erstlogin (Double-Opt-in nicht abgeschlossen) wird das Erstlogin gesetzt; ein Kunde ohne Nummer bekommt eine aus dem Nummernkreis, wenn der Shop die Nummern vergibt. Antwort wie `GET`. Fehler: `422` mit `errors` (`field`, `code`), z. B. `email`/`format`, `email`/`taken`, `firstname`/`required`, `newPassword`/`length`, `attributes.<name>`/`type`, Feldnamen ohne Bedeutung mit `unknown`; Fehler der Standardadressen mit `defaultAddress.<feld>`. Zahlungsart und Bankdaten (seit C3a7): `paymentId` (geänderte Zahlungsart wird wie im Ext-JS-Backend auch als Voreinstellung gespeichert) und `paymentData` für die gesendete bzw. aktuelle Zahlungsart, nur bei SEPA (`iban` Pflicht und mit Prüfziffer, `bic` je nach Grundeinstellung Pflicht, `bankName`, `useBillingData`) und Lastschrift (`accountNumber`, `bankCode`, `bankName`, `accountHolder`, alle Pflicht); Felder der anderen Art werden geleert. Fehler mit `paymentData.<feld>`, z. B. `iban`/`iban`, `bic`/`bic`.

## `POST /v1/customers` – Kunde anlegen

Angemeldet, Recht `customer` / `create`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie bei `PUT`, Pflicht: `email`, `customerGroupKey`, `languageShopId`, `firstname`, `lastname`, `newPassword`, `billingAddress` (und `salutation`, wenn die Anrede Pflicht ist). `billingAddress`: `salutation`, `title`, `company`, `department`, `vatId`, `firstname`, `lastname`, `street`, `additionalAddressLine1`, `additionalAddressLine2`, `zipcode`, `city`, `countryId`, `stateId`, `phone`; Pflichtfelder wie bei der Registrierung im Shop. Die Adresse wird Standard-Rechnungs- und Lieferadresse. Angelegt wird über die Kunden-Ressource der REST-API (Registrierungsdienst des Shops); es wird keine E-Mail versendet. Ohne `paymentId` gilt die Standard-Zahlungsart des Shops; `paymentData` nur zusammen mit `paymentId`. Antwort `201` wie `GET`. Fehler der Adresse mit `billingAddress.<feld>`.

## `POST /v1/customers/{id}/unlock` – Kundenkonto entsperren

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Hebt die Sperre nach fehlgeschlagenen Anmeldungen auf (Sperrzeit und Zähler der Fehlversuche zurückgesetzt, über den Entsperrdienst des Shops). Ändert `changed` nicht. Antwort `204`, `404` bei unbekanntem Kunden.

## `POST /v1/customers/{id}/convert-guest` – Gast in Kundenkonto umwandeln

Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Wie „Konto erstellen“ im Ext-JS-Backend: Der Gast wird ein Kundenkonto und bekommt eine Kundennummer, wenn der Shop die Nummern vergibt. Es wird keine E-Mail versendet; das Passwort bleibt das zufällige des Gastes, der Kunde vergibt eins über „Passwort vergessen“ (oder ein neues Passwort mit `PUT`). Antwort wie `GET /v1/customers/{id}`. `409` mit `code: not_guest`, wenn der Kunde kein Gast ist, `code: email_taken`, wenn ein anderes Kundenkonto die E-Mail-Adresse nutzt.

## `POST /v1/customers/{id}/login-as` – Als Kunde einloggen

Angemeldet mit Sitzung, Recht `customer` / `perform_order`, `X-CSRF-Token`; nicht mit Zugangsschlüssel (`403`). Wie „Bestellung durchführen“ im Ext-JS-Backend: Antwort `200` mit `url` (einmaliger Link `{Shop-URL}/loginascustomer?customerId=…&token=…` in den Sprach-Shop des Kunden), `expiresIn` (Sekunden, 60) und `shop` (`id`, `name`). Der Link meldet den Browser im Shop als Kunde an und leitet auf die Startseite; er gilt nur einmal und verfällt nach 60 Sekunden, auch ein gescheiterter Versuch (anderer Kunde, anderer Shop) verbraucht ihn. Gespeichert wird nur der SHA-256-Hash des Tokens, gebunden an Backend-Benutzer, Kunde und Shop. Beim Einlösen prüft der Shop erneut Benutzer, Recht und Kundenkonto. Jeder Vorgang steht im Backend-Log (`s_core_log`, „Login as customer“), ohne Token. Das Passwort des Kunden wird nicht verwendet. Fehler: `404` bei unbekanntem Kunden, `409` mit `code: inactive` (Konto inaktiv), `locked` (nach Fehlversuchen gesperrt) oder `shop_inactive` (Shop des Kunden inaktiv). `GET /v1/customers/{id}` meldet mit `canLoginAs`, ob der Benutzer die Aktion nutzen darf.

## `GET /v1/customers/{id}/merchant-request` – Offene Händleranfrage

Rechte `customer` / `read` und `widgets` / `swag-merchant-widget` (wie die Händler-Freischaltung im Ext-JS-Backend). `decision` ist `accept` oder `reject`. Antwort: `customerId`, `name`, `company`, `email`, `customerGroup` (`key`, `name`) und `mail` mit `fromMail`, `fromName`, `subject`, `content` aus der Vorlage `sCUSTOMERGROUP<Gruppe>ACCEPTED` bzw. `…REJECTED` in der Sprache des Kunden. Ohne Vorlage sind Betreff und Text leer. `404` mit `code: no_request`, wenn keine Anfrage offen ist. Offene Anfragen findet die Kundenliste mit `filter[merchantRequest]=true`; `requestedGroup` nennt dort die Gruppe.

## `POST /v1/customers/{id}/merchant-request/accept` – Händler freischalten

Rechte wie beim Lesen, mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht: `customerGroup` (die gelesene Gruppe), `fromMail`, `fromName`, `subject` und `content` (reiner Text, wird nicht noch einmal als Vorlage verarbeitet). Die E-Mail geht immer an die Adresse des Kunden. Der Kunde bekommt die angefragte Kundengruppe, die Anfrage ist geschlossen. Antwort `204`. `409` mit `code: changed` (der Kunde fragt inzwischen eine andere Gruppe an) oder `group_missing`; `422` je Feld; `502` mit `code: send_failed`, wenn die E-Mail nicht verschickt werden konnte. Dann bleibt die Anfrage offen.

## `POST /v1/customers/{id}/merchant-request/reject` – Händleranfrage ablehnen

Wie `accept`, der Kunde behält aber seine Kundengruppe. `group_missing` kommt nicht vor.

## `GET /v1/customers/{id}/addresses` – Adressen eines Kunden

Angemeldet, Recht `customer` / `detail`. Alle Adressen des Kunden (höchstens 500) mit `defaultBilling`/`defaultShipping`, Land und Bundesland (ID und Name) und Freitextfeldern; dazu die Beschreibung der Freitextfelder von `s_user_addresses_attributes` (`attributes`). `404` bei unbekanntem Kunden.

## `POST /v1/customers/{id}/addresses` – Adresse anlegen

Angemeldet, Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder wie `billingAddress` bei `POST /v1/customers`, dazu `defaultBilling`, `defaultShipping` (true: wird Standardadresse) und `attributes`. Gespeichert wird über die Adress-Ressource der REST-API (AddressService, AddressValidator). Antwort `201` mit der Adresse wie in der Liste. Fehler `422` je Feld.

## `PUT /v1/customers/{id}/addresses/{addressId}` – Adresse ändern

Wie `POST`, Recht `customer` / `update`. Ersetzt alle Felder der Adresse: nicht gesendete Textfelder werden geleert, wie beim Formular des Ext-JS-Backends. `defaultBilling`/`defaultShipping` `true` machen die Adresse zur Standardadresse; `false` entfernt die Eigenschaft nicht, weil jeder Kunde eine Standardadresse braucht. Freitextfelder werden nur geändert, wenn `attributes` gesendet wird. `404`, wenn die Adresse nicht zum Kunden gehört.

## `DELETE /v1/customers/{id}/addresses/{addressId}` – Adresse löschen

Recht `customer` / `update`; mit Sitzung zusätzlich `X-CSRF-Token`. Antwort `204`. Standard-Rechnungs- und Lieferadressen lassen sich nicht löschen (`409`, `code: default_address`); erst eine andere Adresse zur Standardadresse machen.

## `GET /v1/customers/{id}/orders` – Bestellungen eines Kunden

Angemeldet, Recht `customer` / `detail` und zusätzlich `order` / `read` (sonst `403`). Wie im Ext-JS-Backend ohne Bestellungen mit Status `-1` („Abgebrochen“) und `4` („Storniert / Abgelehnt“). Parameter: `page` (ab 1), `limit` (1 bis 100, Standard 20), `sort` (`orderTime`, `number`, `invoiceAmount`, `orderStatus`, `paymentStatus`; mit `-` absteigend, Standard `-orderTime`), `search` (Bestellnummer, Zahlungs- oder Versandart vom Anfang an, Rechnungsbetrag mit `,` oder `.`). Antwort: `items` mit `id`, `number`, `orderTime`, `invoiceAmount`, `currency`, `payment` und `dispatch` (`id`, `name` in der Sprache des Benutzers, `null` wenn gelöscht), `orderStatus` und `paymentStatus` (`id`, `name`), dazu `total`, `page`, `limit`. `400` bei ungültigen Parametern, `404` bei unbekanntem Kunden.

## `GET /v1/customers/{id}/orders/chart` – Umsatz je Monat

Rechte wie bei der Liste. Parameter `from` und `to` (`YYYY-MM-DD`, beide Tage eingeschlossen); Standard: die letzten zwölf Monate bis heute. Höchstens 120 Monate. Antwort: `from`, `to` und `months` mit jedem Monat des Zeitraums (`month` als `YYYY-MM`, `amount`, `count`), auch Monaten ohne Bestellung. Beträge sind wie im Ext-JS-Backend die Rechnungsbeträge ohne Umrechnung der Währung, ohne Bestellungen mit Status `-1` und `4`.
