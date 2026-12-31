# Modul Grundeinstellungen (`settings`)

Seite „Einstellungen“ des neuen Backends: alle Bereiche der Grundeinstellungen mit Suche und die allgemeinen Formulare, je Shop. Endpunkte: [`../admin-api/settings.md`](../admin-api/settings.md).

## Aufbau

| Baustein (`engine/Nuevo5/AdminApi/Settings/`) | Aufgabe |
|---|---|
| `SettingsForms` | Baum aus `s_core_config_forms`, Suche, Felder eines Formulars |
| `SettingsStore` | Werte lesen (Vererbung wie `Shopware_Components_Config`) und speichern (Models, Ereignisse, Config-Cache) |
| `SettingsFieldFactory` | macht aus `s_core_config_elements` Felder; kennt die Ext-JS-Bausteine und Store-Namen des Kerns |
| `CoreOptionSource` | Auswahllisten hinter den Store-Namen des Kerns |
| `CoreFormTexts`, `CoreFormExtension` | Einleitungen, Gruppen, verständliche Texte, Bedingungen und Rückfragen, Deutsch und Englisch |
| `SalutationHandler` | legt für neue Anreden die Textbausteine an |

Sprachen: Deutsch für `de_*`, sonst Englisch. Felder ohne eigene Beschreibung behalten die Texte aus der Datenbank. Dort sind die Texte des Kerns deutsch und nur die englischen eine Übersetzung: Fehlt ein Text in der Sprache des Benutzers, gilt für `de_*` der ursprüngliche Text, sonst der englische (`PluginConfigService::fallbackLocale()`).

## Übersicht

Die Seite `/settings` zeigt jede Einstellung einmal, in sechs Gruppen (`features/settings/overview.ts`): zuerst die Seiten des Menüs aus dem Bereich „Einstellungen“ (`navPages` mit `group` oder `overview`), dann die Formulare aus `GET /v1/settings/forms`, die keine eigene Seite haben, mit dem Zusatz „bisher: Grundeinstellungen“. Kernformulare haben eine feste Gruppe, andere folgen der Gruppe des klassischen Baums, Formulare von Plugins stehen unter „Plugins und eigene Felder“. Die Suche durchsucht die Formulare mit ihren Feldern auf dem Server und die Seiten im Browser. Ohne das Recht `config`/`read` bleiben die Seiten, die die Rolle sehen darf.

## Eigene Seite in die Einstellungen einhängen

Ein Modul oder Plugin ändert dafür keine gemeinsame Datei. Es braucht zwei Teile.

**1. Server:** ein Dienst mit dem Tag `nuevo5.admin_api.settings_page_provider` in der eigenen Dienstdatei. Trägt die Seite den Namen eines vorhandenen Formulars (z. B. `Tax`), ersetzt sie dessen Texte im Baum; jeder andere Name legt einen neuen Eintrag an.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
final class TaxSettingsPages implements SettingsPageProvider
{
    public function pages(): iterable
    {
        yield new SettingsPage(
            name: 'Tax',
            label: ['de' => 'Steuern', 'en' => 'Taxes'],
            description: ['de' => 'Steuersätze und Regeln je Land.', 'en' => 'Tax rates and rules per country.'],
            group: 'Base',
            keywords: ['de' => 'Mehrwertsteuer Umsatzsteuer', 'en' => 'VAT'],
            rights: [['config', 'read']],
        );
    }
}
```

```xml
<service id="Nuevo5\AdminApi\Tax\TaxSettingsPages" class="Nuevo5\AdminApi\Tax\TaxSettingsPages">
    <tag name="nuevo5.admin_api.settings_page_provider"/>
