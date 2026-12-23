# Shops und Sprachshops

Modul `shops` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/shops.md`](../admin-api/shops.md).

Im klassischen Backend ist das ein Formular der Grundeinstellungen. Im neuen Backend hat es eigene Seiten unter „Einstellungen → Grundeinstellungen → Shops“. Das klassische Formular bleibt daneben nutzbar. Rechte wie dort: Ressource `config` mit `read`, `create`, `update`, `delete`.

## Aufbau

| Klasse in `Nuevo5\AdminApi\Shop` | Aufgabe |
|---|---|
| `ShopData` | ein Shop mit allen Feldern des Formulars, unveränderlich |
| `ShopReader` | liest alle Shops, beim Speichern mit Sperre |
| `ShopAddress` | Regeln für Domain und Pfad, öffentliche Adresse, doppelte Adressen |
| `ShopValidation` | Prüfung der Eingaben |
| `ShopConsequences` | Folgen für die Rückfrage |
| `ShopWriter` | speichert über die REST-API-Ressource `Shop`, leert Caches |
| `ShopDeletion` | löscht mit denselben Regeln für das klassische Formular und die REST-API |
| `ShopUsages`, `ShopRemoval` | Verwendung und Aufräumen beim Löschen |

Kommt im Kern eine Tabelle mit Bezug auf Shops hinzu, gehört sie in `ShopUsages` oder `ShopRemoval`.

## Adressen

`Shopware\Models\Shop\Repository::getActiveByRequest()` sucht den Shop zuerst über Domain und Pfadanfang, dann über die Alias-Domains, sonst gilt der Standardshop. Daraus folgt:

- Je Domain kann nur ein aktiver Shop ohne virtuellen Pfad stehen. `ShopAddress::conflict()` bildet das nach. Beim Speichern sind alle Shops gesperrt, damit nicht zwei Personen gleichzeitig dieselbe Adresse vergeben.
- Ein inaktiver Shop darf eine belegte Adresse schon tragen. Geprüft wird beim Aktivieren.
- Ein Sprachshop ohne virtuellen Pfad hat keine eigene Adresse. Kunden erreichen ihn über die Sprachauswahl.
- Aufrufe über eine andere Domain beantwortet der Shop mit einer dauerhaften Weiterleitung (301). Browser merken sie sich; eine falsche Domain wirkt deshalb nach dem Zurücknehmen noch nach.

Backend und Admin-API antworten unter jeder Domain, die auf den Server zeigt, unabhängig von den Shops. Darauf beruht der Prüflink der Seite: Öffnet sich unter der neuen Domain die Anmeldung, stimmen DNS und Zertifikat.

## Passwort

Folgen, die Shop oder Backend unerreichbar machen können, verlangen das Passwort (`PasswordConfirmation`). Zuerst kommt die Erklärung, dann die Abfrage. Name, Position oder Zuordnungen werden ohne Rückfrage gespeichert.

## Abweichungen vom klassischen Formular

- **Hauptshop wird Sprachshop:** Seine Sprachshops wechseln zum neuen Hauptshop. Das klassische Formular hängte sie immer an den Shop mit der ID 1; dort ist das ebenfalls korrigiert.
- **Löschen:** Dieselben Verwendungen verhindern das Löschen auch im klassischen Formular. Es zählt sie aber nicht auf, nennt die mitgelöschten Einstellungen, Übersetzungen, Textbausteine und Benachrichtigungen nicht und fragt bei einem aktiven Shop nicht nach dem Passwort. Hier verhindern Bestellungen, Kunden und Widerrufe das Löschen, die Seite bietet Deaktivieren an. Shopseiten, Formulare, Blogartikel, Kategorien, Einkaufswelten einer Kategorie und Zahlungsarten, die nur diesem Shop zugeordnet sind, muss man zuerst ändern: Ohne Zuordnung gälten sie in allen Shops. Bewertungen und Statistiken bleiben erhalten. Ausnahme sind die Daten der Suche: Suchbegriffe der Besucher sowie Einstellungen, Relevanz und Synonyme der HQ Enterprise Suche für diesen Shop werden mitgelöscht, auch bei ausgeschaltetem Plugin. Ebenso die Liste der nicht gefundenen Seiten dieses Shops.
- **Ausweichshop:** Steht ein Shop bei sich selbst als Shop für fehlende Übersetzungen (so in den Demodaten), gilt das als „keiner“ und wird beim nächsten Speichern entfernt.
- **Standardshop:** bleibt aktiv. Ohne aktiven Standardshop startet der Shop nicht. Zum vorübergehenden Schließen gibt es den Wartungsmodus.
- **Caches** werden nach dem Speichern geleert, passend zur Änderung. SEO-URLs entstehen danach nach und nach oder mit dem Lauf „SEO-URLs“ unter „Wartungsläufe“.
- **Neuer Shop:** beginnt inaktiv, mit `https` und den Werten des Standardshops für Sprache, Währung, Kundengruppe und Themes.
- **Tastatur:** Strg+S speichert. Die Kürzel Alt+Einfg und Alt+Entf gibt es nicht, weil Browser und Screenreader sie teils selbst belegen.

## REST-API

Die Ressource `shops` kennt zusätzlich `fallbackId` (`null` entfernt den Wert) und `pages` (Liste aus IDs, `{"id": 1}` oder `{"key": "gLeft"}`; leer entfernt alle). `GET /api/shops/{id}` liefert beide. Anfragen ohne diese Felder verhalten sich wie bisher.

`DELETE /api/shops/{id}` prüft dieselben Verwendungen wie das neue Backend. Der Standardshop, der Shop mit der ID 1 und Shops in Verwendung (z. B. Bestellungen, Kunden, Sprachshops) bleiben: Status 409, die Meldung nennt Art und Anzahl. Sonst entfernt der Aufruf Einstellungen, Übersetzungen und Textbausteine des Shops mit und leert die Caches. Nachfragen kann die REST-API dabei nicht. Weil das neue Backend für einen aktiven Shop das Passwort verlangt, lehnt sie ihn ebenfalls mit Status 409 ab: zuerst mit `PUT` und `{"active": false}` abschalten.
