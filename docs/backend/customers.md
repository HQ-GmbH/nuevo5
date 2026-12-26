# Kunden (C3a)

Modul `customers` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/customers.md`](../admin-api/customers.md).

Teilschritte von C3a (Kunden), festgelegt am 17.12.2026 nach der Funktionsliste des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/customer/`, Controller `Customer`, `CustomerQuickView`, `CustomerStream`, `Address`):

| Schritt | Inhalt |
|---|---|
| C3a1 | Kundenliste: Spalten, Filter, Suche und Sortierung wie im Ext-JS-Modul, Seitengröße, Löschen auch mehrerer Kunden (mit Stream-Zuordnungen und Suchindex wie bisher) |
| C3a2 | Detail: Stammdaten mit Prüfung auf dem Server (auch E-Mail-Adresse), Kundennummer, Passwort, Freitextfelder, Kennzahlen (Bestellungen, Umsatz), Schutz gegen gleichzeitiges Bearbeiten |
| C3a3 | Adressen: Liste, anlegen, bearbeiten, löschen, Standard-Rechnungs- und Lieferadresse, Freitextfelder |
| C3a4 | Bestellungen des Kunden mit Umsatzdiagramm |
| C3a5 | Aktionen: entsperren, Gast in Kundenkonto umwandeln („Als Kunde einloggen“ als eigener Schritt C3a8) |
| C3a6 | Customer Streams: Liste, alle Bedingungen, statisch und dynamisch, Kunden zuordnen, Index, Vorschau, Diagramme |
| C3a7 | Zahlungsdaten und Lastschrift (aus dem Kern-Plugin PaymentMethods) |
| C3a8 | „Als Kunde einloggen“ (im Ext-JS-Modul „Bestellung durchführen“): einmaliger, kurzlebiger Link in den Shop des Kunden, Recht `customer` / `perform_order`, Protokoll (entschieden am 18.12.2026) |

Stand: C3a1 bis C3a8 sind umgesetzt (Seite „Kunden (Vorschau)“ mit Detailseite, Adressen, Bestellungen, Entsperren, Gast umwandeln, Zahlungsart mit Bankdaten, „Als Kunde einloggen“ und „Kunde anlegen“, Endpunkte `/v1/customers…`; Seite „Customer Streams (Vorschau)“, Endpunkte `/v1/customer-streams…`), warten auf den Test in den Dev-Shops. Abweichungen vom Ext-JS-Modul: Die Liste nutzt nicht das Event `Shopware_Controllers_Backend_CustomerQuickView_listQuerySearchFields` (es erweitert eine DQL-Abfrage, die Admin-API arbeitet mit SQL) und nicht die Elasticsearch-Suche des Backends; gesucht wird in Kundennummer, E-Mail-Adresse, Firma, Vor- und Nachname, PLZ und Ort der Standard-Rechnungsadresse.

C3a2 im Vergleich mit dem Ext-JS-Modul:
- Prüfung auf dem Server: Das Ext-JS-Backend prüfte beim Speichern nur im Browser. Die Admin-API speichert über die Kunden-Ressource der REST-API (CustomerValidator für Name, Anrede, E-Mail-Adresse; AddressValidator für die Standardadressen) und prüft vorher Pflichtfelder, Längen, Auswahlwerte, E-Mail-Format und doppelte E-Mail-Adressen. Ungültige Altdaten einer Standardadresse verhindern deshalb das Speichern des Kunden, bis die Adresse korrigiert ist (C3a3).
- Passwort: mindestens so lang wie in der Grundeinstellung „Minimale Passwortlänge“ (`minpassword`); das Ext-JS-Backend kannte keine Mindestlänge. Der Generator nutzt den kryptografischen Zufallsgenerator des Browsers.
- Anlegen: Kunde und erste Adresse in einer Anfrage über den Registrierungsdienst des Shops (das Ext-JS-Backend speicherte beide nacheinander). Es wird keine E-Mail versendet. Einstellung „Aktiv“ wird übernommen.
- Rechte: Lesen `customer` / `detail`, Ändern `update`, Anlegen `create`, Auswahllisten `read`. Die Freitextfelder nutzen die neue Klasse `Nuevo5\AdminApi\Form\AttributeForm` (auch für die Module C3b und C3c).
- Noch nicht in C3a2: Adressen bearbeiten (C3a3, siehe unten), Bestellungen (C3a4), Entsperren, „Als Kunde einloggen“ und „Konto erstellen“ für Gäste (C3a5), Customer-Stream-Zuordnung bearbeiten (C3a6), Zahlart und Zahlungsdaten (C3a7).

