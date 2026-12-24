<!-- SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Abbild der Plugin-Schnittstelle

Diese Dateien halten fest, worauf sich Plugins verlassen. Die CI vergleicht sie mit dem Code. So fällt jede Änderung der Schnittstelle im Pull Request auf, auch eine unbeabsichtigte.

| Datei | Inhalt | Erzeugt von |
|---|---|---|
| `php.json` | Klassen mit `#[PluginApi]`, Dienst-Tags, Felder der `extension.json`, Prüfsummen der XML-Schemas | `php tools/plugin-api/php.php --write` |
| `webhooks.json` | Arten und Felder der Webhooks | derselbe Befehl |
| `storefront.json` | Ereignisse `nuevo5:…` der Storefront mit Feldern und festen Werten, gelesen aus den Skripten des Themes ([Beschreibung](../../docs/handbuch/storefront-ereignisse.md)) | derselbe Befehl |
| `admin.json` | Typen aus `plugin-sdk/admin/index.d.ts`, Vuetify-Komponenten, Farbnamen, Hauptversionen der Bibliotheken | `npm run plugin-api -- --write` in `admin-app/` |
| `changes.json` | Begründungen für Änderungen, die Plugins stören können; ab SDK 1.0 | von Hand |
| `released/` | Abbilder der veröffentlichten SDK-Versionen; entsteht mit SDK 1.0 | `php tools/plugin-api/php.php --release` |

Kommentare, Leerzeichen und die Reihenfolge von Methoden zählen nicht. Bei einem XML-Schema steht nur fest, dass es sich geändert hat, nicht was. Auch `readonly` an Feldern in `index.d.ts` ist nicht festgehalten.

**Nicht enthalten:** die Routen der Admin-API (eigener Vertrag: [`docs/admin-api/README.md`](../../docs/admin-api/README.md) und `openapi.yaml`) und die Wege aus Shopware 5, also Models, Ressourcen, Enlight-Ereignisse und Smarty-Blöcke.

## Die CI meldet eine Änderung

1. **War sie gewollt?** Die Meldung nennt jede Stelle mit altem und neuem Stand. Wenn nicht: Änderung zurücknehmen.
2. **Abbild neu schreiben** mit dem Befehl aus der Tabelle und mit einchecken.
3. **Hinweis für Hersteller** in `changelog.d/<name>.md` mit dem Wort „Plugin-SDK“: Was ist anders, und was müssen sie tun? Aufbau: [`changelog.d/README.md`](../../changelog.d/README.md).

Meldet die CI einen **Typ, der nicht öffentlich ist**, steht eine interne Klasse in einer öffentlichen Signatur. Dann entweder die Klasse mit `#[PluginApi]` öffentlich machen, einen öffentlichen Typ verwenden oder, wenn Plugins die Methode nicht brauchen, die Methode mit `@internal` kennzeichnen. Konstruktoren von Diensten, die der Shop selbst baut, bekommen `@internal`; brauchen Tests den Konstruktor, stattdessen `#[PluginApi(constructor: false)]` an der Klasse.

## Was wir zusagen

Wir versuchen, höchstens eine Änderung im Jahr zu gewährleisten, die Anpassungen an Plugins verlangt, und kündigen sie nach Möglichkeit drei Monate vorher an. Das ist ein Ziel, keine Garantie.

- **Bis zur Veröffentlichung von SDK 1.0** darf sich alles ändern. Es genügen das neue Abbild und der Hinweis im Changelog.
- **Danach** vergleicht die CI zusätzlich mit der letzten veröffentlichten Version:

| Änderung | Beispiele | Nötig |
|---|---|---|
| Ergänzung | neue Klasse, neue Methode einer Klasse, neuer Parameter mit Vorgabe am Ende (PHP, nicht in Interfaces), neues optionales Feld, neuer Enum-Wert | höhere Nebenversion |
| Bruch | etwas entfernt oder umbenannt, anderer Typ oder andere Vorgabe, neue Methode in einem Interface, neues Pflichtfeld, Ereignis der Storefront ohne ein bisheriges Feld | höhere Hauptversion und Begründung in `changes.json` |

Im Zweifel stuft die Prüfung eine Änderung als Bruch ein. Schadet sie nicht, genügt eine Begründung mit `"kind": "compatible"`. Die Version steht in `engine/Nuevo5/PluginSdk/SdkVersion.php` und `admin-app/src/extensions/version.ts`.

Kommt eine Hauptversion weniger als zwölf Monate nach der vorigen oder ohne Ankündigung, gibt die Prüfung nur einen Hinweis aus.

## Begründung in `changes.json`

```json
{
    "changes": [
        {
            "symbol": "Nuevo5\\AdminApi\\Listing\\ListColumn::__construct()",
            "kind": "break",
            "reason": "Der Parameter slowSort entfällt, der Shop erkennt langsame Sortierungen selbst.",
            "replacement": "Parameter weglassen",
            "announced": "2027-03-01",
            "release": "2.0"
        }
    ]
}
```

| Feld | Bedeutung |
|---|---|
| `symbol` | Name aus der Meldung. Der Name einer Klasse oder eines Typs gilt auch für alles darin, `tags` oder `components` also für die ganze Liste; besser ist der einzelne Name, z. B. `components.VBtn` |
| `kind` | `break`: Plugins müssen sich anpassen, braucht eine neue Hauptversion. `compatible`: sieht wie ein Bruch aus, schadet aber nicht. `security`: Sicherheitslücke, kann nicht auf eine Hauptversion warten |
| `reason` | Pflicht, mindestens ein kurzer Satz |
| `replacement`, `announced` | freiwillig: was Hersteller stattdessen nutzen, Tag der Ankündigung |
| `release` | SDK-Version, in der die Änderung erscheint |

## Eine SDK-Version veröffentlichen

`php tools/plugin-api/php.php --release` legt die Abbilder unter `released/<Version>/` ab und trägt den Tag in `released/versions.json` ein. Mit dem Release einchecken und danach nicht mehr ändern. Zum ersten Mal geschieht das mit SDK 1.0.