</service>
```

Ohne `rights` sieht jeder den Eintrag, der die Einstellungen lesen darf; sonst genügt eines der Rechte (Paare aus Ressource und Recht).

**2. Oberfläche:** `settingsPages` in der eigenen `module.ts` nennt die Seite, die sich öffnet:

```ts
settingsPages: [{ form: 'Tax', route: 'taxes' }],
```

Solange `settingsPages` für einen Bereich fehlt, zeigt das neue Backend eine Seite mit dem Weg im klassischen Backend. Für die mitgelieferten Bereiche gilt das nicht mehr.

Eine Oberfläche ohne eigenen Baustein im Bundle (Plugin) lässt den zweiten Teil weg oder beschreibt ihre Felder in `config.xml`; dann erscheint sie als Konfiguration des Plugins im Baum.

## Weitere Erweiterungspunkte

| Tag | Schnittstelle | Zweck |
|---|---|---|
| `nuevo5.admin_api.settings_form` | `SettingsFormExtension` | Texte, Gruppen, Bedingungen, Rückfragen zu einem Formular. Mehrere ergänzen sich, die spätere gewinnt je Schlüssel. |
| `nuevo5.admin_api.settings_option_source` | `SettingsOptionSource` | Auswahlliste für einen Store-Namen. Der Name kommt klein und ohne `base.` bzw. `Shopware.apps.Base.store.`; andere Namen kommen unverändert. |
| `nuevo5.admin_api.settings_save_handler` | `SettingsSaveHandler` | Sonderlogik beim Speichern eines Felds, innerhalb der Transaktion |

Datensätze des Shops als Auswahl (z. B. Kategorie) kommen nicht aus einer `SettingsOptionSource`, sondern aus der Datensatzsuche ([`shared-records.md`](./shared-records.md)).

Ein Feld mit einem unbekannten Store oder Ext-JS-Baustein erscheint nicht im Formular, sondern als Hinweis mit Verweis auf das klassische Backend. Sein Wert wird weder ausgeliefert noch verändert.

## Entscheidungen

- Speichern über die Models `Element` und `Value` mit beiden Ereignissen des klassischen Controllers. Der Filter `…_Before_Save_Config_Element` erhält die Werte aller Shops und darf sie ändern. `subject` ist der Dienst `SettingsStore`, nicht der Ext-JS-Controller.
- Gespeichert wird nur, was sich geändert hat; das klassische Backend schreibt das ganze Formular. Ereignisse laufen deshalb nur für geänderte Felder.
- Werte behalten ihr gespeichertes Format (Zahlen in Textfeldern bleiben Text), damit klassisches Backend, Kern und Plugins sie wie bisher lesen.
- Nach dem Speichern wird der Config-Cache geleert und auf Wunsch (Vorgabe: ja) der Seiten-Cache. Das klassische Backend fragt dafür nach.
- SMTP-Passwort und Ordnername der ESD-Dateien sind geheim: Die API meldet nur, ob ein Wert gesetzt ist. Das SMTP-Passwort steht [verschlüsselt](../handbuch/gespeicherte-kennwoerter.md) in der Datenbank.
- `premiumshippiungasketselect` (SQL) lässt sich nur mit `shipping` / `sql_rule` ändern, wie im klassischen Backend; ohne das Recht steht es unter `locked`. Vor dem Speichern probiert `Shipping\BasketColumns` die Spalten mit einem Beispiel-Warenkorb aus, auch mit den eigenen Bedingungen der aktiven Versandarten: Ein Fehler darin würde jede Bestellung verhindern. Das klassische Backend prüft das nicht. Im Schlüssel `rights` einer `FormDescription` lässt sich für jedes Feld ein zusätzliches Recht verlangen.
- Formulare ohne Inhalt aus Shopware 5 (`CoreLicense`, `SwagUpdate`, `Sitemap`) und Formulare nicht installierter Plugins fehlen im Baum.
- Der Menüeintrag „Grundeinstellungen“ heißt im neuen Backend „Alle Einstellungen“ und öffnet die neue Seite. Das klassische Modul erreichst Du über den Link in der Kopfzeile, z. B. für Elemente von Plugins mit eigenem Ext-JS-Code.

## Vergleich mit dem Ext-JS-Modul

| Klassisch | Neu |
|---|---|
| Baum, Suche über Bezeichnungen und Beschreibungen | Baum, Suche auch über Feldnamen und die neuen Texte, mit Anzeige der gefundenen Felder |
| Reiter je Shop | Shop-Auswahl, geerbte Werte sind gekennzeichnet |
| Vererbung zurücksetzen durch Leeren | Schaltfläche „Zurücksetzen“ je Feld; Leeren eines Pflichtfelds wirkt weiter so |
| Rückfrage „Cache leeren“ | Häkchen am Formular |
| eigene Masken (Shops, Suche, Belege, Cronjobs …) | eigene Seiten der Module, siehe oben; das klassische Formular bleibt erreichbar |
