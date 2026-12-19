# Neues Backend und Admin-API: Architektur (Schritt C1)

Stand: 17.12.2026. Grundlage: [`ROADMAP.md`](./ROADMAP.md), Phase C, und [`BACKEND-INVENTAR.md`](./BACKEND-INVENTAR.md). Dieses Dokument legt fest, wie das Grundgerüst des neuen Backends (C1) gebaut wird. Es wird mit jedem Teilschritt fortgeschrieben.

## Ziele

- Neues Backend mit Vue 3, Vite und Vuetify unter eigenem Pfad. Das Ext-JS-Backend bleibt bis C5 unverändert erreichbar.
- **Gleiche Anmeldung:** dieselben Benutzer, Passwörter, Sperren nach Fehlversuchen und dieselbe Sitzung wie das Ext-JS-Backend. Wer im neuen Backend angemeldet ist, ist es auch im alten, und umgekehrt. Das ist die Voraussetzung für den Kompatibilitätsmodus.
- **Gleiche Rechte:** die vorhandenen ACL-Ressourcen und -Rollen (`s_core_acl_*`), keine zweite Rechteverwaltung.
- **Admin-API für alles:** Jede Funktion des neuen Backends läuft über die Admin-API. Das Backend nutzt keine internen Abkürzungen.
- Keine Abrufe fremder Server, kein CDN. Node.js nur zum Bauen.

## Entscheidungen

| Thema | Entscheidung | Begründung |
|---|---|---|
| Pfade | Backend unter `/admin/`, Admin-API unter `/admin-api/v1/`. `/backend/` (Ext JS) und `/api/` (bisherige REST-API) bleiben unverändert. | Klare Trennung; die bisherige REST-API bleibt für bestehende Anbindungen erhalten. Beide Pfade liegen auf dem Basispfad der Installation, nicht unter Sprach- oder Subshop-Pfaden. |
| Routing der Admin-API | Eigene Verarbeitung mit Symfony Routing und HttpKernel-Konventionen in `engine/Nuevo5/AdminApi/`. Anfragen auf `/admin-api/` werden in `Shopware\Kernel::handle()` vor dem Enlight-Dispatch abgezweigt. Neue Abhängigkeit: `symfony/routing` 7.4 (MIT). | Unabhängig von Enlight, das mit D6 abgelöst wird. Routen per PHP-Attribut am Controller, versioniert, für Plugins über einen DI-Tag erweiterbar. |
| Anmeldung im Backend | Bestehende Backend-Sitzung (Name `SHOPWAREBACKEND`, Speicher `s_core_sessions_backend`). Die Admin-API meldet über `POST /admin-api/v1/auth/login` mit derselben Prüfung an wie das Ext-JS-Backend (Passwort-Encoder, Sperre nach Fehlversuchen, inaktive Rollen, Passwort-Rehash). Das Ext-JS-Backend setzt sein Cookie nur für `<basis>/backend/`; deshalb wird dasselbe Sitzungs-Cookie zusätzlich für `<basis>/<api-pfad>/` gesetzt, bei der Anmeldung in beiden Backends, und beim Abmelden für beide Pfade gelöscht. Das Cookie erreicht so nie den Shop. | Eine Anmeldung für beide Backends; der Kompatibilitätsmodus kann Ext-JS-Module ohne zweite Anmeldung einbetten. |
| Schutz vor CSRF | Schreibende Anfragen mit Sitzung brauchen den vorhandenen CSRF-Token des Backends (Kopfzeile `X-CSRF-Token`) und eine passende `Origin`. Cookie `HttpOnly`, `SameSite=Lax`, bei HTTPS `Secure`. | Gleicher Mechanismus wie im Ext-JS-Backend, kein zweites Verfahren. |
| Zugriff für Anbindungen (ERP, KI, Skripte) | Zugangsschlüssel je Integration (`Authorization: Bearer …`), gespeichert nur als Hash, mit Rolle, Ablaufdatum und Widerruf. Kommt in C1d. Der Klartext-API-Schlüssel der bisherigen REST-API (`s_core_auth.apiKey`) wird für die Admin-API nicht verwendet. | Kein Passwort und keine Sitzung in Anbindungen; Schlüssel sind einzeln widerrufbar. |
| Rechte | Jede Route nennt ACL-Ressource und -Recht (z. B. `order`, `read`). Prüfung über den vorhandenen ACL-Dienst. Ohne Angabe ist eine Route gesperrt, nicht offen. | Bestehende Rollen gelten sofort auch für das neue Backend. Sicherer Standard. |
| Antworten und Fehler | JSON. Fehler als `application/problem+json` (RFC 9457) ohne interne Details; Ausnahmen werden geloggt. Listen mit `limit`, `page`, Sortierung und Filtern nach einem festen Schema. | Einheitlich für Backend, Plugins und Anbindungen. |
| Dokumentation der API | Wird mit jedem Endpunkt im selben Pull Request geschrieben, nicht nachträglich. Zwei Teile: (1) maschinenlesbar als OpenAPI 3.1 in `docs/admin-api/openapi.yaml`; (2) lesbare Anleitung in `docs/admin-api/` (Einstieg, Anmeldung, Rechte, Fehler, Listen und Filter, Versionen, je Bereich eine Seite mit Beispielen für `curl` und JavaScript). Die CI schlägt fehl, wenn eine registrierte Route in der OpenAPI-Datei fehlt oder dort eine Route steht, die es nicht gibt. Eine HTML-Ansicht der Referenz wird lokal aus der OpenAPI-Datei erzeugt, ohne CDN, und kann später auf der Website veröffentlicht werden. | Dokumentation, die mit dem Code entsteht und nicht veraltet. |
| Versionen | `v1` bleibt rückwärtskompatibel. Brüche nur in einer neuen Version, alte Version mindestens eine Major-Version parallel. | Planbarkeit für Anbindungen. |
| Quelltext des Backends | `admin-app/` im Repository-Wurzelverzeichnis (Vue 3, Vite, Vuetify, Pinia, Vue Router, vue-i18n; alle MIT; Symbole aus `@mdi/js`, Apache-2.0). TypeScript. Node.js 24 LTS, festgelegt in `admin-app/.nvmrc` und `engines`. Nicht `admin/`, weil das Wurzelverzeichnis der Installation zugleich Webroot ist: Ein Verzeichnis `admin/` würde den Pfad `/admin/` verdecken. `admin-app` ist als Pfad reserviert, die `.htaccess` sperrt den Zugriff auf den Quelltext. | Getrennt von den Themes; feste Toolchain. |
| Gebaute Dateien | Werden nicht eingecheckt. Die CI baut sie bei jedem Lauf; das Release-Paket enthält sie unter `web/admin/`. Für Entwicklungs- und Testshops: `make admin-build`. Der Build prüft die Lizenzen aller gebündelten npm-Pakete gegen `.github/license-policy.json` und legt ihre Lizenztexte als `web/admin/THIRD-PARTY-LICENSES.txt` bei. Ohne Build antwortet `/admin/` mit 503 und einem Hinweis. | Keine Build-Artefakte im Repo; Server ohne Node.js. |
| Oberfläche | Menü aus `s_core_menu`, gefiltert nach Rechten; Einträge ohne Vue-Modul öffnen das Ext-JS-Modul (Kompatibilitätsmodus). Sprachen Deutsch und Englisch. Barrierefreiheit: Das Backend ist gesetzlich nicht vorgeschrieben, kann aber arbeitsrechtlich relevant werden. Ziel ist WCAG 2.1 AA, im ersten Release nicht verpflichtend. | Vollständig nutzbares Backend ab dem ersten Teilschritt, auch bevor die Module migriert sind. |

