# Neues Backend und Admin-API: Architektur (Schritt C1)

Stand: 21.12.2026. Grundlage: [`ROADMAP.md`](./ROADMAP.md), Phase C, und [`BACKEND-INVENTAR.md`](./BACKEND-INVENTAR.md). Dieses Dokument legt fest, wie das Grundgerüst des neuen Backends (C1) gebaut wird. Es wird mit jedem Teilschritt fortgeschrieben.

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
| Dokumentation der API | Wird mit jedem Endpunkt im selben Pull Request geschrieben, nicht nachträglich. Zwei Teile: (1) maschinenlesbar als OpenAPI 3.1 in `docs/admin-api/openapi/<modul>.yaml`, zusammengeführt mit `php tools/admin-api/openapi.php` zu `docs/admin-api/openapi.yaml`; (2) lesbare Anleitung in `docs/admin-api/` (Einstieg, Anmeldung, Rechte, Fehler, Listen und Filter, Versionen, je Bereich eine Seite mit Beispielen für `curl` und JavaScript). Die CI schlägt fehl, wenn eine registrierte Route in der OpenAPI-Datei fehlt, dort eine Route steht, die es nicht gibt, oder die zusammengeführte Datei veraltet ist. Eine HTML-Ansicht der Referenz wird lokal aus der OpenAPI-Datei erzeugt, ohne CDN, und kann später auf der Website veröffentlicht werden. | Dokumentation, die mit dem Code entsteht und nicht veraltet. |
| Versionen | `v1` bleibt rückwärtskompatibel. Brüche nur in einer neuen Version, alte Version mindestens eine Major-Version parallel. | Planbarkeit für Anbindungen. |
| Quelltext des Backends | `admin-app/` im Repository-Wurzelverzeichnis (Vue 3, Vite, Vuetify, Pinia, Vue Router, vue-i18n; alle MIT; Symbole aus `@mdi/js`, Apache-2.0). TypeScript. Node.js 24 LTS, festgelegt in `admin-app/.nvmrc` und `engines`. Nicht `admin/`, weil das Wurzelverzeichnis der Installation zugleich Webroot ist: Ein Verzeichnis `admin/` würde den Pfad `/admin/` verdecken. `admin-app` ist als Pfad reserviert, die `.htaccess` sperrt den Zugriff auf den Quelltext. | Getrennt von den Themes; feste Toolchain. |
| Gebaute Dateien | Werden nicht eingecheckt. Die CI baut sie bei jedem Lauf; das Release-Paket enthält sie unter `web/admin/`. Für Entwicklungs- und Testshops: `make admin-build`. Der Build prüft die Lizenzen aller gebündelten npm-Pakete gegen `.github/license-policy.json` und legt ihre Lizenztexte als `web/admin/THIRD-PARTY-LICENSES.txt` bei. Ohne Build antwortet `/admin/` mit 503 und einem Hinweis. `npm run build` schreibt außerdem die minimierten Kopien der Theme-Skripte (`themes/Frontend/Responsive/javascript.min.json`, `admin-app/build/theme-javascript.ts`); ohne sie komprimiert der Theme-Compiler selbst. | Keine Build-Artefakte im Repo; Server ohne Node.js. |
| Oberfläche | Menü aus `s_core_menu`, gefiltert nach Rechten; Einträge ohne Vue-Modul öffnen das Ext-JS-Modul (Kompatibilitätsmodus). Sprachen Deutsch und Englisch. Barrierefreiheit: Das Backend ist gesetzlich nicht vorgeschrieben, kann aber arbeitsrechtlich relevant werden. Ziel ist WCAG 2.1 AA, im ersten Release nicht verpflichtend. | Vollständig nutzbares Backend ab dem ersten Teilschritt, auch bevor die Module migriert sind. |

