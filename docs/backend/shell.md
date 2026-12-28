# Rahmen des neuen Backends

Kopfzeile, Hauptmenü, offene Vorgänge und Fehlerseiten um jede Seite (`admin-app/src/layouts/ShellLayout.vue`, Bausteine in `components/shell/`). Das Menü selbst beschreibt [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md#hauptmenü), die gespeicherten Einstellungen [`user-settings.md`](user-settings.md).

## Entscheidungen

- **Farben, Schrift, Abstände** stehen in `theme.ts` (hell und dunkel) und `styles/backend.css`. Komponenten nennen nur die Namen, z. B. `rgb(var(--v-theme-muted))`, nie feste Farben. `tests/shell.test.ts` prüft die Kontraste nach WCAG 1.4.3.
- **Hell oder dunkel** gehört zum Benutzer. Eine Kopie im Browser (`nuevo5.theme`) sorgt dafür, dass Anmeldung und erster Aufbau nicht umspringen.
- **Schrift:** Space Grotesk für Überschriften liegt im eigenen Paket, Fließtext nutzt die Schriften des Systems. Es wird nichts von fremden Servern geladen.
- **Breiten:** unter 760 px Leiste unten mit „Menü“ als eigener Ansicht, bis 1279 px Seitenleiste mit überlagernder Liste, ab 1280 px Liste fest daneben.
- **Überschriften:** `h1` steht nur im `PageHeader`, Karten haben `<v-card-title tag="h2">`, Abschnitte darin `h3`. Größen kommen aus der Ebene, nicht aus Klassen wie `text-h6`. Abstände per Klasse (`mb-3`, `mt-4`) gelten auch an Überschriften, der Reset dafür liegt in einer CSS-Schicht unter Vuetify. Zwischen Kartenüberschrift und Inhalt setzt `backend.css` den Abstand. Der Titel einer Hinweisbox (`v-alert` mit `title`) sieht aus wie eine Kartenüberschrift, auch das setzt `backend.css`.
- **Anrede:** überall klein geschriebenes „du“.
- **Speichern am Handy** ist ohne Wischen erreichbar: Der erste gefüllte Knopf im `PageHeader` einer Datensatzseite steht über der Leiste unten. Speichert eine Seite am Ende des Formulars, steht der Knopf in einem Element mit der Klasse `save-row`, das dort stehen bleibt.
- **Nur lesbare Felder** (`readonly`) haben einen grauen Grund und keinen Auswahlpfeil. Schalter, Kästchen und Auswahlpunkte mit `readonly` sind grau und reagieren nicht auf die Maus; ihr Stand bleibt erkennbar (`styles/backend.css`). Screenreader erfahren es über `aria-readonly`, das `readonlyControls.ts` zentral setzt; `disabled` passt, wenn das Feld gerade keine Wirkung hat.
- **Breite Tabellen:** Ist eine Tabelle breiter als ihr Platz, zeigt sie einen Balken und einen Verlauf am Rand und lässt sich mit Tab und Pfeiltasten schieben. `scrollAreas.ts` erledigt das für alle `v-table` und `v-data-table`, eine Seite gibt nichts an.
- **Klassische Module** laufen weiter im eingebetteten Rahmen unter `/legacy/<id>`. Adressen aller Seiten sind unverändert.

## Offene Vorgänge

Seiten eines Datensatzes (Parameter in der Adresse oder Name auf `-new`) erscheinen als Reiter unter der Kopfzeile, höchstens 12. Der Titel ist die `h1` der Seite. Die Liste liegt je Benutzer-ID im `sessionStorage`, weil Titel Namen von Kunden enthalten können, und wird beim Abmelden gelöscht. Seiten zum Anlegen (Adresse auf `/new`) sind nur ein Reiter, solange sie offen sind oder ungespeicherte Eingaben haben; nach dem Neuladen im Browser kommen sie nicht wieder. Gibt es den Datensatz nicht (mehr), verschwindet der Reiter, sobald seine Seite geöffnet wird ([`useMissingRecord`](admin-app-components.md#datensatz-gibt-es-nicht)). Nach dem Löschen im Backend verschwindet er sofort, egal welche Seite gelöscht hat: `deletedRecords.ts` liest das aus jeder erfolgreichen Anfrage (`DELETE …`, `POST …/delete`, `POST …/batch-delete`). Hat die Seite eine andere Adresse als die API, gehört sie dort in die Liste `PAGES`; `tests/deletedRecords.test.ts` findet fehlende. Reiter von Seiten für ein Plugin sind ausgeblendet, solange das Plugin nicht aktiv ist. Ein Reiter merkt sich die Adresse, nicht die Eingaben: Vor dem Wechsel mit ungespeicherten Änderungen fragt `useUnsavedChanges` nach und meldet den Zustand auch an den Reiter („ungespeichert“).

## Ganzes Fenster

Braucht eine Seite viel Platz, etwa zum Gestalten, ruft sie `useWholeWindow(() => …)` (`wholeWindow.ts`) in `setup()` auf. Solange die Funktion `true` liefert, zeigt der Rahmen ab 760 px weder Hauptmenü noch offene Vorgänge; Kopfzeile, Suche und Tastenkürzel bleiben. Beim Verlassen der Seite endet das von selbst. Die Seite muss eine Schaltfläche anbieten, die das Menü zurückholt, und darf das ganze Fenster nicht verlangen, wo diese fehlt, etwa bei einer Fehlermeldung.

## Suche

`Strg+K` öffnet die Suche. Sie findet Seiten, Funktionen und gespeicherte Ansichten, auch unter den Namen des klassischen Backends (`nav.pages.<route>.was` und die Texte aus `s_core_menu`). Bestellungen, Artikel, Kunden und Einstellungen liefert `GET /v1/search` ([`dashboard.md`](dashboard.md#globale-suche)); Plugins ergänzen dort eigene Treffer auf dem Server. Braucht ein Modul eine andere Quelle, meldet es sie so an:

```ts
registerSearchProvider({
  name: 'acme',
  search: async (text) => ({
    hits: (await api.get<Answer>(`/acme?q=${encodeURIComponent(text)}&limit=5`)).data
      .map((item) => ({ key: `acme-${item.id}`, kind: t('acme.kind'), label: item.name, place: item.city, to: { name: 'acme-item', params: { id: item.id } } })),
    failed: [], // Namen dessen, was nicht durchsucht werden konnte
  }),
});
```

- Datensätze fragt die Suche 250 ms nach der letzten Eingabe ab; Antworten auf ältere Eingaben verwirft sie. Seiten stehen vorn, bei einer Eingabe mit Ziffer die Datensätze.
- Enter wartet auf die Antwort, wenn der gewählte Treffer noch zur vorigen Eingabe gehört (`composables/useSearchHits.ts`).
- Weitere Funktionen und Suchwörter stehen in `ShellLayout.vue` (`searchables`) und unter `search.words` in `i18n/de.ts` und `en.ts`.

## Tastenkürzel

Die Kürzel des klassischen Backends (`Strg+Alt+Buchstabe`) kommen aus `s_core_menu.shortcut` und öffnen dieselben Seiten. Dazu `Strg+K` (Suche), `Strg+Alt+X`, `T` und `F` (Cache leeren, mit Rückfrage) und `Strg+Alt+H` (Übersicht). AltGr löst nichts aus.

## Seiten für Fehler

| Fall | Anzeige |
|---|---|
| Rolle ohne Recht der Seite (`rights` in `navPages`) | „Dafür fehlt dir das Recht“ mit dem Namen des Rechts |
| Antwort 403 einer Liste | Meldung über der Liste mit dem Namen des Rechts (`rights`, sonst Controller des klassischen Eintrags und `read`) |
| Adresse unbekannt | „Diese Seite gibt es nicht“ mit Suche |
| Adresse unter `/ext/`, die kein geladenes Plugin hat | „Diese Seite gehört zu einem Plugin, das du gerade nicht nutzen kannst“ (aus, entfernt oder ohne Recht), bei Recht mit Link zu den Plugins; „das gerade nicht geladen ist“, wenn Plugins in diesem Fenster aus sind |
| Fehler beim Öffnen | „Die Seite konnte nicht geöffnet werden“, neu laden, Verweis auf die Logfiles |

Die Seiten stehen im Rahmen, damit Menü und Suche weiterhelfen. Eine Seite zeigt eigene Meldungen für fehlende Datensätze weiter selbst.

Über der Seite meldet `ExtensionNotice.vue`, was mit den Plugins im Backend nicht stimmt: ausgeschaltet, nicht geladen oder inzwischen geändert ([`plugin-sdk-ui.md`](plugin-sdk-ui.md#hinweise)).

## Barrierefreiheit

Sprungmarke zum Inhalt, Bereiche als `nav` und `main`, aktuelle Seite mit `aria-current`, Dialoge mit Titel und Rückkehr des Fokus. Reiter der offenen Vorgänge sind Links mit eigenem Schließen-Knopf. Zustände stehen nie nur als Farbe da.
