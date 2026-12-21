# Customer Streams (C3a6)

Modul `customer-streams` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/customer-streams.md`](../admin-api/customer-streams.md).

C3a6 (Customer Streams), erster Teil: Admin-API für Liste, Detail, Anlegen, Ändern, Löschen, Vorschau und Zuordnung von Kunden zu statischen Streams. C3a6b ergänzt die Indexierung (Kunden analysieren und dynamische Streams indizieren, jeweils in Schritten zu 250) und die beiden Diagramme, C3a6c die Seiten „Customer Streams (Vorschau)“ (Liste) und Stream-Detail im neuen Backend. Im Vergleich mit dem Ext-JS-Modul:
- Bedingungen: Das Ext-JS-Backend schickt Klassennamen mit Konstruktor-Argumenten. Die Admin-API nimmt nur die 35 Bedingungen des Kerns als Liste `{type, …}` an, prüft jeden Parameter (Operatoren, Wertebereiche, Datum, Auswahlwerte, Felder von `s_user_attributes`) und erzeugt die Objekte selbst (`Nuevo5\AdminApi\Form\CustomerStreamConditions`). Gespeichert wird im bisherigen Format; Bedingungen von Plugins bleiben beim Speichern unverändert und werden als `unsupportedConditions` gemeldet.
- Lesen schreibt nicht: Die Liste des Ext-JS-Backends setzt beim Laden abgelaufene Einfrierzeitpunkte zurück. Die Admin-API meldet nur `frozen`; das Zurücksetzen bleibt bei Cronjob und Indexierung.
- Name und Beschreibung ohne HTML-Tags auch auf dem Server (das Ext-JS-Formular entfernte sie nur im Browser).
- Einfrierzeitpunkt nur bei statischen Streams und nur in der Zukunft, auch auf dem Server geprüft.
- Kunden zuordnen und entfernen nur bei statischen Streams, wie in der Oberfläche des Ext-JS-Backends (dort prüfte der Server es nicht).
- Kunden analysieren: Die Kunden werden ausdrücklich nach ID sortiert abgearbeitet (die Abfrage des Ext-JS-Backends nennt keine Reihenfolge); jeder Schritt gibt die ID für den nächsten zurück.
- Diagramme: Zeitraum wählbar (1 bis 120 Monate, Standard 12 bis einschließlich des laufenden Monats). Werte wie dort: Rechnungsbeträge in der Standardwährung, ohne Bestellungen mit Status −1 („Abgebrochen“).
- Oberfläche: Die Bedingungen werden als Formularfelder je Parameterart dargestellt (Auswahl aus den Listen der Form-Options, freie IDs bzw. Artikelnummern, Vergleich, Bereich, Datum); die Vorschau nutzt die ungespeicherten Bedingungen, Indizieren die gespeicherten. „Bestellungen je Monat“ als Säulendiagramm mit Tabellenansicht (alle Werte), „Umsatz je Stream“ als Liniendiagramm mit Tabellenansicht; die Linien unterscheiden sich auch in Strichart und Markierung ([`charts.md`](./charts.md)). Nicht gestapelt, weil ein Kunde in mehreren Streams in jedem zählt.
- Rechte wie dort: `customerstream` `read`, `save`, `delete`, `search_index`, `charts`.
