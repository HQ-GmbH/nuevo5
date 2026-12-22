# Zahlungsarten und Risikomanagement

Modul `payment-methods` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/payment-methods.md`](../admin-api/payment-methods.md).

Seiten: `/payment-methods` (Liste), `/payment-methods/new`, `/payment-methods/{id}` mit den Risikoregeln, `/risk-rules` (Zahlungsarten mit der Zahl ihrer Regeln) und `/risk-rules/{id}` für Benutzer, die nur das Recht am Risikomanagement haben. Die Menüeinträge „Zahlungsarten“ und „Riskmanagement“ öffnen die neuen Seiten; die klassischen Module bleiben über den Link in der Kopfzeile erreichbar.

## Zahlungsarten

### Vergleich mit dem Ext-JS-Modul

- Alle Felder sind vorhanden: Name und Beschreibung mit Übersetzungen, Aufschläge fest, in Prozent und je Land, Position, aktiv, Downloads, Smartphones, Länder, Shops, Klasse, Template, Tabelle, iFrame und Freitextfelder. Das Freitextfeld `nuevo5_e_invoice_payment_means` (Zahlungscode der E-Rechnung, BT-81) erscheint wie bisher unter den Freitextfeldern.
- `hide` und `hideprospect` haben wie im klassischen Modul kein Feld; ihre Werte bleiben erhalten.
- Neu: Suche, Filter, Export, Reihenfolge durch Verschieben, Vorschau der Zeile im Bestellabschluss, ein Text zur Wirkung, Schutz gegen gleichzeitiges Bearbeiten und die Prüfung der Verwendungen vor dem Löschen.
- Eine Zahlungsart ohne Land gilt in allen Ländern, ohne Shop in allen Shops. Die Seite zeigt das als Wahl („In allen Ländern“ oder „Nur in ausgewählten Ländern“, bei Shops ebenso). Wird die letzte Zuordnung entfernt, fragt sie nach (`confirm_changes`), weil die Zahlungsart danach an mehr Stellen gilt.
- Der Aufschlag je Land ist ein Betrag in der Standardwährung. Das klassische Modul beschriftet ihn mit „%“; gerechnet hat der Shop immer mit einem Betrag.
- Das klassische Modul verwirft beim Speichern Aufschläge für Länder, die nicht zugeordnet sind. Das neue Backend behält sie und kennzeichnet sie.
- Zahlungsarten von Plugins: Technischer Name, Klasse, Template, Tabelle und iFrame gehören dem Plugin und sind gesperrt, Löschen ist nicht möglich. Mitgelieferte Zahlungsarten lassen sich nur abschalten. Das gilt auch für „sepa“, das neue Shops mit `source = 1` anlegen: Das klassische Modul löscht es, das neue Backend nicht, weil der Shop es über den Namen sucht.
- Ein Shop lässt sich nicht löschen, solange er bei einer Zahlungsart als einziger gewählt ist (sie gälte sonst überall) oder eine Risikoregel ihn nennt; ebenso Kategorien in Risikoregeln (`CoreUsages`).
- Der Tabellenname wird im Shop Teil einer Datenbankabfrage. Neue Werte dürfen deshalb nur Buchstaben, Ziffern und `_` enthalten. Alte Werte bleiben unverändert speicherbar.
- Löschen entfernt auch Risikoregeln, Zuordnungen zu Versandarten, Übersetzungen und gespeicherte Zahlungsdaten der Kunden. Bestellungen, Kunden, Customer Streams, aktive Produktexporte (`shippingcost`) und die Einstellung „Fallback-Zahlungsart“ verhindern es.

### Was der Shop daraus macht

- Eine Zahlungsart braucht mindestens eine aktive Versandart, bei der sie ausgewählt ist, sonst lässt sich damit nicht bestellen. Die Seite weist darauf hin.
- Bleibt keine Zahlungsart übrig, nimmt der Shop die Fallback-Zahlungsart (`paymentdefault`), auch wenn sie abgeschaltet, eingeschränkt oder durch eine Regel gesperrt ist. Die Seite nennt die betroffenen Shops.
- Passt zu Lieferland und Shop keine einzige Zahlungsart, nimmt der Shop alle als Ausgangsmenge (`sAdmin::sGetPaymentMeans()`); aktive erscheinen dann trotz ihrer Länder und Shops. Die Seite sagt das unter „Wo gilt sie?“.
- Feste Aufschläge stehen in den Versandkosten, Prozente als eigene Position im Warenkorb. `s_premium_dispatch.surcharge_calculation` der Versandart ändert das oder schaltet Aufschläge ab. Ein fester Nachlass senkt die Versandkosten höchstens auf 0.
- Die Reihenfolge ist `position`, bei gleicher Position der technische Name.
- Zahlungsarten erscheinen nur auf Seiten, die der HTTP-Cache nicht speichert (Kasse, Konto, Registrierung). Speichern leert deshalb keinen Cache.

## Risikoregeln

Eine Regel sperrt eine Zahlungsart, wenn ihre Bedingung zutrifft; bei zwei Bedingungen müssen beide zutreffen. Eine zutreffende Regel genügt. Hat ein Kunde eine feste Zahlungsart (`s_user.paymentpreset`), gelten die Regeln für sie nicht.

- Der Katalog steht in `Nuevo5\AdminApi\Payment\RiskRuleCatalog`, Prüfung und Bedeutung der Werte in `RiskRuleValues`. Die Texte der Regeln des Shops stehen in `admin-app/src/features/payment-methods/i18n.ts`.
- Unveränderte Bedingungen speichert das neue Backend nie neu, auch wenn es sie nicht kennt. Neue und geänderte müssen im Katalog stehen.
- Hinweise an Regeln: Datensatz fehlt, Wert nicht lesbar, trifft auf alle zu, „ist nicht“ mit mehreren Ländern (trifft im Shop immer zu, deshalb lässt sich dort nur ein Land wählen) und Regel, die weder der Shop noch ein aktives Plugin kennt. Bei der letzten bricht der Bestellabschluss mit einem Fehler ab.
- Suchtexte (`PREGSTREET`, `PREGBILLINGSTREET`, `LASTNAME`) sind reguläre Ausdrücke. Die Seite nimmt normale Begriffe an und wandelt sie um; „Als Muster eingeben“ zeigt den Ausdruck. Der Shop wandelt nur A–Z in Kleinbuchstaben um, deshalb schreibt die Seite Umlaute in beiden Formen (`(?:ä|Ä)`).
- `ORDERPOSITIONSMORE` zählt die Positionen auch dann richtig, wenn der Warenkorb mit seinen Positionen übergeben wird (`sAdmin::sManageRisks()` mit eigenem Warenkorb). Bis 21.12.2026 traf die Regel in diesem Fall bei jedem gefüllten Warenkorb zu.

### Regeln von Plugins

Ein Plugin wertet seine Regel weiter mit dem Ereignis `Shopware_Modules_Admin_Execute_Risk_Rule_sRisk<NAME>` aus. Damit sie im neuen Backend wählbar und als Satz lesbar ist, beschreibt es sie mit dem Service-Tag `nuevo5.admin_api.risk_rule_provider`:

```php
final class AcmeRiskRules implements RiskRuleProvider
{
    public function rules(): iterable
    {
        yield new RiskRule(
            'ACMESCORE',
            'plugin',
            RiskRule::INTEGER,
            ['de' => 'Bonität höchstens', 'en' => 'Credit score at most'],
            ['de' => 'die Bonität höchstens {value} beträgt', 'en' => 'the credit score is at most {value}'],
        );
    }
}
```

Ohne Beschreibung bleibt eine gespeicherte Regel wirksam und erhalten; die Seite nennt sie mit ihrem Namen und dem Hinweis, dass sie von einer Erweiterung stammt.

## Prüfen von Hand

1. Zahlungsart mit einem Land speichern, Land entfernen: Die Rückfrage muss erscheinen, danach gilt „überall“.
2. Regel „der Warenwert mindestens 100 € beträgt“ für eine Zahlungsart anlegen und im Shop mit kleinem und großem Warenkorb zur Kasse gehen.
3. Eine Zahlungsart eines Plugins öffnen: technische Felder gesperrt, kein „Löschen“.
