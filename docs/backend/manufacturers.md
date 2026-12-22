# Hersteller und Prämienartikel

Modul `manufacturers` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/manufacturers.md`](../admin-api/manufacturers.md).

Seiten: `/manufacturers` (Liste), `/manufacturers/new`, `/manufacturers/{id}`; `/premiums` (Liste), `/premiums/new`, `/premiums/{id}`. Die Menüeinträge „Hersteller“ und „Prämienartikel“ öffnen die neuen Seiten, die klassischen Module bleiben über den Link in der Kopfzeile erreichbar.

## Hersteller im Vergleich mit dem Ext-JS-Modul

- Alle Funktionen sind vorhanden: Liste mit Artikelzahl, Suche, Anlegen, Bearbeiten, Logo, Link, Beschreibung, Meta-Angaben, Freitextfelder, Übersetzung, Löschen einzeln und mehrfach. Neu: Filter, Export, Sortierung nach Artikelzahl, Vorschau des Suchergebnisses, Adresse der Herstellerseite je Shop, Schutz gegen gleichzeitiges Bearbeiten.
- Löschen: Das Ext-JS-Modul prüfte nur im Browser, ob ein Hersteller Artikel hat. Die Admin-API prüft in der löschenden Transaktion auf dem Server, dazu Gutscheine, Product Streams und Customer Streams. Zuordnungen zu Produktexporten werden nach Rückfrage mit gelöscht. Ist der Hersteller in einem Hersteller-Slider einer Einkaufswelt ausgewählt, nennt die Rückfrage auch das; der Slider lässt ihn danach aus. Übersetzungen blieben bisher als Reste zurück, jetzt werden sie mit gelöscht.
- Link: nur `http` und `https`. Die Spalte `link` fasst 100 Zeichen, `img` speichert den Pfad des Logos; beides bleibt, damit REST-API, Importe und Plugins unverändert funktionieren.
- `changed`: Das Ext-JS-Modul setzt die Änderungszeit; hier setzt sie die Admin-API, weil die Ressource der REST-API es nicht von selbst tut.
- Ein Logo, das in der Medienverwaltung fehlt, bleibt gespeichert, bis jemand ein anderes wählt oder es entfernt.

### Herstellerangaben (GPSR)

Die Angaben nach Art. 19 der Verordnung (EU) 2023/988 sind Freitextfelder des Kerns (Migration 3030). Sie stehen auf einer eigenen Karte und nicht mehr zwischen den übrigen Freitextfeldern. Speicherort und Ausgabe im Shop ändern sich nicht. Die Karte zeigt mit derselben Prüfung wie die Übersicht (`Nuevo5\Components\Legal\GpsrCheck`), was fehlt, und wie der Shop die Angaben auf der Artikelseite ausgibt. Fehlende Angaben sind ein Hinweis und verhindern nie das Speichern. Die Übersicht „Artikel mit fehlenden Herstellerangaben“ und die Karte „Rechtliche Angaben“ am Artikel führen direkt zum Hersteller. Als elektronische Adresse gilt eine E-Mail-Adresse oder eine Webadresse, z. B. eines Kontaktformulars.

### Cache und SEO

Der HTTP-Cache kennt keine Kennung für Hersteller. Nach dem Speichern werden deshalb erneuert: die Seiten der Artikel (über 100 Artikel: der ganze HTTP-Cache), die Hauptkategorien der aktiven Shops, deren Kennung auch die Herstellerseiten tragen, die Einkaufswelten mit einem Hersteller-Slider und die SEO-URL in allen aktiven Shops. Die frühere SEO-URL leitet weiter, wie beim Neuaufbau aller SEO-URLs. Eine gespeicherte Übersetzung erneuert die Artikel, die Hauptkategorien und die SEO-URL der betroffenen Shops.

## Prämienartikel im Vergleich mit dem Ext-JS-Modul

- Alle Funktionen sind vorhanden; die Suche findet zusätzlich Nummern, und der Artikel wird über die Suche gewählt statt getippt.
- Ein Artikel kann je Shop nur einmal Prämie sein (`taken`). Vorhandene doppelte Einträge werden gekennzeichnet, nicht verändert. „Alle Shops“ und ein einzelner Shop dürfen nebeneinander stehen, z. B. für verschiedene Währungen.
- Verwaiste Einträge (Artikel gelöscht oder umnummeriert) stehen in der Liste, mit Filter. Der Shop lässt sie aus.
- Inaktive Prämienartikel sind kein Fehler: So erscheint die Prämie nicht als normaler Artikel im Shop. Die Seite erklärt das.
- Bei Artikeln mit Varianten wird die Nummer der Hauptvariante gespeichert. Mit der Nummer einer anderen Variante entfernte der Warenkorb die Prämie beim nächsten Aufruf wieder.
- `backend/premium/getSubShops` bleibt: Das klassische Risikomanagement lädt damit seine Shops.

### Behobene Fehler im Kern

- `sMarketing::sGetPremiums()` teilte den Währungsfaktor bei jeder weiteren Prämie noch einmal. Bei Fremdwährungen stimmte so nur der erste Mindestbestellwert. Außerdem wurde „alle Shops“ am Text `'0'` erkannt, den die Datenbank als Zahl liefern kann.
- `sBasket::sInsertPremium()` verglich den Warenkorb mit dem nicht umgerechneten Mindestbestellwert und prüfte den Shop der Prämie nicht. Warenkorb und Anzeige rechnen jetzt gleich.
- `Shopware\Models\Premium\Premium` bildet die Spalten `subshopID` und `ordernumber` doppelt ab, als Wert und als Verknüpfung. Mit Metadaten aus dem Cache gewann beim Anlegen die Verknüpfung, die für „alle Shops“ und für die Artikelnummer keinen Wert liefert. Das Modell sorgt jetzt vor dem Speichern dafür, dass die Werte gelten.
