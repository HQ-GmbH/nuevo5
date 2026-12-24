# Plugin-SDK: Ereignisse nach dem Speichern

## CHANGELOG: Hinzugefügt
- **Plugins erfahren von gespeicherten Änderungen** (2026-12-23; neu `engine/Nuevo5/PluginSdk/Event/`, `docs/plugins/ereignisse.md`; geändert `engine/Nuevo5/Components/Dbal/Connection.php`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/Console/Application.php`, `engine/Shopware/Core/sOrder.php` und die Stellen des Kerns, die mit SQL speichern): Dienste mit dem Tag `nuevo5.plugin_sdk.change_listener` bekommen Bestellungen, Kunden, Artikel, Varianten, Hersteller und Einstellungen, die angelegt, geändert oder gelöscht wurden: nach dem Festschreiben, nach dem Senden der Antwort, mit IDs, Feldnamen und Herkunft. Eine Bestellung aus der Kasse kommt genau einmal. Fehler eines Zuhörers stören weder das Speichern noch andere Plugins. Ohne Zuhörer entsteht kein Aufwand.
  *Plugin SDK: change listeners hear of saved orders, customers, articles, variants, manufacturers and settings after the commit and after the answer was sent. A listener cannot disturb saving.*

## CHANGELOG: Behoben
- **Seiten-Cache nach fehlgeschlagener Transaktion** (2026-12-24; geändert `engine/Nuevo5/Components/Dbal/Connection.php`): Arbeiten, die auf das Festschreiben warten, entfallen auch dann, wenn das Festschreiben scheitert oder die Verbindung geschlossen wird. Bisher liefen sie nach der nächsten Transaktion.
  *Work waiting for a commit is dropped as well when the commit fails or the connection is closed.*

## FEATURELISTE: Backend
| Plugin-SDK: Plugins erfahren nach dem Speichern von geänderten Bestellungen, Kunden, Artikeln und Einstellungen | in Arbeit | Plugin-Anbieter | 2026-12-23 | [Ereignisse nach dem Speichern](docs/handbuch/STICHPUNKTE.md#plugin-ereignisse) |

## HANDBUCH: Plugin-Anbieter
### Ereignisse nach dem Speichern
<a id="plugin-ereignisse"></a>
- Was: Ein Dienst mit dem Tag `nuevo5.plugin_sdk.change_listener` erfährt, welche Bestellungen, Kunden, Artikel, Varianten, Hersteller und Einstellungen angelegt, geändert oder gelöscht wurden, samt Feldnamen, Statuswechsel und Herkunft.
- Wann: nach dem Festschreiben und nach dem Senden der Antwort, bei Hintergrundläufen nach jedem Schritt, auf der Konsole am Ende des Befehls. Zuhörer kurz halten; Aufrufe anderer Server gehören in einen Hintergrundlauf.
- Achtung: Eine Meldung kann verloren gehen, wenn PHP hart abbricht. Wer jede Änderung braucht, gleicht zusätzlich ab. Wer Tabellen des Kerns mit eigenem SQL ändert, meldet das mit `ChangeRecorder`.
- Anleitung: `docs/plugins/ereignisse.md`.
