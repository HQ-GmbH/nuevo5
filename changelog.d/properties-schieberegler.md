# Schieberegler für Artikeleigenschaften

## CHANGELOG: Hinzugefügt
- **Schieberegler für Artikeleigenschaften im Filter** (2026-12-22; neu `engine/Nuevo5/Components/PropertySlider/`, `themes/Frontend/Bare/frontend/listing/filter/facet-property-range.tpl`, `_sql/migrations/3214-property-slider.php`, `admin-app/src/features/properties/PropertySliderCard.vue`, `ValueNumbersDialog.vue`; geändert `PropertyCriteriaRequestHandler`, `PropertyConditionHandler` (Datenbank), beide `PropertyFacetHandler`, `Property\Option`, `Property\Value`, `PropertyGroupController`, `PropertyValueController`, `PropertySetController`, `PropertyInput`, `CoreTranslationTypes`, SEO-Plugin, `jquery.range-slider.js`, `jquery.filter-component.js`, `jquery.listing-actions.js`, `facet_labels.ini`): je Eigenschaft ein Von-bis-Regler statt der Werteliste, mit Einheit (übersetzbar), Nachkommastellen und Schrittweite; Standard aus. Die Zahl kommt aus dem Text des Werts oder wird eingetragen; Werte ohne eindeutige Zahl bleiben als Liste wählbar und stehen im Backend mit Grund und Vorschlag. Neue Endpunkte `GET`/`PUT /v1/property-groups/{id}/values/numbers`.
  *Slider for article properties in the filter of listings and search: per property, with unit, decimals and step size, off by default; values without a clear number stay selectable and are listed in the backend.*

## FEATURELISTE: Backend
| Schieberegler für Artikeleigenschaften im Filter von Listings und Suche: je Eigenschaft einschaltbar, Einheit, Nachkommastellen, Schrittweite; Werte ohne Zahl mit Grund, Vorschlag und Eingabe | in Arbeit (umgesetzt, Test in den Dev-Shops offen) | Betreiber | 2026-12-22 | [Schieberegler für Eigenschaften](docs/handbuch/STICHPUNKTE.md#eigenschaften-schieberegler) |

## HANDBUCH: Betreiberinnen und Betreiber
### Schieberegler für Eigenschaften im Filter
<a id="eigenschaften-schieberegler"></a>
- Was: Kunden stellen bei Zahlen wie Länge, Leistung oder Gewicht „von“ und „bis“ ein, statt einzelne Werte anzukreuzen.
- Wo: neues Backend, Eigenschaften, Eigenschaft öffnen, „Schieberegler im Filter“. Standard: aus. „Als Filter anbieten“ muss eingeschaltet sein.
- Einheit: steht im Shop hinter der Zahl, je Sprache übersetzbar. Nachkommastellen und Schrittweite bestimmen, wie fein der Regler läuft; ohne Schrittweite wählt der Shop eine runde.
- Zahl eines Werts: Der Shop liest sie aus dem Text, z. B. „12,5 cm“. Bei „1.500“, anderen Einheiten oder Bereichen wie „10-20 cm“ ist sie nicht eindeutig. „Zahlen eintragen“ zeigt diese Werte mit Grund und Vorschlag. Der Text im Shop ändert sich dadurch nicht.
- Änderst du den Text eines Werts, entfernt der Dialog die eingetragene Zahl, weil sie zum alten Text gehörte. Trage bei Bedarf eine neue ein.
- Werte ohne Zahl bleiben im Shop als Liste neben dem Regler wählbar.
- Gibt es in einer Kategorie keine zwei verschiedenen Zahlen, erscheint dort die normale Werteliste.
- Mit Elasticsearch ist kein Neuaufbau des Suchindex nötig.
- Nach dem Update das Theme neu kompilieren, damit der Regler die genauen Schritte nutzt.
