# Shops und Sprachshops

## CHANGELOG: Hinzugefügt
- **Shops und Sprachshops im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/ShopController.php`, `engine/Nuevo5/AdminApi/Shop/`, `admin-app/src/features/shops/`; geändert `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`, `engine/Nuevo5/AdminApi/Routing/AdminPaths.php`): Liste mit Adressen, Anlegen, Bearbeiten, Löschen mit Verwendungsprüfung. Doppelte Adressen werden erkannt. Änderungen, die Shop oder Backend unerreichbar machen können, werden vorher erklärt und verlangen das Passwort.
  *New backend: shops and language shops (preview), with checks for duplicate addresses and explained consequences.*
- **REST-API, Ressource Shops: `pages` und `fallbackId`** (2026-12-22; geändert `engine/Shopware/Components/Api/Resource/Shop.php`): Seitengruppen und Shop für fehlende Übersetzungen lesen und schreiben. Bisherige Anfragen verhalten sich unverändert.
  *REST API: shops with page groups and fallback shop.*

## CHANGELOG: Behoben
- **Subshop wird Sprachshop** (2026-12-22; geändert `engine/Shopware/Controllers/Backend/Config.php`): Seine Sprachshops wechseln im klassischen Backend zum gewählten Hauptshop statt immer zum Shop mit der ID 1.
  *Language shops follow to the chosen main shop when their shop becomes a language shop.*
- **Löschen eines Shops** (2026-12-22; geändert `engine/Nuevo5/AdminApi/Usage/CoreUsages.php`): Einkaufswelten einer Kategorie, die nur diesem Shop zugeordnet sind, verhindern das Löschen; ohne Zuordnung erschienen sie in allen Shops.
  *Emotions assigned to one shop only keep the shop from being deleted.*
- **Passwortabfrage im neuen Backend** (2026-12-22; geändert `admin-app/src/components/PasswordPrompt.vue`): Danach steht der Fokus wieder dort, wo er vorher war.
  *The keyboard focus returns after the password prompt.*

## FEATURELISTE: Backend
| Shops und Sprachshops im neuen Backend (Vorschau): Adressvorschau, Erkennung doppelter Adressen, erklärte Rückfragen mit Passwort, Löschen mit Verwendungsprüfung | in Arbeit | Betreiber | 2026-12-22 | [Shops und Sprachshops](docs/handbuch/STICHPUNKTE.md#shops-und-sprachshops) |
| REST-API: Shops mit Seitengruppen (`pages`) und Shop für fehlende Übersetzungen (`fallbackId`) | in Arbeit | Entwickler | 2026-12-22 | [Shops und Sprachshops](docs/backend/shops.md) |

## HANDBUCH: Betreiberinnen und Betreiber
### Grundeinstellungen im neuen Backend
<!-- ersetzt -->
<a id="grundeinstellungen-im-neuen-backend"></a>
- Was: Name und Anschrift des Shops, E-Mail-Versand, Anmeldung und Registrierung, Warenkorb und Kasse, Datenschutz, SEO und alle weiteren Grundeinstellungen.
- Wo: Neues Backend > Einstellungen > Grundeinstellungen (Vorschau). Das klassische Modul bleibt daneben verfügbar.
- Suchen: Ein Wort genügt, z. B. „Gutschein“ oder „Captcha“. Unter jedem Treffer stehen die gefundenen Felder.
- Mehrere Shops: Oben den Shop wählen. Felder ohne eigenen Wert übernehmen den des Hauptshops; „Zurücksetzen“ entfernt den eigenen Wert. Einige Felder gelten für alle Shops und sind nur beim ersten Shop änderbar.
- Vor folgenreichen Änderungen fragt das Backend nach, z. B. beim Wartungsmodus oder beim Abschalten der Widerrufsfunktion.
- Passwörter werden nie angezeigt. Leer lassen heißt: Das gespeicherte bleibt.
- „Shopseiten sofort aktualisieren“ leert den Seiten-Cache. Ohne Häkchen sehen Besucher Änderungen erst, wenn der Cache abläuft.
- Noch im klassischen Backend: PDF-Belege und Cronjobs. Die Seite nennt den Weg dorthin.

### Shops und Sprachshops
<a id="shops-und-sprachshops"></a>
- Wo: Neues Backend > Einstellungen > Grundeinstellungen > „Shops“ (Vorschau). Das Formular im klassischen Backend bleibt.
- Eigenständiger Shop: eigene Domain oder eigener Pfad, eigenes Design, eigene Kategorien. Sprachshop: gehört zu einem Shop und übernimmt Domain, Design, Währungen und Kundenbereich.
- Neuen Shop anlegen: Er beginnt inaktiv. Erst alles einrichten, dann einschalten.
- Neue Domain: Vor dem Speichern den angebotenen Prüflink öffnen. Erscheint die Anmeldung des Backends ohne Warnung, zeigt die Domain auf diesen Server und das Zertifikat passt.
- Vor Änderungen an Domain, Pfad, Verschlüsselung, weiteren Domains, Hauptshop oder Status zeigt das Backend, was danach gilt, und fragt das Passwort ab.
- Doppelte Adressen lehnt das Backend ab und nennt den anderen Shop.
- Löschen geht nur ohne Bestellungen, Kunden und Widerrufe. Sonst den Shop deaktivieren. Der Standardshop lässt sich weder löschen noch deaktivieren; zum vorübergehenden Schließen den Wartungsmodus nutzen.
- Nach einer neuen Adresse die SEO-URLs unter „Cache/Performance“ neu erzeugen.