## Teilschritte von C1

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C1a | Stand: umgesetzt am 17.12.2026 (PR #84), Prüfung auf den Testshops offen. Admin-API-Kern: Routing, Anmeldung mit Backend-Sitzung, CSRF, Rechteprüfung, Fehlerformat, Endpunkte `auth/login`, `auth/logout`, `me` (Benutzer, Rolle, Rechte, Sprache), `menu`; OpenAPI-Datei und lesbare API-Doku in `docs/admin-api/` mit Abgleich in der CI; Plugin-Routen per DI-Tag mit Anleitung für Plugin-Hersteller | API-Doku vollständig (CI-Abgleich); Funktionstests: Anmeldung, Sperre nach Fehlversuchen, abgelehnte Anfragen ohne Sitzung, ohne CSRF-Token und ohne Recht; Ext-JS-Backend nach Anmeldung über die API ohne zweite Anmeldung nutzbar |
| C1b | Stand: in Arbeit seit 17.12.2026. Vue-Grundgerüst unter `/admin/`: Seite vom Server mit eingesetzten Pfaden und CSP-Nonce (`Nuevo5\AdminApi\Http\AdminPageHandler`), Anmeldung, Hülle mit Menü und Suche-Platzhalter, Sprache, Abmelden, Build in der CI, Einbindung ins Release-Paket (folgt mit dem Release-Ablauf, den es noch nicht gibt) | Build in der CI grün; Anmeldung und Menü auf dev, dev84, dev85 von Hand geprüft |
| C1c | Stand: in Arbeit seit 17.12.2026. Kompatibilitätsmodus: Ext-JS-Module im neuen Backend eingebettet, wenn kein Vue-Modul vorhanden ist (Kern-Module und Plugin-Module). Umsetzung siehe Abschnitt „Kompatibilitätsmodus“ | Plugin-Modul und Kern-Modul im eingebetteten Bereich nutzbar, von Hand auf den Testshops |
| C1d | Stand: in Arbeit seit 17.12.2026, Umsetzung siehe Abschnitt „Zugangsschlüssel“. Zugangsschlüssel für Anbindungen (Bearer), Verwaltung im neuen Backend und über die API | Funktionstests: Ablauf, Widerruf, Rechte der Rolle |

Danach C2 (generische Listen, Formulare, Plugin-Konfiguration, Freitextfelder; siehe Abschnitt „Generische Bausteine“) und die Modulwellen C3. Das Plugin-Migrationstool bekommt seine Oberfläche (M1c) als erstes Vue-Modul, sobald C2 steht.

## Kompatibilitätsmodus (C1c)

- Menüeinträge, die ein Ext-JS-Modul öffnen (Controller und Aktion oder eigener JavaScript-Code eines Plugins), führen im neuen Backend auf `/admin/legacy/<id>`. Die Seite zeigt das klassische Backend in einem Frame: `/backend/?nuevo5Embed=<id>`. Mit `?record=<id>` (Frame: `&nuevo5Record=<id>`) öffnet das Bestellmodul eine einzelne Bestellung, wie aus dem Kundenmodul des Ext-JS-Backends (seit C3a4; nur Module aus einer festen Liste, nur ganze Zahlen).
- Der Index-Controller des Ext-JS-Backends prüft den Menüeintrag serverseitig (`Nuevo5\AdminApi\Legacy\EmbeddedModuleResolver`): Eintrag und Plugin aktiv, Leserecht der Rolle, bei „Detail“ das Recht „create“, dieselben Regeln wie `GET /v1/menu`. Controller- und Aktionsnamen müssen aus Buchstaben, Ziffern und Unterstrich bestehen. Nur dann bekommt die Seite den Aufruf des Moduls; der JavaScript-Code eines Plugin-Eintrags läuft wie im Ext-JS-Menü (`menu.tpl`).
- Eingebettet blendet das Ext-JS-Backend sein Hauptmenü und die Widgets aus und startet keine Assistenten; die Taskleiste bleibt für die Fenster des Moduls. Unbekannte oder nicht erlaubte Einträge zeigen einen Hinweis.
- Jeder Menüeintrag lädt das klassische Backend im Frame neu. Schneller wird es erst, wenn Module in Vue vorliegen (C3).
- Das Ext-JS-Backend darf nur noch vom eigenen Ursprung eingebettet werden (`X-Frame-Options: SAMEORIGIN`, `frame-ancestors 'self'`); vorher setzte es keinen solchen Kopf.

## Zugangsschlüssel (C1d)

- Tabelle `s_nuevo5_admin_api_token` (Migration 3018): Name, Anfang des Schlüssels zur Wiedererkennung, SHA-256-Hash, Rolle, angelegt von und am, Ablauf, Widerruf, letzte Nutzung. Der Schlüssel selbst (`nv5at_` + 32 Zufallsbytes, base64url) wird nur einmal angezeigt und nirgends gespeichert oder geloggt. SHA-256 ohne Salt reicht, weil der Schlüssel zufällig und lang ist; ein Passwort-Hash würde jede Anfrage bremsen.
- Anmeldung mit `Authorization: Bearer …` (`Nuevo5\AdminApi\Http\AdminApiHandler`): ohne Sitzung, Cookie und CSRF-Token; die Rechte kommen aus der Rolle des Schlüssels. Abgelaufen, widerrufen, unbekannt oder Rolle deaktiviert: `401` mit `WWW-Authenticate: Bearer error="invalid_token"`.
- Verwaltung mit den Rechten der Benutzerverwaltung (`usermanager` read/create/delete), nur mit Sitzung: Ein Schlüssel kann keine Schlüssel anlegen oder widerrufen und sich so nicht selbst verlängern. Ablaufdatum optional, höchstens 731 Tage; das neue Backend schlägt ein Jahr vor und warnt bei Rollen mit allen Rechten.
- Endpunkte `GET`/`POST /v1/integration-tokens`, `DELETE /v1/integration-tokens/{id}`, dazu `GET /v1/roles` für die Auswahl der Rolle; Seite „Zugangsschlüssel“ im neuen Backend.
- Offen: Begrenzung fehlgeschlagener Anmeldeversuche mit Schlüsseln (Rate Limiting) folgt mit den Begrenzungen für öffentliche Endpunkte; erraten lässt sich ein Schlüssel mit 256 Bit Zufall nicht.

## Generische Bausteine (C2)

Stand: entschieden am 17.12.2026. Ziel: Listen, Formulare, Plugin-Konfiguration und Freitextfelder entstehen im neuen Backend aus Beschreibungen, die die Admin-API liefert. Die Module in C3 und Plugins mit `config.xml` brauchen dafür keinen eigenen Oberflächen-Code.

### Feldbeschreibung

- Ein Format für alle Formulare, als JSON von der Admin-API: `name`, `type`, `label`, `help`, `required`, `default`, `options` (bei Auswahlfeldern), `readOnly`, `scope` (für alle Shops oder je Shop), `translatable`.
- Feldtypen des neuen Backends: `text`, `textarea`, `password`, `integer`, `float`, `boolean`, `date`, `datetime`, `time`, `color`, `select` (einfach oder mehrfach), `html`, `media`, `entity` (Auswahl eines Datensatzes, z. B. Artikel oder Kategorie).
- Quellen:
  - Plugin-Konfiguration: Elemente aus `config.xml` (Typen laut `engine/Shopware/Components/Plugin/schema/config.xsd`: `text`, `password`, `textarea`, `boolean`, `color`, `date`, `datetime`, `time`, `interval`, `html`, `mediaselection`, `number`, `select`, `selecttree`, `combo`, `combotree`, `button`), gespeichert in `s_core_config_forms`, `s_core_config_elements` und `s_core_config_values`.
  - Freitextfelder: `s_attribute_configuration` (Spaltentypen laut `TypeMappingInterface`: `string`, `text`, `html`, `integer`, `float`, `boolean`, `date`, `datetime`, `combobox`, `single_selection`, `multi_selection`), nur Felder mit `display_in_backend`.
- Nicht automatisch darstellbar sind Elemente, die Ext-JS-Code brauchen: Auswahllisten mit `store type="extjs"`, `button`, `selecttree` und `combotree` sowie eigene Ext-JS-Angaben in den Optionen eines Elements. Das neue Backend führt keinen Ext-JS- oder sonstigen Code aus der Konfiguration aus. Enthält ein Formular solche Elemente, zeigt es die darstellbaren Felder und einen Hinweis mit Link in den Kompatibilitätsmodus (C1c). Datum, Uhrzeit, Datum mit Uhrzeit und Intervall rechnet das Ext-JS-Formular beim Laden und Speichern selbst um (`Shopware.form.PluginPanel`, JSON-Kodierung von Ext JS in Ortszeit ohne Zeitzone, Uhrzeit auf den 1.1.2008). Seit 17.12.2026 bearbeitet das neue Backend diese Typen und speichert sie im selben Format (`Nuevo5\AdminApi\Form\ConfigValueFormat`); die Medienauswahl bleibt beim Kompatibilitätsmodus. HTML-Felder bearbeitet das neue Backend mit dem HTML-Editor (C2e, siehe unten).

### Prüfung und Speichern

- Der Server prüft jede Eingabe gegen die Feldbeschreibung (Typ, Pflichtfeld, erlaubte Optionen, Länge). Fehler kommen als `application/problem+json` mit einer Liste je Feld (`errors: [{field, code, message}]`); das Formular zeigt sie am Feld an.
- Passwortfelder: Die Admin-API gibt gespeicherte Werte nie zurück, nur ob ein Wert gesetzt ist. Gespeichert wird nur, was neu eingegeben wurde.
- HTML-Felder werden wie bisher gespeichert, also ungefiltert wie mit TinyMCE im Ext-JS-Backend (Entscheidung der Projektleitung vom 17.12.2026). Das neue Backend setzt HTML aus Daten nie ungeprüft in die Seite ein (kein `v-html` mit Daten).
- HTML-Editor (C2e, seit 17.12.2026): Tiptap 3 (MIT, mit ProseMirror, ebenfalls MIT), lokal gebündelt und nur bei HTML-Feldern nachgeladen (`admin-app/src/components/HtmlEditor.vue`). Der visuelle Editor kennt nur Absätze, Überschriften, Fett, Kursiv, Unterstrichen, Durchgestrichen, Listen, Zitate, Code, Trennlinien, Zeilenumbrüche und Links (`admin-app/src/html.ts`, `EDITOR_MARKUP`); er erzeugt also keine Skripte, Styles oder Event-Attribute. Links nur zu `http(s)`, `mailto:`, `tel:` und relativen Pfaden. Daneben gibt es den Quelltext. Enthält ein Wert anderes Markup, öffnet das Feld im Quelltext und bleibt dort, weil der visuelle Editor dieses Markup entfernen würde. Das eingefügte CSS von Tiptap ist abgeschaltet (die Content-Security-Policy erlaubt `<style>` nur mit Nonce); die nötigen Regeln stehen in der Komponente.
- Werte je Shop: Felder mit Shop-Bezug bekommen eine Shop-Auswahl über dem Formular, wie im Ext-JS-Backend.

### Listen

- Das Listen-Schema der Admin-API (siehe „Antworten und Fehler“) wird festgelegt als: `limit` (1 bis 500, Standard 25), `page` (ab 1), `sort` (`feld` aufsteigend, `-feld` absteigend, mehrere durch Komma), `filter[feld]=wert` und `filter[feld][op]=wert` mit `eq`, `ne`, `lt`, `lte`, `gt`, `gte`, `contains`, `in`, dazu `q` für die Suche. Antwort: `{"data": [...], "meta": {"total": …, "page": …, "limit": …}}`. Höchstens drei Sortierspalten, bei `in` höchstens 100 Werte, Suche höchstens 100 Zeichen.
- Jeder Listen-Endpunkt erlaubt nur die Felder, die er ausdrücklich zum Sortieren und Filtern freigibt; andere Angaben ergeben `400`. Abfragen laufen nur mit gebundenen Parametern.
- Jeder Bereich liefert seine Beschreibung unter `GET /v1/<bereich>/schema`: Spalten, Sortierung, Filter und die Feldbeschreibungen für das Formular. Daraus baut das neue Backend Liste, Filterleiste und Formular.

### Rechte

- Jeder Endpunkt nutzt dieselben ACL-Ressourcen und -Rechte wie die entsprechende Funktion des Ext-JS-Backends. Plugin-Konfiguration: `config` / `read` und `update`, wie `Shopware_Controllers_Backend_Config`, über den der Plugin-Manager die Formulare lädt und speichert. Freitextfelder: Die Feldbeschreibungen darf jeder angemeldete Backend-Benutzer lesen, wie bei `AttributeData::listAction` im Ext-JS-Backend (das Recht `attributes` / `read` wurde mit Migration 758 entfernt), weil jedes Modulformular sie zeigt. Die Werte lesen und schreiben die Module mit ihren Datensätzen und deren Rechten (C3).
- Gespeichert wird über den Konfigurations-Writer von Shopware (`Shopware\Components\Plugin\Configuration\WriterInterface`), der die Vererbung zwischen Shops beachtet; danach wird der zwischengespeicherte Konfigurationsstand des Plugins verworfen. Die Ereignisse des Ext-JS-Controllers (`Shopware_Controllers_Backend_Config_Before_Save_Config_Element`, `…_After_Save_Config_Element`) werden dabei nicht ausgelöst.

### Teilschritte von C2

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C2a | Stand: in Arbeit seit 17.12.2026. Feldbeschreibung, Prüfung auf dem Server, Formular-Komponente in Vue; Plugin-Konfiguration aus `config.xml` lesen und speichern, je Shop. Ergänzt am 17.12.2026 (entschieden am selben Tag): Datum, Datum mit Uhrzeit, Uhrzeit und Intervall, gespeichert im Format des Ext-JS-Backends | Funktionstests: alle darstellbaren Typen, Pflichtfelder, ungültige Werte, Passwortfelder, fehlende Rechte; Plugin-Konfiguration auf den Testshops von Hand geprüft |
| C2b | Stand: in Arbeit seit 17.12.2026. Listen-Schema (`Nuevo5\AdminApi\Listing\ListDefinition`), Listen-Komponente in Vue (Sortierung, Filter, Seiten, Suche); erster Einsatz: Liste der installierten Plugins mit Zugang zur Konfiguration | Funktionstests für Sortierung, Filter, Grenzen und abgelehnte Felder |
| C2c | Stand: in Arbeit seit 17.12.2026. Freitextfelder: Feldbeschreibung aus `s_attribute_configuration`, Formularteil für Freitextfelder zum Einbau in die Module von C3 (`GET /v1/attributes/{table}`; das Formular kann jetzt auch Datum und Datum mit Uhrzeit). Felder mit Datensatzauswahl (`single_selection`, `multi_selection`) folgen mit der Datensatzsuche in C3. Die Verwaltung der Freitextfelder bleibt vorerst im Kompatibilitätsmodus | Funktionstests: Typen, Auswahllisten, nur Felder mit `display_in_backend` |
| C2e | Stand: in Arbeit seit 17.12.2026. HTML-Editor (Tiptap, MIT) für HTML-Felder mit Umschalter auf den Quelltext; gespeichert wird ungefiltert wie bisher; Werte mit Markup, das der Editor entfernen würde, bleiben im Quelltext (entschieden am 17.12.2026) | Unit-Tests für die Markup- und Linkprüfung; Durchlauf im Browser; Lizenzprüfung im Build |

Danach folgt die Oberfläche des Plugin-Migrationstools (M1c) als erstes Vue-Modul.

## Oberfläche des Plugin-Migrationstools (M1c)

Ablauf für Betreiber: [`docs/handbuch/plugin-anpassen.md`](./handbuch/plugin-anpassen.md). Die Oberfläche nutzt dieselbe Regel-Engine und denselben Umbau wie die Befehle `nuevo5:plugin:migrate:check` und `…:apply` (M1a, M1b).

- **Uploads:** Jeder Upload bekommt ein eigenes Arbeitsverzeichnis (`Nuevo5\PluginMigration\Job\MigrationJobs`) mit dem entpackten Plugin, dem Bericht, nach dem Umbau der angepassten Kopie, ihrem Bericht und einer ZIP-Datei für den Plugin-Manager. Entpackt wird mit denselben Grenzen wie bei den Befehlen. Ein Upload gehört dem Benutzer, der ihn hochgeladen hat, und wird nach 24 Stunden gelöscht; höchstens 10 je Benutzer. Der hochgeladene Code wird nur gelesen.
- **Zustimmung:** Wie bei den Befehlen zeigt die Admin-API Bericht und Änderungen eines Plugins ohne erkannte Open-Source-Lizenz erst, wenn die schriftliche Zustimmung des Herstellers bestätigt ist. Die Bestätigung wird mit Zeitpunkt beim Upload vermerkt.
- **Zugang:** nur Administratoren mit Sitzung, nicht mit Zugangsschlüssel. Eingeschaltet wird das Tool mit einem Schalter in `config.php` (`'plugin_migration' => ['enabled' => true]`, Standard aus; entschieden am 17.12.2026 statt eines eigenen Plugins). Der Menüeintrag „Plugin anpassen“ erscheint nur für Administratoren. Das Arbeitsverzeichnis (`var/plugin-migration/jobs/`, einstellbar) darf nicht über das Web erreichbar sein.

| Schritt | Inhalt | Abnahme |
|---|---|---|
| M1c1 | Stand: in Arbeit seit 17.12.2026. Uploads, Zustimmung, Vergleich, angepasste Kopie und Download über die Admin-API (`/v1/plugin-migration/jobs`) | Unit-Tests für Uploads, Besitzer, Ablauf, Grenzen und ZIP-Datei; Funktionstests für die Endpunkte, Rechte und abgelehnte Dateien |
| M1c2 | Stand: in Arbeit seit 17.12.2026. Vue-Modul im neuen Backend (Seite „Plugin anpassen“): Upload, Bericht mit den drei Ergebnissen, Zustimmung mit Vorlage zum Kopieren, Vergleich je Datei, Download | Durchlauf auf einem Testshop mit einem Open-Source-Plugin und einem ohne erkannte Lizenz |
| M1c3 | Stand: in Arbeit seit 17.12.2026. Angepasstes Plugin direkt aus dem Tool im Testshop installieren und aktivieren (entschieden am 17.12.2026), in zwei Anfragen (`install` kopiert und trägt ein, `activate` installiert und aktiviert, weil der Kernel neue Plugins erst ab der nächsten Anfrage kennt); `nikic/php-parser` als Laufzeit-Abhängigkeit; Menüeintrag nur für Administratoren; Hinweis für nginx | Funktionstest: Installation einer angepassten Kopie, vorhandenes Plugin wird nicht überschrieben; Durchlauf auf den Testshops |
| M1c4 | Verarbeitung großer Plugins im Hintergrund mit Fortschritt. Entschieden am 17.12.2026: über eine allgemeine Warteschlange im Kern mit Cron bzw. Worker (siehe Roadmap, Hintergrundverarbeitung), nicht über schrittweise Anfragen des Browsers. Messwerte vom 17.12.2026 (PHP 8.3): 1.122 Dateien 1,5 s, 4.172 Dateien 7,1 s, 6.451 Dateien 15,2 s; höchster Speicherbedarf 264 MB beim Parsen einzelner großer Dateien | wird mit dem Schritt festgelegt |

## Module der Welle 1 (C3)

Stand: entschieden am 17.12.2026.

- Reihenfolge: Kunden (C3a), Bestellungen (C3b), Artikel (C3c).
- Umfang: Jedes Modul wird vollständig mit allen Funktionen des Ext-JS-Moduls umgesetzt, bevor das nächste beginnt. Grundlage ist eine Funktionsliste je Modul, erstellt aus dem Quelltext des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/<modul>/`) und des Backend-Controllers; sie ist zugleich die Abnahmeliste.
- Speichern über die Ressourcen der REST-API (`Shopware\Components\Api\Resource\Customer`, `Order`, `Article`), damit Doctrine-Ereignisse und Plugin-Hooks wie bisher laufen. Wo das Ext-JS-Modul eigene Ereignisse des Backend-Controllers auslöst, werden sie geprüft und, wo Plugins sie nutzen, ebenfalls ausgelöst.
- Einführung: Das Vue-Modul erscheint zusätzlich als „Neu (Vorschau)“ im Menü. Das klassische Modul bleibt Standard, bis die Dev-Shops das Vue-Modul freigeben. Plugins, die das Ext-JS-Modul erweitern (eigene Reiter oder Felder), bleiben im klassischen Modul nutzbar.
- Bestellungen: Beim Ändern des Bestell- oder Zahlungsstatus erscheint wie im klassischen Backend ein Dialog mit der Statusmail, deren Text vor dem Versand bearbeitet werden kann.
- Rechte: dieselben ACL-Ressourcen und Rechte wie das Ext-JS-Modul (`customer`, `order`, `article`).
- Personenbezogene Daten: Listen und Antworten der Admin-API enthalten nur die Felder, die das Modul anzeigt; Protokolle der Admin-API enthalten keine Kundendaten.

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C3a | Kunden: Funktionsliste aus dem Ext-JS-Modul, Admin-API, Vue-Modul; Teilschritte siehe unten | Funktionstests je Funktion der Liste; Durchlauf auf den Dev-Shops im Vergleich mit dem klassischen Modul |
| C3b | Bestellungen, mit Statusmail-Dialog | wie C3a |
| C3c | Artikel, mit Varianten; Teilschritte siehe unten (Stand 19.12.2026: C3c1 umgesetzt) | wie C3a |

Teilschritte von C3a (Kunden), festgelegt am 17.12.2026 nach der Funktionsliste des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/customer/`, Controller `Customer`, `CustomerQuickView`, `CustomerStream`, `Address`):