C3a3 im Vergleich mit dem Ext-JS-Modul:
- Speichern über die Adress-Ressource der REST-API (AddressService mit AddressValidator); vorher prüft die Admin-API Pflichtfelder nach den Grundeinstellungen, Längen, Anrede, Land und Bundesland (Pflicht, wenn das Land es verlangt).
- `PUT /v1/customers/{id}/addresses/{addressId}` ersetzt alle Felder: ein fehlendes oder leeres Feld wird geleert. Die Ressource selbst übergeht leere Werte; die Admin-API setzt sie deshalb vorher am Datensatz.
- Standardadressen lassen sich nicht löschen (409 mit `code: default_address`), wie im Ext-JS-Modul. Eine Adresse wird über die Optionen „Als Standard-Rechnungsadresse“ bzw. „Als Standard-Lieferadresse“ zum Standard.
- Rechte: Liste `customer` / `detail`, Anlegen, Ändern und Löschen `customer` / `update`.
- Die Prüfung der Felder liegt in `Nuevo5\AdminApi\Form\CustomerAddressInput` und gilt auch für die erste Adresse beim Anlegen eines Kunden.

C3a4 im Vergleich mit dem Ext-JS-Modul:
- Liste und Diagramm ohne Bestellungen mit Status −1 („Abgebrochen“) und 4 („Storniert / Abgelehnt“), Beträge ohne Umrechnung der Währung, wie dort. Die Liste zeigt zusätzlich die Währung je Bestellung.
- Diagramm: jeder Monat des Zeitraums, auch ohne Bestellung, mit Anzahl der Bestellungen; der Tag „Bis“ zählt ganz mit (im Ext-JS-Modul fehlten Bestellungen des letzten Tages nach Mitternacht). Höchstens 120 Monate. Säulen statt Linie, mit Tabellenansicht.
- „Bestellung öffnen“ öffnet das Bestellmodul des klassischen Backends eingebettet mit der Bestellung (Kompatibilitätsmodus mit `nuevo5Record`).
- Namen der Bestell- und Zahlungsstatus aus denselben Textbausteinen wie das Ext-JS-Modul; fehlende Textbausteine werden beim Lesen nicht angelegt.
- Rechte: `customer` / `detail` und `order` / `read`. Ohne Recht für Bestellungen zeigt die Detailseite einen Hinweis statt der Karte.

C3a5 im Vergleich mit dem Ext-JS-Modul:
- Entsperren über den Entsperrdienst des Shops wie dort; Recht `customer` / `update`.
- „Kundenkonto erstellen“ für Gäste: wie dort über das Speichern des Kunden (Kundennummer, wenn der Shop sie vergibt). Zusätzlich lehnt die Admin-API ab, wenn ein anderes Kundenkonto die E-Mail-Adresse nutzt (409), statt die Prüfung allein dem Speichern zu überlassen. Nur ohne ungespeicherte Änderungen, weil das Formular danach neu geladen wird. Recht `customer` / `update`.
- „Als Kunde einloggen“ folgt als eigener Schritt C3a8 (siehe unten).

C3a7 im Vergleich mit dem Ext-JS-Modul (Zahlungsdaten aus dem Kern-Plugin PaymentMethods):
- Zahlungsart und Bankdaten werden mit dem Kunden gespeichert (`paymentId`, `paymentData` bei `PUT`/`POST /v1/customers`), über die Kunden-Ressource der REST-API. Eine geänderte Zahlungsart wird wie dort auch als Voreinstellung (`paymentPreset`) gespeichert; die Risikoverwaltung prüft sie nicht, darauf weist die Seite hin.
- Bankdaten je Zahlungsart wie dort: SEPA (IBAN, BIC, Bankname, Rechnungsadresse in das Mandat übernehmen) und Lastschrift (Kontonummer, Bankleitzahl, Bankname, Kontoinhaber). Beim Wechsel der Zahlungsart zeigt die Seite die zu ihr gespeicherten Daten.
- Strenger als dort: Das Ext-JS-Modul prüfte nichts. Die Admin-API verlangt die Pflichtfelder wie die Zahlungsarten im Shop (SEPA: IBAN, BIC je nach Grundeinstellung; Lastschrift: alle vier Felder), prüft die Prüfziffer der IBAN und das Format des BIC und speichert IBAN und BIC in Großbuchstaben ohne Leerzeichen. Bankdaten werden nur gesendet, wenn sie sich geändert haben; ein Wechsel der Zahlungsart ohne Bankdaten bleibt möglich.
- Eine inaktive Zahlungsart ist nur für Kunden wählbar, die sie bereits haben.
- Rechte wie beim Kunden: Ändern `customer` / `update`, Anlegen `create`.

