# Rahmen des neuen Backends

Kopfzeile, Hauptmenü, offene Vorgänge und Fehlerseiten um jede Seite (`admin-app/src/layouts/ShellLayout.vue`, Bausteine in `components/shell/`). Das Menü selbst beschreibt [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md#hauptmenü), die gespeicherten Einstellungen [`user-settings.md`](user-settings.md).

## Entscheidungen

- **Farben, Schrift, Abstände** stehen in `theme.ts` (hell und dunkel) und `styles/backend.css`. Komponenten nennen nur die Namen, z. B. `rgb(var(--v-theme-muted))`, nie feste Farben. `tests/shell.test.ts` prüft die Kontraste nach WCAG 1.4.3.
- **Hell oder dunkel** gehört zum Benutzer. Eine Kopie im Browser (`nuevo5.theme`) sorgt dafür, dass Anmeldung und erster Aufbau nicht umspringen.
- **Schrift:** Space Grotesk für Überschriften liegt im eigenen Paket, Fließtext nutzt die Schriften des Systems. Es wird nichts von fremden Servern geladen.
- **Breiten:** unter 760 px Leiste unten mit „Menü“ als eigener Ansicht, bis 1279 px Seitenleiste mit überlagernder Liste, ab 1280 px Liste fest daneben.
- **Überschriften:** `h1` steht nur im `PageHeader`, Karten haben `<v-card-title tag="h2">`, Abschnitte darin `h3`. Größen kommen aus der Ebene, nicht aus Klassen wie `text-h6`.
- **Klassische Module** laufen weiter im eingebetteten Rahmen unter `/legacy/<id>`. Adressen aller Seiten sind unverändert.

## Offene Vorgänge

Seiten eines Datensatzes (Parameter in der Adresse oder Name auf `-new`) erscheinen als Reiter unter der Kopfzeile, höchstens 12. Der Titel ist die `h1` der Seite. Die Liste liegt je Benutzer-ID im `sessionStorage`, weil Titel Namen von Kunden enthalten können, und wird beim Abmelden gelöscht. Ein Reiter merkt sich die Adresse, nicht die Eingaben: Vor dem Wechsel mit ungespeicherten Änderungen fragt `useUnsavedChanges` nach und meldet den Zustand auch an den Reiter („ungespeichert“).

## Suche

`Strg+K` öffnet die Suche. Sie findet Seiten, Funktionen und gespeicherte Ansichten, auch unter den Namen des klassischen Backends (`nav.pages.<route>.was` und die Texte aus `s_core_menu`). Datensätze liefert ein Modul so:

```ts
registerSearchProvider({
  name: 'orders',
  search: async (text, signal) => (await api.get<Answer>(`/orders?q=${encodeURIComponent(text)}&limit=5`, { signal })).items
    .map((order) => ({ key: `order-${order.id}`, kind: t('search.order'), label: order.number, place: order.customer, to: { name: 'order', params: { id: order.id } } })),
});
```

Ohne angemeldete Quelle heißt das Feld „Seite oder Funktion suchen“.

## Tastenkürzel

Die Kürzel des klassischen Backends (`Strg+Alt+Buchstabe`) kommen aus `s_core_menu.shortcut` und öffnen dieselben Seiten. Dazu `Strg+K` (Suche), `Strg+Alt+X`, `T` und `F` (Cache leeren, mit Rückfrage) und `Strg+Alt+H` (Übersicht). AltGr löst nichts aus.

## Seiten für Fehler

| Fall | Anzeige |
|---|---|
| Rolle ohne Recht der Seite (`rights` in `navPages`) | „Dafür fehlt Dir das Recht“ mit dem Namen des Rechts |
| Antwort 403 einer Liste | Meldung über der Liste mit dem Namen des Rechts (`rights`, sonst Controller des klassischen Eintrags und `read`) |
| Adresse unbekannt | „Diese Seite gibt es nicht“ mit Suche |
| Fehler beim Öffnen | „Die Seite konnte nicht geöffnet werden“, neu laden, Verweis auf die Logfiles |

Die Seiten stehen im Rahmen, damit Menü und Suche weiterhelfen. Eine Seite zeigt eigene Meldungen für fehlende Datensätze weiter selbst.

## Barrierefreiheit

Sprungmarke zum Inhalt, Bereiche als `nav` und `main`, aktuelle Seite mit `aria-current`, Dialoge mit Titel und Rückkehr des Fokus. Reiter der offenen Vorgänge sind Links mit eigenem Schließen-Knopf. Zustände stehen nie nur als Farbe da.
