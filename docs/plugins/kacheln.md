# Kacheln der Startseite

Eine Kachel braucht nur PHP: Name, Rechte, Texte und Zeilen. Wer mehr zeigen will, ergänzt eine eigene Darstellung in Vue.

Stand: 23.12.2026, SDK-Version 1.0.

## 1. Kachel

Ein Dienst mit `Nuevo5\AdminApi\Dashboard\DashboardTile` und dem Tag `nuevo5.admin_api.dashboard_tile`. Aufbau und Regeln: [`../backend/dashboard.md`](../backend/dashboard.md#erweiterungspunkte-für-plugins).

Hat das Plugin eine `extension.json`, beginnen Namen von Kacheln, Aufgaben und Berichten mit seinem Präfix, z. B. `acme-size-advisor-gaps`. Andere lässt der Shop weg und nennt den Grund im Core-Log.

## 2. Eigene Darstellung

```js
sdk.tiles.component('acme-size-advisor-gaps', () => sdk.load('./GapsTile-81fe.js'));
```

- Die Komponente bekommt `data`, die Antwort von `load()` auf dem Server. Eigene Felder darin sind erlaubt.
- Rahmen, Überschrift, Link, Laden und „Erneut versuchen“ kommen vom Backend. `linkLabel` und `link` in der Antwort gelten weiter.
- Scheitert die Komponente oder lädt sie nicht, erscheinen die Zeilen aus `rows`, dazu ein Hinweis. Liefere sie deshalb immer mit, am einfachsten mit `TileContent`.
- Eine Darstellung gilt nur für Kacheln des eigenen Plugins.
