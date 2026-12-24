# Elemente für Einkaufswelten

Ein Element, das ein Plugin mit dem `ComponentInstaller` anlegt, erscheint im neuen Designer von selbst, mit einem allgemeinen Formular. Eigene Auswahlquellen und Formularfelder aus Ext JS kennt das neue Backend aber nicht. Mit einer Definition macht das Plugin sie bearbeitbar, legt Grenzen für die Größe fest und prüft Werte. Ein eigenes Formular in Vue ist möglich, aber nicht nötig.

Stand: 23.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Emotion`.

## 1. Was bleibt, wie es ist

| Aufgabe | Weg |
|---|---|
| Element und Felder anlegen | `shopware.emotion_component_installer` in `install()` und `update()` |
| Daten für den Shop laden | `ComponentHandlerInterface`, Tag `shopware_emotion.component_handler` |
| Ausgabe | `widgets/emotion/components/<template>.tpl` im Template des Plugins |
| Formular im klassischen Backend | Ext JS des Plugins |

In `update()` liefert `createOrUpdate()` das vorhandene Element. Lege dort nur **neue** Felder an: Ein Feld, das es schon gibt, stünde sonst doppelt im Formular.

Elemente ohne Definition funktionieren unverändert weiter. Felder, die das neue Backend nicht zeigen kann, stehen dort als Text und behalten ihren Wert.

## 2. Definition

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/SizeTableElement.php -->
```php
<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Nuevo5\PluginSdk\Emotion\ElementLimits;
use Nuevo5\PluginSdk\Emotion\EmotionElementDefinition;

final class SizeTableElement implements EmotionElementDefinition
{
    public function __construct(private readonly SizeTables $tables)
    {
    }

    public function xType(): string
    {
        return 'acme-size-table';
    }

    public function limits(): ElementLimits
    {
        return new ElementLimits(minCols: 2, maxRows: 4);
    }

    public function fields(array $fields): array
    {
        foreach ($fields as &$field) {
            if ($field['name'] === 'table_id') {
                $field['form'] = ['type' => 'select', 'options' => $this->tables->options(), 'required' => true];
            }
        }

        return $fields;
    }

    public function validate(array $values): array
    {
        return $this->tables->exists((int) $values['table_id']) ? [] : ['table_id' => 'not_found'];
    }
}
```

`Resources/services.xml`:

<!-- plugin-sdk/examples/AcmeSizeAdvisor/Resources/services.xml -->
```xml
<service id="AcmeSizeAdvisor\SizeTableElement" class="AcmeSizeAdvisor\SizeTableElement">
    <argument type="service" id="AcmeSizeAdvisor\SizeTables"/>
    <tag name="nuevo5.admin_api.emotion_element"/>
