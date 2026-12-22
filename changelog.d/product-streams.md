# Product Streams

## CHANGELOG: Hinzugefügt
- **Product Streams im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/ProductStreamController.php`, `engine/Nuevo5/AdminApi/ProductStream/`, `engine/Nuevo5/AdminApi/Form/ProductConditions.php`, `engine/Nuevo5/AdminApi/Form/ConditionValues.php`, `engine/Shopware/Components/DependencyInjection/admin-api/product-streams.xml`, `admin-app/src/features/product-streams/`, `admin-app/src/components/ProductConditionEditor.vue`; geändert `engine/Nuevo5/AdminApi/Form/CustomerStreamConditions.php`): Liste, Anlegen, Ändern, Duplizieren und Löschen, Bedingungen mit Erklärungen und Vorschau, Artikel von Hand, Freitextfelder und Übersetzungen. Den Bedingungseditor können andere Module mitnutzen.
  *New backend: product streams with a reusable condition editor and a live preview.*

## CHANGELOG: Behoben
- **Product Streams im Ext-JS-Backend: mehrere Bedingungen auf Freitextfelder** (2026-12-22; `themes/Backend/ExtJs/backend/product_stream/view/condition_list/condition/attribute.js`): Gespeicherte Bedingungen auf verschiedene Freitextfelder fallen beim Öffnen und Speichern nicht mehr auf eine zusammen.
  *Classic backend: several stored free text conditions of a product stream are no longer merged into one.*
- **Product Streams: Slider im HTTP-Cache** (2026-12-22; `engine/Shopware/Plugins/Default/Core/HttpCache/CacheIdCollector.php`, `engine/Nuevo5/AdminApi/Cache/ContentRefresh.php`): Nach dem Ändern eines Streams im neuen Backend zeigen auch Slider auf Artikelseiten und in Einkaufswelten sofort die neuen Artikel, nicht erst nach Ablauf des Caches.
  *Sliders of a product stream are renewed in the HTTP cache after a change in the new backend.*
- **Löschprüfung: Product Streams in übersetzten Kategorien** (2026-12-22; `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`): Die Prüfung findet auch Kategorien, die einen Stream nur in einer Übersetzung nutzen.
  *The check before deleting also finds categories that use a product stream only in a translation.*

## FEATURELISTE: Backend
| Product Streams im neuen Backend: Liste, Bedingungen mit Vorschau, Auswahl von Hand, Duplizieren, Freitextfelder, Übersetzungen | umgesetzt | Betreiber | 2026-12-22 | [Product Streams](docs/handbuch/STICHPUNKTE.md#product-streams) |

## HANDBUCH: Betreiberinnen und Betreiber
### Product Streams
- Was: Artikel zusammenstellen, für Kategorien, Einkaufswelten und Cross-Selling. Entweder nach Bedingungen (der Shop findet passende Artikel laufend selbst) oder von Hand.
- Wo: neues Backend, Menü „Product Streams“.
- Neuer Stream: zuerst die Art wählen, sie lässt sich später nicht ändern; dann Name und Sortierung.
- Bedingungen: Ein Artikel muss alle erfüllen. Innerhalb einer Bedingung genügt ein Treffer, z. B. einer der gewählten Hersteller.
- Vorschau: zeigt neben den Bedingungen, welche Artikel ein Besucher sehen würde, auch vor dem Speichern. Shop, Währung und Kundengruppe sind wählbar.
- Von Hand: Artikel hinzufügen und entfernen gilt sofort.
- Löschen: Das Backend zeigt vorher, wo der Stream verwendet wird. Nutzt ihn noch eine Kategorie, dort zuerst einen anderen Stream wählen.
- Bedingungen aus Plugins bleiben erhalten, sind aber nur im Plugin oder klassischen Backend bearbeitbar.
