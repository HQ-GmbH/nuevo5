<!-- SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception -->
# Plugin-SDK

Alles, was Hersteller für eigene Plugins brauchen und kopieren dürfen. Die PHP-Schnittstellen liegen in `engine/Nuevo5/PluginSdk/` und gehören zum Kern.

Stand: SDK-Version 1.0 in Arbeit, bis zum ersten Release kann sich noch etwas ändern. **Einstieg für Hersteller: [`docs/plugins/README.md`](../docs/plugins/README.md)**, das kleinste Plugin in wenigen Minuten.

| Ordner | Inhalt | Lizenz |
|---|---|---|
| `admin/` | Typen für die Oberfläche (`index.d.ts`), Ersatzmodule für `vue`, `vue-router` und `vue-i18n` | MIT |
| `webhook/` | Prüfung der Signatur beim Empfänger eines Webhooks | MIT |
| [`templates/`](templates/README.md) | Vorlagen für Plugins | MIT-0 |
| [`examples/`](examples/README.md) | das kleinste Plugin und ein Beispiel für jeden Erweiterungspunkt | MIT-0 |
| [`api/`](api/README.md) | Abbilder der Schnittstelle für die Prüfung in der CI | AGPL mit Plugin-Ausnahme, wie der Kern |

- `admin/shims/` erzeugt `npm run sdk-shims` in `admin-app/` aus den Namenslisten in `admin/index.d.ts`, nie von Hand ändern.
- Jeder Ordner hat eine Datei `LICENSE`, jede Textdatei genau eine Zeile `SPDX-License-Identifier` mit der Lizenz ihres Ordners. JSON-Dateien kennen keine Kommentare und sind ausgenommen, `package.json` nennt die Lizenz im Feld `license`. Geprüft wird das mit `.github/scripts/check-php-headers.sh`.
- Dateien unter MIT und MIT-0 werden neu geschrieben. Sie enthalten keinen Text aus Shopware und keine Beiträge Dritter ([`CONTRIBUTING.md`](../CONTRIBUTING.md), Abschnitt 5.4a).
- Im Release-Archiv liegen nur `admin/index.d.ts` und `admin/LICENSE`, weil das Backend die Typen zum Bauen braucht. Alles andere gibt es im Repository beim Tag des Releases. Der Webserver liefert nichts aus diesem Ordner aus.

## JavaScript in der Storefront

Bitte nutze in neuen Plugins kein jQuery mehr, sondern reines JavaScript oder Vue. nuevo5 stellt den Shop nach Version 1.0 schrittweise auf Vue um. Bestehende Plugins mit jQuery laufen weiter. Ereignisse und Beispiele: [`docs/handbuch/storefront-ereignisse.md`](../docs/handbuch/storefront-ereignisse.md).