| Schritt | Inhalt |
|---|---|
| C3a1 | Kundenliste: Spalten, Filter, Suche und Sortierung wie im Ext-JS-Modul, Seitengröße, Löschen auch mehrerer Kunden (mit Stream-Zuordnungen und Suchindex wie bisher) |
| C3a2 | Detail: Stammdaten mit Prüfung auf dem Server (auch E-Mail-Adresse), Kundennummer, Passwort, Freitextfelder, Kennzahlen (Bestellungen, Umsatz), Schutz gegen gleichzeitiges Bearbeiten |
| C3a3 | Adressen: Liste, anlegen, bearbeiten, löschen, Standard-Rechnungs- und Lieferadresse, Freitextfelder |
| C3a4 | Bestellungen des Kunden mit Umsatzdiagramm |
| C3a5 | Aktionen: entsperren, Gast in Kundenkonto umwandeln („Als Kunde einloggen“ als eigener Schritt C3a8) |
| C3a6 | Customer Streams: Liste, alle Bedingungen, statisch und dynamisch, Kunden zuordnen, Index, Vorschau, Diagramme |
| C3a7 | Zahlungsdaten und Lastschrift (aus dem Kern-Plugin PaymentMethods) |
| C3a8 | „Als Kunde einloggen“ (im Ext-JS-Modul „Bestellung durchführen“): einmaliger, kurzlebiger Link in den Shop des Kunden, Recht `customer` / `perform_order`, Protokoll (entschieden am 18.12.2026) |