## Teilschritte von C1

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C1a | Stand: umgesetzt am 17.12.2026 (PR #84), Prüfung auf den Testshops offen. Admin-API-Kern: Routing, Anmeldung mit Backend-Sitzung, CSRF, Rechteprüfung, Fehlerformat, Endpunkte `auth/login`, `auth/logout`, `me` (Benutzer, Rolle, Rechte, Sprache), `menu`; OpenAPI-Datei und lesbare API-Doku in `docs/admin-api/` mit Abgleich in der CI; Plugin-Routen per DI-Tag mit Anleitung für Plugin-Hersteller | API-Doku vollständig (CI-Abgleich); Funktionstests: Anmeldung, Sperre nach Fehlversuchen, abgelehnte Anfragen ohne Sitzung, ohne CSRF-Token und ohne Recht; Ext-JS-Backend nach Anmeldung über die API ohne zweite Anmeldung nutzbar |
| C1b | Stand: umgesetzt, begonnen am 17.12.2026. Vue-Grundgerüst unter `/admin/`: Seite vom Server mit eingesetzten Pfaden und CSP-Nonce (`Nuevo5\AdminApi\Http\AdminPageHandler`), Anmeldung, Hülle mit Menü und Suche-Platzhalter, Sprache, Abmelden, Build in der CI, Einbindung ins Release-Paket (folgt mit dem Release-Ablauf, den es noch nicht gibt) | Build in der CI grün; Anmeldung und Menü auf dev, dev84, dev85 von Hand geprüft |
| C1c | Stand: umgesetzt, begonnen am 17.12.2026. Kompatibilitätsmodus: Ext-JS-Module im neuen Backend eingebettet, wenn kein Vue-Modul vorhanden ist (Kern-Module und Plugin-Module). Umsetzung siehe Abschnitt „Kompatibilitätsmodus“ | Plugin-Modul und Kern-Modul im eingebetteten Bereich nutzbar, von Hand auf den Testshops |
| C1d | Stand: umgesetzt, begonnen am 17.12.2026, Umsetzung siehe Abschnitt „Zugangsschlüssel“. Zugangsschlüssel für Anbindungen (Bearer), Verwaltung im neuen Backend und über die API | Funktionstests: Ablauf, Widerruf, Rechte der Rolle |

Danach C2 (generische Listen, Formulare, Plugin-Konfiguration, Freitextfelder; siehe Abschnitt „Generische Bausteine“) und die Modulwellen C3. Das Plugin-Migrationstool bekommt seine Oberfläche (M1c) als erstes Vue-Modul, sobald C2 steht.

## Kompatibilitätsmodus (C1c)

- Menüeinträge, die ein Ext-JS-Modul öffnen (Controller und Aktion oder eigener JavaScript-Code eines Plugins), führen im neuen Backend auf `/admin/legacy/<id>`. Die Seite zeigt das klassische Backend in einem Frame: `/backend/?nuevo5Embed=<id>`. Mit `?record=<id>` (Frame: `&nuevo5Record=<id>`) öffnet das Bestellmodul eine einzelne Bestellung, wie aus dem Kundenmodul des Ext-JS-Backends (seit C3a4; nur Module aus einer festen Liste, nur ganze Zahlen).
- Der Index-Controller des Ext-JS-Backends prüft den Menüeintrag serverseitig (`Nuevo5\AdminApi\Legacy\EmbeddedModuleResolver`): Eintrag und Plugin aktiv, Leserecht der Rolle, bei „Detail“ das Recht „create“, dieselben Regeln wie `GET /v1/menu`. Controller- und Aktionsnamen müssen aus Buchstaben, Ziffern und Unterstrich bestehen. Nur dann bekommt die Seite den Aufruf des Moduls; der JavaScript-Code eines Plugin-Eintrags läuft wie im Ext-JS-Menü (`menu.tpl`).
- Eingebettet blendet das Ext-JS-Backend sein Hauptmenü und die Widgets aus und startet keine Assistenten; die Taskleiste bleibt für die Fenster des Moduls. Unbekannte oder nicht erlaubte Einträge zeigen einen Hinweis.
- Jeder Menüeintrag lädt das klassische Backend im Frame neu. Schneller wird es erst, wenn Module in Vue vorliegen (C3).
- Das Ext-JS-Backend darf nur noch vom eigenen Ursprung eingebettet werden (`X-Frame-Options: SAMEORIGIN`, `frame-ancestors 'self'`); vorher setzte es keinen solchen Kopf.
- Verbindung zwischen Rahmen und eingebettetem Modul (seit 21.12.2026, `window.postMessage`, nur gleicher Ursprung): Das Ext-JS-Backend (`backend/index/controller/main.js`, `startEmbedBridge`) meldet „bereit“, ungespeicherte Änderungen (sichtbares Formular mit geänderten Feldern, Prüfung alle 1,5 Sekunden), jede Hinweismeldung (Growl) und das Ende der Sitzung (Antwort 401 auf eine Anfrage). Das neue Backend (`admin-app/src/legacyBridge.ts`, `LegacyModuleView.vue`) nimmt nur Nachrichten aus dem eigenen Frame und vom eigenen Ursprung an, prüft ihre Form und zeigt Hinweise als reinen Text. Bei ungespeicherten Änderungen erscheint ein Hinweis in der Kopfzeile; vor dem Wechsel zu einer anderen Seite oder dem Schließen des Tabs fragt der Browser nach. Endet die Sitzung, führt das neue Backend zur Anmeldung und danach zurück zum Modul. In die Gegenrichtung (Befehle an das Ext-JS-Modul) gibt es bewusst keine Nachrichten. Zu verifizieren auf den Testshops: ob das Ext-JS-Backend beim Ablauf der Sitzung tatsächlich mit 401 antwortet.
- Ablösung eines Moduls aus dem Kompatibilitätsmodus (entschieden am 21.12.2026): Ein Menüeintrag führt erst dann auf die Vue-Seite statt auf das Ext-JS-Modul, wenn (1) alle Funktionen der Funktionsliste des Moduls (z. B. C3a/C3b) in Vue vorhanden oder ausdrücklich gestrichen sind, (2) die Admin-API dieselben Rechte prüft wie das Ext-JS-Modul, (3) Erweiterungspunkte für Plugins dokumentiert sind (oder der Verweis in den Kompatibilitätsmodus für Plugin-Erweiterungen bleibt) und (4) der Ablauf auf den Testshops geprüft ist. Bis dahin bleibt der Ext-JS-Eintrag erreichbar („Im klassischen Modul öffnen“).

## Zugangsschlüssel (C1d)

- Tabelle `s_nuevo5_admin_api_token` (Migration 3018): Name, Anfang des Schlüssels zur Wiedererkennung, SHA-256-Hash, Rolle, angelegt von und am, Ablauf, Widerruf, letzte Nutzung. Der Schlüssel selbst (`nv5at_` + 32 Zufallsbytes, base64url) wird nur einmal angezeigt und nirgends gespeichert oder geloggt. SHA-256 ohne Salt reicht, weil der Schlüssel zufällig und lang ist; ein Passwort-Hash würde jede Anfrage bremsen.
- Anmeldung mit `Authorization: Bearer …` (`Nuevo5\AdminApi\Http\AdminApiHandler`): ohne Sitzung, Cookie und CSRF-Token; die Rechte kommen aus der Rolle des Schlüssels. Abgelaufen, widerrufen, unbekannt oder Rolle deaktiviert: `401` mit `WWW-Authenticate: Bearer error="invalid_token"`.
- Verwaltung mit den Rechten der Benutzerverwaltung (`usermanager` read/create/delete), nur mit Sitzung: Ein Schlüssel kann keine Schlüssel anlegen oder widerrufen und sich so nicht selbst verlängern. Ablaufdatum optional, höchstens 731 Tage; das neue Backend schlägt ein Jahr vor und warnt bei Rollen mit allen Rechten.
- Endpunkte `GET`/`POST /v1/integration-tokens`, `DELETE /v1/integration-tokens/{id}`, dazu `GET /v1/roles` (Modul `users-roles`) für die Auswahl der Rolle; Seite „Zugangsschlüssel“ im neuen Backend.
- Offen: Begrenzung fehlgeschlagener Anmeldeversuche mit Schlüsseln (Rate Limiting) folgt mit den Begrenzungen für öffentliche Endpunkte; erraten lässt sich ein Schlüssel mit 256 Bit Zufall nicht.

## Generische Bausteine (C2)

Stand: entschieden am 17.12.2026. Ziel: Listen, Formulare, Plugin-Konfiguration und Freitextfelder entstehen im neuen Backend aus Beschreibungen, die die Admin-API liefert. Die Module in C3 und Plugins mit `config.xml` brauchen dafür keinen eigenen Oberflächen-Code.

### Feldbeschreibung

- Ein Format für alle Formulare, als JSON von der Admin-API: `name`, `type`, `label`, `help`, `required`, `default`, `options` (bei Auswahlfeldern), `readOnly`, `scope` (für alle Shops oder je Shop), `translatable`.
- Feldtypen des neuen Backends: `text`, `textarea`, `password`, `integer`, `float`, `boolean`, `date`, `datetime`, `time`, `color`, `select` (einfach oder mehrfach), `html`, `media`, `entity` (Auswahl eines Datensatzes, z. B. Artikel oder Kategorie).
- Quellen:
  - Plugin-Konfiguration: Elemente aus `config.xml` (Typen laut `engine/Shopware/Components/Plugin/schema/config.xsd`: `text`, `password`, `textarea`, `boolean`, `color`, `date`, `datetime`, `time`, `interval`, `html`, `mediaselection`, `number`, `select`, `selecttree`, `combo`, `combotree`, `button`), gespeichert in `s_core_config_forms`, `s_core_config_elements` und `s_core_config_values`.
  - Freitextfelder: `s_attribute_configuration` (Spaltentypen laut `TypeMappingInterface`: `string`, `text`, `html`, `integer`, `float`, `boolean`, `date`, `datetime`, `combobox`, `single_selection`, `multi_selection`), nur Felder mit `display_in_backend`.
- Nicht automatisch darstellbar sind Elemente, die Ext-JS-Code brauchen: unbekannte Auswahllisten mit `store type="extjs"`, `button`, `selecttree` und `combotree` sowie eigene Ext-JS-Angaben in den Optionen eines Elements. Das neue Backend führt keinen Ext-JS- oder sonstigen Code aus der Konfiguration aus. Enthält ein Formular solche Elemente, zeigt es die darstellbaren Felder und einen Hinweis mit Link in den Kompatibilitätsmodus (C1c). Datum, Uhrzeit, Datum mit Uhrzeit und Intervall rechnet das Ext-JS-Formular beim Laden und Speichern selbst um (`Shopware.form.PluginPanel`, JSON-Kodierung von Ext JS in Ortszeit ohne Zeitzone, Uhrzeit auf den 1.1.2008). Seit 17.12.2026 bearbeitet das neue Backend diese Typen und speichert sie im selben Format (`Nuevo5\AdminApi\Form\ConfigValueFormat`). Seit 21.12.2026 liefert die Admin-API die Medienauswahl als `media` und die bekannten Ext-JS-Auswahllisten für Datensätze als `entity`. HTML-Felder bearbeitet das neue Backend mit dem HTML-Editor (C2e, siehe unten).

- Datensätze und Medien (seit 21.12.2026): `media` und `entity` nennen, was gespeichert wird (ID, Pfad oder Nummer); suchen und Namen auflösen über `GET /v1/media` und `GET /v1/entities/{type}`. Gruppen (`group`, `groups`) und abhängige Felder (`visibleWhen`, `requiredWhen`) wertet der Server mit denselben Regeln aus wie die Oberfläche. Einzelheiten und Erweiterung durch Module und Plugins: [Datensatzsuche, Übersetzungen, Verwendung und gemeinsame Dienste](./backend/shared-records.md). Die Vue-Bausteine dazu beschreibt `docs/backend/admin-app-components.md` (kommt mit den Bausteinen).

### Prüfung und Speichern

- Der Server prüft jede Eingabe gegen die Feldbeschreibung (Typ, Pflichtfeld, erlaubte Optionen, Länge). Fehler kommen als `application/problem+json` mit einer Liste je Feld (`errors: [{field, code, message}]`); das Formular zeigt sie am Feld an.
- Passwortfelder: Die Admin-API gibt gespeicherte Werte nie zurück, nur ob ein Wert gesetzt ist. Gespeichert wird nur, was neu eingegeben wurde.
- HTML-Felder werden wie bisher gespeichert, also ungefiltert wie mit TinyMCE im Ext-JS-Backend (Entscheidung der Projektleitung vom 17.12.2026). Das neue Backend setzt HTML aus Daten nie ungeprüft in die Seite ein (kein `v-html` mit Daten).
- HTML-Editor (C2e, seit 17.12.2026): Tiptap 3 (MIT, mit ProseMirror, ebenfalls MIT), lokal gebündelt und nur bei HTML-Feldern nachgeladen (`admin-app/src/components/HtmlEditor.vue`). Der visuelle Editor kennt nur Absätze, Überschriften, Fett, Kursiv, Unterstrichen, Durchgestrichen, Listen, Zitate, Code, Trennlinien, Zeilenumbrüche und Links (`admin-app/src/html.ts`, `EDITOR_MARKUP`); er erzeugt also keine Skripte, Styles oder Event-Attribute. Links nur zu `http(s)`, `mailto:`, `tel:` und relativen Pfaden. Daneben gibt es den Quelltext. Enthält ein Wert anderes Markup, öffnet das Feld im Quelltext und bleibt dort, weil der visuelle Editor dieses Markup entfernen würde. Das eingefügte CSS von Tiptap ist abgeschaltet (die Content-Security-Policy erlaubt `<style>` nur mit Nonce); die nötigen Regeln stehen in der Komponente.
- Werte je Shop: Felder mit Shop-Bezug bekommen eine Shop-Auswahl über dem Formular, wie im Ext-JS-Backend.

### Listen

- Das Listen-Schema der Admin-API (siehe „Antworten und Fehler“) wird festgelegt als: `limit` (1 bis 500, Standard 25), `page` (ab 1), `sort` (`feld` aufsteigend, `-feld` absteigend, mehrere durch Komma), `filter[feld]=wert` und `filter[feld][op]=wert` mit `eq`, `ne`, `lt`, `lte`, `gt`, `gte`, `contains`, `in`, dazu `q` für die Suche. Antwort: `{"data": [...], "meta": {"total": …, "page": …, "limit": …}}`. Höchstens drei Sortierspalten, bei `in` höchstens 100 Werte, Suche höchstens 100 Zeichen.
- Jeder Listen-Endpunkt erlaubt nur die Felder, die er ausdrücklich zum Sortieren und Filtern freigibt; andere Angaben ergeben `400`. Abfragen laufen nur mit gebundenen Parametern.
- Keyset-Pagination (seit 21.12.2026): `after=<meta.next>` statt `page`. Der Cursor enthält die Sortierwerte und den eindeutigen Schlüssel der letzten Zeile sowie die Sortierung. `ListDefinition::apply()` wählt die Sortierwerte als `nv5_key_<n>` mit aus, `ListDefinition::result()` bildet daraus `meta.next`; die Controller geben dafür die Zeilen der Abfrage mit. NULL gilt wie in MySQL/MariaDB als kleinster Wert. Listen lesen über DBAL-Abfragen mit den nötigen Spalten, nicht über ORM-Entities.
- `slowSort` im Schema kennzeichnet sortierbare Spalten ohne Index (Freitextfelder); Indizes darauf legt der Kern nicht an.
- Jeder Bereich liefert seine Beschreibung unter `GET /v1/<bereich>/schema`: Spalten, Sortierung, Filter und die Feldbeschreibungen für das Formular. Daraus baut das neue Backend Liste, Filterleiste und Formular.

### Rechte

- Jeder Endpunkt nutzt dieselben ACL-Ressourcen und -Rechte wie die entsprechende Funktion des Ext-JS-Backends. Plugin-Konfiguration: `config` / `read` und `update`, wie `Shopware_Controllers_Backend_Config`, über den der Plugin-Manager die Formulare lädt und speichert. Freitextfelder: Die Feldbeschreibungen darf jeder angemeldete Backend-Benutzer lesen, wie bei `AttributeData::listAction` im Ext-JS-Backend (das Recht `attributes` / `read` wurde mit Migration 758 entfernt), weil jedes Modulformular sie zeigt. Die Werte lesen und schreiben die Module mit ihren Datensätzen und deren Rechten (C3).
- Gespeichert wird über den Konfigurations-Writer von Shopware (`Shopware\Components\Plugin\Configuration\WriterInterface`), der die Vererbung zwischen Shops beachtet; danach wird der zwischengespeicherte Konfigurationsstand des Plugins verworfen. Die Ereignisse des Ext-JS-Controllers (`Shopware_Controllers_Backend_Config_Before_Save_Config_Element`, `…_After_Save_Config_Element`) werden dabei nicht ausgelöst.

### Teilschritte von C2

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C2a | Stand: umgesetzt, begonnen am 17.12.2026. Feldbeschreibung, Prüfung auf dem Server, Formular-Komponente in Vue; Plugin-Konfiguration aus `config.xml` lesen und speichern, je Shop. Ergänzt am 17.12.2026 (entschieden am selben Tag): Datum, Datum mit Uhrzeit, Uhrzeit und Intervall, gespeichert im Format des Ext-JS-Backends | Funktionstests: alle darstellbaren Typen, Pflichtfelder, ungültige Werte, Passwortfelder, fehlende Rechte; Plugin-Konfiguration auf den Testshops von Hand geprüft |
| C2b | Stand: umgesetzt, begonnen am 17.12.2026. Listen-Schema (`Nuevo5\AdminApi\Listing\ListDefinition`), Listen-Komponente in Vue (Sortierung, Filter, Seiten, Suche); erster Einsatz: Liste der installierten Plugins mit Zugang zur Konfiguration | Funktionstests für Sortierung, Filter, Grenzen und abgelehnte Felder |
| C2c | Stand: umgesetzt, begonnen am 17.12.2026. Freitextfelder: Feldbeschreibung aus `s_attribute_configuration`, Formularteil für Freitextfelder zum Einbau in die Module von C3 (`GET /v1/attributes/{table}`; das Formular kann jetzt auch Datum und Datum mit Uhrzeit). Felder mit Datensatzauswahl (`single_selection`, `multi_selection`) folgen mit der Datensatzsuche in C3. Die Verwaltung der Freitextfelder bleibt vorerst im Kompatibilitätsmodus | Funktionstests: Typen, Auswahllisten, nur Felder mit `display_in_backend` |
| C2e | Stand: umgesetzt, begonnen am 17.12.2026. HTML-Editor (Tiptap, MIT) für HTML-Felder mit Umschalter auf den Quelltext; gespeichert wird ungefiltert wie bisher; Werte mit Markup, das der Editor entfernen würde, bleiben im Quelltext (entschieden am 17.12.2026) | Unit-Tests für die Markup- und Linkprüfung; Durchlauf im Browser; Lizenzprüfung im Build |

Danach folgt die Oberfläche des Plugin-Migrationstools (M1c) als erstes Vue-Modul.

## Module der Welle 1 (C3)

Stand: entschieden am 17.12.2026.

- Reihenfolge: Kunden (C3a), Bestellungen (C3b), Artikel (C3c).
- Umfang: Jedes Modul wird vollständig mit allen Funktionen des Ext-JS-Moduls umgesetzt, bevor das nächste beginnt. Grundlage ist eine Funktionsliste je Modul, erstellt aus dem Quelltext des Ext-JS-Moduls (`themes/Backend/ExtJs/backend/<modul>/`) und des Backend-Controllers; sie ist zugleich die Abnahmeliste.
- Speichern über die Ressourcen der REST-API (`Shopware\Components\Api\Resource\Customer`, `Order`, `Article`), damit Doctrine-Ereignisse und Plugin-Hooks wie bisher laufen. Wo das Ext-JS-Modul eigene Ereignisse des Backend-Controllers auslöst, werden sie geprüft und, wo Plugins sie nutzen, ebenfalls ausgelöst.
- Einführung: Seit 31.12.2026 führt das Menü des neuen Backends bei allen Bereichen direkt auf die neuen Seiten, keiner trägt mehr das Kennzeichen „Vorschau“. Das klassische Backend bleibt parallel verfügbar. Plugins, die das Ext-JS-Modul erweitern (eigene Reiter oder Felder), bleiben im klassischen Modul nutzbar.
- Bestellungen: Beim Ändern des Bestell- oder Zahlungsstatus erscheint wie im klassischen Backend ein Dialog mit der Statusmail, deren Text vor dem Versand bearbeitet werden kann.
- Rechte: dieselben ACL-Ressourcen und Rechte wie das Ext-JS-Modul (`customer`, `order`, `article`).
- Personenbezogene Daten: Listen und Antworten der Admin-API enthalten nur die Felder, die das Modul anzeigt; Protokolle der Admin-API enthalten keine Kundendaten.

| Schritt | Inhalt | Abnahme |
|---|---|---|
| C3a | Kunden: Funktionsliste aus dem Ext-JS-Modul, Admin-API, Vue-Modul; Teilschritte siehe unten | Funktionstests je Funktion der Liste; Durchlauf auf den Dev-Shops im Vergleich mit dem klassischen Modul |
| C3b | Bestellungen, mit Statusmail-Dialog | wie C3a |
| C3c | Artikel, mit Varianten; Teilschritte siehe unten (Stand 20.12.2026: C3c1 bis C3c13 umgesetzt) | wie C3a |

## Beschreibungen der Module

Je Modul eine Datei unter [`docs/backend/`](./backend/README.md): Teilschritte, Vergleich mit dem Ext-JS-Modul, Entscheidungen. Dort steht auch, welche Dateien ein neues Modul anlegt.

| Schritt | Modul |
|---|---|
| M1c | [Plugin-Migrationstool](./backend/plugin-migration.md) |
| C3a, ohne C3a6 | [Kunden](./backend/customers.md) |
| C3a6 | [Customer Streams](./backend/customer-streams.md) |
| C3b, Widerrufe (R1) | [Bestellungen](./backend/orders.md) |
| C3c1 bis C3c5, C3c7 bis C3c11 | [Artikel](./backend/articles.md) |
| C3c6 | [Varianten und Konfigurator](./backend/article-variants.md) |
| C3c12, C3c13 | [Filterbaukasten, Massenbearbeitung und Zeilenbearbeitung](./backend/article-mass-edit.md) |
| Import und Export | [Import und Export von Artikeln (CSV, XLSX)](./backend/article-import-export.md) |
| Läufe | [Hintergrundverarbeitung der Läufe](./backend/background-runs.md) |
| DATEV | [DATEV-Export](./backend/datev.md) |

## Neues Modul anlegen

Dateien auf dem Server (Dienste, Routen, OpenAPI, Doku): [`docs/backend/README.md`](./backend/README.md). Für die Oberfläche gilt: Seit 21.12.2026 ist jeder Ordner `admin-app/src/features/<modul>/` mit einer Datei `module.ts` ein Modul. Der Build sammelt die Dateien ein (`import.meta.glob` in `admin-app/src/modules.ts`); Router (`router.ts`), Menü (`navigation.ts`) und Texte (`i18n/index.ts`) lesen nur diese Beschreibungen. Ein neues Modul legt deshalb nur eigene Dateien an und ändert keine gemeinsame Datei.

1. Ordner `admin-app/src/features/<modul>/` anlegen, Name klein und mit Bindestrichen (z. B. `customer-streams`).
2. Typen der Admin-API nach `admin-app/src/api/types/<modul>.ts`; gemeinsame Typen (Menü, Felder, Listen) stehen in `common.ts`.
3. Seiten (`*View.vue`), eigene Komponenten und Hilfsfunktionen in den Ordner. Kopf und Menü kommen vom Rahmen (`layouts/ShellLayout.vue`, Elternroute), die Seite enthält nur ihren Inhalt. Listen und Formulare aus den Bausteinen unter `admin-app/src/components/`.
4. Texte nach `i18n.ts` im Ordner, `export default { de, en }`, unter einem eigenen Schlüssel. Sie werden mit der ersten Seite des Moduls geladen.
5. `module.ts` schreiben. Die Datei gehört zum Start-Bundle: darin nur Typen importieren, Seiten und Texte immer über `import()`.
6. Hilfsfunktionen testen: `admin-app/tests/<modul>.test.ts`. Routen, Menü und Texte prüfen `modules.test.ts` und `moduleTexts.test.ts` für alle Module mit: keine doppelten Routen, Menüanker im klassischen Menü vorhanden, gleiche Schlüssel in Deutsch und Englisch, alle Texte einer Seite geladen. `router.test.ts` prüft, dass der Router sie vor der Seite lädt.

Beispiel (MIT-0: frei kopierbarer eigener Beispielcode; echte Dateien tragen den üblichen Kopf):

```ts
import type { AdminModule } from '../../modules';

export default {
  routes: [
    { path: '/suppliers', name: 'suppliers', component: () => import('./SuppliersView.vue') },
    { path: '/suppliers/:id(\\d+)', name: 'supplier', component: () => import('./SupplierView.vue'), props: true },
    { path: '/suppliers/report', name: 'supplier-report', component: () => import('./SupplierReportView.vue') },
  ],
  classicPages: [
    { controller: 'Supplier', action: 'Index', route: 'suppliers', preview: true },
  ],
  navPages: [
    { route: 'suppliers', area: 'articles', order: 40 },
    { route: 'supplier-report', area: 'reports', order: 50, rights: [['supplier', 'read']] },
  ],
  navTexts: {
    de: { nav: { pages: { suppliers: { label: 'Hersteller', hint: 'Marken mit Logo und Text' }, 'supplier-report': { label: 'Herstellerbericht', hint: 'Umsatz je Marke' } } } },
    en: { nav: { pages: { suppliers: { label: 'Manufacturers', hint: 'Brands with logo and text' }, 'supplier-report': { label: 'Manufacturer report', hint: 'Sales by brand' } } } },
  },
  messages: [() => import('./i18n')],
} satisfies AdminModule;
```

| Feld | Bedeutung |
|---|---|
| `routes` | Seiten: Adresse, eindeutiger Name, Komponente; `props: true` übergibt die Parameter der Adresse, `fluid: true` nutzt die ganze Breite. |
| `classicPages` | Einträge des klassischen Menüs (Controller und Aktion aus `s_core_menu`), die auf die neue Seite führen. |
| `classicPages[].preview` | Vorschau: Die neue Seite steht im Menü, direkt dahinter das klassische Modul mit dem Zusatz „(klassisch)“. Erst wenn die Funktionsliste vollständig ist, `preview` entfernen: Dann bleibt nur die neue Seite. |
| `navPages` | Platz der Seiten im [Hauptmenü](#hauptmenü): `area` (Bereich), in den Einstellungen `group`, `order` (vorhandene Seiten in Zehnerschritten). Jede Seite aus `classicPages` braucht einen Eintrag. Seiten ohne klassischen Eintrag nennen unter `rights` die Rechte ihrer Endpunkte (eines genügt) oder `adminOnly`. `listed: false`: nur unter „Alle Einstellungen“ und in der Suche. |
| `contentTypePage` | Seite für die Menüpunkte der Inhaltstypen, deren Controller vorher nicht feststehen; der technische Name kommt als Parameter `name`. Sie stehen im Bereich ihres klassischen Oberpunkts. Nur ein Modul nennt sie (`content-entries`). |
| `settingsPages` | Seiten für Bereiche der Grundeinstellungen: `form` (Name des Bereichs) und `route`. Anleitung: [`backend/settings.md`](backend/settings.md). |
| `navTexts` | Nur die Texte der `navPages`: `nav.pages.<route>` mit `label`, `hint` (eine kurze Zeile) und, wenn die Seite umgezogen ist, `was` (bisheriger Ort oder Name). Sie gehören zum Start-Bundle und stehen nicht noch einmal in `i18n.ts`. |
| `messages` | Textdateien der Seiten. Auch die anderer Module und gemeinsamer Bausteine, deren Texte die Seiten nutzen (z. B. `../../i18n/filterBuilder`, `../../i18n/backgroundRuns`). |

- Rechte prüft weiterhin nur die Admin-API; das Menü zeigt klassische Einträge nach den Rechten der Rolle.
- Braucht ein Modul einen Vuetify-Baustein, der in `admin-app/src/plugins/vuetify.ts` nicht registriert ist, importiert ihn die Komponente selbst: `import { VSnackbar } from 'vuetify/components';`. Nicht registrierte Bausteine zeigt der Browser als leeres Element an.
- Das Start-Bundle darf höchstens 750 kB groß sein (`.github/scripts/check-admin-bundle.sh`).

### Hauptmenü

Quelle ist weiter `s_core_menu` über `GET /v1/menu`, gefiltert nach den Rechten der Rolle; weder Tabelle noch Endpunkt kennen die neuen Bereiche. `admin-app/src/navigation.ts` ordnet die Einträge ein:

1. Eine Seite des neuen Backends steht dort, wo ihr Modul es in `navPages` angibt.
2. Klassische Module des Kerns ohne neue Seite haben einen festen Platz in `CORE_PLACES` (Texte: `nav.core.<name>`).
3. Klassische Einträge von Plugins folgen dem Eintrag, unter dem sie hängen, in dessen neuen Bereich. In den Einstellungen stehen sie unter „Plugins“.
4. Seiten, die Plugins selbst mitbringen ([`backend/plugin-sdk-ui.md`](backend/plugin-sdk-ui.md)), stehen im Bereich, den das Plugin nennt, nach den Seiten des Kerns.
5. Plugins mit eigenem Hauptpunkt stehen nach den Bereichen des Kerns: eines oder zwei einzeln, ab drei gemeinsam unter „Weitere“. Gezählt werden Plugins, nicht Einträge, und zwar klassische und neue zusammen.
6. Einträge des klassischen Hilfemenüs und „Cache leeren“ stehen in der Kopfzeile.

Bereiche: Heute, Bestellungen, Artikel, Kunden, Inhalte, Marketing, Auswertungen, Einstellungen. Ein Bereich ohne sichtbaren Eintrag fehlt. Rahmen, Kürzel und offene Vorgänge: [`backend/shell.md`](backend/shell.md).

## Seiten von Plugins im neuen Backend

- Plugins können eigene Vue-Seiten mitbringen, die das Backend nach der Anmeldung lädt, ohne neuen Build: [`backend/plugin-sdk-ui.md`](backend/plugin-sdk-ui.md). Die Schnittstelle entsteht gerade (SDK-Version 1.0 in Arbeit).
- Seiten mitgelieferter Plugins liegen bisher in `admin-app` und werden in ihrer `module.ts` (`classicPages`, siehe „Neues Modul anlegen“) dem Menüeintrag des Plugins zugeordnet: Ext-JS-Controller des Eintrags ohne `action` → Name der Vue-Route.
- `GET /v1/menu` liefert den Eintrag eines Plugins nur, solange das Plugin installiert und aktiv ist und die Rolle ihn sehen darf. Der Menüpunkt der Vue-Seite erscheint und verschwindet damit wie der Ext-JS-Eintrag; eine eigene Abfrage der Plugin-Liste oder ein eigener Menüeintrag ist nicht nötig. Ohne Zuordnung öffnet der Eintrag wie bisher das Ext-JS-Modul im Kompatibilitätsmodus (C1c).
- Die Seite spricht nur die Endpunkte des Plugins an (`/v1/plugins/<plugin>/…`, siehe `docs/admin-api/plugins.md`). Wird sie direkt aufgerufen, obwohl das Plugin nicht aktiv ist, antworten diese mit 404 und die Seite sagt das; fehlende Rechte ergeben 403. Die Seite verlinkt das klassische Modul.
- Texte der Seite stehen in `i18n.ts` des Moduls unter einem eigenen Schlüssel.
- Erstes Beispiel: HQ Enterprise Suche (`HQGmbHEnterpriseSearch`), Route `hq-enterprise-search`, Endpunkte in `custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml`. Neuaufbau des Index und Abgleich des Backlogs laufen in Schritten (eine Anfrage je Schritt, Fortschritt in der Seite), wie die Kundenstreams; eine Warteschlange des Kerns gibt es noch nicht.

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

## Entschieden am 21.12.2026

- **Ablösung klassischer Module:** Die vier Kriterien im Abschnitt „Kompatibilitätsmodus (C1c)“ gelten für jedes Modul.
- **Belege und Mails bei Massenvorgängen:** Sie laufen über die vorhandenen [Hintergrundläufe](./backend/background-runs.md) (Cronjob oder Konsolen-Worker, Erweiterungspunkt `BackgroundRunHandler`). Symfony Messenger kommt nicht dazu. Der Checkout bleibt synchron: Bestellung, Bestellnummer und Bestellmail entstehen wie bisher in der Anfrage. Stand: offen, Umsetzung in einem eigenen Schritt.
