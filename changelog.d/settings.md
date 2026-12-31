# Grundeinstellungen

## CHANGELOG: Geändert
- **Grundeinstellungen im neuen Backend ohne Vorschau** (2026-12-31; `admin-app/src/features/settings/`, `admin-app/src/navigation.ts`, `engine/Nuevo5/AdminApi/Settings/`, `engine/Nuevo5/AdminApi/Controller/SettingsController.php`, `engine/Nuevo5/AdminApi/Shipping/SqlProbe.php`, neu `engine/Nuevo5/AdminApi/Shipping/BasketColumns.php`): Im Menü führt „Alle Einstellungen“ zur neuen Seite, der eigene Eintrag des klassischen Moduls entfällt. Die klassische Seite erreichst du über den Link in der Kopfzeile. Die SQL-Erweiterung für eigene Versandregeln lässt sich jetzt auch hier ändern, mit dem Recht für eigenes SQL bei den Versandkosten. Der Shop probiert sie vor dem Speichern aus und nennt bei einem Fehler die Stelle.
  *Basic settings in the new backend are no preview any more: “All settings” in the menu opens the new page, the separate entry of the classic module is gone. The SQL extension for own shipping rules can be changed here as well, with the right for own SQL in the shipping costs; the shop tries it before saving.*

## FEATURELISTE: Backend
<!-- ersetzt: Grundeinstellungen im neuen Backend (Vorschau) -->
| Grundeinstellungen im neuen Backend: alle Bereiche mit Suche, Formulare je Shop mit Erklärungen, Vorschauen und Rückfragen; eigene Seiten für Shops, Steuern, Länder, Suche, Belege und mehr; SQL-Erweiterung der Versandkosten mit Probe vor dem Speichern | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-31 | [Grundeinstellungen im neuen Backend](docs/handbuch/STICHPUNKTE.md#grundeinstellungen-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Grundeinstellungen im neuen Backend
<!-- ersetzt -->
<a id="grundeinstellungen-im-neuen-backend"></a>
- Was: Name und Anschrift des Shops, E-Mail-Versand, Anmeldung und Registrierung, Warenkorb und Kasse, Datenschutz, SEO und alle weiteren Grundeinstellungen.
- Wo: Neues Backend > Einstellungen > „Alle Einstellungen“. Das klassische Modul öffnet der Link in der Kopfzeile.
- Suchen: Ein Wort genügt, z. B. „Gutschein“ oder „Captcha“. Unter jedem Treffer stehen die gefundenen Felder.
- Mehrere Shops: Oben den Shop wählen. Felder ohne eigenen Wert übernehmen den des Hauptshops; „Zurücksetzen“ entfernt den eigenen Wert. Einige Felder gelten für alle Shops und sind nur beim ersten Shop änderbar.
- Vor folgenreichen Änderungen fragt das Backend nach, z. B. beim Wartungsmodus oder beim Abschalten der Widerrufsfunktion.
- Passwörter werden nie angezeigt. Leer lassen heißt: Das gespeicherte bleibt.
- „Shopseiten sofort aktualisieren“ leert den Seiten-Cache. Ohne Häkchen sehen Besucher Änderungen erst, wenn der Cache abläuft.
- Versandkosten > „SQL-Erweiterung für eigene Versandregeln“: nur mit dem Recht für eigenes SQL bei den Versandkosten änderbar. Der Shop probiert den Text vor dem Speichern mit einem Beispiel-Warenkorb aus, auch zusammen mit den eigenen Bedingungen der aktiven Versandarten. Prüfe danach die Kasse und die Produktexporte.
