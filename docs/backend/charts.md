# Diagramme

Bausteine der Oberfläche des neuen Backends, als eigenes SVG ohne Bibliothek. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md).

| Baustein | Zweck |
|---|---|
| `components/DataChart.vue` | Säulen (`type="columns"`) oder Linien (`type="lines"`), eine oder mehrere Reihen |
| `components/ShareChart.vue` | Anteile an einem Ganzen als Balken mit Name, Prozent und Wert, größter zuerst |
| `charts.ts` | Achse, Geometrie, Farben, Muster; reine Funktionen mit Tests |

## Verwenden

`() => import('../../i18n/charts')` in `messages` des Moduls, dann zum Beispiel:

```vue
<DataChart
  :title="t('orders.sales')"
  :categories="[{ key: '2026-03', label: 'März 2026', short: 'März 26' }]"
  :category-title="t('orders.month')"
  :series="[{ key: 'amount', name: t('orders.amount'), values: [1234.5] }]"
  :details="[{ key: 'count', name: t('orders.orders'), values: ['12'] }]"
  :format="(value) => formatAmount(value, locale)"
/>
```

- `values`: ein Wert je Kategorie. `null` ist eine Lücke, nicht null.
- `details`: weitere Werte je Kategorie, nur in der Tabelle und bei einer einzelnen Reihe neben dem abgelesenen Wert.
- `whole`: nur ganze Zahlen auf der Achse (Anzahlen).
- Monate: `monthCategories()` aus `features/customers/customers.ts`.
- Zwei Größen mit verschiedener Einheit gehören in zwei Diagramme, nicht auf zwei Achsen.

## Regeln der Bausteine

- Die Tabellenansicht ist immer dabei und enthält alle Reihen und Werte.
- Reihen unterscheiden sich nie nur in der Farbe: Säulen haben zusätzlich ein Muster, Linien eine Strichart und eine Markierung. Alle acht Farben haben auf ihrem Grund mindestens 3:1 Kontrast (WCAG 2.1, 1.4.11); das dunkle Thema hat eigene, hellere Farben (`--v-chart-1` bis `-8`). Muster und Farben folgen der Reihenfolge der Reihen; eine Reihe behält ihre Farbe, wenn die Seite sie immer an derselben Stelle übergibt.
- Mehr als acht Reihen: Die kleinsten werden im Diagramm als „Übrige“ zusammengezählt, die Tabelle nennt alle.
- Die Werte einer Kategorie stehen in der Legende unter dem Diagramm und verdecken nichts. Ausgewählt wird mit der Maus, durch Tippen oder mit der Tastatur (Pfeiltasten, Pos1, Ende, Bild auf und ab, Esc). Der Hinweis unter dem Diagramm nennt an Geräten mit Touchscreen das Antippen. Für Screenreader ist das Diagramm ein Schieberegler, dessen Wert die Kategorie mit ihren Zahlen ist; die Zeichnung selbst ist ausgeblendet.
- Linien zeigen Markierungen an jedem Punkt, solange Platz ist, sonst nur an der gewählten Kategorie und an einzelnen Werten zwischen Lücken.
- Die Zeichnung folgt der gemessenen Breite, die Schrift bleibt 12 Pixel groß.
