# Gutscheine

Modul `vouchers` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/vouchers.md`](../admin-api/vouchers.md).

Seiten: `/vouchers` (Liste), `/vouchers/new` (mit `?copy=<id>` als Kopie), `/vouchers/{id}`. Der Menüeintrag „Gutscheine“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Felder sind vorhanden: Code oder individuelle Codes, Bestellnummer, Stückzahl, Einlösungen je Konto, Betrag oder Prozent, Mindestbestellwert, Versandkosten, Zeitraum, Steuer, Shop, Kundengruppe, Customer Streams, Hersteller, Artikel, „Rabatt nur auf die gewählten Artikel“ und Freitextfelder. Dazu Duplizieren, Löschen einzeln und mehrfach, Codes erzeugen, suchen, exportieren und als eingelöst markieren.
- Neu: Status (gültig, geplant, abgelaufen, aufgebraucht, noch ohne Codes) mit Filter, Export der Gutscheinliste, Vorschläge für Code und Bestellnummer, Beispiele für den Aufbau der Codes, ein Text, der die Wirkung des Gutscheins beschreibt, Deaktivieren und Schutz gegen gleichzeitiges Bearbeiten.
- Duplizieren öffnet ein neues Formular mit allen Werten; gespeichert wird erst nach Eingabe einer eigenen Bestellnummer. Individuelle Codes werden nicht mitkopiert.
- Code und Bestellnummer werden beim Speichern geprüft, nicht mehr bei jedem Tastendruck. Neu geprüft wird, dass ein allgemeiner Code keinem individuellen Code gleicht (der Shop sucht zuerst nach allgemeinen Codes) und dass kein Artikel die Bestellnummer hat.
- Löschen: Ein Gutschein mit eingelösten oder vergebenen Codes lässt sich nicht mehr löschen, sonst verlören Kundinnen und Kunden ihren Code und die Auswertung die Einlösungen. „Deaktivieren“ setzt stattdessen das Ende auf gestern. Freie Codes werden nach Rückfrage mit gelöscht. Newsletter, die noch nicht versendet sind, verhindern das Löschen. Verschickt der Shop die Codes mit der Geburtstags-E-Mail (Bestellnummer aus `birthdayVoucher`, Standard `birthday`, Cronjob eingeschaltet), nennt die Rückfrage das.

## Arten

`s_emarketing_vouchers.voucher_type` (Migration 3400, `Nuevo5\Components\Voucher\VoucherType`) legt fest, was geschieht, wenn der Gutschein mit den übrigen Rabatten mehr wert ist als die Artikel.

| Wert | Admin-API | Verhalten |
|---|---|---|
| `discount` | `discount` | Rabattgutschein: wird auf den Warenwert gekürzt, der Rest verfällt |
| `NULL` oder unbekannt | `none` | nicht festgelegt: wird ganz entfernt und bleibt gültig, wie bisher |

- Neue Gutscheine aus dem neuen Backend und der Admin-API sind Rabattgutscheine. Vorhandene, aus Shopware 5 übernommene und im klassischen Modul angelegte haben keine Art. Das klassische Modul zeigt die Art nicht und lässt sie beim Speichern unverändert.
- Gekürzt wird nur in `sBasket::sAddVoucher()`. Der Betrag steht danach in der Position; Kasse, Bestellung, Belege und Exporte lesen ihn dort. Bei jedem Aktualisieren des Warenkorbs wird der Gutschein neu mit seinem vollen Wert eingesetzt, deshalb wächst er mit dem Warenkorb wieder.
- Obergrenze sind die Artikel (bei „Rabatt nur auf die gewählten Artikel“ nur diese) abzüglich fester Abschläge für Zahlungs- und Versandarten. Zuschläge und Versandkosten zahlt der Gutschein nicht. Mindermengenzuschlag, prozentuale Zu- und Abschläge und der Kundengruppenrabatt werden danach vom Rest berechnet; reicht der nicht, werden sie gekürzt und nicht noch einmal der Gutschein.
- Nettokunden: Weder die Nettosumme noch die Summe mit Steuer wird kleiner als 0. Ohne Steuer zählt nur die Nettosumme.
- Bleibt nichts übrig, weil schon die festen Abschläge den Warenwert erreichen, entfällt auch ein Rabattgutschein ganz und bleibt gültig.
- Hinweis an die Kundschaft: `sBasketVoucherReduced` (`used`, `value`) in den Templates des Warenkorbs und der Kasse, Textbaustein `VoucherReduced` in `frontend/checkout/error_messages`.
- Der Mindestbestellwert darf bei Rabattgutscheinen kleiner sein als der Betrag. Ohne Angabe ist er beim Anlegen weiter so hoch wie der Betrag.
- Geplant: der Wertgutschein als Zahlungsmittel mit Restguthaben, siehe [`../ROADMAP.md`](../ROADMAP.md#gutscheinarten).

## Individuelle Codes

| Stand in `s_emarketing_voucher_codes` | Bedeutung |
|---|---|
| `cashed = 0`, `userID` leer | frei |
| `cashed = 0`, `userID` gesetzt | vergeben, z. B. mit der Geburtstags-E-Mail oder für einen abgebrochenen Warenkorb |
| `cashed = 2` | vergeben, mit einem Newsletter versendet |
| `cashed = 1` | eingelöst |

- Erzeugen (`Nuevo5\AdminApi\Voucher\VoucherCodeRuns`, Tabelle `s_nuevo5_voucher_code_runs`, Migration 3206): bis 5.000 Codes in der Anfrage, sonst über die [Hintergrundverarbeitung](background-runs.md) (Art `voucher_codes`) in Schritten zu 5.000. Jeder Schritt ist eine Transaktion; nach einem Abbruch geht es ohne doppelte oder fehlende Codes weiter. Abgeschlossene Läufe werden nach 30 Tagen beim nächsten Erzeugen gelöscht; sie enthalten keine Codes.
- Ergänzen oder ersetzen: Beim Ersetzen entstehen zuerst die neuen Codes, dann werden die freien entfernt, die es beim Start gab. So gibt es immer einlösbare Codes. Eingelöste und vergebene Codes und solche in einem Warenkorb bleiben; das prüft jede Löschanweisung selbst. Ob ein Code in einem Warenkorb liegt, hängt nicht an der Bestellnummer, denn sie kann sich inzwischen geändert haben.
- Scheitert ein kleiner Lauf in der Anfrage, bleibt er mit dem Grund offen oder läuft im Hintergrund weiter. Die Antwort enthält diesen Stand, die Seite zeigt ihn mit „Fortsetzen“ und „Abbrechen“.
- Zufall und Eindeutigkeit: Die Zeichen kommen aus `random_int()`. Der eindeutige Schlüssel der Tabelle schließt doppelte Codes im ganzen Shop aus. Speichern eines Gutscheins und Erzeugen nutzen dieselbe Sperre (`ShopLock`, `nuevo5_voucher_codes`), damit kein individueller Code einem allgemeinen gleicht. Je Code des Gutscheins muss der Aufbau mindestens 10.000 Möglichkeiten haben.
- Zurücknehmen einer Einlösung: Der Code gehört weiter seiner Kundin oder seinem Kunden. Ist niemand bekannt, gilt er als versendet (`cashed = 2`), damit ihn der Shop nicht noch einmal verteilt.
- `numberofunits` ist bei individuellen Codes die Zahl der Codes und wird nach dem Erzeugen gesetzt. Der Shop wertet sie dort nicht aus, das klassische Backend zeigt sie an.

## Hinweise

- Einlösungen eines allgemeinen Codes zählt der Shop über die Bestellnummer der Positionen. Wer sie nach der ersten Einlösung ändert, setzt die Zählung zurück; die Seite warnt davor. Bei individuellen Codes warnt sie, solange welche in Warenkörben liegen: Der Shop findet den Gutschein beim Bestellen über die Bestellnummer der Position und markiert den Code sonst nicht als eingelöst.
- Beträge gelten in der Währung des Standardshops, der Warenkorb rechnet sie um.
- Gespeichert wird über die Modelle `Shopware\Models\Voucher\Voucher` und `Code`, Doctrine-Ereignisse von Plugins laufen weiter. Neue und entfernte Codes laufen wie im klassischen Modul direkt über SQL.
- Prüfen von Hand: Gutschein mit individuellen Codes anlegen, einen Code im Warenkorb einlösen, dann „Freie Codes ersetzen“; der Code im Warenkorb muss gültig bleiben.
