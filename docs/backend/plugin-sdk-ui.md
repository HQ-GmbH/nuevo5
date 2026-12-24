# Plugin-SDK: Oberfläche

Modulname `plugin-sdk-ui`. Plugins bringen eigene Seiten und Teile von Seiten als fertige ES-Module mit. Das Backend lädt sie nach der Anmeldung, ohne neuen Build. Der Vertrag mit den Plugins ist [`plugin-sdk/admin/index.d.ts`](../../plugin-sdk/admin/index.d.ts); alles unter `admin-app/src/extensions/` ist intern und kann sich jederzeit ändern.

Stand: SDK-Version 1.0 in Arbeit. Seiten, Menü, Texte, Anfragen, freigegebene Bausteine, Reiter, Karten und Aktionen auf den Seiten von Kunden, Bestellungen, Artikeln und Kategorien, Spalten und Aktionen in den Listen von Kunden, Bestellungen und Artikeln sowie Kacheln und Elemente der Einkaufswelten sind fertig. Der Vertrag soll sich selten ändern: Wir versuchen, höchstens eine Änderung im Jahr zu gewährleisten.

## Dateien

| Datei in `admin-app/src/extensions/` | Aufgabe |
|---|---|
| `loader.ts` | Start: Liste holen, Skripte laden, Zeitgrenze, Merker für abgebrochene Starts |
| `list.ts` | `GET /v1/extensions`, Vergleich mit dem geladenen Stand (`scriptsChanged()`) |
| `state.ts` | Zustand für Rahmen und Fehlergrenze, Speicher des Fensters |
| `files.ts` | Adressen der Dateien und der Import |
| `facade.ts` | baut `sdk` je Plugin; wird erst geladen, wenn ein Plugin ein Skript hat |
| `ui.ts` | Bausteine aus `sdk.ui`, je eine Hülle, die nur das Zugesagte weitergibt |
| `validate.ts` | prüft jede Anmeldung |
| `registry.ts` | was angemeldet ist, reaktiv; die einzige Quelle für Menü und Seiten |
| `problems.ts`, `ExtensionNotice.vue`, `ExtensionProblems.vue`, `ExtensionMissing.vue` | Hinweise |
| `ExtensionTabs.vue`, `ExtensionCards.vue`, `ExtensionActions.vue` | Plätze auf der Seite eines Datensatzes |
| `ExtensionPart.vue` | Inhalt eines Reiters oder einer Karte: Eigenschaften und Ereignisse des Vertrags |
| `recordParts.ts` | ungespeicherte Eingaben der Teile, Neuladen des Datensatzes |
| `actions.ts`, `ExtensionActionItems.vue`, `ExtensionActionMessage.vue` | Aktionen ausführen, Menüeinträge, Meldung |
| `i18nRecord.ts` | Texte dazu |
| `ExtensionBoundary.vue` | Fehlergrenze um jeden Teil eines Plugins ([Bausteine](admin-app-components.md#extensionboundary)) |

## Start

1. Vor der ersten Seite mit Anmeldung holt der Router `GET /v1/extensions`, höchstens 10 Sekunden. Hat kein aktives Plugin eine `extension.json`, steht das schon in `GET /v1/me` (`extensions`), und die Anfrage entfällt. Ohne Antwort startet das Backend ohne Plugins und sagt das. Anmeldung und Notfall-Seite laden nichts.
2. Hat kein Plugin ein Skript, ist der Start fertig; `facade.ts` wird nicht geladen.
3. Sonst laden alle Skripte gleichzeitig. Je Plugin sind es höchstens 5 Sekunden, einschließlich `register(sdk)`. Zeit, in der ein anderes Plugin den Browser blockiert, zählt kaum mit.
4. Erst wenn `register` ohne Fehler endet, gilt, was das Plugin angemeldet hat. Bei einem Fehler oder nach der Zeitgrenze gilt nichts davon, spätere Anmeldungen werden ignoriert. Eine einzelne falsche Anmeldung fehlt, die übrigen bleiben; den Grund nennt die Konsole.
5. Kamen Seiten dazu, löst der Router die Adresse neu auf. So öffnet auch ein Lesezeichen auf eine Seite eines Plugins.

- Adressen haben immer `?v=<Prüfsumme>`. Der Einstieg wird genau einmal ausgeführt; ein Build legt seinen Code deshalb in eine Datei mit Prüfsumme im Namen, `index.js` verweist nur darauf.
- Ein Plugin, das zu lange brauchte, wartet das Fenster nicht noch einmal ab, bis sich seine Dateien ändern oder jemand „Erneut versuchen“ wählt.
- Friert der Browser beim Start ein, bleibt ein Merker im `sessionStorage`. Der nächste Start lässt die Plugins weg und nennt die Namen. Schnelles Neuladen zählt nicht als Abbruch.
- `/admin/?extensions=off` startet dieses Fenster ohne Plugins, auch vor der Anmeldung.
- Meldet sich im selben Fenster ein anderer Benutzer an, lädt die Seite neu, wenn Plugins geladen waren.

## Geteilte Bibliotheken

Das Backend legt unter `Symbol.for('nuevo5.admin-sdk.1')` Vue, vue-router und vue-i18n ab. Geteilt sind nur die Namen aus den Listen in `index.d.ts`, damit der Start klein bleibt (Grenze 750 kB, `.github/scripts/check-admin-bundle.sh`). Die Ersatzmodule in `plugin-sdk/admin/shims/` geben dieselben Namen weiter; ein Build bindet sie statt der Bibliotheken ein.

Neuer Name: Liste in `index.d.ts` und in `facade.ts` ergänzen, dann in `admin-app/`:

```bash
npm run sdk-shims
```

`tests/extension-contract.test.ts` meldet, wenn etwas davon nicht zusammenpasst.

## Seiten und Menü

- Adresse `/ext/<prefix>/<path>`, Name der Route `ext.<prefix>.<name>`. Ein anderer Datensatz in der Adresse erzeugt die Seite neu.
- Ein Eintrag steht nach den Seiten des Kerns, aufsteigend nach `order`. In den Einstellungen steht er unter „Plugins“. `area: 'own'` ergibt einen eigenen Hauptpunkt; eines oder zwei solcher Plugins stehen einzeln, ab drei gemeinsam unter „Weitere“. Klassische Menüpunkte zählen mit.
- `replaces` ersetzt einen klassischen Eintrag desselben Plugins. Darf die Rolle die neue Seite nicht öffnen, bleibt der klassische Eintrag. Dazu braucht `GET /v1/menu` das Feld `plugin` je Eintrag; ohne das Feld bleiben beide sichtbar.
- Rechte blenden nur aus. Ohne Recht zeigt die Adresse die gewohnte Meldung; geprüft wird auf dem Server.

## Hinweise

| Fall | Anzeige |
|---|---|
| Plugin geändert, entfernt oder aktualisiert, während jemand arbeitet | „Plugins wurden geändert“ mit Knopf. Neu geladen wird nie von selbst. Bis dahin lädt `sdk.load()` nichts nach; vor dem ersten Laden einer Datei fragt es den Stand ab |
| Skript fehlerhaft oder zu langsam | Name des Plugins, „Erneut versuchen“ |
| SDK-Version passt nicht, Dateien fehlen, Kürzel vergeben … | nur für Rollen mit dem Recht `pluginmanager` / `read`; dazu auf der Seite des Plugins; in der Plugin-Liste steht der Grund unter dem Status (`PluginSdkNote.vue`) |
| letzter Start abgebrochen, ausgeschaltet, Liste nicht erreichbar | Hinweis mit Knopf für den nächsten Start |

Eine Änderung erkennt der Rahmen an der Prüfsumme `extensions` in `GET /v1/menu`, das bei jedem Seitenwechsel läuft, und am Status 404 einer Route des Plugins.

## Plätze auf Seiten des Kerns

`registry.ts` liefert, was eine Seite zeigen soll, schon sortiert und nach Rechten gefiltert: `tabsFor`, `cardsFor`, `actionsFor`, `cellFor`, `tileFor`, `emotionElements`. Jede Komponente daraus gehört in eine `ExtensionBoundary`. `component` ist immer dieselbe Funktion, sie lässt sich direkt übergeben.

### Seite eines Datensatzes

Eingebaut in `CustomerDetailView.vue`, `OrderDetailView.vue`, `ArticleDetailView.vue` und `CategoryDetailView.vue`. Ohne Plugin und beim Anlegen eines Datensatzes sieht die Seite aus wie sonst.

- **Reiter:** `ExtensionTabs.vue` umschließt den Inhalt unter dem Seitenkopf und nennt ihn „Übersicht“. Der Inhalt bleibt beim Wechsel stehen, Reiter von Plugins bleiben im Speicher (`KeepAlive`); so geht keine Eingabe verloren. Kategorien haben eigene Reiter, die der Plugins stehen dahinter. Der offene Reiter steht als `?tab=<prefix>.<name>` in der Adresse; einen unbekannten übergeht die Seite.
- **Karten:** `ExtensionCards.vue` am Ende der linken (`main`) und der rechten Spalte (`side`), nicht bei Kategorien. Rahmen und Titel kommen vom Kern.
- **Ereignisse:** `saved` und `reload` laden den Datensatz neu. Hat die Seite selbst ungespeicherte Eingaben, übernimmt sie nur die Änderungszeit (`useRecordRefresh()`); sonst meldete das nächste Speichern einen Konflikt. `dirty` zählt für die Rückfrage beim Verlassen, auch wenn der Reiter nicht offen ist; er trägt dann den Zusatz „nicht gespeichert“.
- **Aktionen:** Menü „Weitere Aktionen“ im Seitenkopf, bei Kategorien Einträge im vorhandenen Menü. `useExtensionActions({ reload, scope })` übernimmt Rückfrage, Sperre, Meldung, Fehlschläge und Neuladen. Je Seite gibt es einen Runner; mehrere Plätze teilen sich seine Sperre und Meldung. Ändert sich `scope`, etwa auf einen anderen Datensatz, verfällt das Ergebnis einer laufenden Aktion.
- **Meldet der Server Fehler an Feldern der Seite**, wechselt sie zur Übersicht. Dort stehen die Felder.

Neue Seite anschließen: `provideDirtyParts()` in der Seite, dazu `extensions/i18n` und `extensions/i18nRecord` in `messages` ihrer `module.ts`; gehört zum Modul auch eine Liste mit Plugins, genügt `extensions/i18nLists`. Vorbild ist die Kundenseite.

### Listen

`ResourceList` mit `extensions` zeigt Spalten und Aktionen von Plugins ([`admin-app-components.md`](admin-app-components.md), Anleitung für Plugins: [`../plugins/listen.md`](../plugins/listen.md)). `listColumns.ts` entscheidet, welche Spalten sichtbar sind, und lädt eigene Darstellungen einmal je Spalte. Gespeichert werden ausgeblendete Spalten (`hidden`) und daneben eingeschaltete Spalten von Plugins (`extra`): Eine neue Spalte wäre sonst für jeden sichtbar, der schon einmal etwas ausgeblendet hat. Schlüssel ausgeschalteter Plugins bleiben gespeichert.

## Tests

`admin-app/tests/extension-*.test.ts`, Vorgaben in `tests/support/extensions.ts` (Liste des Servers, Fenster ohne Browser, echter Start). `extension-contract.test.ts` prüft auch bei der Typprüfung, dass die Bausteine des Kerns zu den zugesagten Eigenschaften passen: Ändert sich ein Baustein, der Plugins zugesagt ist, scheitert `vue-tsc`.