Stand: C3a1 bis C3a8 sind umgesetzt (Seite „Kunden (Vorschau)“ mit Detailseite, Adressen, Bestellungen, Entsperren, Gast umwandeln, Zahlungsart mit Bankdaten, „Als Kunde einloggen“ und „Kunde anlegen“, Endpunkte `/v1/customers…`; Seite „Customer Streams (Vorschau)“, Endpunkte `/v1/customer-streams…`), warten auf den Test in den Dev-Shops. Abweichungen vom Ext-JS-Modul: Die Liste nutzt nicht das Event `Shopware_Controllers_Backend_CustomerQuickView_listQuerySearchFields` (es erweitert eine DQL-Abfrage, die Admin-API arbeitet mit SQL) und nicht die Elasticsearch-Suche des Backends; gesucht wird in Kundennummer, E-Mail-Adresse, Firma, Vor- und Nachname, PLZ und Ort der Standard-Rechnungsadresse.

C3a2 im Vergleich mit dem Ext-JS-Modul:
- Prüfung auf dem Server: Das Ext-JS-Backend prüfte beim Speichern nur im Browser. Die Admin-API speichert über die Kunden-Ressource der REST-API (CustomerValidator für Name, Anrede, E-Mail-Adresse; AddressValidator für die Standardadressen) und prüft vorher Pflichtfelder, Längen, Auswahlwerte, E-Mail-Format und doppelte E-Mail-Adressen. Ungültige Altdaten einer Standardadresse verhindern deshalb das Speichern des Kunden, bis die Adresse korrigiert ist (C3a3).
- Passwort: mindestens so lang wie in der Grundeinstellung „Minimale Passwortlänge“ (`minpassword`); das Ext-JS-Backend kannte keine Mindestlänge. Der Generator nutzt den kryptografischen Zufallsgenerator des Browsers.
- Anlegen: Kunde und erste Adresse in einer Anfrage über den Registrierungsdienst des Shops (das Ext-JS-Backend speicherte beide nacheinander). Es wird keine E-Mail versendet. Einstellung „Aktiv“ wird übernommen.
- Rechte: Lesen `customer` / `detail`, Ändern `update`, Anlegen `create`, Auswahllisten `read`. Die Freitextfelder nutzen die neue Klasse `Nuevo5\AdminApi\Form\AttributeForm` (auch für die Module C3b und C3c).
- Noch nicht in C3a2: Adressen bearbeiten (C3a3, siehe unten), Bestellungen (C3a4), Entsperren, „Als Kunde einloggen“ und „Konto erstellen“ für Gäste (C3a5), Customer-Stream-Zuordnung bearbeiten (C3a6), Zahlart und Zahlungsdaten (C3a7).

C3a3 im Vergleich mit dem Ext-JS-Modul:
- Speichern über die Adress-Ressource der REST-API (AddressService mit AddressValidator); vorher prüft die Admin-API Pflichtfelder nach den Grundeinstellungen, Längen, Anrede, Land und Bundesland (Pflicht, wenn das Land es verlangt).
- `PUT /v1/customers/{id}/addresses/{addressId}` ersetzt alle Felder: ein fehlendes oder leeres Feld wird geleert. Die Ressource selbst übergeht leere Werte; die Admin-API setzt sie deshalb vorher am Datensatz.
- Standardadressen lassen sich nicht löschen (409 mit `code: default_address`), wie im Ext-JS-Modul. Eine Adresse wird über die Optionen „Als Standard-Rechnungsadresse“ bzw. „Als Standard-Lieferadresse“ zum Standard.
- Rechte: Liste `customer` / `detail`, Anlegen, Ändern und Löschen `customer` / `update`.
- Die Prüfung der Felder liegt in `Nuevo5\AdminApi\Form\CustomerAddressInput` und gilt auch für die erste Adresse beim Anlegen eines Kunden.

C3a4 im Vergleich mit dem Ext-JS-Modul:
- Liste und Diagramm ohne Bestellungen mit Status −1 („Abgebrochen“) und 4 („Storniert / Abgelehnt“), Beträge ohne Umrechnung der Währung, wie dort. Die Liste zeigt zusätzlich die Währung je Bestellung.
- Diagramm: jeder Monat des Zeitraums, auch ohne Bestellung, mit Anzahl der Bestellungen; der Tag „Bis“ zählt ganz mit (im Ext-JS-Modul fehlten Bestellungen des letzten Tages nach Mitternacht). Höchstens 120 Monate. Säulen statt Linie, mit Tabellenansicht.
- „Bestellung öffnen“ öffnet das Bestellmodul des klassischen Backends eingebettet mit der Bestellung (Kompatibilitätsmodus mit `nuevo5Record`).
- Namen der Bestell- und Zahlungsstatus aus denselben Textbausteinen wie das Ext-JS-Modul; fehlende Textbausteine werden beim Lesen nicht angelegt.
- Rechte: `customer` / `detail` und `order` / `read`. Ohne Recht für Bestellungen zeigt die Detailseite einen Hinweis statt der Karte.

C3a5 im Vergleich mit dem Ext-JS-Modul:
- Entsperren über den Entsperrdienst des Shops wie dort; Recht `customer` / `update`.
- „Kundenkonto erstellen“ für Gäste: wie dort über das Speichern des Kunden (Kundennummer, wenn der Shop sie vergibt). Zusätzlich lehnt die Admin-API ab, wenn ein anderes Kundenkonto die E-Mail-Adresse nutzt (409), statt die Prüfung allein dem Speichern zu überlassen. Nur ohne ungespeicherte Änderungen, weil das Formular danach neu geladen wird. Recht `customer` / `update`.
- „Als Kunde einloggen“ folgt als eigener Schritt C3a8 (siehe unten).

C3a6 (Customer Streams), erster Teil: Admin-API für Liste, Detail, Anlegen, Ändern, Löschen, Vorschau und Zuordnung von Kunden zu statischen Streams. C3a6b ergänzt die Indexierung (Kunden analysieren und dynamische Streams indizieren, jeweils in Schritten zu 250) und die beiden Diagramme, C3a6c die Seiten „Customer Streams (Vorschau)“ (Liste) und Stream-Detail im neuen Backend. Im Vergleich mit dem Ext-JS-Modul:
- Bedingungen: Das Ext-JS-Backend schickt Klassennamen mit Konstruktor-Argumenten. Die Admin-API nimmt nur die 35 Bedingungen des Kerns als Liste `{type, …}` an, prüft jeden Parameter (Operatoren, Wertebereiche, Datum, Auswahlwerte, Felder von `s_user_attributes`) und erzeugt die Objekte selbst (`Nuevo5\AdminApi\Form\CustomerStreamConditions`). Gespeichert wird im bisherigen Format; Bedingungen von Plugins bleiben beim Speichern unverändert und werden als `unsupportedConditions` gemeldet.
- Lesen schreibt nicht: Die Liste des Ext-JS-Backends setzt beim Laden abgelaufene Einfrierzeitpunkte zurück. Die Admin-API meldet nur `frozen`; das Zurücksetzen bleibt bei Cronjob und Indexierung.
- Name und Beschreibung ohne HTML-Tags auch auf dem Server (das Ext-JS-Formular entfernte sie nur im Browser).
- Einfrierzeitpunkt nur bei statischen Streams und nur in der Zukunft, auch auf dem Server geprüft.
- Kunden zuordnen und entfernen nur bei statischen Streams, wie in der Oberfläche des Ext-JS-Backends (dort prüfte der Server es nicht).
- Kunden analysieren: Die Kunden werden ausdrücklich nach ID sortiert abgearbeitet (die Abfrage des Ext-JS-Backends nennt keine Reihenfolge); jeder Schritt gibt die ID für den nächsten zurück.
- Diagramme: Zeitraum wählbar (1 bis 120 Monate, Standard 12 bis einschließlich des laufenden Monats). Werte wie dort: Rechnungsbeträge in der Standardwährung, ohne Bestellungen mit Status −1 („Abgebrochen“).
- Oberfläche: Die Bedingungen werden als Formularfelder je Parameterart dargestellt (Auswahl aus den Listen der Form-Options, freie IDs bzw. Artikelnummern, Vergleich, Bereich, Datum); die Vorschau nutzt die ungespeicherten Bedingungen, Indizieren die gespeicherten. „Bestellungen je Monat“ als Säulendiagramm mit Tabellenansicht (alle Werte), „Umsatz je Stream“ als Tabelle (mehrere Streams in einem Diagramm wären nur über Farbe zu unterscheiden).
- Rechte wie dort: `customerstream` `read`, `save`, `delete`, `search_index`, `charts`.

C3a7 im Vergleich mit dem Ext-JS-Modul (Zahlungsdaten aus dem Kern-Plugin PaymentMethods):
- Zahlungsart und Bankdaten werden mit dem Kunden gespeichert (`paymentId`, `paymentData` bei `PUT`/`POST /v1/customers`), über die Kunden-Ressource der REST-API. Eine geänderte Zahlungsart wird wie dort auch als Voreinstellung (`paymentPreset`) gespeichert; die Risikoverwaltung prüft sie nicht, darauf weist die Seite hin.
- Bankdaten je Zahlungsart wie dort: SEPA (IBAN, BIC, Bankname, Rechnungsadresse in das Mandat übernehmen) und Lastschrift (Kontonummer, Bankleitzahl, Bankname, Kontoinhaber). Beim Wechsel der Zahlungsart zeigt die Seite die zu ihr gespeicherten Daten.
- Strenger als dort: Das Ext-JS-Modul prüfte nichts. Die Admin-API verlangt die Pflichtfelder wie die Zahlungsarten im Shop (SEPA: IBAN, BIC je nach Grundeinstellung; Lastschrift: alle vier Felder), prüft die Prüfziffer der IBAN und das Format des BIC und speichert IBAN und BIC in Großbuchstaben ohne Leerzeichen. Bankdaten werden nur gesendet, wenn sie sich geändert haben; ein Wechsel der Zahlungsart ohne Bankdaten bleibt möglich.
- Eine inaktive Zahlungsart ist nur für Kunden wählbar, die sie bereits haben.
- Rechte wie beim Kunden: Ändern `customer` / `update`, Anlegen `create`.

