# Versandarten und Feiertage

## CHANGELOG: Hinzugefügt
- **Versandarten und Feiertage im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Shipping/`, `engine/Nuevo5/AdminApi/Controller/ShippingMethodController.php`, `HolidayController.php`, `engine/Shopware/Components/DependencyInjection/admin-api/shipping-methods.xml`, `admin-app/src/features/shipping-methods/`, `docs/admin-api/shipping-methods.md`, `docs/backend/shipping-methods.md`; geändert `engine/Nuevo5/AdminApi/Entity/CoreEntityTypes.php`, `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`, `engine/Nuevo5/AdminApi/Usage/StreamConditionUsages.php`, `engine/Nuevo5/AdminApi/Payment/ProductExports.php`, `engine/Nuevo5/AdminApi/Translation/TranslationStore.php`): Versandarten mit Liste, Export, Reihenfolge, lückenloser Kostentabelle mit Beispielrechnung und einer Zusammenfassung in Sätzen. Rückfrage, wenn ein aktives Lieferland oder eine Zahlungsart danach keine Versandart mehr hat. Eigenes SQL wird vor dem Speichern nur lesend ausprobiert, mit einem Fehler lässt es sich nicht speichern. Feiertage lassen sich anlegen, ändern und löschen. Das klassische Modul bleibt nutzbar.
  *New backend: shipping methods with a gapless cost table, an example calculation, a warning for countries left without shipping, and a read-only trial of own SQL before saving; holidays can be managed.*

## CHANGELOG: Behoben
- **Aufschläge mit Wochentagen** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`, `tests/Functional/Core/AdminTest.php`): Verhaltensänderung: Auf- und Abschläge für Versandarten, die auf Wochentage begrenzt sind, gelten jetzt an den eingestellten Tagen. Bisher behandelte der Shop den Montag wie einen Sonntag. Wer das durch andere Tage ausgeglichen hat, muss die Einstellung prüfen. Ein leerer SQL-Text bei Auf- und Abschlägen stört die Berechnung nicht mehr.
  *Shipping surcharges and discounts limited to weekdays: Monday was treated as Sunday. An empty SQL condition no longer breaks the query.*

## CHANGELOG: Geändert
- **Eigenes SQL von Versandarten** (2026-12-22; geändert `engine/Shopware/Controllers/Backend/Shipping.php`, `Order.php`, `Customer.php`, `Base.php`, `engine/Shopware/Bundle/AttributeBundle/Controllers/Backend/EntitySearch.php`, `engine/Nuevo5/Components/Acl/EntityAccess.php`, `tests/Functional/Controllers/Backend/ShippingTest.php`, `tests/Unit/Components/Acl/EntityAccessTest.php`): Das neue und das klassische Modul „Versandkosten“ zeigen den SQL-Text Benutzern mit dem Recht `sql_rule`. Auswahllisten und Bestellungen im klassischen Backend enthalten ihn nicht mehr und lassen sich nicht danach filtern oder sortieren. Plugins, die `bindSql` oder `calculationSql` aus diesen Antworten lesen, verwenden stattdessen das Modell `Dispatch`.
  *Own SQL of shipping methods is shown to users with the privilege `sql_rule`, in the new and the classic module. Selection lists and orders of the classic backend no longer contain it.*

## FEATURELISTE: Backend
| Versandarten im neuen Backend: Liste mit Export und Reihenfolge, Kostentabelle mit Beispielrechnung, Erklärung leerer Zuordnungen, Warnung bei Ländern ohne Versandart, eigenes SQL mit Probelauf | in Arbeit | Betreiber | 2026-12-22 | [Versandarten und Feiertage](docs/handbuch/STICHPUNKTE.md#versandarten-und-feiertage-im-neuen-backend) |
| Feiertage pflegen: fester Tag oder Abstand zu Ostern, mit Vorschau der nächsten Termine | in Arbeit | Betreiber | 2026-12-22 | [Versandarten und Feiertage](docs/handbuch/STICHPUNKTE.md#versandarten-und-feiertage-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Versandarten und Feiertage im neuen Backend
- Wo: Menü „Versandkosten“ unter „Einstellungen“, darunter „Feiertage“; das klassische Modul erreichst du über den Link oben auf der Seite.
- Länder und Zahlungsarten: Ohne Auswahl gilt eine Versandart nirgends. Bei Shop und Kundengruppe bedeutet keine Auswahl „für alle“.
- Kosten: Jede Zeile gilt ab ihrem Wert und endet, wo die nächste beginnt. „Beispiel ausrechnen“ zeigt, was der Shop berechnet.
- Arten: Standard (wählbar), Ausweich-Versandart (springt ein, wenn nichts passt, und ignoriert alle Bedingungen), Aufschlag, Abschlag (Beträge ohne Minus) und Aufschlag als eigene Position.
- Fehlende Versandarten: Über der Liste steht, welche aktiven Lieferländer und Zahlungsarten keine Versandart haben. Vor dem Speichern oder Löschen fragt das Backend nach, wenn eine solche Lücke entsteht, auch wenn sie nur einzelne Shops oder Kundengruppen betrifft.
- Wochentage: Die Seite nennt die Tage, an denen die Versandart gilt. Beginnt der Zeitraum später in der Woche, als er endet, zählen erster und letzter Tag nicht mit.
- Aufschläge mit Wochentagen: Montag zählt jetzt als Montag. Prüfe bestehende Aufschläge, die auf Tage begrenzt sind.
- Eigenes SQL: nur mit dem Recht `sql_rule`. „Ausprobieren“ zeigt das Ergebnis an einem Beispiel, ohne etwas zu speichern. Fehlerhaftes SQL lässt sich nicht speichern.
- Feiertage: fester Tag im Jahr oder Abstand zu Ostersonntag. Bei welcher Versandart sie gelten, wählst du dort unter „Ausnahmen“. Fallen zwei Feiertage auf einen Tag, wähle beide.
- Rechte: `shipping` mit `read`, `create`, `update`, `delete`, `sql_rule`.

## HANDBUCH: Entwicklung und Betrieb
### Versandarten: Admin-API
- Endpunkte unter `/v1/shipping-methods` und `/v1/holidays`, siehe `docs/admin-api/shipping-methods.md`; Entscheidungen und Verhalten des Shops: `docs/backend/shipping-methods.md`.
