# Zahlungsarten und Risikomanagement

## CHANGELOG: Hinzugefügt
- **Zahlungsarten und Risikomanagement im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Payment/`, `engine/Nuevo5/AdminApi/Controller/PaymentMethodController.php`, `RiskRuleController.php`, `admin-app/src/features/payment-methods/`, `docs/admin-api/payment-methods.md`, `docs/backend/payment-methods.md`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/payment-methods.xml`, `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`, `engine/Nuevo5/AdminApi/Usage/StreamConditionUsages.php`): Zahlungsarten mit Liste, Export, Reihenfolge, Vorschau und klarer Wahl zwischen „überall“ und ausgewählten Ländern oder Shops; Rückfrage, wenn die letzte Zuordnung entfernt wird. Risikoregeln stehen als Sätze da („Zahlungsart sperren, wenn …“), Regeln von Plugins bleiben erhalten und lassen sich über den Service-Tag `nuevo5.admin_api.risk_rule_provider` beschreiben. Shops und Kategorien, die eine Risikoregel nennt, und der einzige Shop einer Zahlungsart lassen sich nicht löschen. Die klassischen Module bleiben nutzbar.
  *New backend: payment methods with order, preview and a question before the last country or shop is removed; risk rules as readable sentences, extensible by plugins.*

## CHANGELOG: Behoben
- **Risikoregel „Bestellpositionen >=“** (2026-12-22; geändert `engine/Shopware/Core/sAdmin.php`, `tests/Functional/Core/AdminTest.php`): Verhaltensänderung: Wird `sManageRisks()` ein Warenkorb mit seinen Positionen übergeben (z. B. von einem Plugin), sperrt die Regel die Zahlungsart erst ab der eingestellten Zahl. Bisher traf sie bei jedem gefüllten Warenkorb zu. Der Bestellabschluss selbst übergibt die Zahl und war nicht betroffen.
  *Risk rule "order positions >=": with a basket passed as an array the rule now compares the number of positions instead of always matching.*

## FEATURELISTE: Backend
| Zahlungsarten im neuen Backend: Liste mit Export, Reihenfolge, Vorschau im Bestellabschluss, Länder, Shops und Aufschläge mit Erklärungen, Schutz vor versehentlicher Freigabe für alle Länder | in Arbeit | Betreiber | 2026-12-22 | [Zahlungsarten und Risikomanagement](docs/handbuch/STICHPUNKTE.md#zahlungsarten-und-risikomanagement-im-neuen-backend) |
| Risikomanagement im neuen Backend: Regeln als lesbare Sätze, Auswahl statt Kürzel, Hinweise auf unwirksame Regeln, Regeln von Plugins | in Arbeit | Betreiber, Plugin-Anbieter | 2026-12-22 | [Zahlungsarten und Risikomanagement](docs/handbuch/STICHPUNKTE.md#zahlungsarten-und-risikomanagement-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Zahlungsarten und Risikomanagement im neuen Backend
- Wo: Menü „Zahlungsarten“ und „Riskmanagement“ unter „Einstellungen“; die klassischen Module erreichst du über den Link oben auf der Seite.
- Länder und Shops: „In allen Ländern“ gilt, solange kein Land ausgewählt ist, bei Shops ebenso. Beim Entfernen der letzten Zuordnung fragt das Backend nach. Soll niemand mehr so zahlen, die Zahlungsart deaktivieren.
- Versandarten: Eine Zahlungsart muss bei mindestens einer aktiven Versandart ausgewählt sein, sonst kann niemand damit bestellen. Die Seite weist darauf hin.
- Passt zu einem Land und Shop gar keine Zahlungsart, bietet der Shop dort alle aktiven an.
- Aufschläge: fester Betrag und Betrag je Lieferland (in den Versandkosten), Prozent vom Warenkorb (eigene Position). Die Versandart kann das unter „Zahlungsart-Aufschlag“ ändern oder abschalten. Ein Minus davor ist ein Nachlass. Die Beträge stehen in der Standardwährung.
- Reihenfolge: „Reihenfolge ändern“ über der Liste, Einträge ziehen oder mit den Pfeilen verschieben.
- E-Rechnung: „E-Rechnung: Zahlungsart (BT-81)“ steht auf der Seite der Zahlungsart unter „Freitextfelder“.
- Risikoregeln: „Zahlungsart sperren, wenn …“. Eine zutreffende Regel genügt; bei zwei Bedingungen in einer Regel müssen beide zutreffen. Beispiel: Rechnung sperren, wenn der Kunde neu ist und der Warenwert mindestens 200 € beträgt.
- Sperren alle Regeln jede Zahlungsart, bietet der Shop trotzdem die Fallback-Zahlungsart der Grundeinstellungen an. Die Seite nennt sie.
- Regeln von Plugins, die das Backend nicht kennt, bleiben wirksam und unverändert. Kennt sie auch der Shop nicht mehr, warnt die Seite: Der Bestellabschluss bricht dann mit einem Fehler ab.
- Löschen: nur selbst angelegte Zahlungsarten ohne Bestellungen und Kunden. Mitgelieferte und Zahlungsarten von Plugins deaktivieren.
- Rechte: `payment` mit `read`, `create`, `update`, `delete`; `riskmanagement` mit `read`, `save`, `delete` (Regeln entfernen).

## HANDBUCH: Plugin-Anbieter
### Risikoregeln für das neue Backend
- Eigene Risikoregeln laufen weiter über `Shopware_Modules_Admin_Execute_Risk_Rule_sRisk<NAME>`. Mit dem Service-Tag `nuevo5.admin_api.risk_rule_provider` (`Nuevo5\AdminApi\Payment\RiskRuleProvider`) sind sie im neuen Backend wählbar, siehe `docs/backend/payment-methods.md`.

## HANDBUCH: Entwicklung und Betrieb
### Zahlungsarten: Admin-API
- Endpunkte unter `/v1/payment-methods` und `/v1/risk-rules`, siehe `docs/admin-api/payment-methods.md`; Entscheidungen und Verhalten des Shops: `docs/backend/payment-methods.md`.