C3a8 („Als Kunde einloggen“) im Vergleich mit dem Ext-JS-Modul (`Shopware_Controllers_Backend_Customer::performOrderAction()` und `performOrderRedirectAction()`):
- Ablauf: `POST /v1/customers/{id}/login-as` (Recht `customer` / `perform_order`, mit Sitzung und CSRF-Token) gibt einen Link `{Shop-URL}/loginascustomer?customerId=…&token=…` zurück; das neue Backend öffnet ihn in einem neuen Tab. Der Shop-Controller `Nuevo5\Frontend\LoginAsCustomerController` (Frontend-Controller `loginascustomer`) löst den Link ein, beginnt eine neue Sitzung, meldet den Kunden an, markiert die Sitzung wie dort als „Admin“ (kein HTTP-Cache, keine Statistik) und leitet auf die Startseite des Shops weiter.
- Shop wie dort: der Sprach-Shop des Kunden (`s_user.language`), der aktiv sein muss; Host und Basis-URL aus dem Shop bzw. Hauptshop, ohne Host des Shops der Host der Anfrage. Da der Link auf dem Host des Shops eingelöst wird, setzt der Shop sein Sitzungs-Cookie selbst; das Ext-JS-Backend meldete den Kunden im Backend an und setzte die Cookies über eine zweite Weiterleitung.
- Link: Token aus 32 Zufallsbytes, gespeichert wird nur sein SHA-256-Hash (in `s_core_optin`, Typ `nuevo5LoginAsCustomer`) mit Backend-Benutzer, Kunde und Shop. Gültig 60 Sekunden (Ext JS: 300) und nur einmal: Der erste Einlöseversuch löscht ihn, auch wenn er scheitert (abgelaufen, anderer Kunde, anderer Shop). Beim Einlösen prüft der Shop erneut, ob der Backend-Benutzer aktiv ist und das Recht noch hat und ob der Kunde aktiv und nicht gesperrt ist. Antwort bei ungültigem Link: `403` mit kurzem Text, ohne Anmeldung. `Referrer-Policy: no-referrer` und `Cache-Control: no-store`.
- Passwort: Das Ext-JS-Backend meldete über den Passwort-Hash des Kunden an (`sLogin` mit `passwordMD5`). nuevo5 liest und ändert das Passwort nicht; die Sitzung wird wie nach einer erfolgreichen Anmeldung in `sAdmin::loginUser()` aufgebaut (`sUserId`, `sUserMail`, `sUserPasswordChangeDate`, letzte Anmeldung). Das Plugin-Ereignis `Shopware_Modules_Admin_Login_Successful` wird deshalb nicht ausgelöst, `Shopware_Modules_Admin_CheckUser_Successful` schon.
- Rechte: Das Ext-JS-Backend blendet nur die Schaltfläche ohne Recht aus. Die Admin-API prüft `customer` / `perform_order` auf dem Server; Zugangsschlüssel von Anbindungen (C1d) dürfen den Endpunkt nicht nutzen (`403`). `GET /v1/customers/{id}` meldet mit `canLoginAs`, ob die Schaltfläche erscheint.
- Inaktive oder gesperrte Konten: `409` mit `code: inactive` bzw. `locked` (Ext JS öffnete den Shop ohne Anmeldung), inaktiver Shop `409` mit `code: shop_inactive`.
- Protokoll: Ausgeben, Anmelden und abgelehnte Versuche stehen im Backend-Log (`s_core_log`, Modul „Log“, Eintrag „Login as customer“: Backend-Benutzer, Kunde mit Nummer, Shop, Zeit, gekürzte IP-Adresse) und im Core-Log; nie mit Token oder Passwort.

Rechte: Jede Aktion der Admin-API bekommt ein ausdrückliches Recht der Ressource `customer` bzw. `customerstream`; nichts ist allein mit „lesen“ erlaubt, was Daten ändert.