C3a8 („Als Kunde einloggen“) im Vergleich mit dem ursprünglichen Ablauf im Ext-JS-Modul (`Shopware_Controllers_Backend_Customer::performOrderAction()` und `performOrderRedirectAction()`). Seit dem 25.12.2026 nutzt `performOrderAction()` denselben Link; `performOrderRedirectAction()` bleibt nur für Plugins:
- Ablauf: `POST /v1/customers/{id}/login-as` (Recht `customer` / `perform_order`, mit Sitzung und CSRF-Token) gibt einen Link `{Shop-URL}/loginascustomer?customerId=…&token=…` zurück; das neue Backend öffnet ihn in einem neuen Tab. Der Shop-Controller `Nuevo5\Frontend\LoginAsCustomerController` (Frontend-Controller `loginascustomer`) löst den Link ein, beginnt eine neue Sitzung, meldet den Kunden an, markiert die Sitzung wie dort als „Admin“ (kein HTTP-Cache, keine Statistik) und leitet auf die Startseite des Shops weiter.
- Shop wie dort: der Sprach-Shop des Kunden (`s_user.language`), der aktiv sein muss; Host und Basis-URL aus dem Shop bzw. Hauptshop, ohne Host des Shops der Host der Anfrage. Da der Link auf dem Host des Shops eingelöst wird, setzt der Shop sein Sitzungs-Cookie selbst; das Ext-JS-Backend meldete den Kunden im Backend an und setzte die Cookies über eine zweite Weiterleitung.
- Link: Token aus 32 Zufallsbytes, gespeichert wird nur sein SHA-256-Hash (in `s_core_optin`, Typ `nuevo5LoginAsCustomer`) mit Backend-Benutzer, Kunde und Shop. Gültig 60 Sekunden (Ext JS: 300) und nur einmal: Der erste Einlöseversuch löscht ihn, auch wenn er scheitert (abgelaufen, anderer Kunde, anderer Shop). Beim Einlösen prüft der Shop erneut, ob der Backend-Benutzer aktiv ist und das Recht noch hat und ob der Kunde aktiv und nicht gesperrt ist. Antwort bei ungültigem Link: `403` mit kurzem Text, ohne Anmeldung. `Referrer-Policy: no-referrer` und `Cache-Control: no-store`.
- Passwort: Das Ext-JS-Backend meldete über den Passwort-Hash des Kunden an (`sLogin` mit `passwordMD5`). nuevo5 liest und ändert das Passwort nicht; die Sitzung wird wie nach einer erfolgreichen Anmeldung in `sAdmin::loginUser()` aufgebaut (`sUserId`, `sUserMail`, `sUserPasswordChangeDate`, letzte Anmeldung). Die Plugin-Ereignisse `Shopware_Modules_Admin_Login_Successful` und `Shopware_Modules_Admin_CheckUser_Successful` werden ausgelöst, `Shopware_Modules_Admin_Login_Start` nicht.
- Rechte: Das Ext-JS-Backend blendet nur die Schaltfläche ohne Recht aus. Die Admin-API prüft `customer` / `perform_order` auf dem Server; Zugangsschlüssel von Anbindungen (C1d) dürfen den Endpunkt nicht nutzen (`403`). `GET /v1/customers/{id}` meldet mit `canLoginAs`, ob die Schaltfläche erscheint.
- Inaktive oder gesperrte Konten: `409` mit `code: inactive` bzw. `locked` (Ext JS öffnete den Shop ohne Anmeldung), inaktiver Shop `409` mit `code: shop_inactive`.
- Protokoll: Ausgeben, Anmelden und abgelehnte Versuche stehen im Backend-Log (`s_core_log`, Modul „Log“, Eintrag „Login as customer“: Backend-Benutzer, Kunde mit Nummer, Shop, Zeit, gekürzte IP-Adresse) und im Core-Log; nie mit Token oder Passwort.

Rechte: Jede Aktion der Admin-API bekommt ein ausdrückliches Recht der Ressource `customer` bzw. `customerstream`; nichts ist allein mit „lesen“ erlaubt, was Daten ändert.
