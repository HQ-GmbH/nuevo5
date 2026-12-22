# Diagramme

## CHANGELOG: Geändert
- **Neues Backend: Diagramme mit mehreren Reihen und Tabellenansicht** (2026-12-22; neu `admin-app/src/charts.ts`, `admin-app/src/components/DataChart.vue`, `admin-app/src/components/ShareChart.vue`; entfällt `admin-app/src/components/SalesChart.vue`; geändert Kundenbestellungen, Customer Streams, Artikelstatistik): eigene Bausteine für Säulen, Linien und Anteile ohne Bibliothek. Reihen unterscheiden sich auch durch Muster und Strichart, Werte sind mit der Tastatur und mit Screenreadern ablesbar. „Umsatz je Stream“ erscheint als Liniendiagramm.
  *New backend: chart components for columns, lines and shares with table view, keyboard and screen reader support.*

## HANDBUCH: Betreiberinnen und Betreiber
### Diagramme im neuen Backend
- Werte eines Monats: mit der Maus über das Diagramm fahren, tippen oder das Diagramm mit der Tabulatortaste anwählen und die Pfeiltasten benutzen. Die Zahlen stehen unter dem Diagramm.
- „Als Tabelle anzeigen“ zeigt alle Werte als Tabelle.
- Kunden, Customer Streams und Artikelstatistik verwenden dieselben Diagramme. „Umsatz je Stream“ zeigt eine Linie je Stream; ein Kunde in mehreren Streams zählt in jedem davon.