Teilschritte von C3b (Bestellungen), festgelegt am 17.12.2026 nach der Funktionsliste des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/order/`, Controller `Order`, `OrderProductSearch`, Statusmail aus `sOrder`, Dokumente aus `Shopware_Components_Document`):

| Schritt | Inhalt |
|---|---|
| C3b1 | Liste: Spalten, Filter (Zeitraum, Bestell- und Zahlungsstatus, Zahlungs- und Versandart, Kundengruppe, Artikelnummer, Shop, Partner, Rechnungs- und Lieferland, Hersteller), Suche, Sortierung und Seitengröße wie im Ext-JS-Modul; Positionen und Dokumente der markierten Bestellung; Löschen (Lagerbestand wird wie bisher zurückgebucht) |
| C3b2 | Detail: Übersicht mit Adressen, Zahlungsart und Angaben zur Bestellung; bearbeitbar „bezahlt am“, Tracking-Code, Versandkosten, Kommentare (intern, extern, Kunde) und Freitextfelder; Schutz gegen gleichzeitiges Bearbeiten; Statusverlauf; Kunde öffnen |
| C3b3 | Bestell- und Zahlungsstatus ändern, in der Liste und im Detail, mit Statusmail-Dialog: Vorlage, Text bzw. HTML vor dem Versand bearbeiten, Dokumente anhängen |
| C3b4 | Details: Shop, Rechnungs- und Lieferadresse mit Freitextfeldern, Zahlungsart, Versandart |
| C3b5 | Positionen: hinzufügen mit Artikelsuche, ändern, löschen (auch mehrere), Freitextfelder; Summen und Steuer wie bisher über die Neuberechnung des Kerns |
| C3b6 | Dokumente: erzeugen (Rechnung, Lieferschein, Gutschrift, Stornorechnung) mit den Optionen des Ext-JS-Moduls, Vorschau, öffnen, löschen, Mail mit Dokument; dazu Status und Download der E-Rechnung (Admin-API seit 18.12.2026: `GET /v1/orders/{id}/documents/{documentId}/e-invoice` und `…/xml`, Roadmap R3) |
| C3b7 | Stapelverarbeitung: Status setzen, Dokumente erzeugen, Mails senden, zusammengefasstes PDF, in Schritten mit Fortschritt; abgebrochene Bestellung (Status −1) in eine Bestellung umwandeln |

Grundsätze für C3b:
- Die Admin-API nimmt je Endpunkt nur die Felder an, die das Modul bearbeitet, und prüft sie auf dem Server. Positionen und Dokumente werden immer über ihre Bestellung angesprochen (`/v1/orders/{id}/positions/{positionId}`, `/v1/orders/{id}/documents/{documentId}`).
- Rechte wie im Ext-JS-Modul (`order` `read`, `update`, `delete`, `deleteDocument`). Jede Aktion, die Daten ändert oder Mails versendet, verlangt `update` bzw. das passende Recht.
- Statusmail, Dokumente und Neuberechnung nutzen die vorhandenen Dienste des Kerns, damit die Ereignisse für Plugins wie bisher ausgelöst werden (`Shopware_Controllers_Backend_OrderState_*`, `Shopware_Controllers_Order_SendMail_Prepare`, `Shopware_Components_Document_*`, Doctrine-Ereignisse der Positionen).
- Ext-JS-Erweiterungen von Plugins (z. B. eigene Reiter) bleiben im klassischen Modul nutzbar.

C3b1 (Bestellliste) im Vergleich mit dem Ext-JS-Modul:
- Liste ohne Bestellungen ohne Bestellnummer und ohne Status −1 („Abgebrochen“) wie dort; solche Bestellungen sind auch über Positionen, Dokumente und Löschen nicht erreichbar (404).
- Filter wie dort, zusätzlich mit Operatoren nach dem Listen-Schema; Filter über Positionen (Artikelnummer, Hersteller) und die Suche in Dokumentnummern prüfen verknüpfte Zeilen mit `EXISTS`, damit eine Bestellung mit mehreren passenden Positionen nur einmal erscheint. Dafür kann eine Listenspalte jetzt verknüpfte Zeilen angeben und ihre Operatoren einschränken (`ListColumn`, Parameter `exists` und `operators`).
- Suche in denselben Feldern wie dort (Bestellnummer, Transaktions-ID, Kommentare, Kunde, Rechnungs- und Lieferadresse, Dokumentnummern).
- Namen von Zahlungsarten, Versandarten, Dokumentarten sowie Bestell- und Zahlungsstatus in der Sprache des Benutzers aus denselben Übersetzungen und Textbausteinen; fehlende Textbausteine werden beim Lesen nicht angelegt.
- Positionen zeigen den aktuellen Lagerbestand der Variante.
- Löschen über Doctrine wie dort (Lagerbestand wird über die Ereignisse der Positionen zurückgebucht). Anders als dort nur ohne Buchungsbelege: Bestellungen mit Rechnung, Gutschrift, Stornorechnung oder einer eigenen Dokumentart werden nicht gelöscht (409, `accounting_documents`; GoBD, Entscheidung vom 18.12.2026). Das Ext-JS-Modul löschte sie und ließ die PDF-Dateien ohne Zuordnung liegen. Die PDF-Dateien der Lieferscheine einer gelöschten Bestellung werden mit gelöscht.
- Oberfläche: Liste mit Filterbereich; ein Klick auf eine Bestellung zeigt Kunde, Kommentare, Positionen und Dokumente darunter. Bearbeiten, Status ändern und Dokumente öffnen bleiben bis C3b2 bis C3b7 im klassischen Modul, das die Seite mit der Bestellung öffnet.
- Rechte wie dort: `order` `read` für Liste, Filter, Positionen und Dokumente, `order` `delete` für Löschen.

C3b2 (Bestelldetail) im Vergleich mit dem Ext-JS-Modul:
- Seite „Bestellung“ mit den Angaben des Reiters „Übersicht“, beiden Adressen, Positionen und Dokumenten (nur lesen, wie in der Liste) und dem Statusverlauf.
- Änderbar: „bezahlt am“, Tracking-Code, Versandkosten brutto, netto und Steuersatz, die drei Kommentare und die Freitextfelder von `s_order_attributes`. Das Ext-JS-Modul übernahm beim Speichern alle Felder des Formulars über `fromArray`; die Admin-API nimmt nur diese Felder an, prüft Art, Länge und Bereich und lehnt andere ab.
- Schutz gegen gleichzeitiges Bearbeiten wie dort über `changed` (409 mit `code: changed`, Überschreiben mit `force`). Das Ext-JS-Modul ließ eine Sekunde Abweichung zu, die Admin-API vergleicht den gelesenen Wert genau.
- Neuberechnung der Gesamtbeträge über den `CalculationService` des Kerns wie dort, nur wenn sich die Versandkosten ändern. Bei anteiliger Steuerberechnung ist der Steuersatz der Versandkosten wie dort gesperrt, jetzt auch auf dem Server.
- IP-Adresse: Das Ext-JS-Modul kürzte sie erst im Browser. Die Admin-API sendet nur die gekürzte Adresse (IPv4 ohne den letzten Teil, IPv6 die ersten 48 Bit).
- Bestell- und Zahlungsstatus bleiben bis C3b3 (mit Statusmail) unverändert; Adressen, Zahlungs- und Versandart bis C3b4.
- Rechte wie dort: `order` `read` zum Lesen, `order` `update` zum Ändern.

C3b3 (Status und Mails) im Vergleich mit dem Ext-JS-Modul:
- Bestell- und Zahlungsstatus ändern auf der Bestellseite und für die gewählte Bestellung in der Liste, jeweils in einem Dialog (das Ext-JS-Modul änderte den Status in der Liste per Zeilenbearbeitung). Status −1 („Abgebrochen“) ist wie dort nicht wählbar.
- Speichern über Doctrine wie dort, damit der Statusverlauf mit dem Benutzer und die Ereignisse der Bestellung wie bisher entstehen; Schutz gegen gleichzeitiges Bearbeiten über `changed` wie beim Speichern der Bestellung. Die Bestellliste liefert dafür jetzt auch `changed`.
- Statusmail wie dort: Nach dem Speichern liefert die Admin-API den Entwurf aus der Vorlage `sORDERSTATEMAIL` mit der Nummer des neuen Bestellstatus, sonst des neuen Zahlungsstatus, erzeugt über `sOrder::createStatusMail` (Ereignisse `Shopware_Controllers_Backend_OrderState_Notify` und `_Filter`). Gesendet wird nur auf Wunsch, über `sOrder::sendStatusMail` (Ereignis `Shopware_Controllers_Backend_OrderState_Send_BeforeSend`, Blindkopie an die Adresse der Einstellung „Bestellstatus - Änderungen CC-Adresse“) nach dem Filter `Shopware_Controllers_Order_SendMail_Prepare`.
- Mail-Dialog: Vorlage wählen (alle Vorlagen, die das Ext-JS-Modul anbot: Dokument-Mails mit Standardvorlage, Dokumentarten und eigenen Vorlagen von Betreibern oder Plugins vom Typ „Dokument“, dazu die Vorlagen der Bestell- und Zahlungsstatus; abweichend vom Ext-JS-Modul auch die im Mail-Modul selbst angelegten Vorlagen vom Typ „Benutzer“; Systemvorlagen wie Registrierung oder Newsletter nicht), Betreff, Text und HTML-Quelltext bearbeiten, Vorschau, Dokumente der Bestellung anhängen. Empfänger und Absender kommen aus der Vorlage und werden angezeigt, aber nicht geändert. Die Vorschau läuft in einem abgeschotteten Rahmen ohne Skripte und lädt keine externen Inhalte.
- Mails ohne Statuswechsel: Knopf „E-Mail senden“ auf der Bestellseite, wie das Mail-Fenster des Ext-JS-Moduls.
- Rechte wie dort: `order` `update` für Status und Mails, `order` `read` für die Liste der Vorlagen.

C3b4 (Details) im Vergleich mit dem Ext-JS-Modul:
- Auf der Bestellseite änderbar: Shop, Zahlungsart, Versandart (auch inaktive, wie dort), Rechnungs- und Lieferadresse mit den Freitextfeldern von `s_order_billingaddress_attributes` und `s_order_shippingaddress_attributes`. Gespeichert wird über `PUT /v1/orders/{id}` zusammen mit den übrigen Feldern der Seite, mit demselben Schutz gegen gleichzeitiges Bearbeiten.
- Wie dort werden Gesamtbetrag und Versandkosten beim Wechsel von Zahlungs- oder Versandart nicht neu berechnet, und die Adressen im Kundenkonto bleiben unverändert.
- Adressen werden wie die Kundenadressen (C3a3) nach den Grundeinstellungen des Shops geprüft: Pflichtfelder, Längen, Anrede, Land und Bundesland. Das Ext-JS-Modul übernahm die Felder ohne diese Prüfung. Die Lieferadresse hat wie dort keine USt-IdNr.
- Eine Adresse wird immer vollständig gesendet; nicht gesendete Textfelder werden geleert. Fehlt einer Bestellung eine Adresse (etwa aus einem Import), legt die Admin-API sie nicht an (`422`, `code: missing`).
- Die Auswahl für die Adressformulare liefert `GET /v1/orders/form-options` (Recht `order` `read`); Anreden, Länder und Adresseinstellungen kommen aus demselben Baustein wie beim Kundenformular.
- Noch im klassischen Modul: Bankdaten der Zahlungsart (im Ext-JS-Modul nur angezeigt), Positionen und Dokumente.

C3b5 (Positionen) im Vergleich mit dem Ext-JS-Modul:
- Auf der Bestellseite: Position hinzufügen (mit Artikelsuche nach Nummer, Name oder Hersteller), ändern (Dialog statt Zeilenbearbeitung) und löschen, auch mehrere auf einmal. Die Positionstabelle unter der Bestellliste bleibt eine Anzeige.
- Speichern über das Doctrine-Modell der Position wie dort: Der Lagerbestand wird über die Ereignisse der Positionen angepasst, die Beträge der Bestellung werden über den `CalculationService` des Kerns neu berechnet. Die Antwort liefert die Positionen, die neuen Beträge und `changed`; die Bestellseite übernimmt sie, ohne ungesicherte Eingaben zu verwerfen.
- Steuersatz aus der Steuerregel des Shops für die Lieferadresse, EAN, Einheit und Verpackungseinheit aus dem Artikel mit der Nummer, übersetzt in die Sprache der Bestellung, wie dort. Eine Nummer ohne Artikel ergibt eine freie Position.
- Preis: Die Artikelsuche liefert den Preis der Kundengruppe für die eingetragene Menge (auch Staffelpreise), das Formular übernimmt ihn. Gespeichert wird der Preis wie gesendet. Das Ext-JS-Modul ersetzte beim Hinzufügen und bei geänderter Menge einen eingegebenen Preis durch den Staffelpreis, wenn der Artikel Staffelpreise hat.
- Die Admin-API nimmt nur Nummer, Bezeichnung, Menge, Preis, Steuer, Positionsstatus und die Freitextfelder von `s_order_details_attributes` an und prüft sie; das Ext-JS-Modul übernahm alle gesendeten Felder über `fromArray`. Positionen werden immer über ihre Bestellung angesprochen; eine Position einer anderen Bestellung ergibt `404` bzw. beim Löschen `422`, und dann wird nichts gelöscht.
- Schutz gegen gleichzeitiges Bearbeiten über `changed` wie beim Speichern der Bestellung, auch beim Löschen.
- Rechte wie dort: `order` `read` für Positionen und Auswahl, `order` `update` für Artikelsuche, Hinzufügen, Ändern und Löschen.
- Dokumente: seit C3b6 auf der Bestellseite (siehe unten).

C3b6 (Dokumente) im Vergleich mit dem Ext-JS-Modul:
- Bestellseite, Karte „Dokumente“: Liste mit öffnen, herunterladen, per Mail senden (Mail-Dialog aus C3b3 mit dem Dokument als Anhang und der Vorlage `document_<key>` der Dokumentart, falls vorhanden) und löschen; Formular zum Erzeugen mit den Optionen des Reiters „Dokumente“: Dokumentart, Rechnungsnummer, Datum, Lieferdatum, Gutschein, netto, Kommentar; Vorschau in einem neuen Tab. Die Dokumenttabelle unter der Bestellliste öffnet Dokumente.
- Erzeugen und Vorschau über `Shopware_Components_Document::initDocument` mit derselben Konfiguration wie `createDocument` im Ext-JS-Controller (Versandkosten nicht auf dem Lieferschein, `forceTaxCheck` aus); die Ereignisse `Shopware_Models_Order_Document_Filter_Config`, `Shopware_Components_Document_Render_FilterHtml` und `…_FilterMpdfConfig` laufen wie bisher. Damit die Vorschau als Antwort zurückkommt, ist `render()` des Kerns in `renderHtml()` und `renderPdf()` aufgeteilt; die Komponente gab das PDF der Vorschau selbst aus und beendete den Prozess.
- Buchungsbelege (alle Dokumentarten außer dem Lieferschein, `key` ungleich `delivery_note`, wie beim Löschen von Bestellungen, C3b1) bleiben unverändert erhalten (GoBD, Entscheidung vom 18.12.2026):
  - Löschen nur für Lieferscheine (`409`, `code: accounting_document`). Das Ext-JS-Modul löschte jede Dokumentart mit dem Recht `deleteDocument`, ohne Prüfung der Bestellung.
  - Kein erneutes Erzeugen über einen vorhandenen Beleg derselben Art (`409`, `code: accounting_document_exists`). Der Kern überschreibt dabei Datum, Betrag und PDF unter derselben Nummer; das Ext-JS-Modul fragte nur nach. Lieferscheine werden nach Rückfrage neu erzeugt (`overwrite`, sonst `409`, `code: document_exists`). Offen: mehrere Gutschriften je Bestellung (der Kern kann das mit `_allowMultipleDocuments`; zu entscheiden).
- Stornorechnung: wie im Kern mit der Nummer der stornierten Rechnung als eigener Nummer; ohne Angabe die neueste Rechnung der Bestellung, ohne Rechnung `422`. Das Ext-JS-Modul speicherte ohne Angabe die Nummer 0.
- Dokumentkommentar als reiner Text (HTML maskiert, Zeilenumbrüche als `<br>`); das Ext-JS-Modul gab ihn als HTML in die Vorlage.
- Vorschau ohne Gutschein wie dort (der Kern ordnet beim Ausgeben einen Gutscheincode zu). PDF-Antworten haben statt der allgemeinen Content-Security-Policy nur `frame-ancestors 'none'`, weil die PDF-Anzeige der Browser mit `default-src 'none'` nicht zuverlässig arbeitet (im Dev-Shop zu prüfen).
- Dokumente werden immer über ihre Bestellung angesprochen (`/v1/orders/{id}/documents/{documentId}`); ein Dokument einer anderen Bestellung ergibt `404`. Das Ext-JS-Modul öffnete Dateien über den Hash und löschte über die ID ohne Bezug zur Bestellung.
- Rechte wie dort: `order` `read` (Auswahl, öffnen), `update` (erzeugen, Vorschau), `deleteDocument` (löschen). Rechte in camelCase sind dafür jetzt in `AdminRoute` erlaubt.

C3b7 (Stapelverarbeitung, abgebrochene Bestellungen) im Vergleich mit dem Ext-JS-Modul:
- Bestellliste: Auswahlkästchen und „Stapelverarbeitung (n)“ öffnen den Dialog wie das Stapelfenster dort: Bestell- und Zahlungsstatus, Dokumentart (Lieferscheine optional neu erzeugen), Mail vorbereiten oder sofort senden, Dokument anhängen, am Ende ein PDF aller Dokumente. Eine Anfrage je Bestellung (`POST /v1/orders/batch`), mit Fortschrittsbalken, Anhalten und Ergebnis je Bestellung; vorbereitete, nicht gesendete Mails öffnen sich einzeln im Mail-Dialog aus C3b3.
- Je Bestellung in dieser Reihenfolge: Status (über Doctrine mit Statusverlauf), Dokument mit den Standardwerten (Datum heute), Mail-Entwurf (Vorlage des neuen Status, sonst `document_<key>`, sonst `sORDERDOCUMENTS`). Gesendet wird mit `POST /v1/orders/{id}/mail`, also mit denselben Prüfungen und Ereignissen wie für eine einzelne Bestellung. Ein Fehler einer Bestellung hält die anderen nicht auf.
- Buchungsbelege werden auch im Stapel nicht neu erzeugt (GoBD, wie C3b6); das Ergebnis nennt sie als „vorhanden“. Das Ext-JS-Modul überschrieb im Modus „alle neu erzeugen“ auch Rechnungen. Lieferscheine nur mit „neu erzeugen“.
- Stornorechnung im Stapel mit der Nummer der neuesten Rechnung jeder Bestellung; ohne Rechnung Fehler für diese Bestellung. Das Ext-JS-Modul fragte eine Nummer für alle Bestellungen ab.
- Zusammengefasstes PDF über `GET /v1/orders/documents/merged` (FPDI wie `mergeDocuments`), nur für Bestellungen der Liste.
- Abgebrochene Bestellungen (Status −1): neue Seite „Abgebrochene Bestellungen (Vorschau)“ mit Liste (Recht `canceledorder` `read`) und „In Bestellung umwandeln“, wie `convertOrder` des Moduls „Abbruch-Analyse“, mit Rückfrage zum Lagerbestand. Abweichungen: nur Bestellungen, die noch abgebrochen sind (das Ext-JS-Modul vergab jeder Bestellung eine neue Nummer); Bestellnummer atomar über den `NumberRangeIncrementer` (dort gelesen und getrennt geschrieben); Adressen nur, wenn die Bestellung keine hat (dort erneut angelegt); Recht `order` `update` zusätzlich zu `canceledorder` `read`.
- Noch im klassischen Modul „Abbruch-Analyse“: Auswertungen (Statistik, Warenkörbe, Ausstiegsseiten), Gutschein und Rückfrage per Mail an den Kunden, Löschen abgebrochener Bestellungen.
- Rechte: `order` `update` für den Stapel (wie `batchProcess`), `order` `read` für das zusammengefasste PDF.

Teilschritte von C3c (Artikel), festgelegt am 19.12.2026 nach der Funktionsliste der Ext-JS-Module „Artikel > Übersicht“ (`themes/Backend/ExtJs/backend/article_list/`, Controller `ArticleList`, Ressource `multi_edit.product` in `engine/Shopware/Components/MultiEdit/`) und „Artikel > Anlegen“ bzw. Artikeldetail (`themes/Backend/ExtJs/backend/article/`, Controller `Article`). Rechte wie dort: Übersicht `articlelist` (`read`, `createFilters`, `editFilters`, `deleteFilters`, `editSingleArticle`, `doMultiEdit`, `doBackup`), Artikel `article` (`read`, `save`, `delete`); Bilder brauchen wie dort zusätzlich `mediamanager` / `upload`.

| Schritt | Inhalt | Im Vergleich mit dem Ext-JS-Modul (Plan, wird mit dem Schritt festgeschrieben) |
|---|---|---|
| C3c1 | Artikelübersicht: Liste der Varianten mit den Standardspalten, Info-Spalte, wählbaren weiteren Spalten, Filtern, Suche, Sortierung und Seitengröße; „Varianten anzeigen“; Löschen einzeln und mehrerer Zeilen; Bearbeiten öffnet den Artikel im klassischen Modul | feste Filter statt Abfragesprache und gespeicherter Filter; Kategorie per Suche statt Baum; Löschen auf dem Server mit Recht geprüft (siehe unten) |
| C3c2 | Detail, Stammdaten: Name, Hersteller, Steuer, aktiv, hervorheben, Beschreibungen (HTML-Editor), Keywords, Lieferzeit, Erscheinungsdatum, verfügbar von/bis, Benachrichtigung, Vorlage; Hauptvariante (Nummer mit Prüfung auf Eindeutigkeit, Lager, Mindestbestand, Abverkauf, Maße, Gewicht, EAN, Herstellernummer, Einkaufspreis, Grundpreis und Einheit, Mindest- und Höchstabnahme, Staffelung, versandkostenfrei); Freitextfelder von `s_articles_attributes` über `AttributeForm`; Artikel anlegen und duplizieren; Schutz gegen gleichzeitiges Bearbeiten | Speichern über die Artikel-Ressource der REST-API statt `saveAction` mit `fromArray`; Prüfung auf dem Server; `changetime` als Schutz (Ext JS: keiner, zu verifizieren); die Ereignisse des Ext-JS-Controllers werden geprüft und, wo Plugins sie nutzen, ausgelöst |
| C3c3 | Preise je Kundengruppe und Staffel (von/bis), Streichpreis (Pseudopreis), Rabatt in Prozent, Preisgruppe; dazu Preisverlauf und niedrigster Preis der letzten 30 Tage je Kundengruppe (R7, nur lesen) | Staffeln auf dem Server lückenlos geprüft (Vorschlag); Speichern über die Ressource, damit `PriceHistorySubscriber` den Verlauf schreibt; der Preisverlauf ist neu |
| C3c4 | Kategorien: zuordnen (Baum mit Suche), SEO-Kategorie je Shop | wie dort über die Ressource; die Zuordnungstabelle `s_articles_categories_ro` wird vom Kern gepflegt |
| C3c5 | Bilder: hochladen (Medienverwaltung, Album „Artikel“), Reihenfolge, Hauptbild, Beschreibung als Alternativtext (R5), Zuordnung zu Varianten über Regeln | Hinweis bei fehlendem Alternativtext für die Barrierefreiheit der Storefront (Vorschlag); Upload mit den Prüfungen der Medienverwaltung |
| C3c6 | Varianten: Konfigurator (Gruppen, Optionen, Art Standard/Auswahl/Bild, gespeicherte Konfiguratoren), Varianten erzeugen in Schritten mit Fortschritt, Variantenliste bearbeiten, Hauptvariante festlegen, Abhängigkeiten, Aufpreise, Nummern neu erzeugen, Stammdaten auf Varianten übernehmen, einzelne und alle Varianten löschen | Erzeugen in Schritten wie die Indexierung der Customer Streams; Löschen über die Varianten-Ressource |
| C3c7 | Eigenschaften: Eigenschaftengruppe, Werte zuordnen und neu anlegen | wie dort |
| C3c8 | Cross-Selling (Zubehör, ähnliche Artikel, Product Streams), Links und Downloads | Downloads über die Medienverwaltung; Links nur `http(s)` (Vorschlag) |
| C3c9 | Rechtliche Angaben am Artikel: Herstellerangaben und Sicherheitshinweise (R4, GPSR-Attribute von Artikel und Hersteller) mit Hinweis auf fehlende Pflichtangaben im Formular, Haltbarkeitsgarantie und Label (R2) | neu gegenüber dem Ext-JS-Modul, das die Attribute nur als Freitextfelder zeigt; Prüfung wie `GET /v1/legal/gpsr/…`, nur Hinweis, kein Speicherverbot |
| C3c10 | Übersetzungen je Sprachshop (Name, Beschreibungen, Keywords, Meta-Angaben, Variantentexte, übersetzbare Freitextfelder), SEO und Meta-Angaben, Vorschau im Shop | Vorschau über einen kurzlebigen Link wie C3a8 statt über die Backend-Sitzung (zu entscheiden) |
| C3c11 | ESD (Dateien, Seriennummern) und Statistik (Verkäufe und Umsatz je Monat) | Diagramm mit Tabellenansicht wie C3a4 |
| C3c12 | Übersicht für Fortgeschrittene: Zeilenbearbeitung (`editSingleArticle`), Massenbearbeitung mit Sicherungen (`doMultiEdit`, `doBackup`), gespeicherte Filter (`createFilters`, `editFilters`, `deleteFilters`) | Verarbeitung und Wiederherstellen in Schritten oder über die Warteschlange des Kerns (offene Frage); Abfragesprache nur nach Entscheidung |

C3c1 (Artikelübersicht) im Vergleich mit dem Ext-JS-Modul:
- Zeilen: Wie dort ist jede Zeile eine Variante (`s_articles_details`); ohne „Varianten anzeigen“ nur Hauptvarianten (Filter `ISMAIN` des Kategoriebaums, in der Admin-API `filter[mainVariant]=true`). Spalten wie die Standardspalten dort (Artikelnummer, Name mit Variantentext, Hersteller, aktiv, Variante aktiv, Preis, Steuer, Lagerbestand) und die Info-Spalte (ohne Bild, Konfigurator, ohne Kategorie). Statt aller Felder von Artikel, Variante und Freitextfeldern lassen sich neun weitere Spalten wählen (ID, Pseudopreis, Mindestbestand, EAN, Herstellernummer, Abverkauf, hervorheben, angelegt, Erscheinungsdatum); die Auswahl bleibt im Browser gespeichert wie dort. Freitextfelder als Spalten folgen mit C3c12.
- Preis: Brutto der Kundengruppe „EK“ ab Menge 1, gerundet auf zwei Stellen, wie `DqlHelper::getProductsForListing`.
- Variantentext: Hat eine Variante keinen eigenen Text, zeigt die Liste wie dort die Namen ihrer Optionen in der Reihenfolge der Gruppen. Anders als dort auch, wenn nur Hauptvarianten angezeigt werden, und ohne Übersetzung des Standardshops (dort über den `AdditionalTextService` mit dessen Kontext).
- Suche: Artikelname, Artikelnummer und Hersteller wie die Schnellsuche dort; nicht über die Elasticsearch-Suche des Backends.
- Filter: Die Abfragesprache (`ARTICLE.ACTIVE ISTRUE …`) und die gespeicherten Filter (`s_multi_edit_filter`) gibt es noch nicht. Stattdessen feste Filter nach dem Listen-Schema: Hersteller, Kategorie mit Unterkategorien (über `s_articles_categories_ro`; dort über den Kategoriepfad), Steuer, Kundengruppe mit eigenen Preisen, Lagerbestand höchstens, EAN, Herstellernummer, angelegt von/bis und Ja/Nein-Filter für aktiv, Variante aktiv, Abverkauf, hervorheben, Konfigurator, mit Bild, mit Kategorie, mit Staffelpreisen. Damit lassen sich die mitgelieferten Filter nachbilden, außer denen auf Bewertungen, Eigenschaften und Konfiguratoroptionen und dem regulären Ausdruck. Abverkauf wird an der Variante geprüft (`s_articles_details.laststock`, wie der Shop rechnet); der mitgelieferte Filter „Abverkauf“ prüfte das Feld am Artikel.
- Kategorie: Suche nach dem Namen (Admin-API `GET /v1/articles/category-options`) statt des Baums; die Treffer zeigen die übergeordneten Kategorien.
- Bearbeiten: Das Stiftsymbol öffnet den Artikel im klassischen Artikelmodul (Kompatibilitätsmodus mit `nuevo5Record`, Menüeintrag „Anlegen“ mit `articleId`, dafür ist `Article/Detail` jetzt in `EmbeddedModuleResolver::RECORD_PARAMETERS`). Der Link erscheint für jede Rolle mit `article` / `read` (entschieden am 19.12.2026): `GET /v1/articles/filter-options` liefert dann `editModuleId`, und `EmbeddedModuleResolver::resolve()` lässt den Eintrag „Anlegen“ mit `nuevo5Record` schon mit dem Leserecht zu. Ändern prüft weiter das Artikelmodul selbst (`article` / `save`). Der Menüeintrag „Anlegen“ selbst bleibt wie im Ext-JS-Menü an `article` / `create` gebunden (das Recht kennt die Ressource nicht, also nur Administratoren). Rechte der Seite entschieden am 19.12.2026: Liste `articlelist` / `read`, Löschen `article` / `delete` (im Ext-JS-Modul prüfte der Server beim Löschen kein Recht). Zeilenbearbeitung, Massenbearbeitung, Sicherungen und geteilte Ansicht bleiben bis C3c12 im klassischen Modul.
- Löschen: einzeln (`DELETE /v1/articles/{id}`) und markierte Zeilen (`POST /v1/articles/delete`, bis 100) wie dort: Eine Hauptvariante löscht den Artikel mit allen Varianten über die Artikel-Ressource der REST-API, eine andere Variante nur sich selbst (Varianten-Ressource; dort `ModelManager::remove`, gleiche Wirkung). Das Ext-JS-Modul fragte die Zeilen nacheinander ab und prüfte auf dem Server kein Recht; die Admin-API verlangt `article` / `delete`, das Recht, mit dem das Ext-JS-Modul die Schaltflächen zeigte.
- Rechte: Liste, Schema, Filterauswahl und Kategoriesuche `articlelist` / `read` (Modul „Übersicht“ im Ext-JS-Backend; die Liste dort prüfte kein eigenes Recht, der Menüeintrag verlangt `articlelist` / `read`), Löschen `article` / `delete`.

## Seiten von Plugins im neuen Backend

- Plugins können noch keinen Vue-Code in das neue Backend bringen (der Build enthält nur `admin-app/src`). Seiten mitgelieferter Plugins liegen deshalb in `admin-app` und werden in `admin-app/src/modules.ts` dem Menüeintrag des Plugins zugeordnet: Ext-JS-Controller des Eintrags → Name der Vue-Route.
- `GET /v1/menu` liefert den Eintrag eines Plugins nur, solange das Plugin installiert und aktiv ist und die Rolle ihn sehen darf. Der Menüpunkt der Vue-Seite erscheint und verschwindet damit wie der Ext-JS-Eintrag; eine eigene Abfrage der Plugin-Liste oder ein eigener Menüeintrag ist nicht nötig. Ohne Zuordnung öffnet der Eintrag wie bisher das Ext-JS-Modul im Kompatibilitätsmodus (C1c).
- Die Seite spricht nur die Endpunkte des Plugins an (`/v1/plugins/<plugin>/…`, siehe `docs/admin-api/plugins.md`). Wird sie direkt aufgerufen, obwohl das Plugin nicht aktiv ist, antworten diese mit 404 und die Seite sagt das; fehlende Rechte ergeben 403. Die Seite verlinkt das klassische Modul.
- Texte der Seite stehen in einer eigenen Datei unter `admin-app/src/i18n/` und werden in `i18n/index.ts` unter einem eigenen Schlüssel eingebunden.
- Erstes Beispiel: HQ Enterprise Suche (`HQGmbHEnterpriseSearch`), Route `hq-enterprise-search`, Endpunkte in `custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml`. Neuaufbau des Index und Abgleich des Backlogs laufen in Schritten (eine Anfrage je Schritt, Fortschritt in der Seite), wie die Kundenstreams; eine Warteschlange des Kerns gibt es noch nicht.
- Später (offen): Vue-Code aus Plugins laden, ohne das neue Backend neu zu bauen.

Widerrufe (Roadmap R1, § 356a BGB), neu gegenüber dem Ext-JS-Modul:
- Die Bestellseite zeigt die über die Widerrufsfunktion der Storefront eingegangenen Erklärungen der Bestellung in einer eigenen Karte (nur wenn es welche gibt): Eingang mit Sekunden, Name, E-Mail-Adresse, Umfang, Versand der Eingangsbestätigung. Admin-API `GET /v1/orders/{id}/withdrawals`, Recht `order` `read`.
- Im Ext-JS-Modul steht ein Vermerk mit Datum und Uhrzeit im internen Kommentar der Bestellung; `changed` der Bestellung wird dabei gesetzt, damit offene Bearbeitungen den Vermerk nicht unbemerkt überschreiben.

## Sicherheit

- Anmeldung mit Sperre nach Fehlversuchen wie im Ext-JS-Backend. Anders als dort gibt die Admin-API für unbekannten Benutzer, falsches Passwort und gesperrtes Konto dieselbe Antwort, ohne Sperrzeitpunkt.
- Sitzungs-ID wird nach der Anmeldung erneuert.
- Seite des neuen Backends: eigene Content-Security-Policy ohne `unsafe-inline` und `unsafe-eval` für Skripte; Stile nur vom eigenen Ursprung oder mit dem Nonce der jeweiligen Antwort (Vuetify setzt seine Theme-Stile mit diesem Nonce), Inline-Stilattribute erlaubt (`style-src-attr`); Einbetten nur vom eigenen Ursprung (`frame-ancestors 'self'`, für den Kompatibilitätsmodus C1c). Keine externen Quellen, kein CDN, keine Webfonts von Dritten.
- Kein CORS. Die Admin-API antwortet nur auf Anfragen vom eigenen Ursprung, es sei denn, ein Zugangsschlüssel wird verwendet (C1d).
- Antworten mit `Cache-Control: no-store` und `X-Content-Type-Options: nosniff`; das Backend mit einer Content-Security-Policy ohne fremde Quellen.
- Fehlerantworten enthalten keine Stacktraces, Pfade oder SQL.
- Die Admin-API schreibt nichts in Logs, was Passwörter, Tokens oder vollständige Personendaten enthält.

## Entschieden am 17.12.2026

- **Vorrang der Pfade:** `/admin/` und `/admin-api/` haben Vorrang vor SEO-URLs des Shops (etwa einer Kategorie „admin“). Der Umstiegs-Check meldet vorhandene SEO-URLs, die mit diesen Pfaden beginnen, als WARNUNG mit Empfehlung.
- **Eigener Pfad:** Die Pfade von Backend und Admin-API sind in `config.php` einstellbar (z. B. `'admin' => ['path' => 'verwaltung', 'api_path' => 'verwaltung-api']`). Voreinstellung `admin` und `admin-api`. Ein eigener Pfad ist kein Ersatz für sichere Passwörter; er verringert nur automatisierte Anmeldeversuche. Der Umstiegs-Check prüft auch den eingestellten Pfad auf Kollisionen. Die Admin-API meldet die eingestellten Pfade in `GET /v1/me`; die Seite des neuen Backends bekommt sie vom Server eingesetzt (C1b). Das Backend nutzt keine fest eingetragenen Pfade.