</service>
```

Eine Definition gilt nur für Elemente des eigenen Plugins. Elemente des Kerns lassen sich nicht ändern.

## 3. Größe

`ElementLimits` nennt die kleinste und die größte Größe in Spalten und Zeilen; `null` heißt ohne Obergrenze. Der Designer und der Server halten sich daran. Ein vorhandenes Element außerhalb der Grenzen bleibt und lässt sich verschieben. Erst eine neue Größe muss passen.

## 4. Felder

`fields()` bekommt die Felder, wie `GET /v1/emotions/components` sie nennt. Ändern lässt sich nur `form`:

| Schlüssel | Regel |
|---|---|
| `type` | `text`, `textarea`, `html`, `color`, `boolean`, `integer`, `float`, `select`, `date`, `datetime`, `time`, `media`, `entity` oder `json` |
| `options` | bei `select`: Liste aus `value` und `label`, höchstens 1000. Gespeichert wird `value` als Text |
| `entity`, `multiple` | bei `entity`: `['type' => 'article', 'key' => 'id']`, auch eigene [Datensatztypen](../backend/shared-records.md) |
| `label`, `help`, `required` | Text und Pflicht im neuen Backend |
| `readOnly` | `false` bei versteckten Feldern (`hiddenfield`): Das eigene Formular darf sie setzen |
| `visibleWhen` | Liste von Bedingungen: `[['field' => 'mode', 'op' => 'eq', 'value' => 'own']]` |

- Ist `form` gleich `null`, nennt `reason` den Grund. Ein Array mit `type` macht das Feld bearbeitbar.
- `json` gibt es genau für Felder mit `valueType` `json`. Ohne eigenes Formular zeigt sie der Designer nur als Text.
- Hinzufügen, entfernen und umbenennen geht nicht, ebenso wenig Felder vom Typ `radiofield`.
- Stimmt etwas nicht, gilt für das ganze Element die ursprüngliche Beschreibung. Der Grund steht im Core-Log. `bin/console nuevo5:extension:check` findet nur Fehler in `xType()` und `limits()`.
- `fields()` läuft bei jedem Öffnen des Designers: keine Aufrufe anderer Server, keine langsamen Abfragen.

## 5. Werte prüfen

`validate()` läuft beim Speichern für neue und geänderte Elemente, wenn alle Werte für sich gültig sind. Übergeben wird der gespeicherte Text je Feld (ohne Wert `null` oder leer), bei `json` die Liste. Zurück kommt ein Code je Feld.

Texte gibt es für `required`, `option`, `format`, `min`, `max` und `not_found`. Jeder andere Code erscheint als „ungültig“.

- Unveränderte Elemente prüft niemand. Eine alte Einkaufswelt bleibt also speicherbar, auch wenn eine Größentabelle inzwischen fehlt.
- Wirft `validate()` eine Ausnahme oder nennt es ein unbekanntes Feld, wird gespeichert und der Fehler protokolliert.
- Übersetzungen durchlaufen `validate()` nicht. Der Shop muss mit jedem Wert zurechtkommen, auch weil das klassische Backend ihn nicht prüft.

## 6. Eigenes Formular

In der Oberfläche des Plugins ([Typen](../../plugin-sdk/admin/index.d.ts), `EmotionElement`):

```js
sdk.emotion.addElement({
  xType: 'acme-size-table',
  icon: 'M3 5h18v2H3zM3 11h18v2H3zM3 17h18v2H3z',
  form: () => sdk.load('./SizeTableForm-4c1d.js'),
  summary: (values) => ({ text: String(values.headline ?? '') }),
  validate: (values) => (values.headline === '' ? { headline: 'required' } : {}),
});
```

- Das Formular bekommt `EmotionFormProps` und meldet Änderungen mit `update:modelValue`.
- Alles ist freiwillig. Ohne `form` und bei einem Fehler darin zeigt der Designer das allgemeine Formular; Eingaben bleiben.
- `validate` im Browser erspart nur einen Weg zum Server. Verbindlich ist die Prüfung dort.

## 7. Plugin aus oder gelöscht

Beim Ausschalten bleiben Element, Lage und Werte gespeichert. Der Shop zeigt das Element nicht, im Designer sind seine Werte nur lesbar. Nach dem Einschalten ist alles wieder da.

Beim Deinstallieren mit „Daten behalten“ (`sw:plugin:uninstall --secure`) gilt dasselbe, auch für ältere Plugins. Bei der nächsten Installation findet der `ComponentInstaller` die Bausteine am Namen wieder und `createField()` ihre Felder: Beide werden geändert statt neu angelegt, deshalb passen die gespeicherten Werte wieder.

- Benenne Bausteine und Felder nicht um. Ein neuer Name ergibt einen neuen Baustein oder ein neues Feld ohne Inhalt.
- Felder, die `install()` nicht mehr anlegt, bleiben mit ihren Werten bestehen.
- Wer Bausteine ohne den `ComponentInstaller` in die Datenbank schreibt, muss bei der Installation selbst prüfen, ob es sie schon gibt.

Ohne „Daten behalten“ löscht der Shop die Bausteine und mit ihnen ihre Elemente samt Inhalten aus allen Einkaufswelten. Dasselbe geschieht, wenn jemand das deinstallierte Plugin aus der Liste löscht. Vorher hilft ein Export der Einkaufswelten.
