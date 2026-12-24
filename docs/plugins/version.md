# Versionen und Prüfung

Stand: 24.12.2026, SDK-Version 1.0.

## 1. Was zugesagt ist

- PHP: Klassen und Schnittstellen mit `#[PluginApi]` und die Dienst-Tags aus `Nuevo5\PluginSdk\Tags`.
- Oberfläche: alles in [`plugin-sdk/admin/index.d.ts`](../../plugin-sdk/admin/index.d.ts).
- `extension.json`, `acl.xml`, Aufbau der Webhooks und die Namen der [Storefront-Ereignisse](../handbuch/storefront-ereignisse.md).

Alles andere kann sich mit jedem Update ändern, auch wenn es sich aufrufen lässt.

**Nebenversion** (1.1): nur Ergänzungen. **Hauptversion** (2.0): etwas entfällt oder ändert sich.

**Wie oft?** Wir versuchen, höchstens eine Änderung im Jahr zu gewährleisten, die Anpassungen an Plugins verlangt, und kündigen sie nach Möglichkeit drei Monate vorher an. Das ist ein Ziel, keine Garantie. Schließt sich eine Sicherheitslücke nur mit einer solchen Änderung, kommt sie sofort.

**Woran merkst Du es?** Der ganze zugesagte Stand liegt als Abbild im Repository: [`plugin-sdk/api/`](../../plugin-sdk/api/README.md). Unsere CI vergleicht es mit dem Code, so ändert sich die Schnittstelle nicht unbemerkt. Jede Änderung steht im [`CHANGELOG.md`](../../CHANGELOG.md) mit dem Wort „Plugin-SDK“ und dem, was zu tun ist. Bis zur Veröffentlichung von SDK 1.0 kann sich noch alles ändern.

## 2. Was Dein Plugin angibt

`"sdk": "1.0"` in `extension.json` heißt: Hauptversion 1, mindestens 1.0. `"sdk": ["1.2", "2.0"]` nennt zwei geprüfte Hauptversionen, dann passt ein Paket vor und nach dem Shopupdate.

Passt die Version nicht, schaltet der Shop nur die Erweiterung ab und nennt den Grund in der Plugin-Liste. Damit das gelingt:

- Trage jeden Dienst mit SDK-Tag **einzeln** in `services.xml` ein, nie über `<prototype>` oder `<instanceof>`.
- Gib jedem `match` über Werte des SDK einen Zweig `default`: Neue Werte kommen in Nebenversionen dazu.
- Ändere Präfix, Namen von Seiten, Spalten, Kacheln, Berichten und Prüfungen nie. Benutzer haben sie gespeichert.

## 3. Update

Erhöhe `<version>` in `plugin.xml`, tausche die Dateien aus und starte im Ordner des Shops:

```bash
bin/console sw:plugin:update --clear-cache AcmeSizeAdvisor
bin/console sw:theme:cache:generate   # nur bei JavaScript oder Stilen für den Shop
```

Welche Caches der Shop dabei leert, sagt `update()` mit `scheduleClearCache()`, wie in den Vorlagen.

Ändern sich Deine Tabellen, passe sie dort an: `install()` läuft beim Update nicht noch einmal. `$context->getCurrentVersion()` nennt die bisherige Version.

## 4. Prüfen

```bash
bin/console nuevo5:extension:check AcmeSizeAdvisor
```

Der Befehl prüft Manifest, Dateien, Dienste, Rechte und Routen. Bei Fehlern ist der Rückgabewert 1, damit passt er in Deine CI. Warnungen ändern ihn nicht; dazu gehören die Hinweise auf jQuery in neuen Plugins und auf Templates in `Resources/views/`, die der Shop nicht kennt.

Teste außerdem von Hand:

- mit einem Benutzer, der nur Deine Rechte hat, und mit einem ohne sie,
- Aus- und Einschalten, Update, Deinstallieren mit und ohne „Daten behalten“,
- Deutsch und Englisch, hell und dunkel, nur mit der Tastatur.
