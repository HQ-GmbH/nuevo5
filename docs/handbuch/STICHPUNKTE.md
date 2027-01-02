# Handbuch in Stichpunkten

**Zweck:** Das Handbuch von nuevo5 wird während der Entwicklung in Stichpunkten geführt. Daraus wird am Ende in einer eigenen Sitzung das vollständige Handbuch in ganzen Sätzen erstellt. Deshalb steht hier alles, was dafür nötig ist: Wirkung, Fundstelle im Bedienfeld oder in der Konfiguration, Voraussetzungen, Hinweise und Fundstellen im Code.

**Pflege:** Jede Änderung mit sichtbarer Wirkung aktualisiert diese Datei und [`FEATURELISTE.md`](../../FEATURELISTE.md), über ein Fragment in [`changelog.d/`](../../changelog.d/README.md) im selben PR (siehe [`.github/PROGRAMMIERANWEISUNGEN.md`](../../.github/PROGRAMMIERANWEISUNGEN.md), Abschnitt 11). Die Anker der Überschriften werden in der Featureliste verlinkt und dürfen nicht ohne Anpassung dort umbenannt werden.

**Geltungsbereich:** Beschrieben sind nur die Änderungen von nuevo5 gegenüber Shopware 5.7.20, nicht der Funktionsumfang von Shopware 5 selbst. Stand: 2026-12-11 (Entwicklungs- und Testversion, noch keine stabile Version).

**Hinweise:** Was nicht im Code geprüft wurde, ist mit „zu verifizieren“ markiert. Rechtliche Hinweise sind keine Rechtsberatung. Konfigurationsschlüssel stehen in `config.php` des Shops und überschreiben die Standardwerte aus `engine/Shopware/Configs/Default.php`.

---

## 1. Betreiberinnen und Betreiber

### Umstieg von Shopware 5

- Grundsatz seit 12.12.2026: Jede nuevo5-Version lässt sich von einem Shop mit Shopware 5.7 aus selbst einrichten, ohne Agentur.
- Der Umstieg nutzt den bestehenden Shop und seine Datenbank; Artikel, Kunden, Bestellungen und Einstellungen bleiben.
- Ablauf: Prüfung vorab (System, Plugins, Themes) → Sicherung → Umstieg im Browser oder per Konsole → Prüfbericht. Ein Rückweg über die Sicherung ist beschrieben.
- Software und PHP-Version wechseln in einem Schritt: Shopware 5.7.20 läuft offiziell bis PHP 8.2, nuevo5 braucht PHP 8.3 bis 8.5 (empfohlen 8.4). PHP 8.3 bleibt Mindestversion (Entscheidung der Projektleitung vom 13.12.2026).
- Anleitung in Alltagssprache: [`docs/handbuch/umstieg-von-shopware-5.md`](./umstieg-von-shopware-5.md) (Voraussetzungen, Check, Sicherung und ihre Prüfung, Wartungsmodus, Wechsel von Code und PHP, Updater, Prüfung danach, Rückweg). Seit 13.12.2026 in Arbeit.
- Updater im Code: `recovery/update`; startet, wenn `update-assets/` im Shop liegt (`recovery/update/index.php`, manueller Modus), im Browser unter `/recovery/update/` oder per Konsole `php recovery/update/index.php` ohne Argument (interner Befehl `update`, ein Argument wie `update` wird mit „No arguments expected“ abgelehnt; `--help` zeigt die Optionen, `-n` startet ohne Bestätigung; Ablauf: `.htaccess`, Migrationen aus `update-assets/migrations/`, Textbausteine aus `update-assets/snippets.sql`, Aufräumen nach `update-assets/cleanup.txt`, Theme-Abgleich, Sperrdatei des Installers). Solange `update-assets/` existiert, zeigt `shopware.php` die Wartungsseite. Inhalt des Release-Pakets: zu verifizieren, wird mit dem ersten Release festgelegt (`docs/RELEASE-CHECKLISTE.md` 2a).
- Release-Archiv (`git archive`, `.gitattributes`): `/build/ export-ignore` schließt nur den Ordner `build/` im Hauptverzeichnis aus (Release- und Entwicklungsskripte). Das Composer-Nachlaufskript liegt seit 18.12.2026 in `bin/composer-post-install.sh`, weil `composer install` auch im Archiv läuft. Unterordner wie `admin-app/build/` bleiben enthalten, sonst baut die Admin-App aus dem Archiv nicht (behoben 18.12.2026). Geprüft in der CI mit `.github/scripts/check-export-archive.sh`.
- Kommandozeilen-Updater und -Installer unter PHP 8.4 und 8.5 (behoben 13.12.2026): Beide brachen vorher sofort mit „Uncaught ErrorException … Implicitly marking parameter $mode as nullable is deprecated“ ab, weil ihre Fehlerbehandlung jede Deprecation der mitgelieferten Bibliotheken (`symfony/console` 4.4) in eine Exception umwandelte. Jetzt (`recovery/common/src/ErrorHandler.php`): Deprecations und mit `@` unterdrückte Meldungen brechen nicht ab, gemeldete Fehler und Warnungen weiterhin. Browser-Updater und -Installer waren nicht betroffen (Slim beachtet `error_reporting`, Deprecations sind dort ausgeschaltet). Test: `recovery/tests/Unit/ErrorHandlerTest.php` (startet `recovery/update/index.php --help` und den Kommandozeilen-Installer auf der PHP-Version der Tests, in der CI 8.3, 8.4 und 8.5).
- Wartungsmodus im Backend: Einstellungen > Grundeinstellungen > System > Wartung, „Shop wegen Wartung sperren“ (`setoffline`), Ausnahme „Von der Sperrung ausgeschlossene IP“ (`offlineip`).
- Danach: `bin/console sw:cache:clear`, `bin/console sw:theme:cache:generate`.

<a id="umstiegs-check"></a>

### Umstiegs-Check

- Was: einzelne PHP-Datei, die Betreiber in das Wurzelverzeichnis des bestehenden Shops (Shopware 5.6/5.7) legen und vor dem Umstieg ausführen. Nur lesend (SELECT/SHOW, Sitzung `READ ONLY`, wo der Server es kann), keine Netzaufrufe, keine Composer-Abhängigkeiten, kein Start des Shopware-Kernels. Liest die Datenbank-Zugangsdaten aus `config.php`; das Passwort erscheint nie in der Ausgabe (Fehlermeldungen werden um Benutzer, Host, Datenbankname und Passwort bereinigt).
- Wo: `tools/umstiegs-check/nuevo5-umstiegs-check.php`; Aufruf `php nuevo5-umstiegs-check.php` im Shop-Verzeichnis. Optionen: `--json`, `--bericht=DATEI` (einzige Schreiboperation, überschreibt keine vorhandene Datei), `--shop=PFAD`, `--ohne-groesse`, `--hilfe`. Exit-Code 0 (Umstieg möglich), 1 (mit Warnungen), 2 (nicht empfohlen oder Check nicht möglich).
- Voraussetzungen: PHP 7.4 bis 8.5 auf der Kommandozeile, `pdo_mysql`. Läuft nur mit `PHP_SAPI === 'cli'`; im Browser HTTP 403 und Abbruch ohne Prüfung.
- Prüfungen (je OK, WARNUNG oder FEHLER mit Empfehlung):
  - Shop-Verzeichnis, Reste eines unfertigen Updates (`update-assets/`, `files/update/update.json`).
  - Shopware-Version aus `engine/Shopware/Kernel.php`, sonst aus `s_schema_version` (ab 1700 = 5.7, 1726 = höchste Migration von 5.7.20); 5.7.20 OK, ältere 5.7 WARNUNG, 5.6 und älter FEHLER; abgebrochene Migrationen; bereits vorhandene nuevo5-Migrationen (ab 3000).
  - Datenbank: Server und Version gegen `System.xml` (MySQL ab 8.0, MariaDB ab 10.6; MySQL 8.0 und MariaDB 10.11 = OK, weil automatisch bzw. persönlich in Testshops geprüft; andere Versionen = WARNUNG „nicht geprüft“), Rechte laut `SHOW GRANTS` (SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX), Größe.
  - PHP: Version des Prüflaufs, Erweiterungen aus `composer.json` und `System.xml` (ctype, curl, date, dom, fileinfo, filter, ftp, gd mit JPEG und FreeType, hash, iconv, intl, json, libxml, mbstring, openssl, pdo, pdo_mysql, session, SimpleXML, xml, zip, zlib), empfohlen OPcache und APCu, Einstellungen (`memory_limit` 256M, `upload_max_filesize` 6M, `post_max_size` 8M, `allow_url_fopen`, `session.auto_start`); `php8.3`/`php8.4`/`php8.5` bzw. `php83`/`php84`/`php85` im `PATH` mit `-v` und `-m` (Erweiterungen und Loader für verschlüsselte Plugins).
  - Plugins (`s_core_plugins`, installiert): Liste ohne mitgelieferte Standard-Plugins mit Version, Hersteller und Quelle (`custom/plugins`, `custom/project`, Community, Local); je Plugin: Dateien fehlen, verschlüsselte Dateien (ionCube, SourceGuardian, Zend Guard, phpBolt; erste 4 KB je PHP-Datei, höchstens 3 000 Dateien), `maxVersion` in `plugin.xml`/`maximumVersion` in `plugin.json` unter 5.7.20 bzw. Sperrliste, verschlüsselte Dateien als Altlast mit Empfehlung zum Entfernen bzw. zu einer aktuellen Fassung, `require.php` in `composer.json` ohne 8.3/8.4/8.5, direkte Nutzung von mPDF, Klassen im Namensraum `Shopware\Bundle|Components|Models|Core|Controllers`, Dienste mit Kern-ID ohne `decorates` in `services.xml`. WARNUNG nur für aktive Plugins.
  - Themes: Theme je Hauptshop, eigene Themes mit Vererbung, Templates aus Shopware 4 (WARNUNG). Seit 21.12.2026: Eingabefelder mit Platzhalter, aber ohne Label in den Vorlagen eigener Themes (`themes/Frontend/*` außer Bare und Responsive, Themes in `custom/plugins` und Community/Local-Plugins) als WARNUNG mit Datei und Zeile (höchstens 50); als Label zählen `aria-label`, `aria-labelledby`, `<label for="…">` in derselben Datei und ein umschließendes `<label>`. Prüfung nach dem Text der Vorlagen, ohne Auswertung der Vererbung.
  - Shop-Pfade: Dateien oder Verzeichnisse im Shop-Wurzelverzeichnis und Haupt-SEO-URLs (`s_core_rewrite_urls`, höchstens 500 Treffer) auf den Pfaden des neuen Backends (`admin`, `admin-api`, `admin-app` bzw. abweichende Werte aus `config.php`), jeweils WARNUNG mit Hinweis auf den eigenen Pfad in `config.php`.
  - Speicherplatz (frei gegen Shop-Dateien + Datenbank + 1 GB; Messung höchstens 30 Sekunden) und Schreibrechte der Programmverzeichnisse, Hinweis bei anderem Dateieigentümer.
  - Änderungen in nuevo5 für Betreiber (Store, Update-Assistent, Tracking, News-Widget, Dompdf, neutrale Texte, Grundeinstellung „Shopware-Lizenz“); alle Einträge in `s_core_licenses` als Hinweis (OK): Lizenzen bleiben erhalten, der lokale Lizenzmechanismus von Shopware 5 läuft weiter.
  - Nicht geprüft: eigene Änderungen an Kerndateien (Abgleich mit Prüfsummen als späterer Ausbau).
- Hinweise: Datei nach dem Prüflauf löschen. Ergebnis gilt für die PHP-Version der Kommandozeile; für den Shop zählt die neue PHP-Version im Webserver.
- Fundstellen: `tools/umstiegs-check/nuevo5-umstiegs-check.php`, Test `tests/Unit/Tools/UmstiegsCheckTest.php` (Versionsbedingungen, Erkennung verschlüsselter Dateien, `plugin.xml`/`plugin.json`/`composer.json`, `SHOW GRANTS`, Bereinigung von Fehlermeldungen, Abgleich mit `composer.json`, `System.xml` und `_sql/migrations`, keine Syntax neuer als PHP 7.4, nur lesende Abfragen).
- Seit 23.12.2026: Datenbank OK bei MySQL 8.0 und 8.4 sowie MariaDB 10.6 und 10.11 (die Versionen der automatischen Tests); bei älteren als der empfohlenen Version (MySQL 8.4, MariaDB 10.11) mit Hinweis auf die Empfehlung. Zusätzlich geprüfte Erweiterung: `tokenizer`. Die Angaben oben sind damit überholt.
- Seit 31.12.2026: `--rueckmeldung=DATEI` schreibt eine kurze Datei für eine freiwillige Rückmeldung, zeigt sie an und überschreibt nichts Vorhandenes. `--bericht` ist damit nicht mehr die einzige Schreiboperation.

### Lizenz und Herkunft

- Was: nuevo5 ist eine veränderte Fassung von Shopware 5.7.20 und wird ausschließlich unter `AGPL-3.0-only` weitergegeben, mit zwei getrennten Plugin-Erlaubnissen nach § 7: der Zusatzerlaubnis der shopware AG (ursprünglicher Wortlaut, im Rahmen ihrer ursprünglichen Voraussetzungen) und der nuevo5-Plugin-Erlaubnis der HQ GmbH und der Mitwirkenden für ihre eigenen Beiträge (seit 2026-12-12; gilt seit 2026-12-13 auch für Themes). Keine der beiden gilt pauschal für alle Beiträge; Einzelheiten unter [Plugin-Erlaubnisse](#plugin-erlaubnisse). Die proprietäre Lizenz der shopware AG gilt für diese Fassung nicht.
- Wo: `license.txt` (Vorspann mit beiden Erlaubnissen, Zusatzerlaubnis der shopware AG wortgleich erhalten, danach die Erläuterung der Projektleitung auf Deutsch mit englischer Lesehilfe, dann der AGPL-Text), `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` (nuevo5-Plugin-Erlaubnis mit Geltungsbereich und vollständigem AGPL-Text), `composer.json` (`"license": "AGPL-3.0-only"`, bleibt so, weil Composer und SBOM dort eine Kennung aus der SPDX-Liste erwarten), `README.md`, `CONTRIBUTING.md` (Beitragserklärung, Abschnitt 8), `CHANGELOG.md` (Änderungsvermerk nach AGPLv3 § 5 a).
- SPDX: Eigene Dateien des Projekts tragen `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` (REUSE-Konvention, kein `WITH`-Ausdruck, weil die Ausnahme nicht in der SPDX-Liste steht). Upstream-Dateien behalten ihren Kopf.
- Grenzen: abweichend lizenzierte Teile (z. B. Standard-Themes unter MIT, eingebettete Bibliotheken) sind in `THIRD-PARTY-NOTICES.md` aufgeführt.
- Rechtlich: Wer die Software ändert und über ein Netzwerk anbietet, muss den Nutzern den Quellcode anbieten (AGPLv3 § 13). Der Backend-Infodialog enthält dafür einen Link zum Quellcode. Ob zusätzlich ein Hinweis im Shop-Frontend nötig ist, ist laut `docs/ROADMAP.md` noch zu klären. Keine Rechtsberatung.
- Status: nur Entwicklungs- und Testversion, nicht für den Produktivbetrieb freigegeben (`README.md`, Abschnitt „Status“).
- Fundstellen: `license.txt`, `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`, `composer.json`, `tests/Unit/LegalNoticesTest.php` (sichert den Wortlaut von Lizenztext, Zusatzerlaubnis der shopware AG, Erläuterung und nuevo5-Plugin-Erlaubnis sowie die SPDX-Kennung der Projektköpfe ab).

<a id="store-anbindung-abgeschaltet"></a>

### Store-Anbindung abgeschaltet

- Was: Die Verbindung zur Store- und Account-API der shopware AG (`api.shopware.com`) ist standardmäßig aus. `StoreClient` sendet dann keine Anfrage; betroffen sind Plugin-Store, Login ins Shopware-Konto, Lizenz- und Subscription-Abgleich und die Konsolenbefehle `sw:store:*`. Der Plugin-Manager arbeitet offline mit lokalen Plugins.
- Wo: Konfigurationsschlüssel `store.enabled` (Standard `false`), `store.apiEndpoint` (Standard leer `''`), `store.timeout` (7), `store.connect_timeout` (5) in `config.php`. Zum Einschalten `enabled => true` und `apiEndpoint` setzen.
- Update-Assistent (`recovery/update`): `storeapi.endpoint` ist leer.
- Grenzen: Beim Abruf mit ausgeschaltetem Store wirft `StoreClient` eine `StoreDisabledException`. Im Plugin-Manager erscheint statt der englischen Rohmeldung der Hinweis „nuevo5-Store folgt bald“.
- Datenschutz: Mit Standardwerten gehen keine Daten an die shopware AG.
- Plugin-Manager (seit 2026-12-12, Etappe E0):
  - Zeigt nur die lokale Plugin-Verwaltung: Navigation „Verwaltung > Installiert“, Plugin-Liste mit Installieren, Aktualisieren (neue Version per Upload), Neu installieren, Deinstallieren, Löschen, Aktivieren, Konfigurieren und Sicherheitsmodus.
  - Oberhalb der Liste steht der Hinweis „nuevo5-Store folgt bald“ mit dem Satz, dass Plugins bis dahin als ZIP-Datei über „Plugin hochladen“ installiert werden (Textbausteine `nuevo5_store/coming_soon_title` und `nuevo5_store/coming_soon_text` im Namespace `backend/plugin_manager/translation`).
  - Ausgeblendet: Suche, Konto-Bereich („Konto“, „Konto ansehen“, „Meine Einkäufe“), Startseite, Updates aus dem Store, Kategorien („Entdecken“), Lizenzspalte und Knopf „Lizenzen synchronisieren“. Die Seiten Store-Startseite, Listing, Konto, Lizenzen, Premium-Plugins, abgelaufene Plugins und Import/Export-Teaser werden nicht erzeugt und senden keine Anfragen. Ihre Klassen, Smarty-Blöcke und Textbausteine bleiben für Plugins, die sie erweitern.
  - Keine Meldung „nuevo5-Store nicht erreichbar“ (bis 2026-12-12 „Shopware Store nicht verfügbar“), wenn der Store absichtlich aus ist. Sie erscheint nur noch, wenn `store.enabled = true` gesetzt ist und der Store nicht antwortet.
  - Ladeanzeige: „Plugin Manager wird geladen ...“ statt „Prüfe Shopware Store...“.
  - Technik: `PluginManager::checkStoreApi()` wertet das Ergebnis des Pings aus (`AccountManagerService::isStoreAvailable()`, neu `StoreClient::isEnabled()`); vorher galt jeder Ping ohne Ausnahme als erreichbar (Befund B1). Das Backend erhält `Shopware.app.Application.storeEnabled` aus `Index.php`/`header.tpl`.
- Lizenzen: `Shopware.notification.SubscriptionWarning` fragt bei abgeschaltetem Store nicht nach; `getPluginInformation` liefert dann eine leere Liste. Die Grundeinstellung „Shopware-Lizenz“ (`CoreLicense`) entfällt (Migration 3009); Einträge in `s_core_licenses` bleiben. Die Lizenzprüfung im Update-Assistenten (`LicenseCheck`) wird bei abgeschaltetem Store oder leerem Endpunkt ohne Anfrage übersprungen (Meldung „Lizenzprüfung übersprungen: Der Store ist abgeschaltet.“).
- Einrichtungsassistent: keine Verbindungsprüfung, kein roter Fehlerkasten und kein Knopf „Erneut versuchen“; die Schritte PayPal und Empfehlungen sind ausgeblendet. Der Schritt Demodaten nennt den Befehl `bin/console nuevo5:demodata:install` (Entfernen mit `--remove`) statt Store-Plugins, ohne Disclaimer der shopware AG. Der Abschluss zeigt nur die Kachel zur nuevo5-Dokumentation, keine Angebote zu Konto, Store und Forum der shopware AG. Die Aktion `getLicensePlugin` antwortet mit einer leeren Liste (Befund B5).
- Menü: „Premium Plugins“ und „Import/Export“ (Werbeseiten des Plugin-Managers) sind ausgeblendet (`active = 0`, Migration 3009). Der Eintrag eines installierten Import/Export-Plugins bleibt. Der Update-Assistent Shopware 4 → 5 startet nicht mehr (Einstellung `updateWizardStarted` wird angelegt); seine Dateien bleiben bis zur Ablösung des Ext-JS-Backends.
- Konsole: `sw:store:download`, `sw:store:list`, `sw:store:list:domains`, `sw:store:list:integrated`, `sw:store:list:updates` sind als veraltet gekennzeichnet („[Deprecated, store disabled in nuevo5]“ in `bin/console list`). Bei abgeschaltetem Store melden sie „… is not available in nuevo5: the store is disabled“ und enden mit Exit-Code 1. Sie werden in einer späteren Major-Version entfernt.
- Sicherheit: Der Konsolen-Download (`sw:store:download`) prüft die SHA-1-Prüfsumme des Stores vor dem Entpacken wie der Backend-Weg und bricht ohne oder mit falscher Prüfsumme ab (Befund B2). Wirkt nur, wenn der Store eingeschaltet ist.
- Plugins installieren ohne Store: ZIP-Datei über „Plugin hochladen“ im Plugin-Manager, oder Plugin nach `custom/plugins` kopieren und `bin/console sw:plugin:refresh`, danach `sw:plugin:install --activate <Name>`.
- Bekannte Grenze (Befund B7, nicht behoben): Beim Hochladen wird der Dateiname samt `.zip` als Plugin-Name für die Quellsuche alter Legacy-Plugins verwendet. Ein Update eines Legacy-Plugins per Upload kann deshalb in `engine/Shopware/Plugins/Community` statt in der bisherigen Quelle landen (zu verifizieren). Plugins im neuen Format (`custom/plugins`) sind nicht betroffen.
- Ein eigener nuevo5-Store ist geplant, siehe [`docs/ROADMAP.md`](../ROADMAP.md), Abschnitt „nuevo5-Store“.
- Fundstellen: `engine/Shopware/Configs/Default.php` (Block `store`), `engine/Shopware/Bundle/PluginInstallerBundle/StoreClient.php`, `engine/Shopware/Bundle/PluginInstallerBundle/Service/AccountManagerService.php` (`isStoreAvailable`), `engine/Shopware/Bundle/PluginInstallerBundle/Service/DownloadService.php` (`download`, `assertChecksum`), `engine/Shopware/Bundle/PluginInstallerBundle/Exception/StoreDisabledException.php`, `engine/Shopware/Bundle/PluginInstallerBundle/DependencyInjection/services.xml` (`%shopware.store.enabled%`), `engine/Shopware/Controllers/Backend/PluginManager.php`, `engine/Shopware/Controllers/Backend/FirstRunWizardPluginManager.php`, `engine/Shopware/Controllers/Backend/Index.php`, `engine/Shopware/Commands/StoreCommand.php`, `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/Checks/LicenseCheck.php`, `themes/Backend/ExtJs/backend/index/header.tpl`, `themes/Backend/ExtJs/backend/plugin_manager/` (`controller/main.js`, `controller/navigation.js`, `controller/plugin.js`, `view/list/window.js`, `view/list/navigation.js`, `view/list/local_plugin_listing_page.js`), `themes/Backend/ExtJs/backend/first_run_wizard/` (`controller/localization.js`, `view/main/window.js`, `localization.js`, `demo_data.js`, `finish.js`), `themes/Backend/ExtJs/backend/base/component/Shopware.notification.SubscriptionWarning.js`, `_sql/migrations/3009-store-disabled-cleanup.php`, `recovery/update/config/config.php`, `recovery/update/src/StoreApi.php`, Tests `tests/Unit/Bundle/PluginInstallerBundle/StoreClientDisabledTest.php`, `tests/Unit/Bundle/PluginInstallerBundle/Service/AccountManagerServiceStoreAvailabilityTest.php`, `tests/Unit/Bundle/PluginInstallerBundle/Service/DownloadServiceChecksumTest.php`, `tests/Unit/Plugin/Backend/SwagUpdate/Components/Checks/LicenseCheckStoreDisabledTest.php`, `tests/Unit/Commands/StoreCommandDisabledTest.php`, `tests/Functional/_sql/migrations/Migrations_Migration3009Test.php`, `recovery/tests/Unit/StoreApiTest.php`.
- Bestehende Shops: Migration 3009 legt die neuen Textbausteine an (vorhandene gleichen Namens bleiben), ändert die Ladeanzeige nur bei unverändertem Auslieferungswert (`dirty = 0`), blendet die beiden Menüeinträge nur mit ihren Auslieferungswerten aus und entfernt „Shopware-Lizenz“ nur, solange dort keine Einstellung hängt. Nach der Migration Cache leeren und Backend neu laden.

### Backend-Update abgeschaltet

- Was: Das Update im klassischen Backend (Plugin SwagUpdate) sucht nichts und bietet nichts an. Es hätte das Paket der shopware AG eingespielt und die Änderungen von nuevo5 überschrieben. Das Fenster verweist auf das neue Backend, siehe [Updates aus dem Backend](#updates-aus-dem-backend).
- Einträge unter `update` in einer alten `config.php` haben keine Wirkung mehr und können weg.
- Fundstellen: `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Components/UpdateCheck.php`, `tests/Unit/Plugin/Backend/SwagUpdate/Components/UpdateSourceTest.php`.

### Kein Nutzungs-Tracking

- Was: Der Einrichtungsassistent und der Installer senden keine Nutzungsereignisse mehr. `StoreClient::doTrackEvent()` und `Notification::doTrackEvent()` senden nichts; die Methoden bleiben aus Kompatibilitätsgründen erhalten.
- Wo: kein Schalter, immer aus. Aufrufe bleiben im Code (z. B. „First Run Wizard started/completed“, „Installer started“), bleiben aber wirkungslos.
- Datenschutz: Es werden keine Nutzungsdaten übertragen.
- Fundstellen: `engine/Shopware/Bundle/PluginInstallerBundle/StoreClient.php` (`doTrackEvent`), `recovery/common/src/Service/Notification.php` (`doTrackEvent`), `recovery/tests/Unit/NotificationTest.php`.

### PDF-Belege mit Dompdf

- Was: Rechnung, Lieferschein, Gutschrift, Storno und das SEPA-Mandat erzeugt `dompdf/dompdf` (3.1.6, LGPL-2.1) statt mPDF. Das Aussehen entspricht Shopware 5.7.20: Schrift DejaVu Sans Condensed, mPDF-Tag `<pagebreak />`, Schriftgrößen-Schlüsselwörter, Zeilenhöhe und Absätze in Tabellen sind nachgebildet.
- Wo: Dienst `shopware.pdf.html_renderer` (Klasse `Shopware\Components\Pdf\HtmlToPdfRenderer`). Konfiguration in `config.php` unter `pdf`:
  - `pdf.renderer` (Standard `'dompdf'`; `'mpdf'` nur nach eigener Installation von mPDF)
  - `pdf.tempDir` (Standard `<Cache-Verzeichnis>/pdf/`)
  - `pdf.fontCache` (Standard `<Cache-Verzeichnis>/pdf/fonts/`)
  - `pdf.allowedRemoteHosts` (Standard `null`)
  - `pdf.assetDirectories` (Standard `null`)
- Bilder in Belegen (seit 21.12.2026): Adressen der eigenen Shops (Host und Basispfad aus der Datenbank) in `src`, `href`, CSS `url()` und `@import` liest der Renderer direkt aus dem Dateisystem, z. B. das Logo unter `media/` oder Bilder des Themes. Gelesen wird nur aus den Asset-Verzeichnissen `media`, `themes`, `web`, `custom/plugins`, `custom/project`, `engine/Shopware/Plugins` und `engine/Library/DejaVu` (dazu Schrift-Cache und Temp-Verzeichnis); `pdf.assetDirectories` ersetzt die Liste (relativ zum Shop-Verzeichnis oder absolut).
- Laden über das Netz: nur von Hosts aus `pdf.allowedRemoteHosts` (Liste), ohne Weiterleitungen, 10 Sekunden Zeitlimit. Mit `null` oder `[]` (Standard) lädt der Renderer nichts über das Netz. Wer Bilder von einem anderen Host einbindet (z. B. Medien auf S3 oder einem CDN), trägt diesen Host ein und verwendet `https`-Adressen ohne Weiterleitung.
- Änderung gegenüber dem Stand vor dem 21.12.2026: Bisher wurden Bilder mit `allowedRemoteHosts = null` über HTTP von den Hosts der eigenen Shops geladen, und die Leseerlaubnis galt für das ganze Shop-Verzeichnis. Belege nach dem Update einmal erzeugen und prüfen, ob Logo und Bilder erscheinen.
- Kompatibilität: Konfiguration `mpdf.defaultConfig` (Papierformat, Ausrichtung, Ränder) und Event `Shopware_Components_Document_Render_FilterMpdfConfig` bleiben wirksam und werden auf Dompdf abgebildet.
- Voraussetzungen: PHP-Erweiterungen von Dompdf (zu verifizieren, siehe `composer.json`/`composer.lock`). Für `pdf.renderer = 'mpdf'` muss der Betreiber `mpdf/mpdf` selbst per Composer installieren.
- Rechtlich: mPDF steht unter GPL-2.0-only und ist mit der AGPLv3 nicht vereinbar, deshalb wird es nicht mitgeliefert. Wer mPDF selbst nachinstalliert, verantwortet die Lizenzfolgen selbst. Keine Rechtsberatung.
- Grenzen: Die optische Gleichheit zu mPDF ist eine Nachbildung; Abweichungen bei eigenen Belegvorlagen sind möglich. Vorlagen vor dem Einsatz prüfen (zu verifizieren je Shop).
- Composer: entfernt `mpdf/mpdf`, `mpdf/psr-log-aware-trait`, `myclabs/deep-copy`; neu `dompdf/dompdf`, `dompdf/php-font-lib`, `dompdf/php-svg-lib`, `masterminds/html5`, `sabberworm/php-css-parser`. `build/composer-post-install-cmd.sh` entfernt keine mPDF-Schriften mehr.
- Fundstellen: `engine/Shopware/Components/Pdf/HtmlToPdfRenderer.php` (`render`, `localizeShopUrls`, `assetDirectories`, `remoteHosts`, `convertMpdfMarkup`, Konstanten `RENDERER_DOMPDF`, `RENDERER_MPDF`, `CONDENSED_FAMILY`), `engine/Shopware/Components/DependencyInjection/services.xml`, `engine/Shopware/Configs/Default.php` (Blöcke `pdf` und `mpdf`), `engine/Shopware/Components/Document.php`, `engine/Shopware/Plugins/Default/Core/PaymentMethods/Components/SepaPaymentMethod.php`, `engine/Library/DejaVu` (Schrift, `LICENSE.txt`, `ORIGIN.md`), `tests/Unit/Components/Pdf/HtmlToPdfRendererTest.php`.

### Belegvorlagen ohne externes Logo

- Was: Die mitgelieferten Belegvorlagen laden kein Logo mehr von `assets.shopware.com` bzw. `www.shopware.de`. Betreiber hinterlegen ihr eigenes Logo.
- Wo: Backend, Belegvorlagen (Menüpfad zu verifizieren), Feld „Logo“ der Belegbox (`s_core_documents_box`, Name `Logo`).
- Bestehende Shops: Migration 3002 leert das Logo-Feld nur, solange es noch einen der beiden ausgelieferten Werte enthält; vom Betreiber hinterlegte Logos bleiben unberührt.
- Datenschutz: Beim Erzeugen eines PDF erfolgt kein Abruf bei der shopware AG mehr.
- Alte Tabelle `s_billing_template` (Vorlage aus früheren Shopware-Versionen, Element „Logo oben“, Gruppe `header`): lud ein Bild von `www.shopwaredemo.de`. Neu installierte Shops erhalten das Element leer; Migration 3010 leert es in bestehenden Shops nur, solange es genau den ausgelieferten Wert enthält. Ob die Tabelle in 5.7 noch ausgewertet wird, ist zu verifizieren.
- Fundstellen: `_sql/migrations/3002-document-logo-without-external-url.php`, `_sql/migrations/3010-billing-template-without-external-logo.php`, `_sql/install/latest.sql`, `_sql/demo/latest.sql`, `engine/Shopware/Controllers/Backend/Config.php`, `tests/Functional/_sql/migrations/Migrations_Migration3010Test.php`.

### E-Rechnung nach EN 16931

- Was: Zu Rechnungen, Gutschriften und Stornorechnungen erstellt der Shop zusätzlich eine E-Rechnung als XML nach EN 16931 in der Syntax UN/CEFACT CII: „XRechnung 3.0“ (auch für öffentliche Auftraggeber) oder „EN 16931“ ohne CIUS (dieselbe XML wie im ZUGFeRD-Profil EN 16931). Standardmäßig wird die XML im Profil EN 16931 in die PDF des Belegs eingebettet (ZUGFeRD/Factur-X, PDF/A-3); ausgeschaltet bleibt die PDF wie bisher und die XML liegt separat daneben. Roadmap R3, Stand 2026-12-20 (vollständig umgesetzt).
- Standardmäßig aus. Einschalten: Grundeinstellungen > Shopeinstellungen > „E-Rechnung“ > „E-Rechnung erstellen“. Dort auch Firmenname, Anschrift, USt-IdNr. (Pflicht), Steuernummer, Ansprechpartner mit Telefon und E-Mail, E-Mail-Adresse für E-Rechnungen, IBAN/BIC/Kontoinhaber, Zahlungsziel, Gläubiger-Identifikationsnummer und Befreiungsgründe (Code der Zahlungsart: Freitextfeld bei der Zahlungsart, siehe „Zahlungsarten“). Je Shop einstellbar.
- Einstellungen seit 2026-12-19 (Migration 3095), mit Standardwerten:
  - „E-Rechnung als ZUGFeRD-PDF“ (`nuevo5EInvoiceZugferdPdf`): **an**. Wirkt nur, wenn „E-Rechnung erstellen“ an ist (Standard aus). Begründung des Vorschlags: Firmenkunden ohne Software für E-Rechnungen können die PDF wie bisher lesen, Empfänger mit Software lesen die eingebettete XML; es gibt nur eine Datei je Beleg. Die Einstellung „Format“ gilt dann nur noch bei ausgeschaltetem ZUGFeRD (siehe unten).
  - „Reverse Charge: Steuersätze“ (`nuevo5EInvoiceReverseChargeTaxIds`, Mehrfachauswahl der Steuersätze): **leer**.
  - „Reverse Charge für steuerfreie Bestellungen“ (`nuevo5EInvoiceReverseChargeTaxFree`): **Aus**; weitere Werte „Im Land des Verkäufers (statt E)“, „In andere EU-Länder (statt K)“, beides.
  - „Befreiungsgrund Reverse Charge“ (`nuevo5EInvoiceReasonReverseCharge`): „Steuerschuldnerschaft des Leistungsempfängers“.
- Für wen: Standard „Nur für Firmenkunden“: E-Rechnung, wenn in der Rechnungsadresse eine Firma steht oder am Kunden eine Leitweg-ID hinterlegt ist. Ausgeschaltet: für alle Kunden.
- Leitweg-ID: Freitextfeld „Leitweg-ID / Käuferreferenz (E-Rechnung)“ am Kunden (`s_user_attributes.nuevo5_buyer_reference`). Mit Eintrag immer XRechnung und Käuferreferenz BT-10 = dieser Wert; ohne Eintrag ist die Bestellnummer die Käuferreferenz.
- Inhalt: Positionen mit den Nettobeträgen der PDF; negative Positionen (Gutscheine, Rabatte) als Nachlass auf Belegebene mit eigenem Steuersatz (Preise dürfen nicht negativ sein, BR-27); Steuer je Steuersatz wie auf der PDF (Summe der gespeicherten Positionen; ohne sie nach EN 16931 gerechnet); weicht die Summe trotzdem um Rundungscent von der PDF ab, steht die Differenz als Rundungsbetrag (BT-114) in der XML, der Zahlbetrag entspricht der PDF. Lieferdatum aus dem Feld „Lieferdatum“ des Belegs, sonst das Rechnungsdatum (zu verifizieren, ob das im Einzelfall zutrifft). Zahlungsart je Bestellung, siehe „Zahlungsarten“.
- Zahlungsarten (BT-81, seit 2026-12-20, Migration 3165): Der Code der Zahlungsart (UNTDID 4461) richtet sich nach der Zahlungsart der Bestellung (`s_order.paymentID`), der Name der Zahlungsart (Feld „Bezeichnung“) steht als Text in BT-82.
  - Freitextfeld der Zahlungsart „E-Rechnung: Zahlungsart (BT-81)“ (Entscheidung der Projektleitung vom 20.12.2026): Einstellungen > Zahlungsarten, Reiter der Freitextfelder, Auswahlliste mit „58 – SEPA-Überweisung“, „30 – Überweisung (nicht SEPA)“, „59 – SEPA-Lastschrift …“, „10 – Barzahlung (z. B. Nachnahme)“, „68 – Online-Zahlungsdienst (z. B. PayPal)“, „ZZZ – Sonstige vereinbarte Zahlungsart“. Gilt für alle Shops. Technisch: Spalte `nuevo5_e_invoice_payment_means` in `s_core_paymentmeans_attributes` (Eintrag in `s_attribute_configuration`, Typ `combobox`). Leer oder unbekannter Wert: Vorgabe der Zahlungsart nach technischem Namen (`PaymentMeansResolver::DEFAULT_CODES`): Vorkasse (`prepayment`) und Rechnung (`invoice`) 58, SEPA (`sepa`) und Lastschrift (`debit`) 59, Nachnahme (`cash`) 10; alle anderen Zahlungsarten 58 wie bis 19.12.2026. Die Migration trägt diese Vorgaben zusätzlich in das Feld ein, damit sie im Backend sichtbar sind (vorhandene Werte bleiben); die E-Rechnung hängt davon nicht ab. Grund: Die Demodaten (`_sql/demo/latest.sql`) leeren `s_core_paymentmeans_attributes` nach den Migrationen, dort ist das Feld dann leer.
  - Unterstützte Codes, je mit Beispielrechnung im KoSIT-Validator der CI: 58 SEPA-Überweisung und 30 Überweisung (mit IBAN, BIC und Kontoinhaber des Verkäufers aus den Einstellungen, BG-17; ohne IBAN entfällt die Zahlungsanweisung bei EN 16931, XRechnung meldet „IBAN fehlt“), 59 SEPA-Lastschrift (siehe unten), 10 Barzahlung (Nachnahme), 68 Online-Zahlungsdienst (Vorschlag für PayPal und ähnliche Dienste), ZZZ „Mutually defined“. Bei 10, 68 und ZZZ steht keine Kontoverbindung in der XML. Liefert ein Plugin über das Ereignis einen anderen Code, meldet die Prüfung ihn („wird nicht unterstützt“), es entsteht keine XML.
  - Nicht unterstützt: Kartenzahlungen (48, 54, 55). XRechnung verlangt dafür die Gruppe „Payment card information“ (BG-18) mit der Kartennummer (BT-87, nach EN 16931 nur die letzten 4 bis 6 Ziffern), die der Shop nicht speichert (Regelnummer im XRechnung-Schematron zu verifizieren); Kreditkartenzahlungen über einen Zahlungsdienst können als 68 eingestellt werden. Ob 68 für PayPal die passende Einordnung ist, entscheidet der Betreiber; die Codeliste nennt PayPal nicht.
  - SEPA-Lastschrift (59): Mandatsreferenz (BT-89) = Bestellnummer, wie im SEPA-Mandat des Kerns (Plugin PaymentMethods, Vorlage `frontend/plugins/sepa/email.tpl`); Gläubiger-Identifikationsnummer (BT-90) aus der neuen Einstellung „Gläubiger-Identifikationsnummer“ der E-Rechnung (`nuevo5EInvoiceCreditorId`, je Shop), leer: aus der SEPA-Konfiguration des Kerns (`sepaSellerId`, Grundeinstellungen > Storefront > SEPA-Konfiguration); belastetes Konto (BT-91) = IBAN aus den Zahlungsdaten der Bestellung (`s_core_payment_instance`), sonst aus den Zahlungsdaten des Kunden (`s_core_payment_data`). Die alte Zahlungsart „Lastschrift“ (`debit`) speichert Kontonummer und Bankleitzahl; eine Kontonummer zählt nur, wenn sie eine gültige IBAN ist. Fehlt eine Angabe oder ist die IBAN ungültig, entsteht keine XML; die Meldung nennt die Nummer des Geschäftsbegriffs, nie die IBAN. Das Konto des Verkäufers steht bei Lastschrift nicht in der XML.
  - Gutschriften und Stornorechnungen erhalten statt 59 die SEPA-Überweisung 58 (der Verkäufer zahlt zurück; Verhalten wie bis 19.12.2026).
  - Datenschutz: Die IBAN des Kunden wird nur in die XML geschrieben, wo die Norm sie verlangt (BT-91 bei Lastschrift), nicht in Log, Meldungen oder `s_nuevo5_e_invoice`.
  - Plugins: Zahlungsarten von Plugins (z. B. PayPal) setzen bei ihrer Installation das Freitextfeld ihrer Zahlungsart, z. B. per SQL `INSERT INTO s_core_paymentmeans_attributes (paymentmeanID, nuevo5_e_invoice_payment_means) VALUES (<id>, '68') ON DUPLICATE KEY UPDATE nuevo5_e_invoice_payment_means = VALUES(nuevo5_e_invoice_payment_means)` oder über das Attribut-Model der Zahlungsart; Werte: `58`, `30`, `59`, `10`, `68`, `ZZZ` (Konstanten `PaymentMeans::SUPPORTED`, Spaltenname `PaymentMeansResolver::ATTRIBUTE`). Zweiter Weg, nach dem Freitextfeld: Filter-Ereignis `Nuevo5_EInvoice_PaymentMeans` (`PaymentMeansResolver::EVENT`). Wert: Array mit `code`, `text`, `mandateReference`, `creditorId`, `debitedIban`; Argumente `subject`, `order` (Zeile von `s_order`), `payment` (`id`, `name`, `description`, `e_invoice_payment_means` der Zahlungsart), `settings`, `creditNote`. Das Ergebnis durchläuft dieselbe Prüfung.
  - Die IBAN des Verkäufers ist bei XRechnung nur noch Pflicht, wenn die Zahlungsart der Bestellung eine Überweisung ist (58, 30); Beschreibung der Einstellung „IBAN“ entsprechend angepasst.
  - Fachliche Grundlage: EN 16931 (Gruppen BG-16 bis BG-19, Codeliste UNTDID 4461) und XRechnung 3.0.2; die Regeln stehen im Schematron der KoSIT-Konfiguration, das die CI anwendet. Codes und Regeln sind nicht aus dem Normtext zitiert (EN 16931 ist nicht frei verfügbar); belegt werden sie durch die Prüfung aller Beispielrechnungen mit dem KoSIT-Validator in der CI. Die CII-Elemente und ihre Reihenfolge sind zusätzlich gegen das XSD des Factur-X-Profils EN 16931 (Bibliothek `atgp/factur-x`) geprüft.
- Bezahlte Bestellungen: Hat die Bestellung beim Erstellen der Rechnung den Zahlstatus „Komplett bezahlt“ (`s_order.cleared` = 12), steht der Rechnungsbetrag als bereits gezahlt in der XML (BT-113 `TotalPrepaidAmount`) und der Zahlbetrag (BT-115) ist 0. Teilzahlungen („Teilweise bezahlt“) werden nicht abgebildet, weil der Shop den gezahlten Betrag nicht speichert. Gilt nicht für Gutschriften und Stornorechnungen. Der Beleg behält diesen Stand, auch wenn die Bestellung später bezahlt wird.
- Steuerkategorien: S (mit Steuer), Z (0 %), bei steuerfreien Bestellungen K (EU-Land, innergemeinschaftliche Lieferung), G (Drittland, Ausfuhr) oder E (Land des Verkäufers) mit dem Befreiungsgrund aus den Einstellungen. Ohne Befreiungsgrund für E wird keine E-Rechnung erstellt. Nicht abgebildet: Kleinunternehmer, steuerfreie Leistungen ohne Lieferung (zu verifizieren mit der Steuerberatung).
- Reverse Charge (Kategorie AE, Steuerschuldnerschaft des Leistungsempfängers, § 13b UStG), nur mit Einstellung, standardmäßig aus:
  - Je Steuersatz: Positionen, deren Steuersatz (`s_order_details.taxID`, sonst der Steuersatz des Artikels) in „Reverse Charge: Steuersätze“ gewählt ist, werden AE. Der Steuersatz muss 0 % sein (im Shop einen eigenen Steuersatz „0 % Reverse Charge“ anlegen und den betroffenen Artikeln zuordnen); sonst entsteht keine E-Rechnung (BR-AE-05). Andere Positionen derselben Rechnung bleiben S bzw. Z, Versandkosten folgen ihrem eigenen Steuersatz. Ob die Voraussetzungen von § 13b UStG im Einzelfall vorliegen (z. B. Mindestbetrag bei Mobilfunkgeräten), prüft der Shop nicht.
  - Für steuerfreie Bestellungen: statt E (Land des Verkäufers) und/oder statt K (andere EU-Länder, z. B. für Dienstleistungen an Unternehmer) wird AE verwendet; Drittländer bleiben G.
  - Pflicht bei AE: USt-IdNr. des Käufers (BR-AE-02) und Befreiungsgrund (BT-120). Der Standardtext ist die Angabe, die § 14a Abs. 1 und Abs. 5 UStG für die Rechnung verlangt („Steuerschuldnerschaft des Leistungsempfängers“, <https://www.gesetze-im-internet.de/ustg_1980/__14a.html>, abgerufen 2026-12-19).
  - Hinweis auf der PDF (Entscheidung der Projektleitung vom 19.12.2026): Greift AE für einen Beleg (Rechnung, Gutschrift, Stornorechnung), zeigt die PDF den Befreiungsgrund aus „Befreiungsgrund Reverse Charge“ fett im Infobereich unter den Summen (neuer Block `document_index_info_reverse_charge` in `themes/Frontend/Bare/documents/index.tpl`, Variable `{$Document.nuevo5ReverseChargeNotice}`; Themes können den Block überschreiben). Die Entscheidung trifft dieselbe Logik wie für die XML (`OrderInvoiceMapper::usesReverseCharge`, aufgerufen über `EInvoiceService::reverseChargeNotice`), auch in der Vorschau. Nur wenn „E-Rechnung erstellen“ für den Shop an ist (die Einstellungen gehören zur E-Rechnung), unabhängig von „Nur für Firmenkunden“ und davon, ob die XML erstellt werden konnte. **Betreiber ohne E-Rechnung** müssen den Hinweis bei Reverse Charge selbst in die Belegvorlage aufnehmen (z. B. über den Block `document_index_info_reverse_charge` oder den Beleg-Kommentar).
  - Ohne diese Einstellungen ändert sich nichts gegenüber dem Stand vom 18.12.2026.
- ZUGFeRD/Factur-X (Einstellung „E-Rechnung als ZUGFeRD-PDF“):
  - Die XML wird im Profil EN 16931 erstellt (Spezifikationskennung BT-24 `urn:cen.eu:en16931:2017`, wie im ZUGFeRD-2-/Factur-X-Profil EN 16931) und als `factur-x.xml` (Beziehung „Data“) mit den XMP-Metadaten des Profils „EN 16931“ in die PDF eingebettet; die PDF erhält PDF/A-3-Kennung (Teil 3, Stufe B) und ein sRGB-Ausgabeprofil. Bibliothek `atgp/factur-x` 3.5.1 (MIT); sie prüft die XML vorher gegen das XSD des Profils. Dieselbe XML liegt weiterhin separat im Dateisystem und kann im Backend heruntergeladen werden.
  - Kunden mit Leitweg-ID erhalten weiterhin eine XRechnung als reine XML, ohne Einbettung. Grund: Die Bibliothek kennt das ZUGFeRD-Profil XRECHNUNG nicht; eine XML mit XRechnung-Kennung unter dem Profil „EN 16931“ wäre widersprüchlich. Ob und mit welchem Dateinamen (`factur-x.xml` oder `xrechnung.xml`) und welcher Konformitätsstufe ZUGFeRD 2.3 das Profil XRECHNUNG in hybriden PDFs zulässt und ob öffentliche Auftraggeber es annehmen: **zu verifizieren** (Spezifikation des FeRD).
  - Ausgangspunkt ist die normale PDF aus Dompdf; ihre Seiten werden mit FPDI übernommen. Schlägt die Erzeugung fehl, bleibt die normale PDF und die XML liegt separat daneben; der Grund steht in `s_nuevo5_e_invoice` (Spalte `pdf` = `failed`, Meldung in `messages`) und im Log. Die CI prüft ZUGFeRD-PDFs aus den Demodaten (Rechnung und Stornorechnung) mit veraPDF 1.30.4 auf PDF/A-3-Konformität (`.github/scripts/check-pdfa.sh`, Stufe aus den XMP-Metadaten, PDF/A-3b). Belege mit eigenen Vorlagen, Bildern oder Schriften des Betreibers deckt das nicht ab; die Prüfung läuft nicht im Shop.
  - Belegmail: Steckt die XML in der PDF, wird keine separate XML mehr angehängt (sonst erhielte der Empfänger dieselbe Rechnung zweimal).
- Stornorechnung (Belegart „Stornorechnung“, `s_core_documents.key` = `cancellation`): E-Rechnung als Gutschrift Typ 381 (UNTDID 1001 „Credit note“) mit positiven Beträgen und Bezug auf die stornierte Rechnung (BT-25 Nummer, BT-26 Datum): die im Dialog angegebene Rechnungsnummer, sonst die letzte Rechnung der Bestellung. Ohne Rechnung entsteht keine E-Rechnung.
  - Entscheidung der Projektleitung vom 19.12.2026: Typ 381, wie in Onlineshops üblich (Recherche des Nutzers, Quelle nicht genannt). Alternativen wären 384 (korrigierte Rechnung) oder 380 mit negativen Beträgen. Steuerliche Bestätigung: **zu verifizieren** mit der Steuerberatung.
  - Eigene Nummer: Shopware 5 vergibt für Stornorechnungen keine Nummer (`docID` = Nummer der stornierten Rechnung). Seit 31.12.2026 erhält jede neue Stornorechnung eine eigene Nummer, auch ohne E-Rechnung, aus dem Nummernkreis der Belegart (ab Werk „Stornorechnungen“, `doc_3`, Start 40000, änderbar unter Grundeinstellungen > Shopeinstellungen > Nummernkreise); die PDF zeigt unter „Stornorechnung zur Rechnung Nr. …“ zusätzlich „Stornorechnung Nr. …“. Ob ein eigener Nummernkreis für Stornorechnungen in deinem Betrieb passt: **zu verifizieren** mit der Steuerberatung.
- Fremdwährung: Ist die Bestellwährung nicht EUR, enthält die XML zusätzlich die Steuerwährung EUR (BT-6 `TaxCurrencyCode`) und den Steuerbetrag in Euro (BT-111, zweites `TaxTotalAmount` mit `currencyID="EUR"`) = Steuerbetrag in Bestellwährung geteilt durch den Währungsfaktor, der an der Bestellung gespeichert ist (`s_order.currencyFactor`, Faktor zur Standardwährung des Shops). Voraussetzung: Standardwährung des Shops ist EUR, sonst entsteht keine E-Rechnung. **Hinweis:** Der Faktor ist der Kurs aus den Shop-Einstellungen zum Bestellzeitpunkt; der für die Umsatzsteuer maßgebliche amtliche Kurs (z. B. Monatsdurchschnittskurs des BMF, § 16 Abs. 6 UStG) kann abweichen. Ob die Angabe in Euro auf der Rechnung Pflicht ist und welcher Kurs anzusetzen ist: **zu verifizieren** mit der Steuerberatung.
- Prüfung: Vor dem Schreiben prüft der Shop die Pflichtangaben (Meldungen auf Deutsch mit Nummer der Geschäftsregel). Fehlt etwas, entsteht keine XML; der Grund steht in `s_nuevo5_e_invoice` und erscheint beim Herunterladen. Die PDF entsteht immer. Die vollständigen Regeln (Schema und Schematron EN 16931 und XRechnung) prüft die CI mit dem KoSIT-Validator 1.6.3 und der Konfiguration XRechnung 3.0.2 (2026-08-31) an Beispielrechnungen und an Rechnungen aus den Demodaten, die ZUGFeRD-PDFs zusätzlich veraPDF auf PDF/A-3. Zur Laufzeit wird kein externer Dienst aufgerufen.
- Backend (Ext JS): Bestellung > Dokumente: neues Symbol „E-Rechnung (XML) herunterladen“ bei Rechnungen, Gutschriften und Stornorechnungen. Mail mit Beleg: die XML wird zusätzlich zur PDF angehängt, außer sie ist als ZUGFeRD in der PDF enthalten. Belege mit E-Rechnung lassen sich nicht löschen.
- Admin-API: `GET /v1/orders/{id}/documents/{documentId}/e-invoice` (Status, Gründe, Feld `pdf`: `zugferd`, `failed` oder leer) und `…/e-invoice/xml` (Datei). Im neuen Backend folgt die Anzeige mit C3b6 (Dokumente).
- Ablage: `documents/<hash>.xml` im privaten Dateisystem neben der PDF. Beide bleiben unverändert; Korrekturen laufen über Gutschrift oder Stornorechnung. Aufbewahrung nach § 14b UStG: die XML ist das Original der E-Rechnung (zu verifizieren: Archivierung außerhalb des Shops).
- Noch nicht umgesetzt: Empfang und Prüfung eingehender E-Rechnungen (Sache der Buchhaltung bzw. des ERP-Plugins); Kartenzahlungen mit Kartennummer (BG-18, siehe „Zahlungsarten“); Teilzahlungen; ZUGFeRD-Profil XRECHNUNG; Anhang an Mails des neuen Backends (C3b3).
- Rechtslage (keine Rechtsberatung; Stand der Recherche 2026-12-18):
  - § 14 Abs. 1 Satz 3 und 6 UStG: Eine elektronische Rechnung ist in einem strukturierten elektronischen Format ausgestellt, übermittelt und empfangen und ermöglicht die elektronische Verarbeitung; das Format muss der europäischen Norm für die elektronische Rechnungsstellung entsprechen (EN 16931) oder vereinbart sein und die Extraktion der Pflichtangaben ermöglichen. Quelle: <https://www.gesetze-im-internet.de/ustg_1980/__14.html>
  - § 14 Abs. 2 Satz 2 Nr. 1 UStG: Pflicht zur E-Rechnung bei Leistungen an einen anderen Unternehmer für dessen Unternehmen, wenn beide im Inland ansässig sind; nicht für steuerfreie Umsätze nach § 4 Nr. 8 bis 29 UStG. Leistungen an Verbraucher (B2C) sind nicht erfasst.
  - § 27 Abs. 38 UStG (Übergang): Für Umsätze 2025 und 2026 genügt bis 31.12.2026 eine sonstige Rechnung (Papier oder mit Zustimmung ein anderes elektronisches Format). Für Umsätze 2027 bis 31.12.2027, wenn der Gesamtumsatz (§ 19 Abs. 2 UStG) des Ausstellers im Vorjahr höchstens 800.000 € betrug, oder bei EDI-Verfahren. Ergebnis: Ausstellung ab 01.01.2027 Pflicht bei mehr als 800.000 € Vorjahresumsatz, ab 01.01.2028 für alle. Quelle: <https://www.gesetze-im-internet.de/ustg_1980/__27.html>
  - Empfang: ab 01.01.2025 ohne Übergangsregel; ein E-Mail-Postfach genügt (BMF-Schreiben vom 15.10.2024; Randnummer zu verifizieren, Server des BMF am 18.12.2026 nicht erreichbar). <https://www.bundesfinanzministerium.de/Content/DE/Downloads/BMF_Schreiben/Steuerarten/Umsatzsteuer/Umsatzsteuer-Anwendungserlass/2024-10-15-obligatorische-elektronische-rechnung.pdf>
  - Ausnahmen: Kleinbetragsrechnungen bis 250 € dürfen immer als sonstige Rechnung übermittelt werden (§ 33 UStDV, <https://www.gesetze-im-internet.de/ustdv_1980/__33.html>); ebenso Rechnungen von Kleinunternehmern (§ 34a UStDV, <https://www.gesetze-im-internet.de/ustdv_1980/__34a.html>); Fahrausweise (§ 34 UStDV, zu verifizieren). Der Shop erstellt die XML auch dann, wenn die Funktion eingeschaltet ist; ob der Versand ohne Pflicht die Zustimmung des Empfängers braucht (§ 14 Abs. 1 Satz 5 UStG), ist zu verifizieren.
  - Formate: XRechnung und ZUGFeRD ab Version 2.0.1 außer den Profilen MINIMUM und BASIC-WL erfüllen die Anforderungen; bei hybriden Formaten ist der XML-Teil führend (BMF-Schreiben vom 15.10.2024, Rn. 25, 30, 31, 32; zu verifizieren, siehe oben). Der Shop nutzt das Profil EN 16931.
  - Reverse Charge: Rechnungsangabe „Steuerschuldnerschaft des Leistungsempfängers“ nach § 14a Abs. 1 (Leistungen in anderen Mitgliedstaaten) und Abs. 5 (Leistungen nach § 13b Abs. 2 UStG). Quelle: <https://www.gesetze-im-internet.de/ustg_1980/__14a.html>
  - XRechnung 3.0 gilt laut KoSIT bis mindestens 31.07.2027; XRechnung 4.0 liegt als Vorversion vor (Stand 15.09.2026). <https://xeinkauf.de/xrechnung/versionen-und-bundles/>
- Fundstellen: `engine/Nuevo5/Components/EInvoice/` (`EInvoiceService`, `OrderInvoiceMapper`, `CiiWriter`, `InvoiceCalculator`, `InvoiceChecker`, `EInvoiceSettings`, `EInvoiceSettingsReader`, `ZugferdPdfWriter`), `engine/Shopware/Components/Document.php` (`render`, `saveDocument`: Nummer der Stornorechnung, `assignValues4x`: Reverse-Charge-Hinweis), `themes/Frontend/Bare/documents/index.tpl` (Block `document_index_info_reverse_charge`), `themes/Frontend/Bare/documents/index_sr.tpl`, `snippets/documents/index_sr.ini`, `engine/Shopware/Controllers/Backend/Order.php` (`openEInvoiceAction`, `deleteDocumentAction`, `addAttachments`), `themes/Backend/ExtJs/backend/order/view/list/document.js`, `engine/Nuevo5/AdminApi/Controller/OrderEInvoiceController.php`, `_sql/migrations/3090-e-invoice.php`, `_sql/migrations/3095-e-invoice-zugferd-reverse-charge.php`, `_sql/migrations/3165-e-invoice-payment-means.php`, `engine/Nuevo5/Components/EInvoice/PaymentMeans.php`, `engine/Nuevo5/Components/EInvoice/PaymentMeansResolver.php`, `.github/scripts/check-e-invoices.sh`, `.github/scripts/e-invoice-samples.php`, `tests/Unit/Components/EInvoice/`, `tests/Functional/Components/EInvoice/EInvoiceServiceTest.php`.
- Nettopreise: Ist „Netto-Bestellungen konsequent auf 2 Stellen runden“ eingeschaltet, rundet die Kasse die Steuer je Stück. Die E-Rechnung hat denselben Betrag. Weicht die Steuer dadurch um 1 Euro oder mehr von der Steuer der Summe ab, etwa bei mehreren Hundert Stück, entsteht keine E-Rechnung; schalte die Einstellung dann für neue Bestellungen aus.

### DATEV-Export

- Was: nuevo5 ist das Vorsystem der Buchhaltung und übergibt Rechnungen, Gutschriften und Stornorechnungen eines Zeitraums als DATEV-Buchungsstapel (EXTF, Version 700, Kategorie 21), optional mit den Debitoren im DATEV-Format „Debitoren/Kreditoren“ und den Beleg-PDFs als Belegpaket mit Beleglink je Buchung. Import, Prüfung und Festschreibung der Buchungen geschehen in der Buchhaltung. Ausführlich: [`datev-export.md`](./datev-export.md). Stand 2027-01-01 (in Arbeit, Vorschau).
- Standardmäßig aus. Einschalten im neuen Backend unter „DATEV-Einstellungen“. Rechte: Ressource `datev` mit `read`, `settings`, `preview`, `export`, `finalize`, `unlock` (Migration 3190).
- Einstellungen: Berater- und Mandantennummer, Wirtschaftsjahr, Sachkontenlänge, Kontenrahmen SKR 03 oder SKR 04 mit Vorbelegung aus den DATEV-Kontenrahmen 2026 (alle Konten sind Vorschläge mit Quelle; Hinweis oben auf der Seite, mit der Steuerberatung abzustimmen), Debitoren (Sammeldebitor, je Land, je Kundengruppe oder je Kunde), Konten je Steuerfall für Erlöse, Versand, Rabatte und Gutschriften, Mehrzweck- und Einzweckgutscheine, Rundung. Gutschriften standardmäßig als Minderung des Erlöskontos, wahlweise eigene Konten. An jedem Feld ein Info-Symbol mit Erklärung.
- Ablauf: Vorschau (Summen je Konto und Steuersatz, Fehler, Hinweise, fehlende Belegnummern), Probeexport, endgültiger Export. Alle drei laufen in Schritten in der gemeinsamen Hintergrundverarbeitung (Cronjob „Nuevo5BackgroundRuns“ oder `nuevo5:runs:work`) mit Fortschritt, Abbrechen und Hinweis, wenn kein Ausführer arbeitet; auf der Konsole ohne Zeitlimit (`nuevo5:datev:export`).
- Endgültiger Export: vermerkt die Belege als übergeben, damit sie nicht doppelt hinausgehen; in einer Transaktion, nur ohne Fehler und nur für abgeschlossene Zeiträume. Aufheben nur mit Recht `unlock` und Grund im Protokoll. Feld 21 des Kopfs (Festschreibung in DATEV) bleibt 0. Ein fertiger endgültiger Export lässt sich nicht löschen.
- Nachweis (seit 2027-01-01): beim endgültigen Export auf „Nachweis“. Er zeigt Dateien mit Prüfsummen, den Abgleich mit dem Shop je Belegart, nicht übergebene Belege, fehlende Nummern, Hinweise, aufgehobene und erneute Exporte und wer was heruntergeladen hat. Übergabeprotokoll als PDF, alle Belege als CSV; der Stand der Übergabe ändert sich später nicht. „Jetzt prüfen“ vergleicht Exportdateien sowie Nummer, Datum und Betrag der Belege mit heute.
- Datum auf dem Beleg: Es lässt sich beim Erstellen wählen. Für Zeitraum und Buchung gilt der Tag der Erstellung; Vorschau und Export weisen auf Abweichungen hin.
- Importbestätigung: Trage im Nachweis ein, was die Buchhaltung nach dem Import meldet. Abweichungen zeigt der Shop.
- OSS-Lieferschwelle (§ 3c Abs. 4 UStG): Summe aus den Belegen für Vorjahr und laufendes Jahr, einstellbare Schwelle und Warnstufe, Option „OSS freiwillig angewendet“; Warnung auf Export- und Einstellungsseite, auf der Startseite und in `nuevo5:datev:status`. Die Anzeige ändert die Steuerberechnung nicht.
- OSS-Steuerregeln: für jedes EU-Land außer Deutschland mit dem Normalsatz vorbelegt (EU-Kommission, Stand 13.07.2026), zunächst ausgeschaltet. Schalter „OSS anwenden“ mit Rückfrage; Tabelle mit Abweichungen und „Übernehmen“; ermäßigte Sätze nur als Vorschlag („je Ware prüfen“); eigene Regeln bleiben unverändert. Konsole `nuevo5:datev:oss-rules`.
- Keine Steuerberatung: Konten und Steuerfälle mit der Steuerberatung abstimmen.
- E-Rechnungen (seit 2026-12-31): Mit den Beleg-PDFs kommen eigenständige XML-Dateien, z. B. XRechnungen, in `E-Rechnungen_<Zeitraum>.zip`. ZUGFeRD-PDFs enthalten die XML bereits; fehlt so ein PDF, kommt die gespeicherte XML mit. Fehlende PDFs und XML melden Vorschau und Export am Beleg. Noch nicht mit DATEV hochgeladen; die Übergabe klärst du mit der Steuerberatung.
- Positionen (seit 2027-01-01): Jede Position eines Belegs ist eine eigene Buchung, mit Artikelnummer und Bezeichnung im Buchungstext. `Positionen_<Zeitraum>.csv` enthält alle Positionen, auch nicht gebuchte mit Betrag 0,00. Ab 90 000 Buchungen wird der Stapel zwischen zwei Belegen geteilt. Kläre mit der Steuerberatung, ob der Buchungstext ohne Kundennamen passt.

### JavaScript-Komprimierung der Themes

- Was: Ist die Komprimierung in den Theme-Einstellungen an, fasst der Theme-Compiler alle Skripte zusammen. Für die Skripte des Themes „Responsive“ nimmt er minimierte Kopien aus dem Release-Paket, alles andere (eigene Themes, Plugins, geänderte Dateien) komprimiert `matthiasmullie/minify` (1.3, MIT). Kommentare mit `/*!` bleiben erhalten.
- Kopien: `themes/Frontend/Responsive/javascript.min.json`, geschrieben von `npm run build` (oder `npm run theme-javascript`) in `admin-app/`, nicht eingecheckt. Zu jeder Datei steht die SHA-256-Prüfsumme der Quelle; passt sie nicht, gilt die Quelle. Ohne die Datei (Installation aus dem Repository) ist die Ausgabe wie vorher.
- Umbenannt sind nur lokale Variablen. Namen von Funktionen, Plugins, Optionen, Methoden und Ereignissen sowie die Reihenfolge der Dateien bleiben.
- Prüfung: `php .github/scripts/check-theme-javascript.php [<Verzeichnis>]` in der CI und vor dem Packen; `build/update/package.sh` bricht bei einem Paket ohne passende Kopien ab.
- flatpickr: `nuevo5.flatpickr.js` lädt die Bibliothek beim ersten Datumsfeld oder beim ersten Zugriff eines Skripts. Hinweise für Plugins: [`plugin-anpassen.md`](./plugin-anpassen.md), Abschnitt 6.
- Wo: Klassen `Shopware\Components\Theme\Compiler`, `Nuevo5\Components\Theme\MinifiedJavascript`, `Shopware\Components\Theme\Compressor\Js`; Konsolenbefehl `bin/console sw:theme:cache:generate`.
- Tests: `tests/Unit/Components/Theme/MinifiedJavascriptTest.php`, `admin-app/tests/theme-javascript.test.ts`, `themes/Frontend/Responsive/tests/nuevo5.flatpickr-spec.js`.

<a id="neutrale-storefront-und-mailtexte"></a>

### Niedrigster Preis der letzten 30 Tage

- Was (seit 2026-12-18, Roadmap R7): Bei jeder Preisermäßigung, die der Shop mit einem Streichpreis ankündigt, nennt die Storefront den niedrigsten Gesamtpreis der letzten 30 Tage vor der Ermäßigung (§ 11 PAngV). Text: „Niedrigster Preis der letzten 30 Tage: 19,99 € *“ (Textbaustein `priceLowest30DaysLabel`, Namensraum `frontend/detail/data`, Deutsch und Englisch).
- Rechtsgrundlagen (keine Rechtsberatung; Quellen): § 11 Abs. 1 bis 4 PAngV (https://www.gesetze-im-internet.de/pangv_2022/__11.html): Abs. 1 niedrigster Gesamtpreis der 30 Tage vor der Ermäßigung, Abs. 2 stufenweise Ermäßigung ohne Unterbrechung (Preis vor der ersten Stufe), Abs. 3 entsprechend bei Grundpreisangabe, Abs. 4 keine Geltung für individuelle Ermäßigungen und für schnell verderbliche Waren oder Waren mit kurzer Haltbarkeit. Unionsrecht: Art. 6a der Richtlinie 98/6/EG, eingefügt durch die Richtlinie (EU) 2019/2161 (Omnibus). EuGH, Urteil vom 26.09.2024, C-330/23 (Aldi Süd): Die Ermäßigung ist auf Grundlage des niedrigsten Preises der letzten 30 Tage zu berechnen; die Angabe nur im Kleingedruckten genügt nicht (Pressemitteilung Nr. 152/24 des Gerichtshofs).
- Wo: Produktseite (Block `frontend_detail_data_lowest_price_30_days`), Listing (`frontend_listing_box_article_price_lowest_30_days`, in `product-price.tpl` und `box-minimal.tpl`), Vergleich (`frontend_compare_lowest_price_30_days`); Klasse `price--lowest-30-days`. Nicht vom Farbwert abhängig; Schrift erbt die Farbe des Themes (Kontrast wie der übrige Preistext), keine Tooltips, normaler Text für Screenreader.
- Newsletter (seit 2026-12-20): Artikel mit Streichpreis in Newsletter-Kampagnen (Container „Artikel“ in `newsletter/container/article.tpl`, Textfassung `newsletter/alt/index.tpl` für Artikel und Empfehlungen) nennen darunter den niedrigsten Preis der letzten 30 Tage (gleicher Textbaustein). Die Artikel kommen über `sArticles::sGetPromotionById()` und damit über denselben Wert wie das Listing.
- Andere E-Mails (geprüft am 20.12.2026 an den Vorlagen in `_sql/install/latest.sql` und den späteren Migrationen): Keine mitgelieferte Mailvorlage zeigt einen Streichpreis. Bestellbestätigung und Statusmails (`sORDER`, `sORDERSTATEMAIL*`) nennen den vereinbarten Preis, keine beworbene Ermäßigung; Benachrichtigung „wieder lieferbar“ (`sARTICLEAVAILABLE`), Weiterempfehlung (`sTELLAFRIEND`), Bewertungs- und Bestandsmails zeigen keinen Preis. Merkzettel- oder Erinnerungsmails gibt es im Kern nicht. Dort ist deshalb nichts ergänzt. Wer eine Mailvorlage um einen Streichpreis erweitert, muss den niedrigsten Preis selbst ergänzen (in Mails ohne Artikeldaten des Shops steht kein Wert zur Verfügung).
- Produktexporte (seit 2026-12-20): Variablen `{$sArticle.nuevo5_lowest_price_30_days}` (brutto) und `{$sArticle.nuevo5_lowest_netprice_30_days}` (netto), umgerechnet wie `price` und `netprice` der Zeile (Kundengruppe, Rabatte, Währung des Exports). Nur bei Zeilen mit Streichpreis (`pseudoprice` über `price`) und belastbarem Verlauf, sonst nicht gesetzt (in Vorlagen mit `{if $sArticle.nuevo5_lowest_price_30_days}` abfragen). Die mitgelieferten Vorlagen (Google) sind nicht geändert: Sie geben keinen Streichpreis aus; welches Feld eine Preissuchmaschine für den Referenzpreis vorsieht, ist je Anbieter zu klären (zu verifizieren). Bei Varianten-Export „nur Hauptartikel“ gilt der Wert der Hauptvariante. Technik: `sExport::sCreateSql()` liefert zusätzlich `nuevo5_base_price` und `nuevo5_price_group`; die Werte setzt `Nuevo5\Components\ProductExport\ProductExportLegalData` am Ereignis `Shopware_Modules_Export_ExportResult_Filter_Fixed` (eine Abfrage je 50 Zeilen).
- Ausnahme für schnell verderbliche Waren (seit 2026-12-20, § 11 Abs. 4 Nr. 2 PAngV): Die Pflicht gilt nicht für Preisermäßigungen schnell verderblicher Waren oder von Waren mit kurzer Haltbarkeit, wenn der Preis wegen drohenden Verderbs oder drohenden Ablaufs der Haltbarkeit herabgesetzt wird und dies für Verbraucher in geeigneter Weise kenntlich gemacht wird (Wortlaut geprüft auf gesetze-im-internet.de am 20.12.2026). Umsetzung: Freitextfeld „Preisermäßigung wegen Verderb oder Haltbarkeit: Hinweis“ (`nuevo5_perishable_notice`, Migration 3170, übersetzbar) je Variante; im neuen Backend auf der Artikelseite im Reiter „Rechtliche Angaben“ (Hauptvariante; Admin-API `PUT /v1/articles/{id}/legal`, Feld `perishableNotice`), im Ext-JS-Backend unter den Freitextfeldern. Ist es gefüllt, zeigt der Shop bei einem Streichpreis statt des niedrigsten Preises den Hinweis (Produktseite, Listing, Vergleich, Newsletter; Schlüssel `perishableNotice`, Klasse `price--perishable-notice`), die Prozentangabe bleibt wie im Kern vom Streichpreis berechnet, und die Exporte lassen den niedrigsten Preis weg (der Hinweis steht dort als `{$sArticle.nuevo5_perishable_notice}`). Das Feld nur bei Ermäßigungen aus diesem Grund füllen und nach der Aktion leeren; ob eine Ware darunter fällt und ob der Hinweis „in geeigneter Weise“ kenntlich macht, verantwortet der Betreiber (keine Rechtsberatung). Variantenartikel: Der Hinweis gilt je Variante; die Artikelseite pflegt nur die Hauptvariante.
- Aufzeichnung: Tabelle `s_nuevo5_price_history` (Migration 3070), eine Zeile je Preisintervall von Variante, Kundengruppe und Staffelstufe. Änderungen über die Modelle (Backend, REST-API, Import über Modelle) werden sofort erfasst (`PriceHistorySubscriber`). Alles, was direkt in `s_articles_prices` schreibt, erfasst der Cronjob „Nuevo5PriceHistory“ (stündlich; Zeitpunkt = Erkennung). Der Cronjob muss laufen (Backend-Menüpfad zu verifizieren). Wird ein Preis gelöscht, endet sein Intervall.
- Berechnung: Bei einer Preissenkung gilt der niedrigste Preis in den 30 Tagen vor dem Beginn der Senkung. Folgt innerhalb von 30 Tagen eine weitere Senkung desselben Preises, setzt sich die Reihe fort und der Referenzzeitraum bleibt vor der ersten Stufe (§ 11 Abs. 2 PAngV; die 30-Tage-Grenze für „ohne Unterbrechung“ ist unsere Auslegung, zu verifizieren). Eine Preiserhöhung unterbricht die Reihe. Ohne Preissenkung (nur Streichpreis gesetzt) zählt der niedrigste Preis der 30 Tage bis jetzt, einschließlich des aktuellen Preises. Der Wert wird mit demselben Faktor wie der angezeigte Preis umgerechnet (Steuer, Rabatt der Kundengruppe, Währung).
- Prozentangabe: Der Prozentwert der Ermäßigung (`pseudopricePercent`) wird vom niedrigsten Preis der letzten 30 Tage berechnet (EuGH C-330/23). Liegt der Preis nicht darunter, entfällt die Prozentangabe; der Streichpreis selbst bleibt sichtbar. Ob ein Streichpreis, der nicht dem Referenzpreis entspricht (z. B. UVP), zulässig ist, ist zu verifizieren (Betreiber).
- Kein Wert, wenn: kein Verlauf vorliegt, der Verlauf kürzer als 30 Tage ist (Preise bei Einführung sind „Ausgangswerte“; für 30 Tage ab Einführung zeigt der Shop nichts), der Preis als „ab“-Preis angezeigt wird (Varianten im Listing), der Verlauf den aktuellen Preis nicht kennt (Cronjob noch nicht gelaufen). Dann bleibt das von Hand gepflegte Feld „vorher“ (`regulation_price`) wie bisher sichtbar.
- Staffelpreise: Gezeigt wird der Wert für die Staffelstufe des angezeigten Preises (Stufe 1); die Preistabelle bei Staffelpreisen zeigt keinen Referenzwert (zu verifizieren, ob nötig).
- Leistung: Im Listing eine Abfrage je Seite für alle Artikel mit Streichpreis (Ereignis `Legacy_Struct_Converter_Convert_List_Product_List`), Ergebnis im Speicher der Anfrage. Seiten im HTTP-Cache zeigen den Stand beim Rendern; der Referenzwert ändert sich mit dem Zeitablauf (Fenster wandert), bis zur Auffrischung des Caches ist das zu beachten (zu verifizieren: Cache-Dauer).
- Bereinigung: Der Cronjob löscht Zeilen, die mehr als 31 Tage vor dem Beginn des Referenzzeitraums des aktuellen Preises endeten.
- Abschalten: `config.php`: `'nuevo5_price_history' => ['display' => false]` (Anzeige im Shop und im Newsletter, Hinweis bei verderblichen Waren und die Export-Variablen; die Aufzeichnung läuft weiter). Standard: an (die Pflicht gilt bereits; abweichend von der Regel „Phase R standardmäßig aus“, Entscheidung der Projektleitung offen).
- Nicht umgesetzt (offen): individuelle Ermäßigungen (Abs. 4 Nr. 1, im Shop nicht vorhanden), Spalten für den Referenzpreis in den mitgelieferten Exportvorlagen (Feldnamen der Preissuchmaschinen zu verifizieren), Business-Kundengruppen (Nettopreise; ob die Pflicht dort gilt, zu verifizieren: § 11 PAngV betrifft Preise gegenüber Verbrauchern), Warenkorb und Bestellbestätigung.
- Fundstellen: `engine/Nuevo5/Components/PriceHistory/` (`PriceHistoryRecorder`, `PriceHistorySynchronizer`, `LowestPriceProvider`, `PriceHistorySubscriber`, `LowestPriceSubscriber`, `PriceHistoryCronSubscriber`), `_sql/migrations/3070-add-price-history.php`, `engine/Shopware/Components/Compatibility/LegacyStructConverter.php`, `engine/Shopware/Configs/Default.php`, `tests/Functional/Nuevo5/PriceHistory/PriceHistoryTest.php`, `tests/Unit/Components/PriceHistory/LowestPriceSubscriberTest.php`; Ausnahme, Newsletter und Exporte: `_sql/migrations/3170-perishable-price-notice.php`, `engine/Nuevo5/Components/ProductExport/ProductExportLegalData.php`, `engine/Shopware/Core/sExport.php`, `themes/Frontend/Bare/newsletter/container/article.tpl`, `themes/Frontend/Bare/newsletter/alt/index.tpl`, `tests/Unit/Components/ProductExport/ProductExportLegalDataTest.php`, `tests/Functional/Nuevo5/ProductExport/ProductExportLegalDataTest.php`.

### Neutrale Storefront- und Mailtexte

- Was: Der Footer der Storefront zeigt „Realisiert mit nuevo5“ und nicht mehr die Bildmarke der shopware AG. Das Newsletter-Copyright nennt den eigenen Shop („© Shopname“). Der Zusatztext der Zahlungsart Rechnung und die Formular-Mails (z. B. Kontakt, Rückgabe) nennen kein „Shopware“ mehr; die Formular-Mails nutzen `{sShopname}`. Der vorbelegte Shopname heißt „nuevo5 Demo“ statt „Shopware Demo“; er gilt nur, solange unter Einstellungen > Grundeinstellungen > Shopeinstellungen kein eigener Name eingetragen ist (der Installer trägt dort den eingegebenen Namen ein).
- Mailvorschau: Die Beispieldaten der Vorschau und der Testmails (Bestellung, Bewertung, Belege) laden kein Bild mehr von shopwaredemo.de, sondern das Platzhalterbild des Themes; Beispielfirma ist „Muster GmbH“.
- Ändern: Footer-Text unter Einstellungen > Textbausteine (`frontend/index/footer`, `IndexCopyright`), Rechnungstext unter Einstellungen > Zahlungsarten > Rechnung.
- Bestehende Shops: Migrationen 3004 bis 3006 ändern nur Werte, die noch der Auslieferung entsprechen; Textbausteine nur, wenn sie nicht selbst bearbeitet wurden. Eigene Texte bleiben.
- Grenzen: Die alten Demodaten (`_sql/demo/latest.sql`) setzen beim Import einen Teil der alten Texte wieder (Textbausteine, Rechnungstext); ihre Formular-Mails sind seit 2026-12-12 neutral. Der Rest wird mit den eigenen Demodaten behoben. Der relative Bildpfad der Mailvorschau zeigt in Testmails und bei Installation in einem Unterverzeichnis ggf. kein Bild (ohne externe Ladung). Ausgabe im Browser und im versendeten Newsletter zu verifizieren.
- Fundstellen: `themes/Frontend/Bare/frontend/index/footer.tpl`, `snippets/frontend/index/footer.ini`, `snippets/newsletter/alt/index.ini`, `snippets/newsletter/index/footer.ini`, `_sql/migrations/3004-neutral-mail-preview-data.php`, `_sql/migrations/3005-neutral-storefront-texts.php`, `_sql/migrations/3006-neutral-shop-name.php`, `tests/Unit/NeutralBrandingTest.php`.

<a id="neutrale-backend-texte"></a>

### Neutrale Backend-Texte

- Was: Sichtbare Texte im Backend nennen nicht mehr „Shopware“. Produktname „nuevo5“ (klein, auch am Satzanfang): Browser-Titel und Anmeldung („nuevo5 – Backend“, „nuevo5 Backend-Login“), Ladeanzeige beim Start, Menü „Über nuevo5“, Einrichtungsassistent (Titel, Schließen-Hinweis, Begrüßung, Kachel „nuevo5-Dokumentation“), Systeminfo („nuevo5-Dateien“, „nuevo5-Verzeichnisse“, PHP-Versionshinweis), Update-Hinweise von SwagUpdate („Eine neue Version von nuevo5 ist verfügbar“).
- Neutral umformuliert: Performance-Modul (Hilfetexte, „Konfiguration“, „eingebaute Statistiken“), Namen im Cache-Bereich („Configuration“, „Templates“, „Theme“, „Hook proxies“), Fehlerfenster „Fehlerbericht“, Baumwurzel in Kategorien, Blog und Performance-Einstellungen „Root“, Banner-Linkziel „Intern“, Beispiel im Hersteller-Formular „Muster GmbH“, Hinweise zu Emotion-Templates, Kundennummer, Desktop-Benachrichtigungen, Plugin-Kompatibilität, Theme-Manager („Verfügbare Themes“), Systemprüfung (`mod_rewrite`, suhosin).
- Einstellungen und Plugins: Grundeinstellungen „Kundennummern automatisch vergeben“, „shopware.php aus URL entfernen“, „Login-Cookie (SLT) erstellen“, Beschreibungen zu ähnlichen Artikeln und zur PLZ-Reihenfolge (Deutsch und Englisch); Kern-Plugins „Marketing-Aggregatfunktionen“, „Such- und SEO-Index“, „Auto-Update“ und die Beschreibung von „Payment Methods“.
- Bleibt: Systeminfo führt die Basisversion als „Basis: Shopware“ mit der Versionsnummer 5.7.20 (Herkunftsangabe; eine eigene nuevo5-Version gibt es noch nicht). Der Dialog „Über nuevo5“ behält Urheber-, Herkunfts- und Markenhinweise. Technische Namen bleiben (Snippet-Namen wie `AboutShopware`, Einstellungsnamen, `shopware.php`, CSS-Klassen, Ext-JS-Klassen).
- Seit 2026-12-12 auch ohne „Shopware“: Versionsnamen im Plugin-Manager, Lizenzformular und Update-Assistenten sowie Forum-, PayPal- und Demodaten-Teile des Einrichtungsassistenten (siehe [Sichtbare Texte ohne „Shopware“](#sichtbare-texte-ohne-shopware)); Texte zu Store, Konto und Lizenzen nennen den nuevo5-Store bzw. ein nuevo5-Konto (siehe [Store-Texte für den nuevo5-Store](#store-texte-nuevo5)).
- Bestehende Shops: Migration 3007 ändert Textbausteine nur, solange sie dem ausgelieferten Wert entsprechen und nicht selbst bearbeitet wurden (`dirty = 0`), gebunden an die Sprache (de_DE, en_GB). Menüname, Einstellungen, Übersetzungen und Plugin-Namen ändert sie ebenfalls nur bei unverändertem Auslieferungswert. Eigene Texte bleiben. Nach der Migration den Cache leeren (Einstellungen > Caches/Performance).
- Für Plugin-Anbieter: Snippet-Namen und Namespaces sind unverändert. Wer Texte wie den Fenstertitel (`backend/base/header/title`) oder `title/login` prüft oder überschreibt, sieht die neuen Werte. Mink-Tests warten auf „nuevo5 Backend“ bzw. „Fehlerbericht“.
- Grenzen: Installer, Updater und Konsole sind seit 2026-12-12 umgestellt (siehe [Sichtbare Texte ohne „Shopware“](#sichtbare-texte-ohne-shopware)). Das Menü-Icon „Über nuevo5“ (`sprite-shopware-logo`, `misc--about-shopware`) zeigt seit 2026-12-12 das nuevo5-Signet (siehe [Neutrale Grafiken](#neutrale-grafiken)). Darstellung im Backend ist im Browser zu verifizieren.
- Fundstellen: 15 Dateien unter `snippets/backend/`, `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini`, `themes/Backend/ExtJs/backend/index/header.tpl`, `themes/Backend/ExtJs/backend/index/auth.tpl`, `engine/Library/ExtJs/locale/ext-lang-de.js`, `engine/Library/ExtJs/locale/ext-lang-en_GB.js`, `engine/Shopware/Components/CacheManager.php`, `engine/Shopware/Controllers/Backend/Systeminfo.php`, `engine/Shopware/Controllers/Backend/Category.php`, `engine/Shopware/Components/Check/Data/System.xml`, `engine/Shopware/Plugins/Default/**/Bootstrap.php`, `_sql/migrations/3007-neutral-backend-texts.php`, `tests/Unit/NeutralBrandingTest.php` (Ausnahmeliste `SNIPPETS_KEPT`).

### Neutrale Grafiken

- Was: Logos der shopware AG und Logos Dritter sind durch eigene Grafiken in gleicher Größe ersetzt. Logo nach den CI-Vorlagen des Projekts: Signet (Petrol `#0B6E69`, weißer Bogen, Punkt in HQ-Orange `#D33B07` mit weißem Ring) und Wortmarke „nuevo5“ in Space Grotesk Bold. Varianten: hell (Wortmarke `#0F2524`, „5“ `#D33B07`; Storefront), dunkel (auf `#0F2524`: weiß, „5“ `#FF8A5B`; Dialog „Über nuevo5“), farbig (auf Petrol und anderen Farben: Signet invertiert, Wortmarke und „5“ weiß; Installer, Updater, Einrichtungsassistent).
- Wo das Logo erscheint: Installer und Updater (Kopfzeile, Favicon), Backend (Anmeldung, Hauptmenü, Desktop-Wasserzeichen, Dialog „Über nuevo5“, Einrichtungsassistent, Werkzeugleiste, Menü-Icon „Über nuevo5“, Favicon), Theme `Responsive` (Standard-Logo für Desktop/Tablet und Smartphone, Favicon, Apple-Touch-Icon, Windows-Kachel, Vorschaubild im Theme-Manager).
- Logos Dritter: Anmeldeseite zeigt neutrale Icons statt der Browser-Logos (Hinweis auf Google Chrome und Warnung für alte Internet-Explorer-Versionen bleiben als Text); der PayPal-Schritt des Einrichtungsassistenten zeigt „PayPal“ als Text; die Teilen-Links im Blog zeigen „Twitter“ und „Facebook“ als Text (Blöcke `frontend_blog_bookmarks_twitter`/`…_facebook` unverändert, neue Klasse `blog--bookmark-text`); der Teaser für Einkaufswelten-Vorlagen ist eine neutrale Grafik ohne Fotos; das Plugin-Siegel „zertifiziert“ ist ein neutrales Häkchen.
- Icon-Schrift des Themes `Responsive`: `icon--shopware` bzw. `@sw-icon-shopware` gibt kein Zeichen mehr aus. Seit 2026-12-12 sind in `shopware.ttf`, `shopware.woff` und `shopware.svg` alle 69 Glyphen mit Logos und Marken leer (Signet der shopware AG, soziale Netzwerke und andere Dienste wie Facebook, Twitter, Xing, YouTube, PayPal, Skype, Creative-Commons-Zeichen, Glyphe `danielbruce`). Codepunkte, Klassen und Less-Variablen bleiben; die Zeichen sind unsichtbar. Der Kern nutzt keine dieser Glyphen. `shopware.woff2` ist entfernt, Browser laden WOFF bzw. TTF. Neu erzeugen: `php build/branding/empty-icon-font-glyphs.php` (Liste `MARK_GLYPHS` im Skript).
- Icon-Schrift `scc.woff` (Backend und Installer/Updater, Export mit Logos Dritter, Lizenz nicht belegt) ist entfernt. Installer und Updater zeigen Pfeile, Häkchen, Kreuz und das Hinweissymbol als Zeichen der Systemschriften (`recovery/common/assets/styles/icons.css`, `style.css`); der Knopf „Datenbank importieren“ hat kein Symbol mehr; der Einrichtungsassistent zeigt das Häkchen ebenso. Darstellung je Betriebssystem im Browser zu verifizieren.
- Installer und Updater: Kopfzeile, Knöpfe, Links, Fortschrittsbalken und Auswahlfelder in Petrol `#0B6E69` bzw. `#095C58` statt Blau, Überschriften `#0F2524`.
- Backend-Icon-Sprites (Fugue Icons, CC BY 3.0, Namensnennung in `THIRD-PARTY-NOTICES.md` Abschnitt 1c): Symbole mit Logos sind leer (Android, Facebook, Twitter, Tumblr, Bluetooth, Creative Commons, Linux, Mac OS, YouTube, Flickr, Instagram, Windows, USB-Logo) bzw. als neutrale Dokumentsymbole ohne Programm-Logo gezeichnet (PDF, Office-Formate, Flash, Illustrator, Photoshop, PHP, Visual Studio). Die Taste „apple“ zeigt das Befehlszeichen ⌘. Gerätesymbole der Einkaufswelten (`sprite-imac`, `sprite-ipad--*`, `sprite-iphone--*`) sind eigene Grafiken. CSS-Klassen bleiben.
- Weitere eigene Grafiken: Symbole der Standard-Plugins im Plugin-Manager (`plugin.png`, Buchstabe auf Petrol), Teaser „Import/Export“ und „Migration“, Bilder des Update-Assistenten, Platzhalter für Medien im Editor (TinyMCE) und Symbol/Platzhalter der Medienauswahl im Editor. Entfernt: ungenutzte Bildschirmfotos `themes/Backend/ExtJs/backend/_resources/images/customer_stream/*.jpg`.
- Captcha-Schrift `captcha.ttf` (Inter, SIL OFL 1.1): Lizenztext liegt daneben (`captcha-OFL.txt`).
- Für Theme- und Plugin-Anbieter: Dateinamen und Abmessungen sind unverändert; neue Dateien `nuevo5-menu-logo.png` und `nuevo5-desktop-watermark.png` unter `themes/Backend/ExtJs/backend/_resources/resources/themes/images/shopware-ui/`. Wer `@sw-icon-shopware` nutzt, erhält ein leeres Zeichen.
- Betreiber: Eigene Logos und Favicons im Theme-Manager bleiben unberührt; die mitgelieferten sind nur Voreinstellungen. Darstellung (Backend, Storefront, Blog) nach dem Kompilieren des Themes im Browser zu verifizieren.
- Neu erzeugen: `php build/branding/generate-neutral-images.php` (benötigt `ext-gd` mit FreeType, PNG, JPEG und GIF; mehrfach ausführbar, Ergebnis gleich). Quellen: `build/branding/nuevo5-signet.svg`, Schrift `build/branding/fonts/SpaceGrotesk-Bold.ttf` (SIL OFL 1.1, `build/branding/fonts/OFL.txt`), Texte in Open Sans (Apache-2.0, `LICENSES/Apache-2.0.txt`). Farben und Varianten stehen als Konstanten im Skript (`SIGNET_STANDARD`, `SIGNET_INVERTED`, `logoMaster()`).
- Rechtlich: „Shopware“ ist eine Marke der shopware AG; das Projekt ist kein offizielles Produkt (Hinweis in `README.md`). Keine Rechtsberatung; offene Fragen zu Fremdgrafiken (Icon-Sätze, Schriften) liegen bei der Projektleitung.
- Fundstellen: `build/branding/generate-neutral-images.php`, `build/branding/nuevo5-signet.svg`, `build/branding/fonts/`, `themes/Backend/ExtJs/backend/_resources/resources/themes/stylesheets/shopware-ui/widgets/_viewport.scss`, `…/variables/_viewport.scss`, `…/resources/css/ext-all.css`, `…/resources/css/core-icon-set-new.css`, `themes/Backend/ExtJs/backend/first_run_wizard/template/start.tpl`, `themes/Frontend/Bare/frontend/blog/bookmarks.tpl`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/blog.less`, `…/_variables/icons.less`, `…/src/fonts/shopware.svg`, `…/src/fonts/captcha-OFL.txt`, `…/src/less/_components/icon-set.less`, `build/branding/empty-icon-font-glyphs.php`, `recovery/common/assets/styles/icons.css`, `recovery/common/assets/styles/style.css`, `…/stylesheets/shopware-ui/_fonts.scss`, `…/stylesheets/shopware-ui/modules/_first_run_wizard.scss`, `THIRD-PARTY-NOTICES.md`, `tests/Unit/NeutralBrandingTest.php`.

<a id="ext-js-nur-als-gpl-build"></a>

### Ext JS nur als GPL-Build

- Was: Das Backend lädt immer `ExtJs/ext-all.js`. Diese Datei trägt den Dateikopf der GPL-3.0 (Lizenz von Ext JS in diesem Projekt). Der Entwickler-Build `ext-all-dev.js` trug den Dateikopf der kommerziellen Lizenz von Sencha („licensed commercially“) und ist entfernt, ebenso `engine/Library/ExtJs/bootstrap.js`, das auf `localhost` den Entwickler-Build nachlud und im Kern nicht verwendet wurde.
- Einstellung: `extjs.developer_mode` in `config.php` bleibt aus Kompatibilitätsgründen erhalten, hat aber keine Wirkung mehr. Lesbare Fehlermeldungen und Code-Dokumentation des Entwickler-Builds entfallen damit.
- Für Plugin-Anbieter: Wer `ext-all-dev.js` oder `bootstrap.js` direkt eingebunden hat, bindet `ExtJs/ext-all.js` ein.
- Update bestehender Installationen: Die Dateien verschwinden mit dem Update, sofern die Aufräumliste des Updaters sie enthält (wird beim Release aus der Git-Historie erzeugt, zu verifizieren).
- Fundstellen: `themes/Backend/ExtJs/backend/base/header.tpl`, `engine/Shopware/Configs/Default.php`, `THIRD-PARTY-NOTICES.md` (Abschnitt 1), `tests/Unit/NeutralBrandingTest.php`.

### Installer-Lizenzschritt

- Was: Der Schritt „Lizenz“ zeigt die lokale `license.txt` statt der von `api.shopware.com` geladenen AGB der shopware AG. Eine Zustimmung ist nicht nötig (AGPLv3 §§ 9, 10). Der Schritt „Shopware-Lizenz“ (Lizenzschlüssel kommerzieller Editionen) entfällt; alte Links auf `/edition/` führen zur Konfiguration (Weiterleitung in `app.php`, Verhalten zu verifizieren).
- Wo: Installer, Route `/license`. Texte in acht Sprachen: `recovery/install/data/lang/` (de, en, es, fr, it, nl, pl, pt).
- Hinweis: Übersetzungen für nl, it, fr, es, pt, pl sind gegenzulesen.
- Fundstellen: `recovery/install/src/app.php` (Route `/license`, Route `/edition/`), `recovery/install/templates/license.php`, `recovery/install/data/lang/*.php`. Entfernt: `recovery/install/templates/edition.php`.

### Backend-Infodialog

- Was: Der Dialog „Über …“ nennt Projektname mit Basisversion, Lizenz, Gewährleistungsausschluss, Urheber, Link zum Quellcode und Markenhinweis (AGPLv3 §§ 5 d und 13). Der Zweig für kommerzielle Editionen der shopware AG entfällt. Fußzeile: „© shopware AG und Mitwirkende · Änderungen © HQ GmbH und Mitwirkende“.
- Wo: Backend, Dialog „Über …“ (genauer Aufruf im Menü zu verifizieren). Link der Fußzeile: `https://github.com/HQ-GmbH/nuevo5`.
- Rechtlich: Die Änderung an dieser Ext-JS-basierten Datei steht unter GPL-3.0. Der Dialog darf nicht entfernt werden, weil er Pflichthinweise trägt (siehe `.github/PROGRAMMIERANWEISUNGEN.md`).
- Fundstellen: `themes/Backend/ExtJs/backend/index/controller/main.js` (`aboutWindow`, Snippet `about/footer`), Migration 3001 (Fußzeile bei bestehenden Shops).

<a id="links-auf-nuevo5de"></a>

### Links auf nuevo5.de

- Was: Links auf Websites der shopware AG (Forum, Wiki, Store, Konto, AGB, Update-API, Issue-Tracker) zeigen auf die Projekt-Website oder sind entfernt. Ziele: `https://www.nuevo5.de/` (Startseite), `https://www.nuevo5.de/aktuelles/` (Neuigkeiten, Sicherheitshinweise). Andere Seiten gibt es auf nuevo5.de derzeit nicht. Forum, Hilfe und Fragen (zuerst `https://www.nuevo5.de/#mitwirken`) führen seit Migration 3013 zu den GitHub-Discussions (siehe [Sichtbare Texte ohne „Shopware“](#sichtbare-texte-ohne-shopware)).
- Entfernt (Text bleibt, nur der Link fällt weg): Links auf Konto, Store, AGB und Sicherheits-Plugin der shopware AG in Texten des Plugin-Managers, des Einrichtungsassistenten, der Lizenzhinweise und von SwagUpdate. Diese Funktionen sind ohne Store bzw. Update abgeschaltet.
- Auf nuevo5.de umgestellt: Kacheln Forum/Store/Konto des Einrichtungsassistenten (nur bei eingeschaltetem Store sichtbar), „Passwort vergessen“, „Registrieren“, Herstellerkontakt im Plugin-Manager, Produkttour des Update-Assistenten, Menü „Zum Forum“, Support und Link der Standard-Plugins, Abschluss-Text des Installers (ohne Telefonnummer und E-Mail der shopware AG), Sicherheitsupdate-Fenster (`/aktuelles/`).
- Einstellungen: „SEO-Follow Backlinks“ (`seobacklinkwhitelist`) enthält `www.nuevo5.de`; die Update-API-Adressen sind leer.
- Bleibt: Herkunftsangaben (Copyright, `@license`, `@link` in Dateiköpfen, Autor „shopware AG“ der Standard-Plugins, Plugin-Angaben im TinyMCE-Plugin `media_selection`), `THIRD-PARTY-NOTICES.md`, `license.txt`, `UPGRADE-*.md`, alte Migrationen und Code-Kommentare (`Shopware.Notification.js`, `_variables/icons.less`).
- Bestehende Shops: Migration 3011 ändert nur genau ausgelieferte Werte. Textbausteine nur bei `dirty = 0`, Plugins nur mit Autor „shopware AG“, gespeicherte Werte der Grundeinstellungen (`s_core_config_values`) nicht. Wer „SEO-Follow Backlinks“ selbst gespeichert hat, behält den alten Wert.
- Hinweis: Die Startseite nuevo5.de enthält noch keine Anleitung für Store, Konto oder Passwort; die betroffenen Links erscheinen nur bei eingeschaltetem Store (`store.enabled`).
- Fundstellen: `_sql/migrations/3011-links-to-nuevo5.php`, `_sql/install/latest.sql`, `_sql/demo/latest.sql`, `recovery/install/data/lang/*.php`, `recovery/install/data/sql/en.sql`, `snippets/backend/first_run_wizard/main.ini`, `snippets/backend/plugin_manager/translation.ini`, `snippets/backend/plugin_manager/exceptions.ini`, `snippets/backend/update_wizard/translation.ini`, `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini`, `engine/Library/ExtJs/locale/ext-lang-de.js`, `engine/Library/ExtJs/locale/ext-lang-en_GB.js`, Templates unter `themes/Backend/ExtJs/backend/plugin_manager/`, `first_run_wizard/view/main/finish.js`, `update_wizard/view/start.js`, `tests/Functional/_sql/migrations/Migrations_Migration3011Test.php`, `tests/Unit/NeutralBrandingTest.php` (`testNoLinksToShopwareDomains`).

<a id="sichtbare-texte-ohne-shopware"></a>

### Sichtbare Texte ohne „Shopware“

- Was: Keine Oberfläche nennt mehr „Shopware“, wo Nutzer es sehen: Backend (Textbausteine und Ext-JS-Vorgaben), Storefront, Installer und Updater in allen Sprachen, Konsole, installierte Daten (Menü, Einstellungen, Plugin-Namen, Mail- und Belegvorlagen, Shopseiten). Wo „Shopware“ für die Software stand, steht „nuevo5“; wo es um Dienste der shopware AG ging, ist der Text neutral.
- Beispiele (Deutsch): Update-Prüfung „Du nutzt nuevo5, freie Software unter der AGPL-3.0.“ statt „Sie benutzen die Shopware CE.“; Lizenz-Info „Version“/„Revision“; Kachel „Fragen und Austausch“ statt „Shopware-Forum“; Plugin-Manager „Das Plugin benötigt mindestens Version %s.“, „Premium-Plugins“, Sicherheitsmodus „alle Plugins, die nicht mit nuevo5 ausgeliefert werden“; Update-Assistent „Neu in Version 5“; Installer „Deine nuevo5-Installation“, „Herzlich Willkommen bei nuevo5“; Updater-Titel „nuevo5 - Update Script“; Hilfe zur Kundennummer nennt die Grundeinstellung „Kundennummern automatisch vergeben“; Demodaten-Hinweis kurz und neutral (Nutzungsbedingungen des Anbieters, nur zum Testen).
- Konsole: `bin/console` meldet sich als „nuevo5“, der Kommandozeilen-Installer als „nuevo5 Installer“, der Updater als „nuevo5 Update“; Beschreibungen und Optionen der Befehle nennen „nuevo5“ oder sind neutral. Befehlsnamen (`sw:*`) und Optionsnamen (`--shopware-version`) bleiben.
- Links: Forum, Onlinehilfe und Fragen führen zu den [GitHub-Discussions](https://github.com/HQ-GmbH/nuevo5/discussions), Fragen gezielt in die Kategorie [Q&A](https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a): Kachel im Einrichtungsassistenten, Menü „Zum Forum“ und „Onlinehilfe aufrufen“, Begrüßung im Installer, FAQ- und Hilfe-Links des Plugin-Managers. Fehler gehören in die [Issues](https://github.com/HQ-GmbH/nuevo5/issues) („Feedback senden“); Sicherheitslücken nie öffentlich, sondern wie in `SECURITY.md` beschrieben (die Issue-Auswahl verweist darauf). Sicherheitshinweise bleiben auf `https://www.nuevo5.de/aktuelles/`, Dokumentationslinks auf der README.
- Bleibt (begründet in den Ausnahmelisten der Tests): Copyright der shopware AG im Infodialog, Autor der Themes Bare/Responsive und der Standard-Plugins, „Basis: Shopware“ in der Systeminfo (Herkunftsangaben); Dateiköpfe, `license.txt`, `THIRD-PARTY-NOTICES.md`, README-Hinweis; technische Namen (Namespaces, Klassen, Events, Smarty-Blöcke, Snippet-Namespaces und -Namen, Konfigschlüssel, Header, Cookies, `shopware.php`, CSS-Klassen, REST-Realm „Shopware REST-API“ der Digest-Anmeldung) bis zur Umstellung in D6; Entwicklerhinweise zu veralteten Schnittstellen und interne Fehlermeldungen mit Klassen- oder Parameternamen; Code-Kommentare, `UPGRADE-*.md`, alte Migrationen; Umgebungsvariablen `SHOPWARE_*`, Konsolenbefehle `sw:*`, Standardwert `shopware` für den Datenbanknamen (nur ohne Angabe in der `config.php`), Lizenzkopf in Vorlagen für erzeugte Dateien (`sw:generate:migration`, Attribut-Modelle). Die Installationsdaten `_sql/install/latest.sql` enthalten noch Upstream-Werte, die die Migrationen 3000 bis 3013 bei jeder Installation ersetzen; geprüft wird das Ergebnis.
- Bestehende Shops: Migration 3013 ändert 61 Textbausteine nur, solange sie genau dem ausgelieferten Wert entsprechen, nicht selbst bearbeitet wurden (`dirty = 0`) und zur Sprache passen (de_DE, en_GB), und die Menüeinträge „Zum Forum“ und „Onlinehilfe aufrufen“ nur mit dem Wert der Installation bzw. der Migrationen 3001 und 3011. Danach Cache leeren und Backend neu laden.
- Seit 01.01.2027 heißt auch alles Übrige nuevo5, was das Projekt selbst macht: Datenbank, Benutzer und Passwort in der CI (`nuevo5_ci`), Testdatenbank in `.env.dist` (`nuevo5_test`), die Beispieldaten der Testumgebung samt Kundenpasswort, Beispiel-Hosts (`example.com`), Fehlermeldungen beim Speichern einer Bestellung (`nuevo5 Order Fatal-Error`), Zwischenspeicher-Präfix (`nuevo5`) und Hinweise der Enterprise-Suche.
- Testkunden der Beispieldaten (`_sql/demo/latest.sql`): `test@example.com` mit dem Passwort `nuevo5demo`. Wer eine ältere Testumgebung weiter benutzt, hat dort noch das alte Passwort; nach `make init` gilt das neue.
- Mailvorschau: Beispieladressen zeigen auf `example.com`. Migration 3385 ändert sie nur bei neuen Installationen, bestehende Shops bleiben, wie sie sind.
- Prüfung in der CI: `.github/scripts/check-project-name.sh` meldet „Shopware“ in Zugangsdaten der Tests, Beispieldaten, Texten des neuen Backends und Meldungen. Begründete Ausnahmen stehen oben im Skript.
- Tests: `NeutralBrandingTest` (`testSnippetsShowNoShopwareText`, `testExtJsSnippetDefaultsShowNoShopwareText`, `testInstallerAndUpdaterTextsShowNoShopwareText`, `testConsoleShowsNoShopwareText`, `testForumHelpAndQuestionsLeadToDiscussions`) mit den Ausnahmelisten `SNIPPETS_KEPT`, `EXTJS_DEFAULTS_KEPT`, `CONSOLE_TEXTS_KEPT`; Funktionstest `tests/Functional/NeutralBranding/InstallDataTest.php` für die installierten Daten einschließlich Beispieldaten; `Migrations_Migration3013Test`, `Migrations_Migration3385Test`.
- Für Plugin-Anbieter: Snippet-Namen, Namespaces und Befehlsnamen sind unverändert. Wer den Anwendungsnamen der Konsole (`Application::getName()`) auswertet, erhält „nuevo5“.
- Fundstellen: `.github/scripts/check-project-name.sh`, `_sql/migrations/3385-sample-hosts-in-mail-previews.php`, `_sql/migrations/3013-visible-texts-nuevo5.php`, `_sql/install/latest.sql` (Menü), Textbausteine unter `snippets/backend/` und `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/`, Vorlagen unter `themes/Backend/ExtJs/backend/` (`first_run_wizard`, `plugin_manager`, `customer`), `recovery/install/data/lang/*.php`, `recovery/update/data/lang/*.php`, `recovery/install/index.php`, `recovery/install/src/`, `recovery/update/src/`, `engine/Shopware/Components/Console/Application.php`, `engine/Shopware/Commands/`, `tests/Unit/NeutralBrandingTest.php`, `tests/Functional/NeutralBranding/InstallDataTest.php`, `tests/Functional/_sql/migrations/Migrations_Migration3013Test.php`.

<a id="store-texte-nuevo5"></a>

### Store-Texte für den nuevo5-Store

- Was: Texte zu Store, Konto und Lizenzen nennen nicht mehr „Shopware Account“, „Shopware ID“, „Community Store“ oder den „Shopware License Manager“. Sie sprechen vom künftigen „nuevo5-Store“ und einem „nuevo5-Konto“ (englisch „nuevo5 Store“, „nuevo5 account“) oder sind neutral formuliert, wo nuevo5 die Funktion nicht anbietet.
- Beispiele (Deutsch): Kachel „Community Store“ → „nuevo5-Store“ („Der nuevo5-Store folgt bald. Bis dahin installierst Du Plugins als ZIP-Datei über „Plugin hochladen“ im Plugin-Manager.“); „Dein persönlicher Shopware-Account“ → „Dein nuevo5-Konto“ („Für nuevo5 brauchst Du kein Konto. …“); Anmeldefeld „Shopware ID“ → „nuevo5-Konto“; „Unbekannte Shopware ID.“ → „Unbekanntes Konto.“; Lizenzfehler verweisen auf den Anbieter des Plugins statt auf den Shopware-Account; „Shopware License Manager“ → „Lizenz-Plugin“; Fenster „Nutzungsrecht abgelaufen“ ohne Verweis auf das Shopware-Konto und ohne Vorbehalt der shopware AG.
- Nichts versprochen: keine Supportanfragen, Newsletterprofile, Bewertungen, Domain-Registrierung im Konto oder kostenlose Update-Zeiträume. Ein Konto wird nur für den Fall genannt, dass der nuevo5-Store es braucht (Roadmap, Abschnitt „nuevo5-Store“, Etappe E4).
- Wo sichtbar: Die meisten Texte erscheinen nur bei eingeschaltetem Store (`store.enabled`), siehe [Store-Anbindung abgeschaltet](#store-anbindung-abgeschaltet). Ohne Store bleiben die Ansichten ausgeblendet.
- Umfang: Textbausteine in Deutsch und Englisch (Einrichtungsassistent, Plugin-Manager mit Fehlermeldungen, Update-Assistent Shopware 4 → 5, Lizenzformular, Einkaufswelten-Vorlagen, Menütext „nuevo5-Konto registrieren“, SwagUpdate), dieselben Vorgaben in den Ext-JS-Vorlagen, Lizenzhinweise in `ext-lang-de.js`/`ext-lang-en_GB.js` und `Shopware.notification.SubscriptionWarning.js`, Installer-Meldung zum Lizenzschlüssel in acht Sprachen („kommerzielle Version“ statt „kommerzielle Shopware Version“).
- Bleibt: Herkunfts- und Lizenzangaben, Snippet-Namen (z. B. `shopware_id`, `RegisterShopwareID`). In den Installationsdaten bleibt die Grundeinstellung „Shopware-Lizenz“, weil Migration 3009 sie unter genau diesem Namen entfernt.
- Bestehende Shops: Migration 3012 ändert 93 Textbausteine nur, solange sie genau dem ausgelieferten Wert entsprechen, nicht selbst bearbeitet wurden (`dirty = 0`) und zur Sprache passen (de_DE, en_GB). Eigene Texte bleiben. Danach Cache leeren und Backend neu laden.
- Test: `NeutralBrandingTest::testStoreAccountAndLicenseTextsNameNoServicesOfShopwareAg` prüft Textbausteine, Installationsdaten, Installer- und Updater-Texte, Ext-JS-Vorgaben und Ext-JS-Sprachdateien; begründete Ausnahmen stehen in `SHOPWARE_SERVICE_TEXT_KEPT`.
- Fundstellen: `_sql/migrations/3012-store-texts-nuevo5.php`, `snippets/backend/first_run_wizard/main.ini`, `snippets/backend/plugin_manager/translation.ini`, `snippets/backend/plugin_manager/exceptions.ini`, `snippets/backend/update_wizard/translation.ini`, `snippets/backend/config/view/core_license.ini`, `snippets/backend/emotion/presets/presets.ini`, `snippets/backend/index/view/main.ini`, `engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini`, `engine/Library/ExtJs/locale/ext-lang-de.js`, `engine/Library/ExtJs/locale/ext-lang-en_GB.js`, `recovery/install/data/lang/*.php`, Vorlagen unter `themes/Backend/ExtJs/backend/` (`first_run_wizard`, `plugin_manager`, `config/view/form/core_license.js`, `base/component/Shopware.notification.SubscriptionWarning.js`), `tests/Functional/_sql/migrations/Migrations_Migration3012Test.php`, `tests/Unit/NeutralBrandingTest.php`.

### Hilfelinks und Feedback-Eintrag

- Was: Links auf die nicht mehr erreichbare Shopware-5-Anwenderdoku (Snippets, Backend-JS, Installer) zeigen auf den Abschnitt „Fragen und Probleme“ der `README.md`; Links auf die Entwicklerdoku zeigen auf das öffentliche Archiv `shopware5/devdocs`. „Feedback senden“ im Backend-Menü öffnet die Issues dieses Projekts; der Menüeintrag „Support“ (Shopware-Konto) entfällt.
- Wo: Backend-Menü, „Feedback senden“; „Onlinehilfe aufrufen“ (laut Migration 3001, seit Migration 3013 die GitHub-Discussions; ebenso FAQ- und Hilfe-Links des Plugin-Managers, siehe [Sichtbare Texte ohne „Shopware“](#sichtbare-texte-ohne-shopware)).
- Bestehende Shops: Migration 3001 passt Snippets an, aber nur nicht vom Betreiber bearbeitete (`dirty = 0`). Migration 3000 ändert das Menü.
- Fundstellen: `_sql/migrations/3000-project-menu-links.php` (`PROJECT_ISSUES_URL`), `_sql/migrations/3001-project-help-links.php` (`PROJECT_HELP_URL`, `LINK_REPLACEMENTS`), Tabelle `s_core_menu`.

<a id="nuevo5-news-im-dashboard"></a>

### nuevo5 News im Dashboard

- Was: Das Dashboard-Widget heißt „nuevo5 News“ (vorher „shopware News“). Es ruft keine News der shopware AG mehr ab.
- Inhalt: Mit dem Release gelieferte News (Changelog, Sicherheitshinweise) und, wenn eingeschaltet, die News von nuevo5.de, zusammen höchstens 5 Einträge, neueste zuerst.
- Abruf von nuevo5.de: höchstens alle 8 Stunden je Sprache, nur wenn jemand das Dashboard öffnet; ohne Parameter, Cookies oder Kennungen. nuevo5.de erhält dabei die IP-Adresse des Servers. Ist nuevo5.de nicht erreichbar, wartet das Dashboard höchstens 5 Sekunden, der nächste Versuch folgt nach 8 Stunden.
- Abschalten: Einstellungen > Grundeinstellungen > System > Backend > „nuevo5-News von nuevo5.de abrufen“ (Standard: an). Hoster können den Abruf für alle Shops in `config.php` abschalten: `'nuevo5_news' => ['enabled' => false]`. Weitere Schlüssel: `urls` (de/en), `cache_lifetime` (Sekunden, Standard 28800), `timeout`, `connect_timeout`.
- Sicherheit: Titel werden als Text angezeigt; übernommen werden nur https-Links auf nuevo5.de und das Projekt-Repository auf GitHub. Der Feed wird ohne Netzwerkzugriff des XML-Parsers und mit Größenlimit (512 KB) gelesen, Weiterleitungen werden nicht verfolgt.
- Nach dem Ändern der Einstellung: Wie bei anderen Grundeinstellungen wirkt sie nach dem Leeren des Konfigurations-Caches; dabei wird auch der zwischengespeicherte Feed verworfen. Im Browser hält das Widget seine Liste bis zu 24 Stunden, der Knopf „Aktualisieren“ im Widget lädt sofort neu.
- Grenzen: Den Feed auf nuevo5.de (RSS 2.0 unter `https://nuevo5.de/news/de.xml` und `…/en.xml`) gibt es noch nicht; bis dahin zeigt das Widget nur die mitgelieferten News. Das Verhalten im Backend ist im Browser zu verifizieren.
- Fundstellen: `engine/Nuevo5/Components/News/NewsProvider.php`, `engine/Nuevo5/Components/News/bundled-news.json`, `engine/Shopware/Configs/Default.php` (Block `nuevo5_news`), `engine/Shopware/Controllers/Backend/Widgets.php` (`getShopwareNewsAction`), `themes/Backend/ExtJs/backend/index/view/widgets/news.js`, `_sql/migrations/3003-nuevo5-news-widget.php`, `tests/Unit/Components/News/NewsProviderTest.php`.

### Korrektur Versionsvergleich im Update

- Entfällt seit 02.01.2027: Das Plugin SwagUpdate vergleicht keine Versionen mehr, siehe „Backend-Update abgeschaltet“.

<a id="zwischenspeicher-nach-updates"></a>

### Zwischenspeicher nach Updates (APCu, Redis)

- Was (behoben 14.12.2026): Nach dem Update eines Shops von Doctrine ORM 2.20 auf ORM 3.8 zeigte jede Storefront-Seite Fehler 500 (`TypeError: Doctrine\ORM\EntityManager::getClassMetadata(): Argument #1 ($className) must be of type string, null given`, aus `Query/Parser.php`). Ursache: Mit `model.cacheProvider = 'auto'` (Standard) legt der Shop die Doctrine-Metadaten, geparste DQL-Abfragen und Abfrageergebnisse in APCu ab, wenn die Erweiterung geladen ist. Der Namensraum hing nur vom Proxy-Verzeichnis und der Revision ab; die Revision bleibt bei Entwicklungsständen `___REVISION___`. PHP-FPM las nach dem Update deshalb die Metadaten aus ORM 2 (anderes Format) weiter aus APCu. Derselbe Fehler trat bei zwei Testshops nach einem Update auf; nach dem Leeren von APCu im Kontext von PHP-FPM lief der Shop sofort wieder.
- Warum `bin/console sw:cache:clear` nicht half: APCu gehört zum jeweiligen PHP-Prozess. Die Kommandozeile hat ihr eigenes (meist abgeschaltetes) APCu und kann das APCu von PHP-FPM nicht leeren. Das gilt für jeden Konsolenbefehl, auch für den Kommandozeilen-Updater (`php recovery/update/index.php`).
- Jetzt: Der Namensraum der Doctrine-Caches (`dc2_<Namensraum>_`) und der Präfix des allgemeinen Caches (`cache.frontendOptions.cache_id_prefix`, Zend-Cache mit APCu-, Redis- oder Datei-Backend) enthalten einen Fingerabdruck des Codes. Er ändert sich mit jedem Update der Composer-Pakete (Version und Referenz jedes Pakets und des Kerns in `vendor/composer/installed.php`) und mit jeder Änderung der Kern-Modelle (`engine/Shopware/Models`, `engine/Shopware/Components/Model`, `engine/Nuevo5/Components/Model`), außerdem mit Version und Revision. Nach einem solchen Update beginnen die Caches leer in einem neuen Namensraum; alte Einträge verdrängt APCu, sobald es voll ist.
- Wann der Fingerabdruck neu berechnet wird: nur beim Neuaufbau des Dienstcontainers, nicht pro Aufruf (Kosten pro Aufruf: keine zusätzlichen; die Freshness-Prüfung des Containers kontrolliert `vendor/composer/installed.json` ohnehin). Der Container wird neu aufgebaut nach `bin/console sw:cache:clear` (löscht das ganze Cache-Verzeichnis), nach dem Leeren von „Proxies und Meta-Daten“ im Backend, nach dem Löschen der Cache-Verzeichnisse durch den Updater und automatisch, wenn sich die Composer-Metadaten ändern (jedes `composer install`/`composer update` schreibt `vendor/composer/installed.json` und `installed.php`). Server eines Clusters mit gemeinsamem Redis kommen bei gleichem Code auf denselben Fingerabdruck (Dateiinhalte, keine Zeitstempel).
- Eigener Namensraum: Ist in `config.php` `'model' => ['cacheNamespace' => '…']` gesetzt, gilt er unverändert weiter (ohne Fingerabdruck). Dann nach jedem Update den Namensraum ändern oder den Cache im PHP-FPM-Kontext leeren (siehe unten). Ein eigener `cache_id_prefix` des allgemeinen Caches wird dagegen mit dem Fingerabdruck kombiniert.
- Was weiter nicht automatisch neu angelegt wird: Updates, die weder Composer-Pakete noch Kern-Modelle ändern, behalten den Namensraum (die zwischengespeicherten Daten passen dann in der Regel noch). Plugin-Modelle gehören nicht zum Fingerabdruck; beim Installieren, Aktualisieren und Entfernen von Plugins leert der Plugin-Manager die Caches wie bisher, über die Konsole aber nur das APCu der Konsole.
- Falls nach einem Update doch Fehler auftreten (z. B. Fehler 500 auf jeder Seite, Meldungen von Doctrine zu Metadaten oder unbekannten Feldern): PHP-FPM bzw. den PHP-Dienst des Webservers neu laden (z. B. `systemctl reload php8.4-fpm`, beim Hoster „PHP neu starten“); das leert APCu und OPcache. Ist das Backend erreichbar, geht es auch dort: Einstellungen > Caches/Performance > Caches leeren mit „Proxies und Meta-Daten“ (läuft im PHP-FPM-Kontext und leert APCu). Mit Redis als Cache (`model.cacheProvider = 'redis'`) die verwendete Datenbank leeren.
- Updater: Der Browser-Updater (`/recovery/update/`) leert APCu und OPcache schon beim Entpacken bzw. bei manuellen Updates (`Utils::clearOpcodeCache()`); der Kommandozeilen-Updater kann das APCu von PHP-FPM nicht erreichen. Mit dem Fingerabdruck ist das Neuladen von PHP-FPM nach einem Update nur noch für die oben genannten Ausnahmen nötig.
- Fundstellen: `engine/Nuevo5/Components/Cache/CacheFingerprint.php`, `engine/Shopware/Kernel.php` (Parameter `nuevo5.cache_fingerprint`, Container-Ressource `vendor/composer/installed.php`), `engine/Shopware/Components/Model/Configuration.php` (`getCacheNamespace()`), `engine/Shopware/Components/DependencyInjection/Bridge/Cache.php` (`applyCacheFingerprint()`), `engine/Shopware/Components/DependencyInjection/services.xml`; Tests `tests/Unit/Components/Cache/CacheFingerprintTest.php`, `tests/Functional/Components/Model/CacheNamespaceTest.php`.
- Seit 25.12.2026 gilt `bin/console sw:cache:clear` auch für das APCu von PHP-FPM, ebenso jedes Löschen des Cache-Verzeichnisses, also auch durch den Updater auf der Kommandozeile. Die Einschränkungen dazu weiter oben in diesem Abschnitt gelten nur noch für Redis. Siehe „Zwischenspeicher und Kommandozeile (Marke im Cache-Verzeichnis)“.

<a id="support-zeitraum-und-php-versionen"></a>

<a id="php-versionen-der-entwicklungsfassung"></a>

### PHP-Versionen der Entwicklungsfassung

- Was: Seit 12.12.2026 (Phase B, B2) setzt nuevo5 **PHP 8.3** voraus. Erlaubt sind 8.3, 8.4 und 8.5, **empfohlen ist 8.4**. PHP 7.4 bis 8.2 werden nicht mehr unterstützt; Installation und Shop brechen darauf mit einer Meldung ab.
- Prüfungen:
  - `shopware.php` und Installer (`recovery/install/index.php`): Abbruch mit HTTP 503 unter PHP 8.3.
  - Systemvoraussetzungen in Installer und Backend-Systeminfo (`engine/Shopware/Components/Check/Data/System.xml`): mindestens 8.3.0, Hinweis „zu neu“ ab 8.6.
  - Backend „Performance“: grün ab 8.4, Hinweis bei 8.3, rot darunter.
- Composer: `require.php` `~8.3.0 || ~8.4.0 || ~8.5.0`, `config.platform.php` 8.3.0 (die Sperrdatei ist für die niedrigste unterstützte Version aufgelöst und installiert auf 8.3, 8.4 und 8.5). Die Polyfills für PHP 8.0 bis 8.2 sind per `replace` ausgeschlossen. Gleiches gilt für `recovery/common`.
- Lauffähigkeit: Testsuite und Referenz-Testset laufen in der CI auf 8.3, 8.4 und 8.5 als Pflicht (8.4 und 8.5 seit 13.12.2026, Phase B, B8; vorher Probe-Jobs). Geprüft wird eine Standardinstallation mit Demodaten; die Lauffähigkeit eines echten Shops ist damit nicht zugesagt. Kein Produktivbetrieb (siehe README).
- Laufzeit-Deprecations (Phase B, B5, erledigt am 13.12.2026): Der eigene Code (`engine/`, `recovery/` ohne `vendor/`, `tests/`, eingebettete Bibliotheken Zend und Enlight) ruft keine auf PHP 8.4/8.5 veralteten Funktionen mehr auf (Liste in `CHANGELOG.md`). Was noch meldet, kommt aus `vendor/` (Symfony 4.4, Guzzle-Promises 1, beberlei/assert, voku/portable-utf8, Doctrine-Proxys aus `doctrine/common`) und wird mit B7, D1 und D2 behoben.
- Für Plugin-Anbieter: Plugins müssen auf PHP 8.3 laufen. Generierte Hook-Proxys (`laminas/laminas-code` 4.20) schreiben Rückgabetypen jetzt ohne Leerzeichen vor dem Doppelpunkt (`): string`); funktional gleich.
- Rundung (Phase B, B5): PHP 8.4 rundet mit `round()` und `number_format()` den exakten Binärwert, bis 8.3 wurde auf 15 Stellen vorgerundet; berechnete Beträge wie 19,95 / 1,2 ergaben dadurch 16,62 statt 16,63. Der Kern rundet Geldbeträge mit `Nuevo5\Math\Rounding::round()` bzw. `::numberFormat()` und erhält so auf 8.4/8.5 die Ergebnisse von 8.3 (Warenkorb, Bestellung, Belege, Preise, Exporte).
- Für Plugin-Anbieter (Rundung): Wer in einem Plugin Preise, Steuern oder Summen mit `round()` oder `number_format()` berechnet, bekommt auf PHP 8.4/8.5 in seltenen Fällen einen Cent weniger als auf 8.3. Abhilfe: `\Nuevo5\Math\Rounding::round($betrag, 2)` (gleiche Signatur wie `round()`, Rückgabe `float`).
- Für Plugin-Anbieter (B5): Der Fehlerhandler des Kerns (`Core/ErrorHandler`) registriert sich mit `E_ALL` statt `E_ALL | E_STRICT` und führt `E_STRICT` nicht mehr in seiner Stufenliste (`$_errorLevelList`). Ein nicht aufrufbarer Event-Listener eines Legacy-Plugins meldet `E_USER_WARNING` statt `E_USER_ERROR`; im Shop ändert sich nichts (Meldung im Log, Listener übersprungen). Plugins sollten selbst kein `E_STRICT` und kein `trigger_error(…, E_USER_ERROR)` mehr verwenden.
- Fundstellen: `composer.json`, `recovery/common/composer.json`, `shopware.php`, `recovery/install/index.php`, `engine/Shopware/Components/Check/Data/System.xml`, `engine/Shopware/Controllers/Backend/Performance.php`.

### Support-Zeitraum und PHP-Versionen

- Was: Regel, welche Releases Fehlerbehebungen und Sicherheitsupdates bekommen und welche PHP-Versionen unterstützt werden. Gilt ab dem ersten Release; bis dahin ist `main` reiner Entwicklungsstand.
- Release-Arten: Major (Plugin-Brüche nur hier, gebündelt), Minor (neue Funktionen ohne Bruch), Patch (nur Fehler- und Sicherheits-Fixes). Konkrete Versionsnummern folgen mit dem Versionsschema.
- Gepflegt:
  - aktuelle Major-Version, neueste Minor-Version: Fehlerbehebungen und Sicherheit
  - vorige Major-Version, neueste Minor-Version: nur Sicherheit, 12 Monate ab Erscheinen der neuen Major-Version
  - alles andere: nicht gepflegt; auf die neueste Minor-Version aktualisieren (ohne Plugin-Bruch)
- PHP: unterstützt sind die PHP-Versionen mit Sicherheitsupdates des PHP-Projekts beim Erscheinen des Releases; neue PHP-Versionen erst experimentell, dann offiziell in einer Minor-Version; Wegfall einer PHP-Version frühestens in der nächsten Minor-Version nach deren Lebensende, 6 Monate vorher angekündigt.
- Release 1 (geplant): PHP 8.3 (Sicherheit bis 31.12.2027), 8.4 (bis 31.12.2028), 8.5 (bis 31.12.2029); 8.6 experimentell (bis 31.12.2030). Termine laut php.net, Stand 11.12.2026.
- Abhängigkeiten: Fixes kommen von den jeweiligen Projekten; ohne Fix Einordnung als bekannter Befund in `SECURITY.md`; eigene Backports nur bei kritischen Lücken, soweit machbar.
- Ankündigung: Ende einer Linie mindestens 6 Monate vorher in `CHANGELOG.md`, `README.md` und `SECURITY.md`.
- Rechtlich: Ziel nach bestem Bemühen, keine Zusage; kostenlos, ohne Gewährleistung (AGPLv3 §§ 15, 16). Keine Rechtsberatung.
- Fundstellen: `SECURITY.md` Abschnitt 2, `docs/ROADMAP.md` Abschnitt „Support für Releases“.

<a id="bekannte-schwachstellen-der-abhaengigkeiten"></a>

### Bekannte Schwachstellen der Abhängigkeiten

- Was: `SECURITY.md`, Abschnitt 7.1, ordnet die verbleibenden Funde von `composer audit --locked` und der Dependabot-Warnungen ein: je Paket Version, Anzahl und Schwere der Hinweise, Version mit Fix, warum er noch nicht eingespielt ist, Behebung laut Roadmap (Phase B bzw. Phase D bei nötigem Hauptversionswechsel, vor allem Symfony 4.4) und wo das Paket im Kern eingebunden ist.
- Sicherheitsupdates innerhalb der Hauptversion (umgesetzt am 12.12.2026, Roadmap Phase A, Schritt 2 des ersten Releases): PHP-Pakete ohne Hauptversionssprung (Sperrdatei für PHP 8.2 aufgelöst; `laminas/laminas-code` 4.11.0 verlangt PHP 8.1 oder 8.2, Installation unter PHP 7.4/8.0 nicht mehr möglich, `composer.json` wird in Phase B umgestellt), u. a. jmespath.php (kritisch), PSR-7, FPDI, Symfony Serializer/Mime/Cache, PHPUnit; `vendor-bin/cs-fixer`; npm-Werkzeuge der Themes mit `npm audit fix` ohne `--force`.
- Zahlen vorher → nachher: `composer audit` 56 → 38 Hinweise (Laufzeit 49 → 32, kritisch 1 → 0, hoch 10 → 6); Dependabot (nachgerechnet, nach dem Merge zu verifizieren) `composer.lock` 42 → 27, `vendor-bin/cs-fixer` 2 → 0, `themes/package-lock.json` 30 → 4, `themes/Frontend/Responsive/package-lock.json` 30 → 6.
- Phase B, B7, Teil 1 (seit 13.12.2026 in Arbeit): HTTP-Client und Medienspeicher auf dem neuesten Stand ihrer Hauptversion, soweit ohne weiteren Hauptversionssprung möglich: Guzzle 7.18.0 (alle 14 Guzzle-Hinweise behoben) mit `guzzlehttp/promises` 2.6 (einziger Hauptversionssprung), AWS SDK 3.365.0, Google Cloud Storage 1.38.0 mit `google/cloud-core` 1.53.1 und `google/auth` 1.37.2, `firebase/php-jwt` 6.11.1. `composer audit` 38 → 24 Hinweise (Laufzeit 32 → 18).
- Bleibt offen (Stand B7): AWS SDK und Symfony-4.4-Komponenten (beides mit D2a erledigt, siehe unten), php-jwt und Flysystem (Phase D), npm-Werkzeuge nur mit erneuerter Werkzeugkette. Neuere Google-Pakete (`google/cloud-core` ab 1.54, `google/cloud-storage` ab 1.39) bringen `google/gax` mit gRPC und Protobuf als neue Pakete mit und sind deshalb nicht eingespielt; `google/auth` ab 1.38 verlangt `psr/cache` 2 (seit D2a ist `psr/cache` 3 in der Sperrdatei; das Update von `google/auth` allein wäre möglich, ist aber nicht eingespielt).
- Phase B, B7, Teil 2 (seit 13.12.2026 in Arbeit): übrige Laufzeitpakete innerhalb ihrer Hauptversion, u. a. `voku/anti-xss` 4.1.50 (XSS-Filter des Kern-Plugins `InputFilter` und des Installers: mehrere Umgehungen laut CHANGELOG geschlossen, Ereignis-Attribute `on…` werden vollständig entfernt), `monolog/monolog` 2.11.1, `wikimedia/less.php` 4.4.1 (CSS der Themes Bare und Responsive mit Vorgabewerten gleich), `ramsey/uuid` 4.10.0, `setasign/fpdf` 1.9.0; in `recovery/common` `pimple/pimple` 3.6.2 und `voku/anti-xss` 4.1.50. Keine neuen Funde für `composer audit`.
- Phase B, B7, Teil 3 (seit 13.12.2026 in Arbeit): Doctrine-Nebenpakete innerhalb ihrer Hauptversion (`doctrine/persistence` 3.4.5, `doctrine/annotations` 1.14.4, `doctrine/inflector` 2.1.1, `doctrine/deprecations` 1.2.0, `doctrine/lexer` 2.1.1, `beberlei/doctrineextensions` 1.4.0). `doctrine/orm`, `doctrine/dbal` und `doctrine/common` bleiben bis D1; `beberlei/doctrineextensions` 1.5 verlangt ORM 2.19.
- Prüfung im Shop: Medienspeicher Amazon S3 und Google Cloud Storage sind nach dem Update nicht gegen echte Buckets getestet (zu verifizieren); die Schnittstellen, die der Kern nutzt, sind laut den CHANGELOGs der Pakete unverändert.
- An Besucher ausgeliefert: aus npm nur die eingecheckten Bibliotheken unter `themes/Frontend/Responsive/frontend/_public/vendors/` (jQuery, flatpickr usw.); keine Warnung betrifft sie, ihre Versionen sind unverändert. Alle übrigen npm-Pakete dienen nur zum Bauen und Testen.
- Erreichbarkeit: Ob eine Lücke in einem Shop ausnutzbar ist, ist nicht geprüft (zu verifizieren).
- `symfony/debug` (aufgegeben, Phase B, B6, seit 13.12.2026 in Arbeit): Der Kern verweist nicht mehr darauf. Das Paket bleibt als Unterabhängigkeit von `symfony/error-handler` 4.4 in der Sperrdatei, weil Symfony 4.4 selbst darauf aufbaut; ein `replace` würde Symfony-Klassen entfernen. `composer audit` meldet es bis D2 (Symfony 5.4+) als aufgegeben. Für Plugin-Anbieter: Klassen unter `Symfony\Component\Debug\` sind bis D2 noch ladbar, neue Plugins nutzen `Symfony\Component\ErrorHandler\`.
- Phase D, D2a (seit 13.12.2026 in Arbeit, [Symfony 5.4](#symfony-54-hinweise-fuer-betreiber)): Symfony 4.4 → 5.4 (auch `recovery/common`) und damit `aws/aws-sdk-php` 3.365.0 → 3.413.2 (verlangt `symfony/filesystem` ab 5.4.45). `composer audit --locked` 24 → 2 Hinweise: alle Hinweise zu Symfony (Laufzeit und Entwicklung, `symfony/yaml` und `symfony/dom-crawler` eingeschlossen) und zum AWS SDK sind behoben; es bleiben `firebase/php-jwt` und `league/flysystem` (je 1 niedrig, Phase D). `symfony/debug` ist nicht mehr in der Sperrdatei, `composer audit` meldet es nicht mehr als aufgegeben. Einige Unterabhängigkeiten kommen jetzt in 6.4 bzw. 7.4 (z. B. `symfony/cache` 6.4, `symfony/var-exporter` 7.4, `psr/cache` 3), weil Symfony 5.4 sie zulässt; Liste in `CHANGELOG.md`.
- Phase D, D5d (14.12.2026, [Flysystem 3](#flysystem-3-aenderungen-fuer-plugins)): Flysystem 1.1.10 → 3.36.0 behebt GHSA-cxf4-7mrp-vvpr / CVE-2026-102601 (betroffen bis 3.35.2). `composer audit --locked` 2 → 1 Hinweis; es bleibt `firebase/php-jwt` (1 niedrig, über `google/auth`, Medienspeicher Google Cloud Storage). Aufgegebene Pakete unverändert 2 (`doctrine/annotations`, `doctrine/cache`).
- Phase D, D5f (14.12.2026, [google/auth und firebase/php-jwt 7](#google-auth-php-jwt-7)): `google/auth` 1.37.2 → 1.56.0 mit `firebase/php-jwt` 6.11.1 → 7.3.0 behebt GHSA-2x45-7fc3-mxwq / CVE-2025-45769 ohne neue Pakete (kein gRPC/Protobuf). `composer audit --locked` 1 → 0 Hinweise; aufgegebene Pakete unverändert 2.
- Hinweis für Betreiber: `README.md` weist oben darauf hin, dass nuevo5 eine Vorabversion ist und nicht für den Produktivbetrieb gedacht ist.
- Aktualisieren: bei jeder Änderung an `composer.lock` oder den `package-lock.json` der Themes und vor jedem Release; der CI-Job „Composer-Audit (Bericht)“ zeigt die aktuelle Liste der PHP-Pakete, die Dependabot-Warnungen stehen im Reiter „Security“ des Repositorys.
- Fundstellen: `SECURITY.md`, `README.md`, `docs/ROADMAP.md` (Phasen A, B, D), `.github/workflows/ci.yml` (Job `audit`), `composer.lock`, `vendor-bin/cs-fixer/composer.lock`, `themes/package.json` (`overrides`), `themes/package-lock.json`, `themes/Frontend/Responsive/package-lock.json`.

<a id="zend-framework-1-aus-zf1-future-hinweise-fuer-betreiber"></a>

### Zend Framework 1 aus zf1-future: Hinweise für Betreiber

- Was: Seit Phase D, Schritt D4a (14.12.2026) kommt Zend Framework 1 aus dem gepflegten Composer-Paket `shardj/zf1-future` 1.28.0 statt aus der alten, eingebetteten Kopie von ZF 1.12.3. Am Bedienfeld ändert sich nichts.
- Preise, Zahlen und Datumsangaben sehen aus wie bisher, die Gebietsschema-Daten von Shopware 5.7.20 bleiben. Kleine Korrekturen: Uhrzeiten in englischen Shops (`en_GB` ausgenommen), Griechisch, Arabisch und Chinesisch enthalten AM/PM; Preise mit dem Währungssymbol links (z. B. Französisch, Polnisch) zeigen Tausendertrenner richtig.
- Cache: Die Cache-Dateien liegen in anderen Unterverzeichnissen. Nach dem Update den Cache leeren (`bin/console sw:cache:clear`), damit alte Dateien verschwinden. Das Cache-Backend `xcache` gibt es nicht mehr (unter PHP 8 ohnehin nicht nutzbar); `cache.backend` in `config.php` auf `auto`, `apcu`, `redis` oder `file` setzen.
- Plugins: Plugins, die Ergebnislisten von `Zend_Db_Table` erweitern, können Fehler melden. Plugins, die Funktionsaufrufe in Sortierung oder Gruppierung als Text übergeben (z. B. zufällige Reihenfolge), laufen über eine Brücke weiter und hinterlassen nur einen Hinweis im Log (wenn Deprecations protokolliert werden); Aufrufe mit Mustern, die nur einem Angriff dienen (z. B. Unterabfragen), lehnt nuevo5 ab. Details für Plugin-Anbieter im Abschnitt „Zend Framework 1 aus zf1-future: Änderungen für Plugins“.
- Fehlermeldungen von Datenbankabfragen im Log enthalten jetzt die Abfrage (mit Platzhaltern, ohne die eingesetzten Werte).
- Fundstellen: `composer.json`, `engine/Library/Zend/`, `engine/Shopware/Configs/Default.php` (`cache.backend`).
<a id="symfony-6474-hinweise-fuer-betreiber"></a>

### Symfony 6.4/7.4: Hinweise für Betreiber

- Was: Seit Phase D, Schritt D2b (in Arbeit seit 13.12.2026) nutzt nuevo5 Symfony 6.4 LTS statt 5.4, seit Schritt D2c (13.12.2026) Symfony **7.4 LTS** (Bugfixes bis 11/2028, Sicherheit bis 11/2029) für Shop, Konsole, Installer und Updater. PHP 8.3 bleibt unterstützt. Am Bedienfeld ändert sich nichts.
- Ungültige Werte im Cookie `allowCookie` und in den Parametern `blogId` (Statistik) bzw. `mapCustomerAccountValue` (Backend Partner) zählen wie bisher als `0`; Symfony 7 würde dafür einen Fehler „Bad Request“ melden.
- Hinweise im Log (nur wenn Deprecations protokolliert werden): Beim Neuaufbau des Dienstcontainers meldet Symfony 7.4 für jede `services.xml` (Kern und Plugins) die Deprecation „XML configuration format is deprecated“. Sie ist harmlos und erst vor Symfony 8 zu beheben.
- E-Mail-Adressen: Wo der Kern E-Mail-Adressen über das Modell `Customer` prüft (z. B. REST-API), gilt jetzt der Modus `html5` von Symfony: Umlaute oder andere Nicht-ASCII-Zeichen im lokalen Teil werden abgelehnt, Umlautdomains nur als Punycode angenommen. Ob Registrierung und Konto im Shop davon berührt sind, ist zu verifizieren.
- Elasticsearch: Die Abfragebibliothek kommt jetzt aus `handcraftedinthealps/elasticsearch-dsl` (gleicher Namensraum, Elasticsearch 7). Ob die Suche mit Elasticsearch unverändert arbeitet, ist zu verifizieren (die Tests mit Elasticsearch laufen derzeit weder lokal noch in der CI).
- Nach dem Einspielen den Cache leeren (`bin/console sw:cache:clear`), weil der Dienstcontainer neu erzeugt werden muss.
- Fundstellen: `engine/Shopware/Bundle/FormBundle/DependencyInjection/Factory/ConstraintValidatorFactory.php`, `engine/Shopware/Models/Customer/Customer.php`, `composer.lock`.

<a id="symfony-54-hinweise-fuer-betreiber"></a>

### Symfony 5.4: Hinweise für Betreiber

- Was: Seit Phase D, Schritt D2a (in Arbeit seit 13.12.2026) nutzt nuevo5 Symfony 5.4 LTS statt 4.4 (Shop, Konsole, Installer und Updater). Damit sind alle `composer audit`-Hinweise zu Symfony behoben (siehe [Bekannte Schwachstellen der Abhängigkeiten](#bekannte-schwachstellen-der-abhaengigkeiten)). Am Bedienfeld ändert sich nichts.
- Cookies: Cookies, die der Shop über Symfony setzt (z. B. `sUniqueID` des Merkzettels, `partner`, `nocache` des HTTP-Caches), tragen jetzt `SameSite=Lax`, wenn der Code keinen Wert angibt (Symfony-Vorgabe seit 5.0). Browser schicken sie dann nicht bei Formularen, die eine fremde Seite per POST an den Shop sendet. Das Sitzungscookie setzt PHP selbst und ist nicht betroffen. Ob Zahlungsarten mit Rücksprung per POST davon berührt sind, ist zu verifizieren.
- Reverse-Proxy: Ist `trustedproxies` gesetzt, wertet der Shop als Vorgabe nur `X-Forwarded-For`, `-Host`, `-Proto` und `-Port` aus (seit 31.12.2026, vorher alle Kopfzeilen). Für `Forwarded` oder `X-Forwarded-Prefix` den Wert `trustedheaderset` in der `config.php` selbst setzen, mit den Konstanten `HEADER_…` der Klasse `\Symfony\Component\HttpFoundation\Request`. Nur Kopfzeilen nennen, die der Proxy selbst setzt oder entfernt. Stehen `Forwarded` und `X-Forwarded-…` zugleich darin (auch `-1`), warnt die Systemprüfung. `X-Forwarded-Host` und die daraus abgeleitete Verschlüsselung gelten nur von Adressen unter `trustedproxies`; fehlt der Eintrag, meldet es die Systemprüfung.
- Sitzungen: Bestehende Sitzungen bleiben gültig (gleicher Speicherschlüssel). Nach dem Einspielen den Cache leeren (`bin/console sw:cache:clear`), weil der Dienstcontainer neu erzeugt werden muss.
- Fundstellen: `engine/Shopware/Kernel.php` (`trustedproxies`, `trustedheaderset`), `engine/Shopware/Configs/Default.php`, `vendor/symfony/http-foundation/CHANGELOG.md`.

### Korrektur Newsletter-Meldungstexte

- Was: `sAdmin::sNewsletterSubscription()` liefert die Meldungstexte beim Abmelden explizit als `string`, passend zum dokumentierten Rückgabetyp. Sichtbare Wirkung für Betreiber: zu verifizieren (vermutlich keine).
- Fundstelle: `engine/Shopware/Core/sAdmin.php` (`sNewsletterSubscription`).

### Öffnungszeiten und Schreibweise in der Fußzeile

- Was: Die Service-Hotline in der Fußzeile zeigte seit Shopware 5 „Mo-Fr, 09:00 - 17:00 Uhr“. Richtig ist „Mo.–Fr. 09:00–17:00 Uhr“: Wochentage mit Abkürzungspunkt, Zeiträume mit Halbgeviertstrich (Bis-Strich) ohne Leerzeichen, kein Komma. Englisch entsprechend „Mon–Fri, 9 am–5 pm“. Außerdem Bindestriche in zusammengesetzten Wörtern: „Service-Hotline“, „Shop-Service“, „Ihre E-Mail-Adresse“ (Platzhalter im Newsletter-Feld).
- Neue Shops: Werte aus `snippets/frontend/index/menu_footer.ini`.
- Bestehende Shops: Migration 3016 ändert nur Textbausteine, die noch genau den ausgelieferten Text enthalten und nicht im Backend geändert wurden. Eigene Öffnungszeiten und Telefonnummern bleiben unverändert.
- Hinweis für Betreiber: Telefonnummer und Öffnungszeiten sind Beispielwerte; unter Einstellungen → Textbausteine (Namespace `frontend/index/menu_footer`, Name `sFooterServiceHotline`) an den eigenen Shop anpassen.
- Fundstellen: `snippets/frontend/index/menu_footer.ini`, `_sql/migrations/3016-footer-snippet-typography.php`, `tests/Functional/_sql/migrations/Migrations_Migration3016Test.php`.

### Filter- und Sortiernamen im Sprachshop

- Was: Die ausgelieferten Filter (Kategorien, Sofort lieferbar, Hersteller, Preis, Versandkostenfrei, Bewertung, Gewicht, Breite, Höhe, Länge) und Sortierungen (Erscheinungsdatum, Beliebtheit, Niedrigster Preis, Höchster Preis, Artikelbezeichnung, Beste Ergebnisse) erscheinen in jedem Shop in dessen Sprache. In Shopware 5.7.20 standen sie nur auf Deutsch in der Datenbank; ein englischer Sprachshop zeigte „Sofort lieferbar“ usw., bis der Betreiber jeden Namen im Backend übersetzte.
- Regel: Nur unveränderte Standardnamen werden ersetzt, und nur, wenn es für den Shop keine eigene Übersetzung gibt. Wer einen Namen geändert oder übersetzt hat, sieht weiter seinen Text. Die Texte selbst sind Textbausteine im Namespace `frontend/listing/nuevo5_default_labels` und lassen sich in der Textbaustein-Verwaltung anpassen.
- Sprachen: Deutsch und Englisch. Für weitere Sprachen die Textbausteine dieses Namespace für die jeweilige Locale anlegen; fehlt einer, bleibt der deutsche Name.
- Backend: Die Verwaltung der Filter und Sortierungen zeigt weiterhin die gespeicherten deutschen Namen.
- Bestehende Shops: Migration 3008 legt die Textbausteine an; vorhandene Bausteine gleichen Namens bleiben unverändert.
- Fundstellen: `engine/Shopware/Bundle/StoreFrontBundle/Gateway/DBAL/Hydrator/CustomListingHydrator.php`, `engine/Shopware/Bundle/StoreFrontBundle/DependencyInjection/services.xml`, `snippets/frontend/listing/nuevo5_default_labels.ini`, `_sql/migrations/3008-default-listing-labels.php`, Tests `tests/Unit/Bundle/StoreFrontBundle/Gateway/Dbal/CustomListingHydratorTest.php`, `tests/Functional/_sql/migrations/Migrations_Migration3008Test.php`.

### Google-Produktexporte

- Was: Die mitgelieferten Produktexporte „Google Produktsuche“ (Textdatei mit Tabulatoren) und „Google Produktsuche XML“ (RSS 2.0) liefern Felder und Werte nach der Produktdatenspezifikation des Google Merchant Center (Hilfeseiten „Product data specification“, „Shipping [shipping]“, „Submit attributes and attribute values“, Stand 2026-12-13):
  - Attributnamen englisch (`id`, `title`, `price`, `availability` …), Werte für Verfügbarkeit `in_stock`, `out_of_stock`, `preorder`, `backorder` und Zustand `new`.
  - GTIN aus dem Feld EAN des Artikels (nur 8, 12, 13 oder 14 Ziffern, sonst ohne GTIN), Herstellernummer als `mpn`.
  - Preis und Versandkosten mit Punkt und Währung, z. B. `19.99 EUR`.
  - ID ist die Bestellnummer (eindeutig auch bei Varianten). Achtung: Im XML-Export war die ID bisher die Artikel-ID. Google behandelt Artikel mit neuer ID als neue Artikel; Auswirkung auf bestehende Kampagnen zu verifizieren.
  - Verfügbarkeit: Abverkaufsartikel ohne Bestand `out_of_stock`, Erscheinungsdatum in der Zukunft `preorder` mit `availability_date`, ohne Bestand bestellbar `backorder`, sonst `in_stock`; Download-Artikel (ESD) `in_stock`.
  - Links mit `https`, wenn der Shop sicher ist (Einstellung „SSL verwenden“ des Shops, Menüpfad zu verifizieren).
  - Bild in Originalgröße. Google verlangt laut Spezifikation künftig mindestens 500 × 500 Pixel (Durchsetzung ab 31.01.2027).
- Wo: Backend, Marketing > Produktexporte (Menüpfad zu verifizieren), Vorlagen „Google Produktsuche“ und „Google Produktsuche XML“, Reiter mit Kopf, Inhalt und Fuß der Vorlage.
- Bestehende Shops: Migration 3014 ersetzt eine Vorlage nur, wenn Kopf, Inhalt und Fuß noch genau dem ausgelieferten Text entsprechen. **Angepasste Vorlagen werden nicht überschrieben**, auch nicht bei kleinen Änderungen. Wer die Vorlage angepasst hat, übernimmt die Korrekturen selbst (Vergleich mit einer neuen Installation oder mit `_sql/migrations/3014-google-product-feed-templates.php`). Kopien der unveränderten Vorlage werden ebenfalls aktualisiert.
- Selbst prüfen (alle Shops):
  - Versandkosten: Die Vorlagen berechnen die Versandkosten für Deutschland (`DE`) mit der Zahlungsart „prepayment“ (Vorkasse) und nennen den Dienst „Standard“. Andere Länder oder Zahlungsarten im Inhalt der Vorlage anpassen (Kommentar in der Vorlage). Gibt es keine passende Versandart, entfällt die Versandangabe; Google verlangt Versandkosten für Deutschland; ob sie stattdessen in den Versandeinstellungen des Merchant Center genügen, ist zu verifizieren.
  - Google-Produktkategorie: optional; bei Bedarf als ID aus der Google-Taxonomie ergänzen (Kommentar in der Vorlage).
  - Marke: Artikel ohne Hersteller erscheinen ohne `brand`; Google verlangt die Marke für neue Produkte (Ausnahmen laut Spezifikation).
  - Preis 0 und gebrauchte Ware: Google lehnt Preis 0 ab; für gebrauchte oder generalüberholte Ware `condition` anpassen.
  - Textdatei: Zeichenkodierung der Vorlage ist weiterhin ISO-8859-1; welche Kodierungen Google annimmt, ist zu verifizieren. Kategorienamen mit Komma oder Doppelpunkt in `product_type` sind zu verifizieren (Google trennt wiederholte Werte mit Komma).
  - Nach der Änderung den Export im Merchant Center neu abrufen lassen und die Diagnose prüfen.
- Fundstellen: `_sql/install/latest.sql` (`s_export`, IDs 1 und 15), `_sql/migrations/3014-google-product-feed-templates.php`, `engine/Shopware/Core/sExport.php` (verfügbare Variablen `$sArticle`, `$sCurrency`, `$shopData`, `$sSettings`, Modifikatoren `image`, `link`, `category`, `shippingcost`), Tests `tests/Functional/Core/GoogleProductFeedTemplatesTest.php`, `tests/Functional/_sql/migrations/Migrations_Migration3014Test.php`.

<a id="praemienartikel-im-warenkorb"></a>

### Prämienartikel im Warenkorb

- Was: Prämienartikel (Gratisartikel ab einem Warenkorbwert) funktionieren auch, wenn der Artikel **inaktiv** ist. Viele Betreiber setzen Prämienartikel inaktiv, damit sie nicht einzeln im Shop erscheinen. In Shopware 5.7.20 zeigte der Warenkorb solche Prämien ohne Bild („Kein Bild vorhanden“) und ohne Bestellnummer; „Prämie auswählen“ meldete dann „Bitte wählen Sie eine Variante aus …“, auch bei Artikeln ohne Varianten, und legte nichts in den Warenkorb.
- Jetzt: Für inaktive Prämienartikel lädt der Warenkorb Name, Bestellnummer, Vorschaubild und Varianten nur für die Prämienanzeige. Der Artikel bleibt in Kategorien, Suche und Detailseite unsichtbar und lässt sich nicht einzeln kaufen. Das Bild der Prämie ist bei inaktiven Artikeln nicht verlinkt (es gibt keine Detailseite).
- Hinweis für Betreiber: Prämienartikel dürfen inaktiv sein. Aktive Prämienartikel erscheinen wie bisher nur, wenn der Shop sie anzeigen kann (z. B. einer Kategorie des Shops zugeordnet, Preis für die Kundengruppe vorhanden).
- Nicht angezeigt werden Prämien, deren Artikel sich nicht laden lässt (Artikel gelöscht, ohne Hauptvariante, für die Kundengruppe gesperrt oder – bei „Abverkaufsartikel ohne Lagerbestand ausblenden“ – ohne Bestand). Vorher erschien dafür eine Prämie mit wirkungslosem Knopf.
- Meldung: Kommt beim Auswählen keine Prämie an, erscheint „Die Prämie konnte nicht in den Warenkorb gelegt werden. Bitte wählen Sie die Prämie erneut aus.“ (Textbaustein `CheckoutPremiumNotAdded`, Namespace `frontend`). „Bitte wählen Sie eine Variante aus …“ (`CheckoutSelectPremiumVariant`) erscheint nur noch, wenn eine Prämie mit Variantenauswahl angeboten wird.
- Barrierefreiheit: Variantenauswahl und Pfeil-Knopf der Prämie haben eine Beschriftung für Screenreader („Bitte wählen: Artikelname“, „Prämie auswählen: Artikelname“).
- Wo: Backend, Marketing > Prämienartikel (Menüpfad zu verifizieren); Storefront im Warenkorb unter „Bitte wählen Sie zwischen den folgenden Prämien“.
- Bestehende Shops: Migration 3015 legt den neuen Textbaustein auf Deutsch und Englisch an; vorhandene Bausteine gleichen Namens bleiben unverändert.
- Fundstellen: `engine/Shopware/Core/sMarketing.php` (`sGetPremiums()`, `getInactivePremiumProduct()`), `engine/Shopware/Controllers/Frontend/Checkout.php` (`addPremiumAction()`), `themes/Frontend/Bare/frontend/checkout/premiums.tpl`, `snippets/frontend.ini`, `_sql/migrations/3015-premium-not-added-snippet.php`, Tests `tests/Functional/Core/PremiumsTest.php`, `tests/Functional/Controllers/Frontend/CheckoutPremiumTest.php`, `tests/Functional/_sql/migrations/Migrations_Migration3015Test.php`.

### Eigene Demodaten

- Was: neutrale Demodaten von nuevo5 für Demo- und Testshops, mit eigenen Bildern: 5 Kategorien (Küche, Wohnen, Büro, Garten, Freizeit), 24 Artikel mit Kurz- und Langbeschreibung, Preis, Lagerbestand und Gewicht, davon ein Variantenartikel „Leinenkissen“ (Bezugsfarbe × Kissenmaß, 6 Varianten, je Farbe ein Variantenbild), Eigenschaftengruppe „nuevo5 Demo-Eigenschaften“ mit dem Filter „Material“, Zubehör und ähnliche Artikel, 3 erfundene Hersteller (Tannolin Haushaltswaren, Brisolo Studio, Feldkant Gartenbedarf), eine Einkaufswelt für die Startseite (Banner und Artikel-Slider) und ein Blogbeitrag in der Blog-Kategorie „Ratgeber“. Texte auf Deutsch und Englisch, ohne Werbung, ohne externe Links.
- Prämien (seit 2026-12-13): drei Prämienartikel, die Kunden im Warenkorb ab einem Warenkorbwert gratis wählen können (Backend: Marketing > Prämienartikel, Tabelle `s_addon_premiums`, für alle Shops):
  - `N5-9001` „Korkuntersetzer, 4er-Set“ ab 50 €, `N5-9002` „Einkaufsbeutel aus Baumwolle“ ab 100 €, `N5-9003` „Picknickdecke mit Tragegurt“ ab 250 €. Die Warenkorbwerte entsprechen den Prämien der alten Demodaten und passen zu den Artikelpreisen der Demodaten (12,90 bis 119 €, meist 20 bis 70 €): für 50 € genügen meist zwei Artikel, für 250 € braucht es einen größeren Einkauf.
  - Wie in der Praxis üblich sind die Prämienartikel inaktiv und keiner Kategorie zugeordnet: Sie erscheinen nicht in Navigation, Listen, Suche, Einkaufswelt oder Blog, haben keine aufrufbare Detailseite und sind nicht einzeln kaufbar. Der Warenkorb bietet inaktive Prämienartikel trotzdem an (siehe [Prämienartikel im Warenkorb](#prämienartikel-im-warenkorb)) und legt die gewählte Prämie für 0 € ab.
  - Preis: Die Artikel haben wie die Prämienartikel der alten Demodaten einen normalen Preis. Er gilt nur, wenn ein Betreiber den Artikel aktiviert und einzeln verkauft; ein Preis von 0 € würde einen aktivierten Artikel einzeln für 0 € kaufbar machen.
  - Ein vorhandener Prämieneintrag für eine der Nummern bleibt, wie er ist (z. B. ein geänderter Warenkorbwert); fehlt er, legt der nächste Lauf ihn wieder an.
  - Prämien der alten Demodaten (`SW10209` ab 50, `SW10238` ab 100, `SW10221` ab 250): Der Befehl entfernt einen solchen Eintrag nur, wenn er genau diesen Werten entspricht (Bestellnummer, Exportnummer, Warenkorbwert, alle Shops) und sein Artikel fehlt oder inaktiv ist (Artikel oder Hauptvariante) und noch den Namen des alten Demo-Artikels trägt („Prämienartikel ab 50 Euro Warenkorb Wert“ usw.), etwa nach dem Deaktivieren der alten Demodaten. Sonst stünde im Warenkorb neben den neuen Prämien ein alter Demo-Artikel, dessen Bilder womöglich fehlen. Einträge mit anderen Werten gelten als Prämien des Betreibers und bleiben unberührt, ebenso Einträge mit aktivem oder umbenanntem Artikel (inaktive Prämienartikel sind üblich, ein umbenannter Artikel gilt als eigener Prämienartikel). `--remove` stellt entfernte Alt-Einträge nicht wieder her.
- Theme und Conversion-Header (seit 2026-12-13): Der Befehl setzt das Theme „nuevo5“ für den Standard-Shop und schaltet den Conversion-Header mit drei neutralen Texten ein („Versand in 1–3 Werktagen“ mit Lieferwagen, „Sichere Zahlung“ mit Schloss, „Persönliche Beratung“ mit Service-Symbol). Ein Sprachshop `en_GB` bekommt die englischen Texte als Textbausteine (`UspText1`–`UspText3`). Werte, die der Betreiber schon gesetzt hat, bleiben. `--remove` entfernt diese Werte und Textbausteine nur, wenn alle unverändert sind, keiner dazugekommen ist und es keine eigenen Textbausteine der Kopfzeile gibt; das Theme bleibt aktiv. Fundstelle: `engine/Nuevo5/DemoData/DemoTheme.php`.
- Befehl: `bin/console nuevo5:demodata:install` legt an, was fehlt; ein zweiter Lauf legt nichts doppelt an. Danach `bin/console sw:rebuild:seo:index`, `bin/console sw:refresh:search:index` und `bin/console sw:cache:clear`, damit SEO-URLs, Suche und Cache stimmen. Mit `-v` nennt der Befehl jeden angelegten Artikel. Im Entwicklungs-Checkout erledigt `make demo-nuevo5` alle vier Schritte.
- Ziel: Hauptkategorie des Standard-Shops. Englische Texte gehen in einen Sprachshop mit Locale `en_GB`, wenn es einen gibt (sonst nur Deutsch). Sichtbar sind sie dort nur, wenn der Sprachshop dieselbe Hauptkategorie nutzt wie der Standard-Shop (üblich bei Sprachshops). In einem Shop mit den alten Demodaten hat der Sprachshop „English“ einen eigenen Baum (Kategorie 39); dann in den Shopeinstellungen die Kategorie des Standard-Shops wählen. Preise sind Bruttopreise der Kundengruppe „Shopkunden“ (EK), Steuersätze 19 % und 7 % aus den vorhandenen Steuersätzen (fehlt ein Satz, gilt der erste vorhandene).
- Neben alten Demodaten: Die Artikelnummern beginnen mit `N5-`, die alten Demodaten nutzen `SW…`, es gibt keine Kollision. Hat die Startseite schon eine aktive Einkaufswelt (z. B. die der alten Demodaten), legt der Befehl keine zweite an.
- Neuinstallation ohne alte Demodaten (Konsole, im Shop-Verzeichnis):
  1. `bin/console sw:database:setup --steps=drop,create,import` (leert die Datenbank, importiert `_sql/install/latest.sql` und alle Migrationen, ohne `importDemodata`)
  2. `bin/console sw:cache:clear`
  3. `bin/console sw:database:setup --steps=setupShop --shop-url=https://shop.example` (Host und Pfad des Shops)
  4. `bin/console sw:snippets:to:db --include-plugins`
  5. `bin/console sw:theme:initialize` (setzt seit 2026-12-13 das Theme „nuevo5“, siehe [nuevo5-Theme](#nuevo5-theme))
  6. `bin/console sw:firstrunwizard:disable` (optional)
  7. `bin/console sw:admin:create --name="…" --email="…" --username="…" -n` (Passwort wird abgefragt oder mit `--password` gesetzt)
  8. `bin/console nuevo5:demodata:install`, danach `sw:rebuild:seo:index`, `sw:refresh:search:index`, `sw:cache:clear`
  - Die Reihenfolge entspricht `make init` (`Makefile`, Ziel `.make.install`), nur ohne `importDemodata`. Der Web-Installer bietet keine Demodaten an; nach einer Installation mit dem Web-Installer genügt Schritt 8. Eine frische Installation hat nur den Shop „Deutsch“, die englischen Texte werden dann übersprungen.
- Entfernen (Backend und `--remove`): Gelöscht wird nur, was der Befehl oder die Seite angelegt hat, seitdem unverändert ist und nirgends sonst benutzt wird; bestellte Artikel werden deaktiviert, wenn nichts Eigenes sie benutzt. Der Befehl listet auf, was geblieben ist und warum. Beispieldaten ohne Herkunftsvermerk (ältere Stände) bleiben. Technik: [`docs/backend/setup-checklist.md`](../backend/setup-checklist.md#was-das-entfernen-löscht). Danach Cache leeren und SEO-Index neu aufbauen.
- Erkennung: Artikelnummern aus dem Katalog (Präfix `N5-`), Kategorie-Freitextfeld 1, Bildname `nuevo5-demo-`, Namen von Herstellern, Eigenschaftengruppe, Konfigurator-Sets (`nuevo5-demo-set-…`) und Einkaufswelt. Wer diese Markierungen ändert (z. B. das Freitextfeld 1 der Demo-Kategorien), verhindert das Wiedererkennen; dann legt der Befehl Kategorien neu an bzw. entfernt sie nicht.
- Grenzen:
  - Keine Kunden, Bestellungen, Gutscheine, Shopseiten oder Versandarten; dafür bleiben die Grunddaten der Installation.
  - Gibt es schon eine Konfigurator-Gruppe „Bezugsfarbe“ oder „Kissenmaß“ (Name gleich), nutzt der Befehl sie mit; beim Entfernen bleiben Gruppen und Optionen, die andere Artikel nutzen.
  - Kategorie-Freitextfeld 1 wird als Markierung belegt; Shops, die dieses Feld anders nutzen, sehen dort den Wert `nuevo5-demodata:…`.
  - Banner der Einkaufswelt ohne Verlinkung und ohne Text; Einkaufswelt und Blog werden per SQL angelegt (es gibt dafür keine API-Resource). Darstellung in der Storefront, Varianten-Bilder, Thumbnails und englische Texte im Sprachshop sind in einem Testshop zu verifizieren.
- Bilder: selbst erzeugt mit `build/demodata/generate-images.php` (PHP-GD, nur geometrische Formen, keine Schriften, keine Marken), Lizenz wie das Projekt; 29 Produktbilder 1200 × 1200 (davon 3 Prämienbilder `nuevo5-demo-praemie-*.jpg`) und 2 Banner 1920 × 640, zusammen unter 1 MB. Neu erzeugen: `php build/demodata/generate-images.php` (Ausgabe deterministisch; byteweise gleich unter PHP 8.4 und 8.5, unter PHP 8.3 weichen einzelne Bilder minimal ab).
- Einordnung der alten Demodaten: `_sql/demo/latest.sql` (Upstream, Import mit `sw:database:setup --steps=importDemodata` bzw. `make init`) bleibt unverändert als **Testdaten der CI**: Funktionstests und das Referenz-Testset hängen an deren Artikelnummern und Kunden. Diese Daten stammen aus Upstream und sind nicht für Demoshops gedacht (Inhalte und Bilder der shopware AG, Marken- und Personenbezüge); für Demoshops die eigenen Demodaten nutzen.
- Fundstellen: `engine/Nuevo5/Commands/DemoDataInstallCommand.php`, `engine/Nuevo5/DemoData/DemoDataInstaller.php`, `engine/Nuevo5/DemoData/DemoDataCatalog.php`, `engine/Nuevo5/DemoData/catalog.php` (Katalog, lesbar und erweiterbar), `engine/Nuevo5/DemoData/images/`, `engine/Shopware/Components/DependencyInjection/commands.xml`, `Makefile` (Ziel `demo-nuevo5`), Tests `tests/Unit/DemoData/DemoDataCatalogTest.php`, `tests/Functional/Commands/DemoDataInstallCommandTest.php`.

<a id="widerrufsfunktion"></a>
- Seit 2026-12-31 auch ohne Konsole: neues Backend, Seite „Einrichtung“, siehe [Einrichtung des Shops](#einrichtung-des-shops). SEO-URLs, Suchindex, Theme und Cache erledigt der Lauf dabei mit. Der Installer weist am Ende darauf hin.
- Solange im Hintergrund ein Lauf offen ist, macht der Befehl nichts und endet mit Code 1. Umgekehrt lässt sich auf der Seite nichts starten, solange der Befehl arbeitet.

<a id="widerrufsfunktion"></a>

### Widerrufsfunktion

- Was (seit 2026-12-18, Roadmap R1): elektronische Widerrufsfunktion („Widerrufsbutton“) nach § 356a BGB. Verbraucher können einen online geschlossenen Vertrag ganz oder teilweise über den Shop widerrufen, ohne Anmeldung, auch bei Gastbestellungen.
- Rechtsgrundlage (keine Rechtsberatung):
  - Art. 11a der Verbraucherrechte-Richtlinie 2011/83/EU, eingefügt durch Art. 1 der Richtlinie (EU) 2023/2673 vom 22.11.2023 ([EUR-Lex, CELEX 32023L2673](https://eur-lex.europa.eu/legal-content/DE/TXT/?uri=CELEX:32023L2673)). Wortlaut des Artikels im Amtsblatt: zu verifizieren (EUR-Lex war bei der Umsetzung für automatische Abrufe gesperrt; geprüft wurde die deutsche Umsetzung).
  - Deutsche Umsetzung: § 356a BGB „Elektronische Widerrufsfunktion bei Fernabsatzverträgen“, eingefügt durch das Gesetz zur Änderung des Verbrauchervertrags- und des Versicherungsvertragsrechts sowie zur Änderung des Behandlungsvertragsrechts vom 03.02.2026, BGBl. 2026 I Nr. 28 vom 05.02.2026 ([recht.bund.de](https://www.recht.bund.de/eli/bund/bgbl-1/2026/28)). Geltender Wortlaut: [gesetze-im-internet.de/bgb/__356a.html](https://www.gesetze-im-internet.de/bgb/__356a.html) (abgerufen 18.12.2026).
  - Anwendbar seit 19.06.2026 (Angabe der IHKs und der Kanzlei Noerr; der Inkrafttretensartikel des Gesetzes selbst: zu verifizieren).
  - Muster-Widerrufsbelehrung: Anlage 1 zu Art. 246a § 1 Abs. 2 Satz 2 EGBGB enthält einen neuen Gestaltungshinweis für Unternehmer mit Widerrufsfunktion („Sie können Ihr Widerrufsrecht auch online unter … ausüben …“, [gesetze-im-internet.de/bgbeg/art_253anlage_1.html](https://www.gesetze-im-internet.de/bgbeg/art_253anlage_1.html)). Die Widerrufsbelehrung ist Text der Betreiber (Shopseiten, AGB, Mails); nuevo5 ändert sie nicht. Betreiber müssen den Satz mit der Adresse `/withdrawal` ihres Shops selbst ergänzen.
- Umsetzung der Anforderungen aus § 356a BGB:
  - Abs. 1 Satz 2 – Beschriftung „Vertrag widerrufen“: Schaltfläche in der Fußzeile (`frontend/withdrawal/button.tpl`) und je Bestellung im Kundenkonto, Seitentitel gleichlautend.
  - Abs. 1 Satz 3 – ständig verfügbar, hervorgehoben, leicht zugänglich: auf jeder Seite der Storefront in der Fußzeile, auch auf den Seiten mit verkleinerter Fußzeile (Bestellabschluss, Registrierung); als Button in der Hauptfarbe, nicht als Textlink zwischen Impressum und AGB. Pauschal, ohne Berechnung der individuellen Frist. Ohne Anmeldung erreichbar.
  - Abs. 2 – Angaben: Name, Bestellnummer (Identifizierung des Vertrags), optional Teil des Vertrags (im Kundenkonto Auswahl einzelner Artikel der Bestellung, sonst Freitext), E-Mail-Adresse für die Eingangsbestätigung. Eingeloggte Kunden finden Name, E-Mail-Adresse und ihre Bestellungen vorausgefüllt („bereitzustellen oder zu bestätigen“). Kein Grund, keine weiteren Pflichtangaben.
  - Abs. 3 – Bestätigungsfunktion: zweiter Schritt mit Zusammenfassung und Schaltfläche „Widerruf bestätigen“; „Angaben ändern“ führt zurück zum Formular.
  - Abs. 4 – Eingangsbestätigung: unverzüglich per E-Mail (dauerhafter Datenträger) an die angegebene Adresse, mit dem Inhalt der Erklärung sowie Datum und Uhrzeit des Eingangs (Vorlage `sNUEVO5WITHDRAWAL`). Der Text bestätigt nur den Eingang, nicht die Wirksamkeit. Zusätzlich zeigt die Seite nach dem Absenden Datum und Uhrzeit. Kann die Mail nicht versendet werden, sagt die Seite das und bittet um Speichern oder Drucken; der Eintrag hat dann kein `receipt_sent_at` (Nachsenden von Hand).
  - Abs. 5 – Fristwahrung: maßgeblich ist das Absenden über die Bestätigungsfunktion; gespeichert wird `received_at` mit Sekunden (Serverzeit, Zeitzone aus `date.timezone`).
- Bedienung im Shop:
  - Storefront: `/withdrawal` (Formular), `/withdrawal/confirm`, `/withdrawal/save`, `/withdrawal/finish`. Seiten `noindex`, nicht im HTTP-Cache (`no-store`).
  - Mitteilung an den Shop: Mail an die Shop-Adresse (Grundeinstellungen > Stammdaten, `mail`), Vorlage `sNUEVO5WITHDRAWALSHOP`, mit dem Hinweis, ob die Erklärung einer Bestellung zugeordnet wurde.
  - Zuordnung: zur Bestellung mit dieser Nummer, deren Kunde (auch Gastkonto) die angegebene E-Mail-Adresse hat; im Kundenkonto zur eigenen Bestellung mit dieser Nummer. Stornierte Bestellungen (Status -1) werden nicht zugeordnet. Passt nichts, wird die Erklärung trotzdem gespeichert und bestätigt (sonst würde der Widerruf erschwert); die Seite verrät nicht, ob eine Bestellung gefunden wurde.
  - Ext-JS-Backend: Zeile „Widerruf über die Widerrufsfunktion eingegangen am … um … Uhr.“ im internen Kommentar der Bestellung.
  - Neues Backend: Karte „Widerrufe“ auf der Bestellseite (Eingang, Name, E-Mail-Adresse, Umfang, Eingangsbestätigung); Admin-API `GET /v1/orders/{id}/withdrawals` (Recht `order` / `read`).
  - Mail-Vorlagen unter Einstellungen > E-Mail-Vorlagen > Systemmails änderbar; Variablen in `{$withdrawal}`: `name`, `email`, `orderNumber`, `orderId`, `scope`, `positions` (je `number`, `name`, `quantity`), `receivedDate`, `receivedTime`, `receivedAt`; in der Shop-Mail zusätzlich `receiptSent`.
- Einstellung: Grundeinstellungen > Storefront > Bestellabschluss > „Widerrufsfunktion „Vertrag widerrufen“ anzeigen“ (`nuevo5WithdrawalFunction`, je Shop), Standard an. Ausgeschaltet: keine Schaltflächen, `/withdrawal` antwortet mit 404. Nach dem Ändern Cache leeren (der Wert wird in die Templates übernommen).
- Abschalten nur, wenn rechtlich zulässig: § 356a BGB gilt für Fernabsatzverträge zwischen Unternehmer und Verbraucher, die über eine Online-Benutzeroberfläche geschlossen werden und für die ein Widerrufsrecht besteht. Ein Shop (Subshop), der ausschließlich an Unternehmer verkauft (§ 14 BGB) oder nur Leistungen ohne Widerrufsrecht anbietet (§ 312g Abs. 2 BGB), braucht die Funktion nicht. Gemischte Shops (B2C und B2B) lassen sie an. Deshalb weicht R1 von der Regel „standardmäßig aus“ der Phase R ab.
- Schutz vor Missbrauch: höchstens 10 Erklärungen je E-Mail-Adresse und Stunde (`WithdrawalService::MAX_PER_EMAIL_AND_HOUR`), danach Hinweis auf andere Wege des Widerrufs; eigenes Formular-Token in der Sitzung (funktioniert ohne JavaScript; doppeltes Absenden erzeugt keine zweite Erklärung); Steuerzeichen werden entfernt; alle Ausgaben escaped. Kein Captcha, weil es den Widerruf erschweren würde.
- Datenschutz: gespeichert werden nur die Angaben aus § 356a Abs. 2 BGB, Shop, Kunden-ID (falls angemeldet), Bestell-ID (falls zugeordnet) und Zeitpunkte; keine IP-Adresse. Beim Löschen von Bestellung oder Kunde wird die Verknüpfung entfernt (`ON DELETE SET NULL`), die Erklärung bleibt als Nachweis. Automatisches Löschen nach einer Frist gibt es noch nicht. Betreiber ergänzen ihre Datenschutzerklärung (Hinweis der IHK Braunschweig).
- Barrierefreiheit (WCAG 2.1 AA): Beschriftungen mit `label`, Pflichtfelder mit `aria-required`, Fehler je Feld mit `aria-invalid` und `aria-describedby`, Fehlerzusammenfassung mit `role="alert"`, Ergebnis mit `role="status"`, Fehlertext in abgedunkelter Fehlerfarbe (Kontrast mindestens 4,5:1), Auswahl der Artikel als `fieldset` mit `legend`, Links im Kundenkonto mit Bestellnummer im zugänglichen Namen. Bedienbar ohne JavaScript und mit Tastatur. Prüfung mit Screenreader im Testshop: zu verifizieren.
- Offene Rechtsfragen (zu verifizieren, Entscheidung der Projektleitung bzw. Rechtsberatung der Betreiber):
  - Reicht die Schaltfläche in der Fußzeile als „hervorgehoben platziert“, oder verlangt die Rechtsprechung eine Platzierung im sichtbaren Bereich (z. B. Kopfzeile)? Noch keine Rechtsprechung bekannt.
  - Ist die E-Mail-Adresse als einziges „elektronisches Kommunikationsmittel“ (Abs. 2 Nr. 3) ausreichend, oder muss eine Wahl angeboten werden? Umgesetzt: nur E-Mail.
  - Dürfen Widerrufe pro E-Mail-Adresse begrenzt werden (Schutz Dritter), ohne den Widerruf unzulässig zu erschweren?
  - Aufbewahrungsdauer der Erklärungen (Nachweis, Verjährung, DSGVO-Löschpflichten).
  - Gilt die Pflicht auch für Verträge über eine App oder Drittplattform des Betreibers (außerhalb des Shops)? Nicht Teil von nuevo5.
- Grenzen: Die Funktion prüft weder Frist noch Wirksamkeit und bucht nichts zurück (Erstattung, Retoure, Storno bleiben Sache der Betreiber). Eigene Themes, die die Fußzeile von Bare vollständig ersetzen, müssen `frontend/withdrawal/button.tpl` selbst einbinden.
- Fundstellen: `engine/Nuevo5/Components/Withdrawal/WithdrawalService.php`, `engine/Nuevo5/Controllers/Frontend/WithdrawalController.php`, `engine/Nuevo5/AdminApi/Controller/OrderWithdrawalController.php`, `_sql/migrations/3031-withdrawal-function.php` (Tabelle `s_nuevo5_withdrawal`, Einstellung, Mail-Vorlagen), `themes/Frontend/Bare/frontend/withdrawal/`, Blöcke `frontend_index_footer_withdrawal`, `frontend_index_minimal_footer_withdrawal`, `frontend_account_order_item_actions_withdrawal`, `frontend_withdrawal_*`; Textbausteine `snippets/frontend/withdrawal/index.ini`; Tests `tests/Functional/Components/Withdrawal/WithdrawalServiceTest.php`, `tests/Functional/Controllers/Frontend/WithdrawalTest.php`, `tests/Functional/AdminApi/OrderWithdrawalApiTest.php`, `admin-app/tests/withdrawals.test.ts`.
- Quellen der Gestaltungshinweise (Sekundärquellen, nicht amtlich): [IHK Braunschweig, „Widerrufs-Button verpflichtend seit Juni 2026“](https://www.ihk.de/braunschweig/beratung-und-service/rechtsthemen/wirtschaftsrecht-von-a-bis-z/internet-und-recht2/widerrufs-button-verpflichtend-seit-juni-2026-7103310) (ohne Registrierung, kein Widerrufsgrund, Eingangsbestätigung ohne Aussage zur Wirksamkeit), [Noerr, „Umsetzungsgesetz zum Widerrufsbutton veröffentlicht“](https://www.noerr.com/de/insights/umsetzungsgesetz-zum-widerrufsbutton-veroeffentlicht) (Fundstelle, Platzierung nicht als unauffälliger Footer-Textlink, Login-Bereich nur bei reinem Kontoabschluss).
- Bearbeitungsstand (seit 2026-12-23): Auf der Bestellseite markierst du jeden Widerruf mit „Als bearbeitet markieren“; Zeitpunkt und Name stehen daneben, „Wieder öffnen“ nimmt es zurück. Nötig ist das Recht, Bestellungen zu ändern. Bestell- und Zahlungsstatus, Erstattung und E-Mails bleiben davon unberührt.
- Bestellliste: Filter „Widerruf“ mit „offen“ und „bearbeitet“. Als bearbeitet gelten auch Widerrufe stornierter oder gutgeschriebener Bestellungen. Hat eine Bestellung mehrere Widerrufe, ist sie offen, bis alle bearbeitet sind. Die Aufgabe auf der Startseite zählt genauso.
- Widerrufe ohne Bestellung (seit 2026-12-31): Hat sich jemand bei der Bestellnummer vertippt, steht der Widerruf im neuen Backend unter Bestellungen > „Widerrufe ohne Bestellung“. Die Startseite weist darauf hin, solange einer offen ist. Mit „Zuordnen“ wählst du die Bestellung aus Vorschlägen oder über die Suche; der Widerruf steht danach auf der Seite der Bestellung. „Zuordnung aufheben“ nimmt es dort zurück. Die Angaben des Kunden bleiben unverändert, eine E-Mail geht nicht hinaus.
- Lässt sich keine Bestellung finden, kläre es mit dem Kunden und markiere den Widerruf als bearbeitet. Auch Widerrufe gelöschter Bestellungen stehen in dieser Liste. Automatisch gelöscht wird kein Widerruf.
- Nach dem Update können hier ältere Widerrufe als offen erscheinen, die du schon erledigt hast. Markiere sie als bearbeitet.

### nuevo5-Theme

- Was (seit 2026-12-13): Storefront-Theme „nuevo5“ im Design des Projekts (Verzeichnis `themes/Frontend/Nuevo5`). Es erweitert das Theme „Responsive“ und ändert nur die Optik über Theme-Variablen und eigene LESS-Dateien; die Template-Struktur von Bare und Responsive bleibt (Umbau erst mit der Barrierefreiheit, R5).
- Vererbung: Bare → Responsive → Nuevo5 → eigene Themes. Bare und Responsive sind unverändert. Die Theme-Einstellungen von Responsive und Bare erscheinen in nuevo5 mit eigenen Standardwerten (`$inheritanceConfig = true`); Logos, Favicon und Icon-Schrift kommen aus Responsive (nuevo5-Logos).
- Optik:
  - Farben: Petrol `#0B6E69` (Hauptfarbe, Primär-Buttons, Links), Petrol dunkel `#0F2524` (Schrift, Fußzeile, Conversion-Header), Orange `#D33B07` nur für Aktionspreis und Rabatt-Badge (nie auf Petrol), Orange hell `#FF8A5B` nur auf Petrol dunkel (Symbole, Fokusrahmen), Flächen `#FFFFFF` und `#F4F7F6`, Nebentext und Feldrahmen `#4A5A58`, Linien `#DCE4E2`, Fehler `#B42318`, Erfolg `#1B7F3B`. Farbset „nuevo5“ in den Theme-Einstellungen.
  - Schrift: Fließtext Systemschrift (`system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`), 16/24 px; Überschriften und Preise Space Grotesk (h1 36/42 700, h2 28/34 600, h3 22/28 600, Preis 24/28 700), klein 14/20, Beschriftung 14/20 600. Space Grotesk liegt als variable woff2 (300–700, SIL OFL 1.1) im Theme und wird vom Shop-Server geladen, kein Webfont-Dienst (`THIRD-PARTY-NOTICES.md`, 1d).
  - Formen: flache Buttons ohne Verläufe, Rundungen 4 px (Felder, Badges), 8 px (Buttons, Karten, Produktbilder), 12 px (Dialoge, große Kacheln), 999 px (Filter-Chips, Mengenauswahl); Produktkacheln mit 1-px-Rahmen; Schatten nur bei Hover und Fokus; Kopfbereich hell, Fußzeile dunkel mit heller Schrift.
  - Fokus: Rahmen 2 px in Petrol mit 2 px Abstand an Links, Buttons, Feldern und Navigationspunkten (`:focus-visible`, also bei Tastaturbedienung); auf dunklem Grund in Orange hell.
- Kontraste (WCAG 2.1 AA: Text 4,5:1, große Schrift und Bedienelemente 3:1; berechnet nach WCAG-Formel, abgerundet):

  | Vordergrund | Hintergrund | Kontrast | Verwendung |
  |---|---|---|---|
  | `#0F2524` | `#FFFFFF` | 16,02:1 | Fließtext, Überschriften |
  | `#0F2524` | `#F4F7F6` | 14,86:1 | Text auf Top-Bar, Panelköpfen |
  | `#4A5A58` | `#FFFFFF` | 7,25:1 | Nebentext, Platzhalter, Feld- und Button-Rahmen |
  | `#4A5A58` | `#F4F7F6` | 6,73:1 | Nebentext auf heller Fläche |
  | `#0B6E69` | `#FFFFFF` | 6,08:1 | Links, Fokusrahmen |
  | `#0B6E69` | `#F4F7F6` | 5,64:1 | Links auf heller Fläche |
  | `#FFFFFF` | `#0B6E69` | 6,08:1 | Primär-Button, aktiver Menüpunkt, Badge „Neu“ |
  | `#FFFFFF` | `#08524E` | 9,02:1 | Primär-Button bei Hover |
  | `#FFFFFF` | `#0F2524` | 16,02:1 | Conversion-Header, Überschriften der Fußzeile, Sekundär-Button, Tabellenkopf |
  | `#DCE4E2` | `#0F2524` | 12,39:1 | Text und Links der Fußzeile |
  | `#FF8A5B` | `#0F2524` | 6,89:1 | Symbole im Conversion-Header, Fokusrahmen auf dunklem Grund |
  | `#D33B07` | `#FFFFFF` | 4,77:1 | Aktionspreis |
  | `#FFFFFF` | `#D33B07` | 4,77:1 | Rabatt-Badge |
  | `#FFFFFF` | `#1B7F3B` | 5,06:1 | Badge „Tipp“ |
  | `#1B7F3B` | `#FFFFFF` | 5,06:1 | Lieferstatus „sofort lieferbar“ |
  | `#B42318` | `#FFFFFF` | 6,57:1 | Fehlertexte, Rahmen fehlerhafter Felder |
  | `#0F2524` | `#E8F2EB` / `#E7F1F0` / `#FBEBE6` / `#F8E9E8` | 13,98 / 13,91 / 13,83 / 13,59:1 | Hinweise Erfolg / Info / Warnung / Fehler |
  | `#DCE4E2` | `#FFFFFF` | 1,2:1 | nur Kachelrahmen und Trennlinien (dekorativ, keine Information) |

- Standard-Theme: Neue Installationen (`bin/console sw:theme:initialize`, Web-Installer) und der Demoshop (`nuevo5:demodata:install`) nutzen „nuevo5“. Belege (PDF) bleiben beim Theme „Responsive“ (Feld „Dokument-Template“ des Shops).
- Bestehende Shops: Keine Migration, das aktive Theme bleibt. Nach dem Update ist „nuevo5“ im Theme-Manager verfügbar (das klassische Modul gleicht die Themes beim Öffnen ab, im neuen Backend mit „Neu einlesen“; auf der Konsole `bin/console sw:theme:synchronize`).
  - Umschalten: Backend > Einstellungen > Theme Manager, Shop wählen, „nuevo5“ auswählen und zuweisen, danach Theme kompilieren (`bin/console sw:theme:cache:generate`) und Cache leeren. Eigene Anpassungen am bisherigen Theme werden nicht übernommen; ein eigenes Theme, das von Responsive erbt, kann auf `$extend = 'Nuevo5'` umgestellt werden (siehe unten).
  - Vor dem Umschalten in einer Testumgebung prüfen, ob Plugins mit eigenen Styles zum neuen Aussehen passen. Templates und Blöcke sind dieselben wie in Responsive.
- Conversion-Header (schmale Leiste über der Top-Bar):
  - Einrichten: Theme Manager > „nuevo5“ > Theme konfigurieren > Reiter „Conversion-Header“: „Anzeigen“ einschalten, je Vorteil (1 bis 3) Text (bis 80 Zeichen), optional Link und Symbol wählen; speichern, Cache leeren. Standard bei neuen Installationen: aus und leer.
  - Angezeigt werden nur Vorteile mit Text, als Liste mit der Beschriftung „Vorteile dieses Shops“ für Screenreader; die Symbole sind für Screenreader ausgeblendet. Kein automatisch wechselndes Karussell. Auf Smartphones (unter 768 px) erscheint nur Vorteil 1.
  - Links: nur relative Pfade im Shop (`/versand`) oder Adressen mit `http://`/`https://`; anderes (z. B. `javascript:`) wird verworfen, der Text erscheint dann ohne Link.
  - Symbole: Auswahl aus der Icon-Schrift von Responsive (Haken, Lieferwagen, Paket, Schloss, Kreditkarte, Service, Sprechblase, Telefon, Briefumschlag, Uhr, Standort, Stern, Daumen hoch, Herz, Etikett, Information).
  - Sprachshops: Die Textbausteine `UspText1` bis `UspText3` im Namespace `themes/nuevo5/frontend/index/nuevo5_usp` (Einstellungen > Textbausteine) haben Vorrang vor dem Text der Theme-Einstellung, wenn sie gefüllt sind; so bekommt jeder Sprachshop eigene Texte. Die Beschriftung der Liste ist der Baustein `UspListLabel`.
  - Inhalt: Die Aussagen (z. B. Lieferzeit, Versandkosten) verantwortet der Betreiber; das Theme liefert bewusst keine Werbeaussagen mit.
  - Ausgeblendet wie die Top-Bar: in den Checkout-Schritten mit eigenem Kopf (Einstellung „Checkout-Header“) und auf Fehlerseiten.
  - Technik: `themes/Frontend/Nuevo5/frontend/index/topbar-navigation.tpl` hängt `frontend/index/nuevo5-usp-bar.tpl` per `{block name='frontend_index_top_bar_main' prepend}` vor die Top-Bar; kein bestehender Block wird ersetzt. Bewusst nicht am Block `frontend_index_top_bar_container` in `index.tpl`: Checkout, Registrierung, Fehlerseiten und `minimal.tpl` überschreiben diesen Block, um die Top-Bar auszublenden; ein `append`/`prepend` desselben Blocks in einem Theme zwischen Bare und diesen Seiten macht die Top-Bar dort wieder sichtbar; auf der Seite „Versand und Zahlung“ erscheint dann umgekehrt die Leiste ohne Top-Bar. Getestet unter Smarty 3.1 und unter Smarty 4.6 mit der Vererbung von nuevo5 (`Nuevo5\Components\Template\Inheritance`), Stand 13.12.2026, über HTTP auf Bestellung prüfen, Bestellabschluss, Versand und Zahlung, Registrierung im Checkout, Fehlerseite und Wartungsseite. Für eigene Themes, die diesen Block erweitern, gilt dasselbe; sie hängen Inhalte besser an Blöcke innerhalb von `frontend/index/topbar-navigation.tpl`. Eigene Blöcke zum Erweitern: `frontend_index_nuevo5_usp_bar`, `frontend_index_nuevo5_usp_bar_list`, `frontend_index_nuevo5_usp_bar_entry`. Konfigurationsfelder `n5UspActive`, `n5Usp1Text`–`n5Usp3Text`, `n5Usp1Link`–`n5Usp3Link`, `n5Usp1Icon`–`n5Usp3Icon` (nicht an LESS übergeben). CSS-Klassen `n5-usp-bar…`.
- Eigene Themes: Für neue Themes wird `protected $extend = 'Nuevo5';` in `Theme.php` empfohlen (statt `'Responsive'`). Das eigene Theme erbt Templates, LESS, JavaScript und die Theme-Einstellungen (mit `$inheritanceConfig = true`) einschließlich Conversion-Header. LESS-Hilfsvariablen von nuevo5 (`@n5-…`, z. B. `@n5-radius-md`, `@n5-space-4`, `@n5-focus-color`) stehen in `frontend/_public/src/less/_nuevo5/variables.less`. Wer nur Farben ändern will, setzt die Theme-Variablen in den Theme-Einstellungen oder in `createConfig()`.
- Grenzen: Darstellung in Shops mit Plugins, Einkaufswelten mit eigenen Farben nicht geprüft. Kein SVG-Logo (es bleiben die PNG-Logos von Responsive). Prüfung auf einem Entwicklungsserver zu verifizieren.
- Fundstellen: `themes/Frontend/Nuevo5/Theme.php`, `themes/Frontend/Nuevo5/frontend/_public/src/less/`, `themes/Frontend/Nuevo5/frontend/index/`, `themes/Frontend/Nuevo5/_private/snippets/`, `engine/Shopware/Commands/ThemeInitializeCommand.php`, `recovery/install/src/Service/ThemeService.php`, `engine/Nuevo5/DemoData/DemoTheme.php`, Tests `tests/Functional/Components/Theme/Nuevo5ThemeTest.php`, `tests/Functional/Commands/DemoDataInstallCommandTest.php`.

### Rechtliche Produktinformationen (Phase R2, R4, R8)

Alle Funktionen sind standardmäßig ausgeschaltet. Sie sind keine Rechtsberatung; ob und wie sie im eigenen Shop gelten, verantworten die Betreiber.

- Einrichten: Backend > Einstellungen > Grundeinstellungen > Storefront > „Rechtliche Produktinformationen“ (je Shop einstellbar). Danach Cache leeren.
- **Gewährleistungshinweis (R2):** Rechtsgrundlage ist die Richtlinie (EU) 2024/825 (Art. 22a der Richtlinie 2011/83/EU) mit der Durchführungsverordnung (EU) 2025/1960 der Kommission vom 25.09.2025 (ABl. L vom 2.10.2025), die Gestaltung und Inhalt der harmonisierten Mitteilung und der harmonisierten Kennzeichnung festlegt; sie gilt ab 27.09.2026 (Art. 3).
  - **Deutsche Umsetzung** (geprüft am 20.12.2026 an BGBl. und gesetze-im-internet.de): Gesetz zur Änderung des Verbrauchervertrags- und des Versicherungsvertragsrechts sowie zur Änderung des Behandlungsvertragsrechts vom 03.02.2026, BGBl. 2026 I Nr. 28 vom 05.02.2026. Die Teile zu R2 (Art. 1 Nr. 5 und Art. 3) gelten seit 27.09.2026 (Art. 10 Abs. 3).
    - Mitteilung im Fernabsatz: Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 EGBGB (Bestehen und wichtigste Elemente des gesetzlichen Gewährleistungsrechts für Waren, in hervorgehobener Weise unter Verwendung der harmonisierten Mitteilung nach Anhang I der DVO); im stationären Handel Art. 246 Abs. 1 Nr. 5 EGBGB.
    - Kennzeichnung: Art. 246a § 1 Abs. 1 Satz 1 Nr. 11a EGBGB (gewerbliche Haltbarkeitsgarantie des Herstellers ohne zusätzliche Kosten für die gesamte Ware mit einer Dauer von mehr als zwei Jahren); im stationären Handel Art. 246 Abs. 1 Nr. 5a EGBGB.
    - Platzierung: Nach § 312j Abs. 2 BGB sind im elektronischen Geschäftsverkehr die Angaben nach Art. 246a § 1 Abs. 1 Satz 1 Nr. 1, 5 bis 8, 11a, 14 und 15 EGBGB unmittelbar vor der Bestellung klar und verständlich in hervorgehobener Weise zu geben. Die Kennzeichnung (Nr. 11a) gehört dazu, die Mitteilung (Nr. 11) nicht; nuevo5 zeigt beide auf der letzten Bestellseite und die Mitteilung zusätzlich auf der Produktseite.
    - Bestätigung: Nach § 312f Abs. 2 BGB ist der Vertrag innerhalb einer angemessenen Frist, spätestens bei Lieferung, auf einem dauerhaften Datenträger zu bestätigen; die Bestätigung enthält die Angaben nach Art. 246a EGBGB, soweit sie nicht schon vor Vertragsschluss auf einem dauerhaften Datenträger bereitgestellt wurden. Dafür gibt es den PDF-Anhang (unten).
    - Ausnahmen: Für die in § 312 Abs. 2 BGB genannten Verträge gelten nur § 312a Abs. 1, 3, 4 und 6 BGB, also nicht die Informationspflichten im Fernabsatz; Art. 246 Abs. 1 EGBGB gilt nicht für Geschäfte des täglichen Lebens, die bei Vertragsschluss sofort erfüllt werden (Art. 246 Abs. 2 EGBGB). Ob ein Shop darunter fällt, entscheiden die Betreiber.
  - Die Mitteilung ist eine feste Grafik der EU-Kommission, die nicht verändert werden darf. nuevo5 liefert sie nicht mit: Vorlage (deutsche Fassung, farbig) bei der EU-Kommission beziehen, lokal im Shop ablegen und den Pfad (z. B. `media/image/eu-gewaehrleistung.png`) im Feld „Gewährleistungshinweis: Bildpfad“ eintragen. Das Feld „Textalternative“ nimmt den Wortlaut der Mitteilung für Screenreader auf.
  - **Anleitung für Betreiber (nuevo5 liefert die Grafiken bewusst nicht mit):**
    1. Grundlage ist der deutsche Text der Durchführungsverordnung (EU) 2025/1960 ([EUR-Lex](https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=OJ:L_202501960)); sie gilt ab 27.09.2026 (Art. 3). Die Grafiken stehen in Anhang I (Mitteilung) und Anhang II (Kennzeichnung der Haltbarkeitsgarantie).
    2. Mitteilung (Anhang I): kein Element ist editierbar (Erl. 1), im Online-Fernabsatz farbig (RGB, Erl. 5). Als Bild (PNG oder JPEG; für die PDF auch GIF) speichern, z. B. unter `media/image/`, und den Pfad im Feld „Gewährleistungshinweis: Bildpfad“ eintragen; den Wortlaut ins Feld „Textalternative“.
    3. Kennzeichnung (Anhang II): editierbar sind nur „XX“ (Jahre), „Brand/Trademark“ und „Model identifier“ (Erl. 1); online farbig (Erl. 5); Schrift Inter (Regular, SemiBold, ExtraBold, Erl. 6); Farben Blau `#003399`, Gelb `#FFED00`, Schwarz, Weiß. Je Artikel (bzw. je Kombination aus Garantiedauer, Marke und Modell) ein eigenes Bild erzeugen und im Artikelattribut „Garantie-Label (Bildpfad)“ eintragen; „Haltbarkeitsgarantie (Jahre)“ dient dem Alternativtext.
    4. Die Kennzeichnung wird im Shop vollständig angezeigt. Ein geschachteltes Format ist nach der Verordnung zulässig, wenn die vollständige Kennzeichnung beim ersten Klick, Rollover oder Berühren erscheint; das ist in nuevo5 nicht umgesetzt.
    5. Quellen und Erläuterungen sind keine Rechtsberatung.
  - Angezeigt auf der Produktseite (unter dem Kaufbereich) und auf der letzten Bestellseite vor dem Absenden.
  - **Haltbarkeitsgarantie (Label):** Pflicht nur bei einer gewerblichen Haltbarkeitsgarantie des Herstellers ohne zusätzliche Kosten für die gesamte Ware mit einer Dauer von mehr als zwei Jahren (Art. 246a § 1 Abs. 1 Satz 1 Nr. 11a EGBGB). Am Artikel die Attribute „Haltbarkeitsgarantie des Herstellers (Jahre)“ und „Garantie-Label (Bildpfad)“ pflegen; das Label wird aus der EU-Vorlage unverändert erzeugt (Dauer, Marke, Modell eingesetzt) und lokal abgelegt. Es erscheint neben dem Produktbild und auf der letzten Bestellseite je Artikel.
  - **PDF zur Bestellbestätigung:** Einstellung „Gewährleistungshinweis und Garantie-Labels als PDF zur Bestellbestätigung“ (Standard an, wirkt aber nur, wenn Mitteilung oder Labels eingeschaltet sind; je Shop). Die Bestellbestätigung (Mailvorlage `sORDER`) bekommt dann eine PDF-Datei (A4) mit der Mitteilung und den Labels der bestellten Artikel (Artikelnummer, Bezeichnung, Jahre). Die Grafiken werden unverändert eingebettet; Bilder werden nur aus dem Medienspeicher des Shops gelesen (keine externen Adressen). Fehlt beides (kein Bild, keine Labels), wird nichts angehängt. Fehler beim Erzeugen stehen im Log (`corelogger`), die Mail geht trotzdem raus.
    - Texte der PDF: Textbausteine `GuaranteeDocument*` im Namensraum `frontend/detail/legal_info` (Titel, Einleitung mit `%orderNumber%` und `%orderDate%`, Überschriften, Dateiname).
    - Für Plugins: Ereignis `Nuevo5_Legal_GuaranteeNotice_FilterHtml` (Filter des HTML vor dem Erzeugen; Argumente `orderNumber`, `variables`, `notice`, `labels`) und `Nuevo5_Legal_GuaranteeNotice_FilterAttachment` (Filter des fertigen Anhangs `filename`, `content`, `mimeType`; `false` zurückgeben entfernt ihn). Die Mail selbst kann wie bisher über `Shopware_Modules_Order_SendMail_Filter` geändert werden.
    - Neues Backend und Admin-API: Die Grundeinstellungen haben dort noch keine Seite und keinen Endpunkt; die Einstellung wird wie die übrigen R2-Schalter im Ext-JS-Backend gepflegt (Formular `Nuevo5LegalInfo`).
    - Barrierefreiheit: Die PDF enthält seit 25.12.2026 eine Struktur für Screenreader, siehe „PDF-Belege für Screenreader“.
  - **AGB:** nuevo5 liefert keinen AGB-Text zur Gewährleistung, weil die Formulierung eine rechtliche Einschätzung des einzelnen Shops braucht. Die AGB sind Text der Betreiber. Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 EGBGB verlangt die Information „unter Verwendung der harmonisierten Mitteilung nach Anhang I“ der DVO; ein Satz in den AGB ersetzt die Mitteilung nach dem Wortlaut nicht. Wer die AGB anpasst, lässt das rechtlich prüfen.
  - Offen: Abschalten für einzelne ausgenommene Waren (z. B. digitale Produkte) – derzeit nur je Shop; geschachteltes Format der Kennzeichnung.
- **Herstellerangaben und Sicherheitshinweise (R4):** Rechtsgrundlage Art. 19 der Verordnung (EU) 2023/988 (seit 13.12.2024). Verlangt werden in Angeboten im Fernabsatz Angaben zum Hersteller (Name oder Handelsname/-marke, Postanschrift, elektronische Adresse), bei Herstellern außerhalb der Union zur verantwortlichen Person, zur Produktidentifikation (Abbildung, Produktart, weitere Kennungen) sowie Warn- und Sicherheitshinweise in der vom Verkaufsland bestimmten Sprache.
  - Pflege am Hersteller (Attribute): Name/Handelsname/Handelsmarke (leer = Herstellername), Postanschrift, elektronische Adresse, verantwortliche Person in der EU (Name, Anschrift, elektronische Adresse). Am Artikel (Attribute): Produktkennung (Typ, Charge, Serien- oder Modellnummer) und Warn- und Sicherheitshinweise (übersetzbar je Sprachshop). Die Attribute erscheinen im Ext-JS-Backend in den Freitextfeldern und im neuen Backend über C2c.
  - Anzeige auf der Produktseite als Abschnitt „Hersteller- und Sicherheitsangaben“, nur wenn mindestens eine Angabe gepflegt ist. Abbildung und Produktart stammen aus den normalen Artikeldaten. Texte werden maskiert ausgegeben (kein HTML).
  - Am Hersteller zusätzlich das Kästchen „Hersteller außerhalb der EU niedergelassen“: nur dann ist die verantwortliche Person Pflicht (Art. 19 Buchst. b).
  - **Hinweis auf fehlende Pflichtangaben:** Übersicht „Artikel mit fehlenden Herstellerangaben“ im neuen Backend (Menü „Herstellerangaben (GPSR)“, benötigt das Recht „Artikel ansehen“) mit Suche und Filtern; dazu die Konsole `bin/console nuevo5:legal:gpsr-check [--limit=N] [--json] [--fail-on-missing]`. Geprüft werden aktive Artikel: fehlender Hersteller, Postanschrift, elektronische Adresse, bei Herstellern außerhalb der EU die verantwortliche Person. Es wird nichts blockiert, nur gemeldet. Im Ext-JS-Backend gibt es keinen eigenen Hinweis; dort erklären die Hilfetexte der Attribute die Pflichtangaben (Ext JS wird nur bei einfachen Korrekturen geändert; die Übersicht liegt im neuen Backend).
  - **REST-API und Import/Export:** Die Attribute sind über die Attributverwaltung automatisch in der REST-API: Hersteller (`/api/manufacturers`, Feld `attribute`, z. B. `nuevo5GpsrAddress`, `nuevo5GpsrEmail`, `nuevo5GpsrOutsideEu`, `nuevo5GpsrRpName`) und Artikel (`/api/articles`, `mainDetail.attribute`, z. B. `nuevo5GpsrWarnings`, `nuevo5GpsrIdentifier`, `nuevo5GuaranteeYears`, `nuevo5GuaranteeLabel`). Ein Import/Export im Kern gibt es nicht (nur ein Plugin, das nicht mitgeliefert wird); wer es nutzt, findet die Attribute dort über deren Attributspalten (zu verifizieren).
  - **Produktexporte (seit 2026-12-20):** In den Vorlagen des Moduls „Produktexporte“ steht `{$sArticle.nuevo5_gpsr}` zur Verfügung, wenn „Herstellerangaben und Sicherheitshinweise anzeigen (GPSR)“ für den Shop des Exports an ist: `manufacturer` (Name, Handelsname oder Handelsmarke; leer = Herstellername), `address`, `email`, `outside_eu` (ja/nein), `responsible_name`, `responsible_address`, `responsible_email` (vom Hersteller) sowie `identifier` und `warnings` (von der Variante, übersetzt wie die übrigen Felder des Exports). Nicht gepflegte Angaben sind leer. Beispiel für eine CSV-Spalte: `{$sArticle.nuevo5_gpsr.warnings|escape}`; in CSV-Formaten Zeilenumbrüche der Anschrift z. B. mit `|replace:"\n":", "` ersetzen. Die Artikelattribute stehen wie bisher auch direkt in der Zeile (`{$sArticle.nuevo5_gpsr_warnings}`). Die mitgelieferten Vorlagen (Google) sind nicht geändert: Für Herstellerangaben gibt es dort kein gesichertes Feld (zu verifizieren beim jeweiligen Anbieter); Spalten ergänzen Betreiber in eigenen Vorlagen.
  - **Artikelliste/CSV-Export des Kerns:** Seit 20.12.2026 exportiert und importiert das neue Backend Artikel mit den rechtlichen Angaben (Spalten `legal.identifier`, `legal.warnings`, `legal.guaranteeYears`, `legal.perishableNotice`), siehe [Import und Export von Artikeln](#artikel-import-export). Die Herstellerangaben gehören zum Hersteller und sind nicht Teil davon.
  - **Marktplätze (Hinweise für Plugin-Hersteller):** Marktplatz-Anbindungen sind Fremd-Plugins; nuevo5 liefert keine Marktplatzformate. Stabile Datenquellen: (1) die Attribute über die REST-API oder das Attribut-Struct `core` der Storefront-Services (Hersteller: `nuevo5_gpsr_name`, `nuevo5_gpsr_address`, `nuevo5_gpsr_email`, `nuevo5_gpsr_outside_eu`, `nuevo5_gpsr_rp_name`, `nuevo5_gpsr_rp_address`, `nuevo5_gpsr_rp_email`; Variante: `nuevo5_gpsr_identifier`, `nuevo5_gpsr_warnings`, `nuevo5_perishable_notice`); (2) der öffentliche Dienst `Nuevo5\Components\ProductExport\ProductExportLegalData` mit `enrichRows(array $rows)` für Zeilen in der Form des Produktexports (verwendet `articledetailsID`, `supplierID`, Preisfelder, Attribute) – liefert `nuevo5_gpsr` und den niedrigsten Preis der letzten 30 Tage; (3) das Ereignis `Shopware_Modules_Export_ExportResult_Filter_Fixed` für eigene Ergänzungen an Produktexporten (nach nuevo5 registrieren, wenn die Werte gebraucht werden). Die Feldnamen gelten als stabile Schnittstelle; Änderungen stehen im CHANGELOG.
- **Echtheit von Bewertungen (R8):** Rechtsgrundlage § 5b Abs. 3 UWG (eingefügt durch Art. 1 Nr. 3 des Gesetzes zur Stärkung des Verbraucherschutzes im Wettbewerbs- und Gewerberecht vom 10.08.2021, BGBl. I S. 3504; in Kraft seit 28.05.2022 nach dessen Art. 3): Wer Verbraucherbewertungen zugänglich macht, muss angeben, ob und wie sichergestellt wird, dass sie von Verbrauchern stammen, die die Ware tatsächlich erworben oder genutzt haben. Einstellung „Echtheit von Bewertungen: Hinweis“: „Kein Hinweis“, „Standardtext (Echtheit wird nicht geprüft)“ oder „Eigener Text“.
  - Der Hinweis erscheint über der Bewertungsliste im Reiter „Bewertungen“. Der Eigene Text muss der tatsächlichen Praxis entsprechen; wer prüft, beschreibt hier das Verfahren.
  - Kennzeichnung „Verifizierter Kauf“: siehe [Bewertungen: Verifizierter Kauf (R8b)](#bewertungen-verifizierter-kauf-r8b). Dazu passt die Option „Standardtext mit Kennzeichnung ‚Verifizierter Kauf‘“.
- Technik: Migration 3030 (Konfigurationsformular `Nuevo5LegalInfo`, Attribute `nuevo5_gpsr_*`, `nuevo5_guarantee_*`), Migration 3166 (Einstellung `nuevo5GuaranteeNoticeOrderMail`, Textbausteine der PDF, Beschreibungen der R2-Einstellungen mit den Fundstellen); Dienst `Nuevo5\Components\Legal\GuaranteeNoticeAttachment` mit `GuaranteeNoticeDocument` (HTML der PDF) und `GuaranteeNoticeMailSubscriber` (Anhang an der Bestellbestätigung), PDF über den Kerndienst `shopware.pdf.html_renderer`; Vorlagen `frontend/detail/legal_info.tpl`, `frontend/detail/comment/authenticity.tpl`, `frontend/checkout/legal_info.tpl`, `frontend/_includes/guarantee_notice.tpl` und `guarantee_label.tpl` in `themes/Frontend/Bare`; Textbausteine `snippets/frontend/detail/legal_info.ini` (DE/EN); Styles `_modules/legal-info.less`. Barrierefreiheit: Abschnitte mit Überschriften und `aria-labelledby`, Textalternativen für die Grafiken, keine reine Farbkodierung.
- Quellen: [Verordnung (EU) 2025/1960](https://eur-lex.europa.eu/eli/reg_impl/2025/1960/oj), [Richtlinie (EU) 2024/825](https://eur-lex.europa.eu/legal-content/DE/TXT/?uri=CELEX:32024L0825), [Verordnung (EU) 2023/988](https://eur-lex.europa.eu/eli/reg/2023/988/oj), [§ 5b UWG](https://www.gesetze-im-internet.de/uwg_2004/__5b.html), [Art. 246a EGBGB](https://www.gesetze-im-internet.de/bgbeg/art_246a__1.html), [§ 312j BGB](https://www.gesetze-im-internet.de/bgb/__312j.html), [§ 312f BGB](https://www.gesetze-im-internet.de/bgb/__312f.html), [BGBl. 2026 I Nr. 28](https://www.recht.bund.de/eli/bund/bgbl-1/2026/28).

### Bewertungen: Verifizierter Kauf (R8b)

Ergänzt den Hinweis zur Echtheit von Bewertungen (R8, § 5b Abs. 3 UWG). Keine Rechtsberatung.

- **Wer darf bewerten:** Backend > Einstellungen > Grundeinstellungen > Storefront > Artikelbewertungen > „Wer darf bewerten“ (je Shop).
  - „Alle (auch Gäste)“: Standard, wie bisher.
  - „Nur angemeldete Kunden“: Gäste werden beim Absenden abgelehnt.
  - „Nur Käufer des Artikels“: nur angemeldete Kunden mit einer passenden Bestellung (siehe unten).
  - Über den Link der Erinnerungsmail darf in jedem Fall bewertet werden, auch ohne Kundenkonto (Gastbestellung).
  - Bei Einschränkung zeigt das Bewertungsformular den Hinweis „Bewertungen können nur angemeldete Kunden abgeben“ bzw. „… nur Kunden, die diesen Artikel bei uns gekauft haben“ mit dem Link „Zum Bewerten bitte anmelden“. Nach der Anmeldung geht es zurück zu den Bewertungen des Artikels.
  - Der Hinweis erscheint für alle Besucher, auch für angemeldete: Die Produktseite liegt im HTTP-Cache für Gäste und Kunden gleich. Geprüft wird beim Absenden auf dem Server (`ratingAction`); abgelehnte Eingaben bleiben im Formular stehen.
- **Merkmal „Verifizierter Kauf“:** erscheint an der Bewertung als Text mit Häkchen (nicht nur als Symbol), wenn
  - ein angemeldeter Kunde bewertet, der den Artikel (auch eine Variante) bestellt hat, oder
  - über den Link der Erinnerungsmail bewertet wird.
- **Was als Kauf gilt:** jede Bestellung mit Bestellnummer außer Status „Storniert / Abgelehnt“ (4) und „Abgebrochen“ (-1); die Position des Artikels darf nicht storniert sein. Offene und in Bearbeitung befindliche Bestellungen zählen. Begründung: Der Kaufvertrag besteht mit der Bestellung; auf „Komplett ausgeliefert“ zu warten, würde Käufer ausschließen, deren Status nicht gepflegt wird. Wird eine Bestellung später storniert, bleibt das Merkmal an einer schon abgegebenen Bewertung (zu entscheiden, ob es dann entfernt werden soll).
- **Erinnerungsmail** („Automatische Erinnerung zur Artikelbewertung senden“, Mailvorlage `sARTICLECOMMENT`):
  - Der Bewertungslink (`{$sArticle.link_rating_tab}`) führt über `detail/reviewToken` zu den Bewertungen des Artikels.
  - Er trägt ein Token: Bestellung, Artikel, Ablaufdatum und eine HMAC-SHA256-Signatur mit einem zufälligen Geheimnis der Installation (Tabelle `s_nuevo5_secret`, beim ersten Gebrauch erzeugt).
  - Gültig 30 Tage, einmal verwendbar (gespeichert wird nur ein Hash in `s_nuevo5_review_token_used`), gebunden an Bestellung und Artikel.
  - Bewertungen über diesen Link brauchen kein Double-Opt-in, weil der Link schon an die E-Mail-Adresse der Bestellung ging.
  - Eigene Vorlagen funktionieren ohne Änderung, solange sie `link_rating_tab` verwenden. Die mitgelieferte Vorlage (DE und EN) bekommt den Satz „Bewertungen über diese Links erhalten das Merkmal ‚Verifizierter Kauf‘. Jeder Link gilt 30 Tage und einmal.“, nur wenn sie unverändert ist.
  - Hinweis: Der Link steht wie andere Links in Mails im Mail-Log (falls aktiv) und im Zugriffsprotokoll des Webservers. Er ist kurzlebig und nur einmal verwendbar; nuevo5 selbst schreibt das Token in kein Protokoll.
- **Bestehende Bewertungen** bekommen kein Merkmal. Ein nachträglicher Abgleich über die E-Mail-Adresse findet nicht statt (Entscheidung vom 18.12.2026): Jeder kann bei einer Bewertung jede Adresse eingeben, und der Abgleich würde personenbezogene Daten verknüpfen.
- **Hinweis über den Bewertungen:** In den Einstellungen „Rechtliche Produktinformationen“ die Option „Standardtext mit Kennzeichnung ‚Verifizierter Kauf‘“ wählen. Text: „Bewertungen mit dem Merkmal ‚Verifizierter Kauf‘ stammen von Kunden, die den Artikel bei uns gekauft haben; das prüfen wir anhand ihrer Bestellung. Alle übrigen Bewertungen sind nicht darauf geprüft, ob sie von Käufern stammen. Bewertungen, die vor Einführung dieser Kennzeichnung abgegeben wurden, haben kein Merkmal, auch wenn sie von Käufern stammen.“ Der bisherige Standardtext „Wir prüfen nicht …“ passt nicht mehr, sobald Bewertungen das Merkmal tragen.
- **Backend:** Bewertungsverwaltung (Artikel > Bewertungen) mit Spalte und Filter „Verifizierter Kauf“ sowie der Angabe in der Info-Leiste. Das Merkmal lässt sich im Backend nicht setzen oder ändern. Im neuen Backend und in der Admin-API gibt es noch keine Bewertungsverwaltung; sie folgt mit einem eigenen Modul.
- **Datenschutz:**
  - Öffentlich erscheint nur der frei gewählte Name und das Merkmal; Kunde und Bestellung werden nicht ausgegeben (auch nicht im Seitenquelltext).
  - Gespeichert werden an der Bewertung die Kundennummer (interne ID) bei angemeldeten Kunden bzw. beim Bewerten über den Mail-Link und die Bestellung bei verifizierten Käufen.
  - Wird der Kunde oder die Bestellung gelöscht (klassisches Backend, Admin-API, REST-API oder direkt in der Datenbank), setzt die Datenbank `customer_id` bzw. `order_id` auf leer (Fremdschlüssel mit `ON DELETE SET NULL`); das Merkmal bleibt. Bestellungen mit Buchungsbelegen werden nicht gelöscht (GoBD-Sperre, C3b); ihre Verknüpfung bleibt dann bestehen.
  - **Textbaustein für die Datenschutzerklärung (Vorschlag, an den eigenen Shop anpassen, zu verifizieren):** „Wenn Sie eine Produktbewertung abgeben, speichern wir Ihre Bewertung, den von Ihnen angegebenen Namen und Ihre E-Mail-Adresse. Sind Sie dabei in Ihrem Kundenkonto angemeldet oder nutzen Sie den Bewertungslink aus unserer E-Mail nach Ihrem Kauf, verknüpfen wir die Bewertung zusätzlich mit Ihrem Kundenkonto und, falls Sie den Artikel bei uns gekauft haben, mit der Bestellung. Das dient dazu, Bewertungen von Käufern als ‚Verifizierter Kauf‘ zu kennzeichnen und Sie über die Echtheit der Bewertungen zu informieren (Art. 6 Abs. 1 lit. f DSGVO; berechtigtes Interesse an glaubwürdigen Bewertungen, vgl. § 5b Abs. 3 UWG). Öffentlich angezeigt werden nur der von Ihnen gewählte Name, die Bewertung und das Merkmal. Löschen wir Ihr Kundenkonto oder die Bestellung, wird die Verknüpfung entfernt; die Bewertung bleibt mit dem Merkmal bestehen, bis Sie ihre Löschung verlangen.“
- **Sicherheit:** Die Bestellung wird immer auf dem Server ermittelt (aus dem angemeldeten Kunden oder dem signierten Token), nie aus Anfrageparametern. Signaturen werden mit `hash_equals` verglichen. Das Bewertungsformular ist wie im Kern per CSRF-Token geschützt.
- Technik: Migration 3080 (`s_articles_vote.customer_id`, `order_id`, `verified_purchase`, Tabellen `s_nuevo5_review_token_used`, `s_nuevo5_secret`, Einstellung `nuevo5VoteRestriction`), Dienst `Nuevo5\Components\Review\ReviewVerification`, Aktionen `detail/reviewToken`, `detail/reviewLogin`, `detail/reviewReturn`, Vorlagenblöcke `frontend_detail_comment_verified_purchase` und `frontend_detail_comment_post_restriction`, Textbausteine `snippets/frontend/detail/verified_review.ini`. Im Storefront-Datensatz der Bewertung steht `verified_purchase` (true/false).
- **Neues Backend (seit 22.12.2026):** Die Bewertungsverwaltung gibt es auch dort und in der Admin-API, siehe [Bewertungen im neuen Backend](#backend-bewertungen). Der frühere Hinweis, sie fehle noch, ist überholt.
### HQ Enterprise Suche

- Was: Mitgeliefertes, kostenloses Such-Plugin `HQGmbHEnterpriseSearch` (Version 1.8.0, aus HQ-Enterprise-Search-SW5 1.6.2) auf Basis von Elasticsearch: unscharfe, Präfix- und phonetische Suche, Ajax-Suche mit Artikeln, Kategorien, Herstellern, Inhalten, Blog und Einkaufswelten, Synonymgruppen, Relevanz je Feld, Suchstatistik. Lizenz wie nuevo5 (`LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`); `Models/Repository.php` enthält Teile aus Shopware 5 (shopware AG, AGPLv3, ohne Plugin-Ausnahme).
- Wo: `custom/project/HQGmbHEnterpriseSearch`; nach der Installation von nuevo5 nicht aktiv. Installieren und aktivieren im Plugin-Manager. Pflege im neuen Backend unter „Enterprise Suche“ (Reiter Einstellungen, Synonyme, Relevanz, Vorschau, Statistik, Index); das Ext-JS-Modul bleibt für den Kompatibilitätsmodus.
- Voraussetzungen: Elasticsearch 7 mit `analysis-phonetic`, `es.enabled` in `config.php`. Die Aktivierung prüft das und bricht mit einer verständlichen Meldung ab.
- Rechte: ACL-Ressource `hq_enterprise_search` mit `read`, `create`, `update`, `delete`, `index`; angelegt bei Installation und Update, entfernt bei Deinstallation.
- Admin-API: `/v1/plugins/hq-enterprise-search/…`, beschrieben in `custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml` und `docs/admin-api/README.md`, Abschnitt „Mitgelieferte Plugins“.
- Index aktuell halten: `bin/console sw:es:backlog:sync` per Cronjob; Neuaufbau im neuen Backend in Schritten oder mit `bin/console sw:es:index:populate`.
- Storefront: Suchfeld als ARIA-Combobox, Trefferzahl als Live-Region, Ladezustand, Hinweis und Vorschläge ohne Treffer, mobiles Layout, Texte als Textbausteine in Deutsch und Englisch.
- Anpassung an nuevo5: DBAL 4, ORM-Attribute, keine Zweige für Shopware vor 5.7, keine dynamischen Eigenschaften, Rundung über `\Nuevo5\Math\Rounding`. Der Test `tests/Unit/PluginMigration/BundledPluginsCompatibilityTest.php` prüft alle Plugins in `custom/project` mit dem Plugin-Migrationstool und verlangt null Funde.
- Grenzen: Die Suche liest wie in 1.6.2 nur die Einstellungen des Shops mit ID 1. Gegen einen echten Elasticsearch-Server und mit Bildschirmlesern nicht in der CI geprüft (zu verifizieren im Testshop). Der Preis-Schieberegler im Suchfenster ist nicht per Tastatur bedienbar.
- Handbuch: [`enterprise-suche.md`](enterprise-suche.md).
- Statistik (seit Version 1.8.0, 22.12.2026): je Shop und Suchbegriff eine Zeile, Filter für Shop, „Ohne Treffer“ und Zeitraum der letzten Suche, Export mit Protokoll. Bestehende Installationen brauchen das Update des Plugins im Plugin-Manager; Einzelheiten in [`enterprise-suche.md`](enterprise-suche.md), Abschnitt 3.
- Seit 22.12.2026 läuft sie mit OpenSearch 3 oder Elasticsearch 7. Das Server-Plugin `analysis-phonetic` ist nicht mehr nötig. Die Einstellung „Phonetische Suche“ hat derzeit keine Wirkung; ähnliche Schreibweisen findet die unscharfe Suche.
<a id="barrierefreiheit-der-storefront"></a>

### Barrierefreiheit der Storefront

- Was (seit 2026-12-18, Roadmap R5, Teilstand): Korrekturen in den Templates von Bare und Responsive, damit die Storefront die Erfolgskriterien der WCAG 2.1, Stufen A und AA, erfüllt (Maßstab der EN 301 549 für Webinhalte). Rechtsgrundlage für Shops: Barrierefreiheitsstärkungsgesetz (BFSG, gilt seit 28.06.2025, Umsetzung der RL (EU) 2019/882) mit der Verordnung BFSGV (§ 19: zusätzliche Anforderungen an Dienstleistungen im elektronischen Geschäftsverkehr). Kleinstunternehmen, die Dienstleistungen erbringen, sind nach § 3 Abs. 3 BFSG ausgenommen (Begriff im BFSG, zu prüfen durch den Betreiber). Keine Rechtsberatung.
- Nicht abschaltbar (Roadmap Phase R: Korrekturen der Barrierefreiheit sind keine Option).
- Enthalten:
  - Sprungmarke „Zum Hauptinhalt springen“: erstes Element jeder Seite, erscheint oben links, sobald es mit der Tab-Taste den Fokus bekommt, und springt zum Inhaltsbereich (`#content`). Text im Textbaustein `IndexSkipToContent` (Namespace `frontend/index/index`).
  - Auswahlfelder (Menge, Varianten, Anrede, Land, Bundesland, Kundentyp, Geburtsdatum) haben einen für Screenreader lesbaren Namen; der Name kommt aus den bisherigen Textbausteinen der Platzhalter bzw. aus dem Namen der Variantengruppe.
  - Navigationslisten (Hauptmenü, Top-Bar, Fußzeile, Brotkrumen, Kategorien in der Seitenleiste) werden als normale Linklisten ausgegeben, ohne Menürollen.
  - Service-Menü der Top-Bar („Service/Hilfe“): öffnet mit Enter oder Leertaste, schließt mit Escape; Screenreader hören „erweitert“/„reduziert“.
  - Weitere Namen für Screenreader: Kontrollkästchen im Cookie-Manager, Sprach- und Währungsauswahl (Textbausteine `IndexLanguageSelectLabel`, `IndexCurrencySelectLabel`), Punkte der Bildnavigation auf der Produktseite, Felder der Formulare aus „Inhalte > Formulare“ (Feldbeschriftung als Name).
  - Such-Schaltfläche, Merken-Schaltfläche und Warenkorb-Link: Der vorgelesene Name enthält den sichtbaren Text (WCAG 2.5.3, Sprachsteuerung).
- Enthalten seit 2026-12-19 (Teil 2):
  - Formulare: Jedes Feld hat eine sichtbare Beschriftung über dem Feld statt eines Platzhalters (Registrierung, Anmeldung, Passwort vergessen/zurücksetzen, Profil, Adressen, Gutschein und Artikel hinzufügen im Warenkorb, Kommentar in der Bestellbestätigung, Kontaktformulare aus „Inhalte > Formulare“, Newsletter, Produktbewertung). Die Texte kommen aus den bisherigen Textbausteinen der Platzhalter.
  - Fehler: Nach dem Absenden steht oben eine Zusammenfassung (bekommt den Fokus) und am Feld der Fehlertext mit „Fehler:“ davor; Screenreader lesen ihn beim Feld vor. Kontaktformulare: Ist im Formular eine Fehlermeldung je Feld gepflegt, erscheint sie am Feld, sonst „Bitte füllen Sie dieses Pflichtfeld aus.“ Die Hinweise sprechen nicht mehr von „rot markierten Feldern“.
  - Ansagen: „Der Artikel wurde in den Warenkorb gelegt.“ und „… Produkte gefunden“ nach dem Filtern (Textbausteine im Namespace `frontend/index/accessibility`).
  - Suchvorschläge (seit 21.12.2026): Das Suchfeld ist eine Combobox nach WAI-ARIA 1.2 (`role="combobox"`, `aria-expanded`, `aria-controls`); die Vorschläge sind eine Liste (`role="listbox"`) mit Optionen. Pfeil ab/auf markiert einen Vorschlag, der Fokus bleibt im Feld, der Screenreader sagt den markierten Vorschlag an (`aria-activedescendant`); Enter öffnet ihn, Escape schließt die Vorschläge und lässt den Text stehen. Die Trefferzahl („… Treffer“ bzw. „Keine Suchergebnisse“) wird über die Statusregion angesagt. Prüfung im CI-Job „Barrierefreiheit Storefront“ (Schritt „Suchvorschläge als Combobox“).
  - Variantenauswahl (seit 21.12.2026): Optionen als Bilder oder Text (Konfigurator-Typ „Bild“, `config_variant.tpl`) bilden je Gruppe eine Radiogruppe (`role="radiogroup"`, benannt nach der Gruppe); der Tastaturfokus ist am Feld der Option sichtbar (Rahmen wie an allen Bedienelementen). Nach dem Wechsel der Variante ohne Neuladen (Theme-Einstellung „Variantenwechsel per AJAX“) steht der Fokus wieder auf der gewählten Option bzw. dem Auswahlfeld, Preis und Lieferzeit der neuen Variante werden über die Statusregion angesagt. Prüfung im CI-Job „Barrierefreiheit Storefront“ (Schritt „Variantenauswahl“; übersprungen, wenn die Demodaten keinen Artikel mit Konfigurator-Typ „Bild“ haben).
  - Modale Fenster (seit 21.12.2026, `$.modal`, z. B. Versandkosten auf der Produktseite, AGB und Widerruf in der Bestellbestätigung): Rolle `dialog` mit `aria-modal="true"`, Name aus dem Fenstertitel oder der ersten Überschrift des Inhalts; der Fokus geht beim Öffnen in das Fenster, Tab bleibt darin, Escape oder die Schließen-Schaltfläche (per Tastatur bedienbar, Name „Schließen“, Textbaustein `A11yDialogClose`) schließen, danach steht der Fokus wieder auf dem Auslöser. Kein natives `<dialog>`: Aufbau und Klassen von `$.modal` bleiben, damit Plugins und eigene Themes unverändert funktionieren. Prüfung im CI-Job „Barrierefreiheit Storefront“ (Schritt „Modales Fenster“).
  - Datumsauswahl (seit 25.12.2026; Datumsfilter, Geburtsdatum als Einzelfeld, Partnerstatistik): Pfeil ab oder Enter öffnet den Kalender, Pfeiltasten wechseln den Tag, Bild auf/ab den Monat, mit Umschalttaste das Jahr, Pos1/Ende springen zum Anfang und Ende der Woche. Enter wählt, Escape schließt; danach steht der Fokus wieder auf dem Feld. Tage und Schaltflächen haben vollständige Namen.
  - Prüfung beim Verlassen eines Feldes (seit 25.12.2026; Registrierung und Adressfenster): Der Fehlertext steht am Feld, ist mit ihm verknüpft und wird angesagt. Nach der Korrektur verschwindet er. Das Adressfenster setzt den Fokus auf das erste fehlerhafte Feld.
  - Kasse und Kundenkonto (seit 25.12.2026): eigener Seitentitel je Schritt, Überschriften, Zahlungs- und Versandarten als benannte Gruppen, Spaltennamen in Warenkorb und Bestellungen, Produktname an „Löschen“ und Menge, Hinweis „Durchgestrichener Preis“ vor alten Preisen für Screenreader.
  - Sortierung, Artikel pro Seite und Menge: Mit den Pfeiltasten blättern lädt die Seite nicht mehr neu; Enter oder das Verlassen des Feldes übernimmt die Auswahl.
  - Bewertungsfilter per Tastatur, reduzierte Bewegung und erzwungene Farben (Kontrastmodus) werden berücksichtigt.
  - Produktfilter per Tastatur: Tab zur Filter-Schaltfläche und zu den Filtern, Enter oder Leertaste öffnet, Escape schließt; aktive Filter mit Enter entfernen; Preisregler mit den Pfeiltasten (Bild auf/ab für große Schritte, Pos1/Ende).
  - Off-Canvas-Warenkorb, mobiles Menü, Filter auf dem Smartphone und Kontomenü verhalten sich wie Dialoge: Der Fokus springt hinein, Tab bleibt darin, Escape schließt, danach steht der Fokus wieder auf dem Auslöser.
  - Sichtbarer Fokus: Rahmen von 3 px in der dunklen Textfarbe an allen Bedienelementen bei Tastaturbedienung.
  - Farben von „Responsive“: neue Standardwerte für Hauptfarbe, Zweitfarbe, Erfolg, Fehler, Hinweis, Info, Platzhalter und Feldrahmen (Werte im `CHANGELOG.md`). Bestehende Shops: Das Update ändert nur Einstellungen, die noch dem ausgelieferten Shopware-Wert entsprechen; eigene Farben bleiben. Wer eigene Farben gesetzt hat, prüft die Kontraste selbst (Text mindestens 4,5 : 1, große Schrift und Rahmen 3 : 1). Die Farbschemata der Theme-Konfiguration (Auswahl von Farbsets) sind nicht angepasst. Nach dem Update das Theme neu kompilieren (Einstellungen > Theme-Manager, wenn der Cache nicht ohnehin geleert wird).
  - Kontrasthinweis im Theme-Manager: Nach „Speichern“ in „Theme konfigurieren“ listet ein Hinweis Farbpaare unter WCAG 2.1 AA (Text 4,5 : 1, Feldrahmen 3 : 1) mit beiden Farbwerten und dem Kontrast; die Konfiguration ist trotzdem gespeichert. Geprüft werden 21 Paare der Einstellungen von Responsive (auch in Themes, die davon erben): Text, dunkler Text, Label und Fehlerfarbe auf Weiß, Text auf Seitenhintergrund, Links und Link-Hover auf Weiß, Schrift auf den drei Button-Arten (auch Hover), Panel- und Tabellenköpfe, Eingabe-, Platzhalter-, Fokus-, Fehler- und Erfolgstext im Feld, Feldrahmen auf Feldhintergrund. Werte mit LESS-Funktionen außer `lighten`, `darken`, `saturate`, `desaturate` oder mit Transparenz werden nicht geprüft. Große Schrift (geringere Anforderung 3 : 1) wird nicht unterschieden, der Hinweis ist also eher streng. Eigene Farben in Theme-LESS-Dateien prüft er nicht.
  - Fehlerfarbe im Feld: Standard `input-error-color` von Responsive ist `darken(@highlight-error, 10%)` (5,0 : 1 auf dem hellroten Feldhintergrund; vorher 3,49 : 1). Bestehende Shops: Das Update ändert die Einstellung nur, wenn sie noch `@highlight-error` ist; beim Theme nuevo5 bleibt sie (weißer Feldhintergrund).
  - Für Theme- und Plugin-Anbieter: Fehlertext am Feld über `{include file="frontend/_includes/form_field_error.tpl" fieldId="…" message=…}` (Feld mit `aria-invalid="true" aria-describedby="…--error"`); Hilfsfunktionen `$.a11y.announce(text)` und `$.a11y.trapFocus($container, event)` in `jquery.accessibility.js`; Beschriftungen mit der Klasse `field--label`. Eigene Vorlagen, die Platzhalter als einzige Beschriftung nutzen, müssen selbst angepasst werden.
- Erklärung zur Barrierefreiheit (Pflicht nach § 14 Abs. 1 Nr. 2 BFSG mit Anlage 3 Nr. 1, „in barrierefreier Form“ öffentlich zugänglich zu machen):
  - Vorlage als Shopseite „Erklärung zur Barrierefreiheit“ in der Gruppe „Informationen“ der Fußzeile (Inhalte > Shopseiten). Gliederung nach Anlage 3 Nr. 1 BFSG: a) allgemeine Beschreibung der Dienstleistung, b) Erläuterungen zur Durchführung, c) wie die Anforderungen erfüllt werden, d) zuständige Marktüberwachungsbehörde; dazu Kontakt für Rückmeldungen und bekannte Einschränkungen.
  - Marktüberwachungsbehörde in der Vorlage: Marktüberwachungsstelle der Länder für die Barrierefreiheit von Produkten und Dienstleistungen (MLBF), Anstalt öffentlichen Rechts, Carl-Miller-Straße 6, 39112 Magdeburg (Stand 18.12.2026 laut Website der MLBF; vor der Veröffentlichung prüfen; bei Angeboten in anderen EU-Staaten sind dort weitere Behörden zuständig).
  - Alle Angaben in eckigen Klammern anpassen, den Hinweis am Anfang löschen. Den Inhalt verantwortet der Betreiber.
  - Neue Installationen: Seite aktiv. Bestehende Shops nach dem Update: Seite angelegt, aber inaktiv; nach dem Bearbeiten unter Inhalte > Shopseiten „Aktiv“ setzen. Die Seite wird nur einmal angelegt (erkannt am Titel); umbenannte oder gelöschte Seiten werden nicht neu angelegt.
- Grenzen (Stand 25.12.2026): Listing, Produktseite, Kasse, Kundenkonto, Bildergalerie, Slider, Einkaufswelten, erweitertes Menü, Vergleich und Cookie-Einstellungen sind in Chrome per Tastatur, über den Zugänglichkeitsbaum des Browsers und bei 200 % und 400 % Zoom in den Themes „nuevo5“ und „Responsive“ geprüft und korrigiert, aber noch nicht mit einem echten Screenreader. Das Bild-Captcha (Kontaktformular, Bewertungen, Blog-Kommentare) hat keine Alternative für Menschen, die es nicht sehen. Neue Installationen verwenden deshalb „Honeypot“, das keine Eingabe braucht; in bestehenden Shops in den Grundeinstellungen unter „Captcha“ auf „Honeypot“ umstellen. PDF-Belege enthalten eine Struktur für Screenreader (siehe „PDF-Belege für Screenreader“), auch sie sind noch nicht mit einem echten Screenreader geprüft. Inhalte der Betreiber (Bilder ohne Alternativtext, Banner ohne Titel, Videos ohne Untertitel, eingebettete Seiten, eigene Farben, eigene Themes und Plugin-Vorlagen) verantworten diese selbst. Kontraste sind für die Standardfarben von „Responsive“ und das Theme „nuevo5“ berechnet. Ergebnis des automatischen Tests: CI-Job „Barrierefreiheit Storefront und Backend (axe-core)“ (siehe Entwicklung und Betrieb). Der automatische Test ersetzt keine manuelle Prüfung mit Tastatur, Screenreader und 200 % Zoom.
- Fundstellen: `themes/Frontend/Bare/frontend/index/index.tpl`, `themes/Frontend/Bare/frontend/index/topbar-navigation.tpl`, `themes/Frontend/Bare/frontend/_includes/form_field_error.tpl`, `themes/Frontend/Responsive/frontend/_public/src/js/jquery.drop-down-menu.js`, `jquery.accessibility.js`, `jquery.off-canvas-menu.js`, `jquery.filter-component.js`, `jquery.listing-actions.js`, `jquery.range-slider.js`, `themes/Frontend/Responsive/frontend/_public/src/less/_modules/global.less`, `_modules/accessibility.less`, `themes/Frontend/Responsive/Theme.php`, `_sql/migrations/3091-accessibility-statement-page.php`, `_sql/migrations/3092-accessibility-snippets.php`, `3093-accessible-theme-colors.php`, `3094-accessible-form-snippets.php`, `docs/ROADMAP.md` (R5).
- Seit 25.12.2026 für Inhalte und Navigation:
  - Slider, die sich von selbst bewegen, haben oben rechts eine Schaltfläche zum Anhalten. Wer im Betriebssystem weniger Bewegung eingestellt hat, sieht sie stehend; auch Videos starten dann nicht von selbst.
  - Bildergalerie: Auf der Produktseite erscheint beim Tabben „Bild vergrößern“. In der Galerie wechseln die Pfeiltasten das Bild, in einem vergrößerten Bild verschieben sie den Ausschnitt; Escape schließt.
  - Erweitertes Menü: Die Eingabetaste öffnet die Kategorie. Beim Tabben erscheint neben jeder Kategorie mit Untermenü eine Schaltfläche, die es öffnet.
  - Vergleich, Cookie-Einstellungen, Reiter und aufklappbare Bereiche im Fußbereich sind mit der Tastatur bedienbar.
- Was du selbst eintragen musst:
  - Banner: Der Titel ist der Alternativtext und der Name des Links. Fehlt er, zeigt das Formular in den Einkaufswelten einen Hinweis. Nur reine Schmuckbilder ohne Link dürfen ohne Titel bleiben.
  - Banner-Slider: Alternativtext je Bild; die Liste zeigt „ohne Alternativtext“. Produktbilder: Beschreibung im Artikel, auch dort steht ein Hinweis.
  - Videos: Das Video-Element kann keine Untertitel einbinden. Biete gesprochene Inhalte zusätzlich als Text an.
  - iFrame: Der Shop nennt den Inhalt nur „Eingebetteter Inhalt“, ein eigener Name ist nicht möglich. Die eingebettete Seite muss selbst bedienbar sein.
- Texte anpassen: Textbausteine im Namespace `frontend/index/accessibility`.

### Konfigurator-Sets gelöschter Artikel

- Seit 19.12.2026 wird beim Löschen eines Artikels mit Varianten sein Konfigurator-Set mitgelöscht (mit Gruppen- und Optionszuordnung, Abhängigkeiten und Aufpreisen), wenn es nicht öffentlich ist und kein anderer Artikel es nutzt. Öffentliche Sets (Vorlagen aus dem klassischen Artikelmodul) und die Gruppen und Optionen selbst bleiben. Das gilt für alle Löschwege über die Modelle (neues und klassisches Backend, Admin-API, REST-API, Plugins).
- Shopware 5 ließ diese Sets stehen; ihre Gruppen und Optionen galten dann als „in Verwendung“ und ließen sich nicht löschen. Alte Reste entfernen: `bin/console nuevo5:configurator:cleanup` listet die nicht öffentlichen Sets ohne Artikel mit ID und Namen und nennt die Anzahl (Trockenlauf, ändert nichts); `bin/console nuevo5:configurator:cleanup --force` löscht sie. Vorher eine Datensicherung anlegen. Es gibt keine automatische Migration.
- Für Plugins: Wer ein nicht öffentliches Set nach dem Löschen seines Artikels weiterverwenden will, muss es vorher einem anderen Artikel zuordnen oder öffentlich machen.

### Plugin-Konfiguration im neuen Backend

- HTML-Felder (erweitert 22.12.2026): Der Editor kann auch Bilder aus der Medienverwaltung (mit Bildbeschreibung und Größe), Tabellen und Ausrichtung. `<div>`, `<span>`, `<img>`, `class`, `id` und einfache Styles (Ausrichtung, Breite, Höhe) bleiben jetzt erhalten; nur bei anderem Markup bleibt das Feld im Quelltext. Bilder werden wie im klassischen Backend gespeichert. Die Bild-Schaltfläche erscheint nur mit dem Recht, Medien zu lesen. Text in Listenpunkten und Tabellenzellen wird nicht mehr in `<p>` gesetzt.
- Eigene Seiten eines Plugins (seit 31.12.2026): Die Konfiguration zeigt sie unter „Mehr zu diesem Plugin“, die Plugin-Liste in der Spalte „Konfiguration“. Du siehst nur Seiten, für die du das Recht hast.
- „Nicht im Formular“: Sieh zuerst auf den Seiten des Plugins nach. Fehlt dort etwas, findest du es im klassischen Backend.

### Diagramme im neuen Backend

- Werte eines Monats: mit der Maus über das Diagramm fahren, tippen oder das Diagramm mit der Tabulatortaste anwählen und die Pfeiltasten benutzen. Die Zahlen stehen unter dem Diagramm.
- „Als Tabelle anzeigen“ zeigt alle Werte als Tabelle.
- Kunden, Customer Streams und Artikelstatistik verwenden dieselben Diagramme. „Umsatz je Stream“ zeigt eine Linie je Stream; ein Kunde in mehreren Streams zählt in jedem davon.

### Listen exportieren

- Was: alle Treffer einer Liste als CSV- oder Excel-Datei, mit der aktuellen Suche, den Filtern, der Sortierung und den angezeigten Spalten.
- Rechte: das Recht, die Liste zu sehen; bei der Artikelübersicht zusätzlich das Recht „articlelist“ export.
- Bis 2.000 Zeilen ist die Datei meist sofort fertig. Größere Exporte laufen im Hintergrund weiter; dafür muss der Cronjob „Hintergrundverarbeitung“ laufen. Höchstens 200.000 Zeilen je Export und drei unfertige Exporte je Benutzer.
- Dateien sieht nur, wer sie angelegt hat. Sie werden nach einem Tag gelöscht.
- Datenschutz: Bei Kunden, Bestellungen und abgebrochenen Bestellungen steht jedes Anlegen und Herunterladen im Modul „Log“: Benutzer, Zeit, Zahl der Zeilen, Spalten und verwendete Filter ohne deren Werte.
- Ein Apostroph vor Werten wie `=…`, `+…`, `-…` oder `@…` ist Absicht: So führt die Tabellenkalkulation sie nicht als Formel aus.
- Eigenes Recht seit 23.12.2026: Kunden, Bestellungen und abgebrochene Bestellungen exportieren nur Rollen mit `customer`, `order` bzw. `canceledorder` `export` („Kundenliste exportieren“, „Bestellliste exportieren“, „Liste der abgebrochenen Bestellungen exportieren“). Rollen, die die Listen vorher lesen durften, haben es beim Update bekommen. Nimm es denen, die nur nachsehen sollen (*Benutzer und Rollen*).
- Aufbewahrung des Protokolls: „Grundeinstellungen“ > „Log“ > „Protokoll der Exporte aufbewahren (Tage)“. Neue Shops 365 Tage; bestehende Shops behalten die Frist ihres Backend-Protokolls, bis du eine andere einträgst. 0 = nie löschen. Die Frist gehört ins Verzeichnis der Verarbeitungstätigkeiten.

### Stapelläufe: Bestellungen im Hintergrund bearbeiten

<a id="stapellaeufe"></a>

- Was: Die Stapelverarbeitung der Bestellungen (Status, Dokumente, E-Mails) läuft auf dem Server weiter, auch wenn der Browser geschlossen wird.
- Starten: in der Bestellliste Bestellungen wählen, „Stapelverarbeitung“, Schalter „Im Hintergrund ausführen“. Ab 11 Bestellungen ist er vorausgewählt; kleinere Mengen laufen sofort im Fenster wie bisher. Höchstens 5000 Bestellungen je Lauf.
- Ansehen: „Bestellungen“ > „Stapelläufe“. Je Lauf Fortschritt und Ergebnis je Bestellung, „Nur Bestellungen mit Hinweisen“, vorbereitete E-Mails einzeln ansehen und senden, alle Dokumente als PDF (je 200 Bestellungen eine Datei).
- „Anhalten“ und „Lauf abbrechen“ wirken nach der Bestellung, die gerade bearbeitet wird. Ein angehaltener Lauf lässt sich fortsetzen, ein abgebrochener nicht. War der Server vorher mitten in einer Bestellung ausgefallen, steht sie nach dem Abbrechen bei den Hinweisen: vor einem neuen Lauf ansehen.
- „Unklar, bitte prüfen“: Wurde der Server mitten in einer Bestellung unterbrochen, steht manchmal nicht fest, ob eine E-Mail angekommen oder ein Dokument vollständig ist. Es wird dann nichts wiederholt, sonst bekäme ein Kunde zwei E-Mails oder eine Bestellung zwei Rechnungen. Im E-Mail-Protokoll oder am Dokument nachsehen; danach „Ist angekommen“ wählen oder die E-Mail von Hand senden.
- Ist ein Dokument „vielleicht unvollständig“, fehlt ihm nach der Unterbrechung vielleicht die Nummer oder die Datei. Vor dem Weitergeben öffnen. Bei Buchungsbelegen das weitere Vorgehen mit der Steuerberatung klären, denn die Nummer kann vergeben sein.
- Der Lauf arbeitet mit den Rechten des Benutzers, der ihn gestartet hat. Wird dieser gesperrt oder verliert das Recht „Bestellungen bearbeiten“, hält der Lauf an; ein anderer Benutzer mit diesem Recht kann ihn mit „Fortsetzen“ übernehmen.
- Nach drei E-Mails hintereinander mit Fehler hält der Lauf an: E-Mail-Einstellungen prüfen, dann „Fortsetzen“.
- Voraussetzung: Cronjob oder Worker der [Hintergrundverarbeitung](#hintergrundverarbeitung).
- Aufbewahrung: Die Ergebnisse werden nach der Frist der Mehrfachänderung gelöscht (Grundeinstellungen, Standard 90 Tage). Bestellungen, Dokumente und E-Mails bleiben.
- Rechte: „order“ bearbeiten zum Starten und Steuern, „order“ lesen für die Ergebnisse.
- Über die Admin-API: `/admin-api/v1/orders/batch/runs`; Einzelheiten: `docs/admin-api/orders.md`, Aufbau: `docs/backend/orders.md`.
- „Keine E-Mail: Status schon gesetzt, kein neues Dokument“: Die Bestellung hatte den gewählten Status schon, und es entstand kein Dokument. Es gibt dann nichts mitzuteilen. Gilt auch für kleine Stapel im Fenster. Soll trotzdem eine E-Mail hinaus, einen Stapel nur mit „E-Mail“ und ohne Status starten.

### Hintergrundverarbeitung (Massenbearbeitung, Import, Export)

- Auch die Stapelverarbeitung der Bestellungen läuft darüber (Stand 22.12.2026), siehe [Stapelläufe](#stapellaeufe).
- Bricht PHP mitten in der Arbeit ab (zu wenig Speicher oder Laufzeit), macht der nächste Aufruf des Cronjobs von selbst weiter. Passiert das beim selben Lauf mehrmals hintereinander, hält er an und nennt den Grund; die anderen Läufe gehen weiter.

### Kategorien im neuen Backend

- Was: Kategorien suchen, anlegen, verschieben, bearbeiten und löschen. Artikel zuordnen, Sortierungen und Filter der Liste, Sortieren von Hand und Duplizieren vorerst im klassischen Modul.
- Wo: Menü „Kategorien“ unter „Artikel“; Einstieg für das klassische Modul oben auf der Seite.
- Verschieben: Eintrag mit der Maus ziehen oder die Schaltflächen rechts benutzen. Vor dem Wechsel in eine andere Kategorie wird gefragt. Unterkategorien und Artikel wandern mit, alte Adressen leiten weiter.
- Große Umzüge laufen im Hintergrund (Cronjob der Hintergrundverarbeitung nötig); die Seite zeigt den Stand. Hält ein Fehler den Lauf an, setzt „Zuordnungen reparieren“ auf der Kategorieseite ihn fort.
- Erste Unterkategorie: Sie übernimmt die Artikel der Kategorie darüber. Die Seite nennt vorher die Anzahl.
- Löschen: Die Rückfrage nennt Unterkategorien, Artikel und Einkaufswelten. Hauptkategorien von Shops sowie Kategorien mit Blogartikeln oder Produktexporten lassen sich nicht löschen.
- „Kategoriebaum reparieren“ (Menü oben rechts): wenn Artikel nach einem Import in Kategorien fehlen oder falsch erscheinen.
- Rechte: `category` mit `read`, `create`, `update` und `delete`.

### OPcache-JIT ausgeschaltet lassen

- Was: Der JIT von OPcache muss für den Shop ausgeschaltet bleiben (`opcache.jit=off` oder `opcache.jit_buffer_size=0`). So liefert PHP ihn aus; OPcache selbst bleibt eingeschaltet.
- Grund: Mit dem Funktions-JIT (`opcache.jit=1235`) kann der ganze Shop nach dem Leeren des Caches ausfallen, bis PHP-FPM neu startet. Jeder PHP-Prozess stürzt dann ohne Eintrag im PHP-Fehlerlog ab, im Kernel-Log steht „segfault at 8“.
- Geprüft am 22.12.2026 (PHP-FPM 8.3.6, Demodaten, Cache im laufenden Betrieb geleert): mit `1235` fielen 6 von 6 FPM-Starts nach 1 bis 6 Leerungen aus; ohne JIT und mit `opcache.jit=tracing` kein Ausfall in je 5 Starts mit je 6 Leerungen. Der Modus `tracing` ist damit nicht als sicher belegt. PHP 8.4 und 8.5 sind mit JIT nicht geprüft.
- Abhilfe im Notfall: PHP-FPM neu starten, dann den JIT ausschalten.

### Hersteller im neuen Backend

<a id="backend-hersteller"></a>
- Was: Hersteller und Marken pflegen: Name, Website, Beschreibung, Logo, Angaben für Suchmaschinen, Freitextfelder, Übersetzungen.
- Wo: Menüeintrag „Hersteller“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Pflichtangaben zur Produktsicherheit (Verordnung (EU) 2023/988): Die Karte sagt, was fehlt, und zeigt, wie der Shop die Angaben beim Artikel ausgibt. Sitzt der Hersteller außerhalb der EU, kommt die verantwortliche Person in der EU dazu. Fehlende Angaben verhindern das Speichern nicht.
- Löschen: nur möglich, wenn kein Artikel, Gutschein, Product Stream oder Customer Stream den Hersteller nutzt. Beim Löschen mehrerer Hersteller bleiben verwendete erhalten.
- Nach dem Speichern sind Artikel- und Herstellerseiten sowie Einkaufswelten mit einem Hersteller-Slider sofort aktuell.
- Rechte: Ressource `supplier`.

### Prämienartikel im neuen Backend

<a id="backend-praemienartikel"></a>
- Was: Artikel, die es ab einem Mindestbestellwert kostenlos dazu gibt. Je Prämie: Artikel, Shop (oder alle Shops), Mindestbestellwert und auf Wunsch eine abweichende Nummer in der Bestellung.
- Wo: Menüeintrag „Prämienartikel“ im neuen Backend.
- Inaktive Artikel sind erlaubt und üblich: So gibt es sie nur als Prämie.
- Die Liste kennzeichnet Einträge, deren Artikel es nicht mehr gibt, und doppelte Einträge desselben Shops.
- Fremdwährung: Der Shop rechnet den Mindestbestellwert um, in der Anzeige und beim Einlösen gleich.
- Rechte: Ressource `premium`.

### Medienverwaltung

- Wo: neues Backend, Inhalte > Medien. Links die Alben, rechts die Dateien als Kacheln oder Liste.
- Hochladen: Album öffnen, „Hochladen“, Dateien wählen oder in das Feld ziehen. Ohne Album kommen sie nach „Unsortiert“.
- Datei ändern: anklicken. Beschreibung, Freitextfelder und Name; darunter steht, wo die Datei verwendet wird. Ein neuer Name ändert die Adresse der Datei.
- Ersetzen: Mit derselben Endung bleiben Adresse und alle Verwendungen gleich. Das alte Bild kann noch eine Weile in Zwischenspeichern stehen.
- Papierkorb: Gelöschte Dateien liegen zuerst dort und funktionieren im Shop weiter. „Wiederherstellen“ bringt sie zurück. „Papierkorb leeren“ prüft jede Datei und löscht erst nach Eingabe des Bestätigungsworts.
- Aufräumen: „Unbenutzte Medien suchen“ ändert nichts, sondern zeigt eine Liste. Erst die Bestätigung verschiebt in den Papierkorb; „Rückgängig machen“ legt alles zurück.
- Beim Aufräumen nicht geprüft: Theme-Dateien, Dateien von Plugins und fremde Webseiten. Alben mit solchen Bildern in den Album-Einstellungen vom Aufräumen ausnehmen.
- Vorschaubilder: Größen je Album in den Album-Einstellungen. Nach einer Änderung „Vorschaubilder neu erzeugen“, sonst gelten sie nur für neue Bilder.
- Voraussetzung: Hintergrundverarbeitung (Cronjob) für Aufräumen, Papierkorb leeren und Vorschaubilder.
- Rechte: Medienverwaltung mit Lesen, Hochladen, Anlegen, Ändern und Löschen.
- Code: `docs/backend/media.md`, `docs/admin-api/media.md`.

### Product Streams

- Was: Artikel zusammenstellen, für Kategorien, Einkaufswelten und Cross-Selling. Entweder nach Bedingungen (der Shop findet passende Artikel laufend selbst) oder von Hand.
- Wo: neues Backend, Menü „Product Streams“.
- Neuer Stream: zuerst die Art wählen, sie lässt sich später nicht ändern; dann Name und Sortierung.
- Bedingungen: Ein Artikel muss alle erfüllen. Innerhalb einer Bedingung genügt ein Treffer, z. B. einer der gewählten Hersteller.
- Vorschau: zeigt neben den Bedingungen, welche Artikel ein Besucher sehen würde, auch vor dem Speichern. Shop, Währung und Kundengruppe sind wählbar.
- Von Hand: Artikel hinzufügen und entfernen gilt sofort.
- Löschen: Das Backend zeigt vorher, wo der Stream verwendet wird. Nutzt ihn noch eine Kategorie, dort zuerst einen anderen Stream wählen.
- Bedingungen aus Plugins bleiben erhalten, sind aber nur im Plugin oder klassischen Backend bearbeitbar.

### Eigenschaften

<a id="eigenschaften"></a>
- Was: Merkmale von Artikeln, die der Shop auf der Artikelseite zeigt und in Listen als Filter anbietet, z. B. Farbe oder Material.
- Wo: neues Backend, „Eigenschaften“ unter „Artikel“. Das klassische Modul öffnet der Link in der Kopfzeile.
- Drei Begriffe: Ein **Set** (z. B. „Kissen“) fasst Eigenschaften zusammen, ein Artikel hat höchstens ein Set. Eine **Eigenschaft** (z. B. „Farbe“) kann in mehreren Sets stehen. Ein **Wert** (z. B. „rot“) gehört zu einer Eigenschaft. Im klassischen Modul heißen sie Set, Gruppe und Option.
- Einrichten: Eigenschaft anlegen, Werte eintragen, Set anlegen und die Eigenschaften hinzufügen, dann am Artikel das Set und die Werte wählen.
- Sortierung der Werte: gilt je Set. Alphabetisch (9 cm vor 10 cm), nach Zahlenwert (auch mit Komma) oder in eigener Reihenfolge. Die eigene Reihenfolge steht auf der Seite der Eigenschaft unter „Reihenfolge ändern“.
- Mehrere Werte auf einmal: ein Wert je Zeile.
- „Als Filter anbieten“: Ist der Schalter aus, steht die Eigenschaft nur auf der Artikelseite.
- Eigenschaft aus einem Set entfernen: Artikel behalten ihre Werte, der Shop zeigt sie nicht mehr. Nach dem erneuten Hinzufügen sind sie wieder da, außer die Eigenschaften des Artikels wurden inzwischen neu gespeichert.
- Löschen: Der Dialog nennt, wie viele Artikel und Sets betroffen sind. Ein gelöschtes Set fehlt danach bei seinen Artikeln, eine gelöschte Eigenschaft verliert alle Werte. Filtert ein Product Stream nach einem Wert, muss zuerst der Stream geändert werden.
- Rechte: Ressource `property` mit `read`, `create`, `update` und `delete`.

### Grundeinstellungen im neuen Backend

<a id="grundeinstellungen-im-neuen-backend"></a>
- Was: Name und Anschrift des Shops, E-Mail-Versand, Anmeldung und Registrierung, Warenkorb und Kasse, Datenschutz, SEO und alle weiteren Grundeinstellungen.
- Wo: Neues Backend > Einstellungen > „Alle Einstellungen“. Das klassische Modul öffnet der Link in der Kopfzeile.
- Suchen: Ein Wort genügt, z. B. „Gutschein“ oder „Captcha“. Unter jedem Treffer stehen die gefundenen Felder.
- Mehrere Shops: Oben den Shop wählen. Felder ohne eigenen Wert übernehmen den des Hauptshops; „Zurücksetzen“ entfernt den eigenen Wert. Einige Felder gelten für alle Shops und sind nur beim ersten Shop änderbar.
- Vor folgenreichen Änderungen fragt das Backend nach, z. B. beim Wartungsmodus oder beim Abschalten der Widerrufsfunktion.
- Passwörter werden nie angezeigt. Leer lassen heißt: Das gespeicherte bleibt.
- „Shopseiten sofort aktualisieren“ leert den Seiten-Cache. Ohne Häkchen sehen Besucher Änderungen erst, wenn der Cache abläuft.
- Versandkosten > „SQL-Erweiterung für eigene Versandregeln“: nur mit dem Recht für eigenes SQL bei den Versandkosten änderbar. Der Shop probiert den Text vor dem Speichern mit einem Beispiel-Warenkorb aus, auch zusammen mit den eigenen Bedingungen der aktiven Versandarten. Prüfe danach die Kasse und die Produktexporte.

### Steuern, Kundengruppen, Preisgruppen

<a id="steuern-kundengruppen-preisgruppen"></a>
- Wo: neues Backend → Einstellungen → Grundeinstellungen → „Steuern“, „Kundengruppen“, „Preisgruppen“. Die Formulare in den Grundeinstellungen des klassischen Backends bleiben.
- Steuern: Der Satz gilt überall, solange keine Regel passt. Passen mehrere, gewinnt die genaueste: Bundesland, Land, Zone, überall. „Welcher Satz gilt?“ zeigt das Ergebnis für Kundengruppe und Lieferland.
- Satz ändern: Preise sind netto gespeichert, deshalb ändern sich sofort die Bruttopreise. Vorhandene Bestellungen bleiben unverändert.
- OSS: Die vorbelegten Regeln für andere EU-Länder stehen auf der Seite „Steuern“ und werden dort gemeinsam ein- und ausgeschaltet. Eine neue Kundengruppe bekommt sie automatisch.
- Kundengruppen: Preise brutto oder netto, Rabatt auf alles, Mindestbestellwert (Bestellung ablehnen oder Zuschlag), Rabatt nach Warenkorbwert. Das Kürzel steht fest, sobald Kunden, Preise oder Regeln es verwenden.
- Kundengruppe löschen: erst die Kunden auf der Seite der Gruppe in eine andere verschieben. Preise und Steuerregeln der Gruppe werden nach Rückfrage mit gelöscht.
- Preisgruppen: Mengenrabatte für mehrere Artikel. Hat ein Artikel eigene Staffelpreise, gilt beides: 8 € ab 10 Stück und 10 % ab 10 Stück ergeben 7,20 €. Artikelseite und Warenkorb zeigen denselben Preis. Welche Artikel beides haben, zeigt die Systemprüfung („Staffelpreise und Preisgruppe zugleich“).
- Mit Elasticsearch/OpenSearch nach Änderungen an Steuerregeln, Kunden- oder Preisgruppen den Suchindex neu aufbauen.

### Benutzer, Rollen und Rechte

- Was: Benutzer sind Personen, die sich im Backend anmelden. Eine Rolle fasst Rechte zusammen; jeder Benutzer hat genau eine Rolle.
- Wo: neues Backend, Einstellungen > Benutzerverwaltung (Benutzer) und „Rollen und Rechte“ direkt darunter. Eigenes Passwort und Sprache: Konto-Symbol oben rechts > „Mein Profil“.
- Neue Person: zuerst eine passende Rolle anlegen oder wählen, dann den Benutzer anlegen. Das Passwort auf sicherem Weg weitergeben; die Person ändert es unter „Mein Profil“.
- Rechte: je Bereich „Kein Zugriff“, „Nur ansehen“, „Einzelne Rechte“ oder „Voller Zugriff“. Was ein Recht zusätzlich braucht, kommt automatisch dazu. Die Vorschau unten fasst zusammen, was die Rolle darf.
- Passwortabfrage: Änderungen an Benutzern und Rollen verlangen das eigene Passwort, danach fünf Minuten lang nicht noch einmal.
- Abmeldung: Nach neuem Passwort, neuer Rolle oder Deaktivierung wird die Person sofort abgemeldet. Geänderte Rechte einer Rolle gelten sofort, ohne Abmeldung.
- Gesperrt nach falschen Passwörtern: Seite des Benutzers > „Jetzt entsperren“. Vorher nachfragen, ob es die Person selbst war.
- Grenzen: Du kannst nur Rechte vergeben, die du selbst hast. Der letzte aktive Administrator kann nicht gelöscht, deaktiviert oder herabgestuft werden.
- Wer das Unternehmen verlässt: Benutzer deaktivieren oder löschen und unter „Zugangsschlüssel“ prüfen, ob von ihm angelegte Schlüssel noch gebraucht werden; diese bleiben sonst gültig.

### Freitextfelder verwalten

<a id="freitextfelder-verwalten"></a>
- Was: eigene Felder für Artikel, Kunden, Bestellungen und viele andere Datensätze, z. B. „Material“ oder „Pflegehinweis“.
- Wo: neues Backend, „Freitextfeld-Verwaltung“ unter „Einstellungen“ > „Alle Einstellungen“. Das klassische Modul öffnet der Link in der Kopfzeile.
- Anlegen: Bereich wählen, „Neues Feld“, Bezeichnung eingeben, Art der Eingabe wählen, speichern. Danach steht das Feld im Formular des Datensatzes. Damit der Shop den Wert zeigt, muss das Theme das Feld ausgeben.
- Technischer Name: entsteht aus der Bezeichnung und heißt so in Theme, Import und Export. Nach einer Umbenennung müssen Theme, Plugins und Importdateien angepasst werden.
- Drei Gruppen: eigene Felder (alles änderbar), vorbereitete Felder wie `attr1` (einrichten ja, umbenennen und löschen nein) und Felder von Plugins oder vom Shop (nur ansehen).
- Auswahlliste: Die Bezeichnung sieht man, der gespeicherte Wert steht in der Datenbank. Die Bezeichnung lässt sich jederzeit ändern, der Wert sollte bleiben.
- Vorgabewert: gibt es bei Zahlen, Ja/Nein und Datum. Beim Anlegen erhalten ihn auch alle vorhandenen Datensätze, spätere Änderungen gelten nur für neue.
- Art ändern: Die Seite zeigt vorher, wie viele Werte nicht passen. Solche Werte werden geleert. Das lässt sich nicht rückgängig machen, deshalb vorher eine Datensicherung anlegen.
- Nicht mehr gebraucht: „In Formularen anzeigen“ ausschalten statt löschen, dann bleiben die Werte erhalten.
- Löschen und Umbenennen gehen nicht, solange ein Product Stream, Customer Stream, Filter, eine Sortierung, ein Suchfeld oder eine gespeicherte Vorlage das Feld nennt. Die Seite nennt sie.
- Gemeinsame Felder: Warenkorb und Bestellpositionen sowie einige andere Bereiche haben immer dieselben Felder. Anlegen und Löschen gilt für alle, „Werte leeren“ nur für den geöffneten Bereich.
- Große Shops: Änderungen an Artikeln oder Bestellungen möglichst in ruhigen Zeiten vornehmen, weil die Datenbank die Tabelle dabei umbaut.
- Mit Elasticsearch: Nach Änderungen an Feldern im Suchindex nennt die Seite den Befehl für den Neuaufbau.
- „Modelle neu erzeugen“: nur nötig, wenn ein Modul ein Feld nicht kennt, z. B. weil dem Webserver Schreibrechte fehlten.
- In den Formularen des neuen Backends stehen alle Felder, die „In Formularen anzeigen“ haben, in der eingestellten Reihenfolge und in der Sprache des Benutzers. Einige Arten von Datensätzen kann nur das klassische Backend auswählen; das Formular nennt diese Felder.
- Rechte: Ressource `attributes` mit `read` und `update`. Die Beschreibung der Felder darf jeder angemeldete Backend-Benutzer lesen, die Werte gehören zu den Datensätzen und deren Rechten.
- Über die Admin-API: `docs/admin-api/attributes.md`.

### Kategorien: Artikel, Sortierung und Duplizieren

- Was: Artikel zuordnen, Sortierungen und Filter der Artikelliste festlegen, Artikel von Hand sortieren, Kategorien duplizieren.
- Wo: „Artikel > Kategorien“, Kategorie öffnen, Reiter „Artikel“, „Sortierungen und Filter“ und „Reihenfolge“. Der Menüpunkt öffnet die neue Seite, das klassische Modul ist oben auf der Seite verlinkt.
- Artikel: nur in Kategorien ohne Unterkategorien und ohne Product Stream. Entfernen nimmt nur die Zuordnung weg, der Artikel bleibt.
- Sortierungen und Filter: Vorgabe des Shops oder eigene Auswahl. Die erste Sortierung gilt, bis Kundinnen und Kunden eine andere wählen. „Auf Unterkategorien übertragen“ ersetzt deren eigene Auswahl.
- Reihenfolge: ziehen, Schaltflächen oder Platz eintippen. Artikel davor behalten ihren Platz ebenfalls fest. Wirkt nur mit einer Sortierung nach Position (mitgeliefert: „Position“); steht sie nicht an erster Stelle, weist die Seite darauf hin.
- Duplizieren: im Baum oder unter „Weitere Aktionen“ der Kategorie. Kopiert Unterkategorien, Texte und Übersetzungen, auf Wunsch Artikel und Reihenfolge, nicht die Einkaufswelten. Große Zweige entstehen im Hintergrund (Cronjob der Hintergrundverarbeitung nötig) und werden erst am Ende sichtbar.
- Rechte: `category` mit `read` und `update`, zum Duplizieren `create`.

### E-Mail-Vorlagen im neuen Backend

<a id="backend-e-mail-vorlagen"></a>
- Was: Texte aller E-Mails, die der Shop verschickt: Bestellbestätigung, Statusmails, Belege, Anmeldung, Newsletter und eigene Vorlagen.
- Wo: Menüeintrag „E-Mail-Vorlagen“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Vorschau: zeigt die E-Mail mit erfundenen Daten so, wie sie im gewählten Shop aussieht, auch vor dem Speichern. Echte Kundendaten erscheinen nie.
- Quelltext: HTML-Fassung und Textfassung mit Zeilennummern und einer Liste der Variablen zum Einfügen.
- Fehler: Kann der Shop eine Vorlage nicht verarbeiten, nennt die Seite Feld und Zeile. Speichern geht dann nur nach einer Rückfrage, weil die E-Mail sonst nicht ankommt.
- Testmail: geht an eine Adresse, die du eingibst, mit „[Test]“ im Betreff; höchstens 20 je Stunde.
- Anhänge: Dateien aus der Medienverwaltung für alle Shops oder einen Shop. Änderungen gelten sofort.
- Eigene Vorlagen lassen sich umbenennen und löschen, Vorlagen des Shops nicht. Duplizieren geht bei allen.
- Umbenennen: Cronjobs übernehmen den neuen Namen, Plugins nicht.
- Emojis: gehen nur in der HTML-Fassung, als Zeichencode wie `&#128512;`.
- Rechte: Ressource `mail`.

### Shopseiten im neuen Backend

<a id="backend-shopseiten"></a>
- Was: Seiten wie Impressum, AGB, Datenschutz oder „Über uns“ und die Menüs, in denen sie stehen.
- Wo: Menüeintrag „Shopseiten“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Gruppen: Jede Gruppe ist ein Menü im Shop, z. B. eine Spalte der Fußzeile. Eine Seite kann in mehreren stehen. „In Bearbeitung“ ist die Ablage für Seiten, die in keinem Menü stehen sollen.
- Unterseiten: Sie erscheinen im Menü nur, wenn die übergeordnete Seite in derselben Gruppe steht. Die Übersicht kennzeichnet Seiten, die deshalb fehlen.
- Link statt Inhalt: Mit einem Linkziel führt der Menüpunkt dorthin, z. B. zum Kontaktformular. Der Inhalt bleibt gespeichert.
- Rechtstexte: AGB, Versandkosten, Datenschutz und Widerruf sind aus dem Bestellabschluss und anderen Texten verlinkt. Vor dem Löschen oder Deaktivieren nennt das Backend diese Stellen. Den Inhalt kannst du jederzeit ändern.
- Andere Menüs je Shop: Eine Gruppe kann eine andere in ausgewählten Shops ersetzen.
- Nach dem Speichern sind Seite, Menüs und Adresse sofort aktuell.
- Rechte: Ressource `site`; für ein anderes Kürzel einer Gruppe zusätzlich `config` / `update`.

### Caches und Performance

- Was: Cache leeren, Produktivmodus, Performance-Einstellungen und Sitemap im neuen Backend.
- Cache leeren: Besen-Symbol in der Kopfzeile oder Strg+Alt+X, dann bestätigen. Niemand wird abgemeldet, Warenkörbe bleiben. Der Shop ist danach kurz langsamer.
- Wann nötig: wenn eine Änderung im Shop nicht zu sehen ist, z. B. nach Arbeiten am Theme oder an Plugins. Nach dem Speichern von Artikeln und Kategorien ist es nicht nötig.
- Einzelne Caches: „Einstellungen“ > „Caches und Performance“. Dort steht zu jedem Cache, was er enthält und was nach dem Leeren passiert.
- Produktivmodus: im laufenden Betrieb immer einschalten. Der Entwicklungsmodus ist nur für den Aufbau des Shops gedacht.
- Performance-Einstellungen: „Per Cronjob“ ist für Topseller, Empfehlungen, Suche, SEO-URLs und Sitemap die richtige Wahl, sobald der Cronjob des Shops eingerichtet ist.
- Sitemap: eigene Adressen ergänzen, einzelne Artikel oder ganze Bereiche ausschließen. Änderungen stehen in der Sitemap, sobald sie neu erzeugt wurde.
- Von Hand neu berechnen oder aufwärmen: Seite „Wartungsläufe“.

### Länder, Währungen und Nummernkreise im neuen Backend

<a id="laender-waehrungen-nummernkreise"></a>
- Wo: Einstellungen → Grundeinstellungen → Länder, Länder-Zonen, Währungen, Lokalisierungen, Preiseinheiten, Nummernkreise.
- Land freischalten: „Aktiv“ und „Lieferung erlaubt“ einschalten, mehrere auf einmal über die Auswahl in der Liste. Danach das Land bei den Versandarten auswählen; ohne Versandart kann dorthin niemand bestellen.
- ISO-Code, Zone oder Zonenname ändern: Vor dem Speichern zeigt das Backend, was sich dadurch ändert. Risikoregeln, Länderaufschläge der Zahlungsarten und Steuerregeln zieht es mit. Punkte unter „Bitte prüfen“ selbst ansehen.
- Bundesland als Pflichtangabe: erst Bundesländer anlegen, dann einschalten.
- Währungen: Der Kurs sagt, wie viel ein Euro (Standardwährung) in der anderen Währung kostet. Der Shop ruft keine Kurse ab.
- Nummernkreise: Eingetragen wird die zuletzt vergebene Nummer, die nächste steht daneben. Ändern verlangt das Passwort und wird protokolliert (Protokoll im Backend).
- Nummernkreise für Rechnungen, Gutschriften und Stornorechnungen lassen sich nicht unter eine vergebene Nummer senken, weil Rechnungsnummern nur einmal vorkommen dürfen. Bei Bestellungen, Kunden und Lieferscheinen fragt das Backend nach, ebenso bei Nummernkreisen von Plugins und Nummern mit Buchstaben.
- Löschen ist gesperrt, solange Bestellungen, Kunden, Artikel oder Shops den Eintrag verwenden. Länder stattdessen abschalten. Ist ein Land bei einer Zahlungsart als einziges gewählt, dort zuerst ein anderes Land wählen.

### Suche, Filter und Sortierungen

- Was: festlegen, was Besucher finden, womit sie Artikellisten eingrenzen und wie sie sie sortieren.
- Wo: neues Backend, Menü „Suche und Filter“; auch über die Grundeinstellungen erreichbar.
- Suchfelder: Je höher die Relevanz, desto weiter oben stehen Artikel mit einem Treffer in diesem Feld. 0 schließt das Feld aus. Nach einem neuen Feld den Suchindex neu aufbauen, am besten zu einer ruhigen Zeit: Währenddessen findet die Suche weniger.
- Filter: gelten für Kategorien und Suche. In Kategorien erscheinen sie sofort, wenn „In Kategorien anzeigen“ an ist und die Kategorie keine eigene Auswahl hat. In der Suche erst, wenn sie auf der Seite „Suche“ gewählt sind.
- Eigene Filter: nach einem Freitextfeld (z. B. Material) oder kombiniert aus Bedingungen oder einem Product Stream (z. B. „Reduzierte Ware bis 50 Euro“).
- Mitgelieferte Filter lassen sich abschalten, nicht löschen.
- Vorschau: zeigt vor dem Speichern, was Besucher sehen. Bleibt sie leer, passt kein Artikel, und der Shop blendet den Filter aus.
- Sortierungen: Mehrere Kriterien gelten nacheinander, z. B. erst Lagerbestand, dann Preis. Product Streams mit dieser Sortierung folgen der Änderung.
- Mitgelieferte Beschriftungen übersetzt der Shop selbst. Wer sie ändert, übersetzt sie über das Übersetzungssymbol.
- Mit der HQ Enterprise Suche und OpenSearch gelten Relevanz und Suchindex dieser Seite nicht.
- Den Suchindex baust Du unter „Einstellungen“ > „Wartungsläufe“ neu auf. Die Seite „Suche“ zeigt, von wann er ist.
- Sortierung nach Hersteller: lege eine Sortierung mit dem Kriterium „Hersteller“ an. Am besten folgt ein zweites, z. B. der Artikelname. Artikel ohne Hersteller stehen immer am Ende.
- Sortierung nach Lieferzeit: Kriterium „Lieferzeit“. Zuerst kommen sofort lieferbare Artikel und Downloads, dann zählt die erste Zahl der Lieferzeit in Tagen („2-3“ = 2). „2 Wochen“ zählt als 14 Tage, „1 Monat“ als 30, „1 Jahr“ als 365, „24 h“ als 1. Noch nicht erschienene Artikel zählen mit den Tagen bis zum Erscheinungsdatum.
- Am Ende stehen in beiden Richtungen Texte ohne Zahl („auf Anfrage“, „KW 12“, ein Datum, „Mai 2027“), danach Artikel ohne Lieferzeit und ausverkaufte Abverkaufsartikel.
- Beide Kriterien gelten auch in Product Streams, die eine solche Sortierung verwenden. In der Suche erscheint eine neue Sortierung erst, wenn du sie auf der Seite „Suche“ auswählst.
- Mit Elasticsearch oder OpenSearch: nach dem Update den Index einmal neu aufbauen, sonst ordnen die neuen Kriterien nur Artikel, die seitdem geändert wurden.

### Gutscheine im neuen Backend

- Was: Rabattaktionen mit einem Code für alle oder mit individuellen Codes, die je einmal gelten. Die Seite heißt „Rabattaktionen und Gutscheine“, weil gekaufte Gutscheine als Zahlungsmittel dazukommen sollen.
- Wo: Menü „Rabattaktionen und Gutscheine“ unter „Marketing“; das klassische Modul „Gutscheine“ erreichst du über den Link oben auf der Seite.
- Anlegen: Bezeichnung, Art, Bestellnummer und Wert eingeben. Unter „So wirkt der Code“ steht, was die Kundschaft bekommt. Mehr zur Art: [Rabattaktionen und ihre Art](#gutschein-arten).
- Individuelle Codes: erst speichern, dann im Reiter „Codes“ „Codes erzeugen“. Große Mengen laufen im Hintergrund weiter (Cronjob der Hintergrundverarbeitung nötig).
- Codes ersetzen: Nur freie Codes werden ungültig. Eingelöste und vergebene Codes und solche in einem Warenkorb bleiben. Gedruckte Codes, die der Shop nicht als vergeben kennt, gelten als frei und werden ersetzt.
- Deaktivieren statt löschen: „Weitere Aktionen“, „Deaktivieren“ beendet die Gültigkeit sofort. Einträge mit eingelösten oder vergebenen Codes lassen sich nicht löschen.
- Exportieren: Schaltfläche „Exportieren“ über der Liste der Codes. Die Datei enthält auch Namen von Kundinnen und Kunden und gehört in sichere Hände.
- Rechte: `voucher` mit `read`, `create`, `update`, `delete`, `export` und `generate` (Codes erzeugen und Status ändern).

### Wartungsläufe

- Was: Berechnete Daten des Shops erneuern, Seiten und Design vorab erzeugen, Kategorien reparieren. Wo: „Einstellungen“ > „Wartungsläufe“.
- Im Alltag nicht nötig: Der Shop erneuert die Daten selbst. Starte einen Lauf nach größeren Änderungen, nach einem Import oder wenn etwas veraltet aussieht.
- Läufe arbeiten im Hintergrund. Du kannst die Seite schließen, anhalten, fortsetzen oder abbrechen. Der Shop bleibt erreichbar.
- SEO-URLs: nach Änderungen am Muster der Adressen. Alte Adressen leiten weiter.
- Suche und Empfehlungen: Suchindex, Topseller, „Kunden kauften auch“ und „Kunden haben sich ebenfalls angesehen“, z. B. nach dem Import von Bestellungen.
- Seiten vorab erzeugen: nach dem Leeren des Caches oder vor einer Werbeaktion. „Normal“ belastet den Server wenig.
- Design vorab erzeugen: nach Änderungen an Theme oder Plugins. Hat ein Theme einen Fehler, behält der Shop das bisherige Design.
- Kategorien reparieren: erst „Jetzt prüfen“. Du siehst, welche Zuordnungen ins Leere zeigen und gelöscht würden. Artikel und Kategorien löscht der Lauf nie.
- Bleibt ein Lauf stehen, steht der Grund dabei, z. B. eine Firewall, die Aufrufe des Servers an den eigenen Shop sperrt. Danach „Fortsetzen“.
- Rechte: Ressource `performance`: `read` zum Ansehen, `update` zum Starten; Seiten vorab erzeugen geht auch mit `clear`.

### Zahlungsarten und Risikomanagement im neuen Backend

- Wo: Menü „Zahlungsarten“ und „Riskmanagement“ unter „Einstellungen“; die klassischen Module erreichst du über den Link oben auf der Seite.
- Länder und Shops: „In allen Ländern“ gilt, solange kein Land ausgewählt ist, bei Shops ebenso. Beim Entfernen der letzten Zuordnung fragt das Backend nach. Soll niemand mehr so zahlen, die Zahlungsart deaktivieren.
- Versandarten: Eine Zahlungsart muss bei mindestens einer aktiven Versandart ausgewählt sein, sonst kann niemand damit bestellen. Die Seite weist darauf hin.
- Passt zu einem Land und Shop gar keine Zahlungsart, bietet der Shop dort alle aktiven an.
- Aufschläge: fester Betrag und Betrag je Lieferland (in den Versandkosten), Prozent vom Warenkorb (eigene Position). Die Versandart kann das unter „Zahlungsart-Aufschlag“ ändern oder abschalten. Ein Minus davor ist ein Nachlass. Die Beträge stehen in der Standardwährung.
- Reihenfolge: „Reihenfolge ändern“ über der Liste, Einträge ziehen oder mit den Pfeilen verschieben.
- E-Rechnung: „E-Rechnung: Zahlungsart (BT-81)“ steht auf der Seite der Zahlungsart unter „Freitextfelder“.
- Risikoregeln: „Zahlungsart sperren, wenn …“. Eine zutreffende Regel genügt; bei zwei Bedingungen in einer Regel müssen beide zutreffen. Beispiel: Rechnung sperren, wenn der Kunde neu ist und der Warenwert mindestens 200 € beträgt.
- Sperren alle Regeln jede Zahlungsart, bietet der Shop trotzdem die Fallback-Zahlungsart der Grundeinstellungen an. Die Seite nennt sie.
- Regeln von Plugins, die das Backend nicht kennt, bleiben wirksam und unverändert. Kennt sie auch der Shop nicht mehr, warnt die Seite: Der Bestellabschluss überspringt sie dann und schreibt einen Eintrag ins Systemprotokoll. Sie sperrt die Zahlungsart also nicht.
- Löschen: nur selbst angelegte Zahlungsarten ohne Bestellungen und Kunden. Mitgelieferte und Zahlungsarten von Plugins deaktivieren.
- Rechte: `payment` mit `read`, `create`, `update`, `delete`; `riskmanagement` mit `read`, `save`, `delete` (Regeln entfernen).

### Shops und Sprachshops

<a id="shops-und-sprachshops"></a>
- Wo: Neues Backend > Einstellungen > Shops. Das Formular im klassischen Backend bleibt.
- Eigenständiger Shop: eigene Domain oder eigener Pfad, eigenes Design, eigene Kategorien. Sprachshop: gehört zu einem Shop und übernimmt Domain, Design, Währungen und Kundenbereich.
- Neuen Shop anlegen: Er beginnt inaktiv. Erst alles einrichten, dann einschalten.
- Neue Domain: Vor dem Speichern den angebotenen Prüflink öffnen. Erscheint die Anmeldung des Backends ohne Warnung, zeigt die Domain auf diesen Server und das Zertifikat passt.
- Vor Änderungen an Domain, Pfad, Verschlüsselung, weiteren Domains, Hauptshop oder Status zeigt das Backend, was danach gilt, und fragt das Passwort ab.
- Doppelte Adressen lehnt das Backend ab und nennt den anderen Shop.
- Löschen geht nur ohne Bestellungen, Kunden, Widerrufe, Sprachshops und Inhalte, die nur diesem Shop zugeordnet sind, auch im klassischen Backend. Sonst den Shop deaktivieren. Einstellungen, Übersetzungen, Textbausteine und offene Artikel-Benachrichtigungen des Shops werden mitgelöscht. Der Standardshop lässt sich weder löschen noch deaktivieren; zum vorübergehenden Schließen den Wartungsmodus nutzen.
- Nach einer neuen Adresse die SEO-URLs unter „Wartungsläufe“ neu erzeugen.

### Textbausteine im neuen Backend

- Was: Alle Texte des Shops ändern und übersetzen, zum Beispiel auf Schaltflächen, in Hinweisen und auf Belegen.
- Wo: Menü „Textbausteine“ unter „Einstellungen“; das klassische Modul erreichst du über den Link oben auf der Seite.
- Finden: Shop und Sprache wählen, dann den Text eingeben, den du im Shop siehst. Links lässt sich ein Bereich wählen, zum Beispiel „Warenkorb und Kasse“.
- Ändern: Text anklicken, ändern, speichern. Der Shop zeigt ihn sofort. Platzhalter in geschweiften Klammern müssen bleiben, sie stehen für Namen oder Zahlen.
- Übersetzen: Symbol „Text in allen Sprachen“. Ein leeres Feld bedeutet, dass der Shop den Text darunter zeigt. Was noch fehlt, zeigt „Nur nicht übersetzte“.
- Updates: Eigene Texte bleiben erhalten. „Eigenen Text entfernen“ holt bei Übersetzungen den Standardtext zurück.
- Löschen: Nur für eigene Textbausteine und Reste entfernter Plugins sinnvoll. Löschst du einen mitgelieferten Text, bleibt seine Stelle im Shop meist leer, bis das nächste Update ihn wieder einspielt.
- Mit einer Datei arbeiten: „Zum Übersetzen exportieren“, in Excel bearbeiten, „Importieren“. Vor dem Speichern zeigt eine Vorschau, was neu, geändert, unverändert oder abgelehnt ist. Exportiere vorher, denn ein Import lässt sich nicht zurücknehmen. Große Dateien brauchen den Cronjob der Hintergrundverarbeitung.
- Rechte: `snippet` mit `read`, `create`, `update` und `delete`; der Import braucht `create` und `update`.

### Inhaltstypen im neuen Backend

<a id="inhaltstypen-neues-backend"></a>
- Wozu: eigene Inhalte mit eigenen Feldern, z. B. FAQ, Rezepte, Filialen. Wo: Einstellungen > Inhaltstypen. Die Einträge pflegst du über den Menüpunkt des Typs.
- Anlegen: Name, Menüpunkt mit Symbol, dann die Felder. Rechts zeigt die Seite, wie das Formular aussieht. Der technische Name steht nach dem Anlegen fest.
- Im Shop zeigen: braucht je ein Feld für Titel, Text und Bild. Die Seite zeigt eine Beispieladresse und warnt, wenn alle Einträge dieselbe bekämen. Ändert sich die Vorlage, bekommen vorhandene Einträge ihre neue Adresse beim Neuaufbau der SEO-URLs unter „Wartungsläufe“; die Seite verlinkt ihn.
- Rechte: Benutzer ohne Administratorrechte sehen den neuen Menüpunkt erst, wenn ihre Rolle das Recht dafür hat.
- Felder ändern: Vor dem Speichern steht, welche Spalten sich ändern und wie viele Werte verloren gehen. Dann sind Name des Typs und Passwort nötig; vorher die Datenbank sichern.
- Löschen entfernt auch alle Einträge, Übersetzungen, Rechte und Adressen. Gesperrt, solange ein anderer Inhaltstyp darauf verweist.
- Meldung „Die Tabelle passt nicht zum Inhaltstyp“: „Reparieren“ gleicht sie an und fragt, bevor Werte verloren gehen.
- Meldung, dass der Cache nicht geleert wurde: erst Cache leeren, dann Plugins installieren.
- Verweise auf den eigenen Inhaltstyp und gegenseitige Verweise sind möglich, z. B. „verwandte Fragen“. Ein Eintrag, der schon geladen wird, erscheint in der tieferen Ebene nicht noch einmal.
- Menüsymbol: eines der 41 Symbole oder „Andere CSS-Klasse“, z. B. von einem Plugin. Das neue Backend zeigt dafür ein allgemeines Symbol.

### PDF-Belege im neuen Backend

<a id="backend-pdf-belege"></a>
- Was: Aussehen und Texte von Rechnung, Lieferschein, Gutschrift, Stornorechnung und eigenen Belegarten.
- Wo: Grundeinstellungen, Eintrag „PDF-Belege“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Bearbeiten: links den Bereich wählen, z. B. Logo oder Fußzeile. Rechts zeigt die Vorschau das Ergebnis, auch vor dem Speichern.
- Vorschau: enthält erfundene Daten, verbraucht keine Belegnummer und speichert nichts. „Als PDF herunterladen“ zeigt den Beleg genau so, wie ihn der Shop erzeugt.
- Vorhandene Belege ändern sich nie. Änderungen gelten für Belege, die danach entstehen.
- Logo: Bild aus der Medienverwaltung mit Höhe in Millimetern. Bilder von fremden Servern fehlen in der PDF, solange der Server nicht in `pdf.allowedRemoteHosts` steht; die Seite weist darauf hin.
- Platzhalter wie `{config name=bankAccount}` setzen Angaben aus den Grundeinstellungen ein.
- Zusatzansicht: zeigt HTML und CSS des Bereichs.
- Texte je Shop: oben einen anderen Shop wählen und „Eigener Text für diesen Shop“ einschalten. Ein leeres Feld zeigt den Text des Standardshops.
- Übertragen: „Auf andere Belege übertragen“ ersetzt gewählte Bereiche in gewählten Belegarten, z. B. überall dieselbe Fußzeile.
- Eigene Belegart: braucht meist einen eigenen Nummernkreis, damit in den Rechnungsnummern keine Lücken entstehen. Der technische Name lässt sich danach nicht mehr ändern.
- Löschen: geht nur bei eigenen Belegarten, zu denen es keine Belege gibt.
- Rechte: Ressource `config`.

### Formulare im neuen Backend

<a id="backend-formulare"></a>
- Was: Formulare wie Kontakt, Rückgabe oder Partneranfrage. Der Shop sendet die Eingaben als E-Mail; gespeichert werden sie nicht.
- Wo: Menüeintrag „Formulare“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Neues Formular: mit der Startvorlage „Kontaktformular“ oder leer. Es ist zuerst inaktiv, damit du es in Ruhe einrichten kannst.
- Felder: Bezeichnung und Art der Eingabe wählen, mit den Pfeilen sortieren. Den technischen Namen vergibt das Backend.
- E-Mail: Platzhalter wie `{sVars.email}` per Klick einfügen; beim Senden steht dort die Eingabe. Andere Smarty-Befehle und HTML funktionieren in dieser E-Mail nicht, das Backend weist auf solche Stellen hin.
- Antwortadresse: Damit du direkt antworten kannst, braucht das Formular ein Feld der Art „E-Mail-Adresse“.
- Anfrage zum Artikel: Das Formular für „Fragen zum Artikel?“ steht in den Grundeinstellungen („Anfrageformular“). Die Felder `sordernumber` und `inquiry` füllt der Shop dort von selbst.
- In den Shop bringen: Die Adresse steht auf der Seite des Formulars. Für das Menü eine Shopseite mit diesem Linkziel anlegen.
- Vorschau: zeigt Formular, Bestätigung und E-Mail je Shop mit seinen Übersetzungen, auch vor dem Speichern. Captcha und Datenschutzhinweis fehlen dort. Es wird keine E-Mail gesendet.
- Rechte: Ressource `form` mit `read`, `createupdate` und `delete`.

### Plugins verwalten im neuen Backend

<a id="plugins-verwalten"></a>
- Was: Plugins installieren, einschalten, aktualisieren und entfernen; neue Plugins als ZIP-Datei hochladen.
- Wo: neues Backend → Einstellungen → „Plugin Manager“. Den klassischen Plugin-Manager öffnet der Link in der Kopfzeile.
- Neues Plugin: „Plugin hochladen“, ZIP-Datei wie vom Hersteller geliefert wählen, Ergebnis der Prüfung lesen, übernehmen, installieren, aktivieren. Beim Prüfen ändert sich am Shop noch nichts.
- Nur Plugins aus vertrauenswürdiger Quelle hochladen: Ein Plugin hat Zugriff auf den ganzen Shop. Die Prüfung findet Fehler, keine bösen Absichten.
- Neue Version: genauso hochladen, danach „Aktualisieren“. Vorher eine Datensicherung anlegen; zurück zur alten Version geht es sonst oft nicht.
- Vorübergehend ausschalten: „Deaktivieren“. Einstellungen und Daten bleiben.
- Deinstallieren: „Daten behalten“ hebt Einstellungen und Daten für später auf, „Daten löschen“ entfernt sie endgültig und verlangt das Passwort. Manche Plugins können ihre Daten nicht behalten; der Dialog sagt das vorher.
- Dateien löschen: erst nach der Deinstallation möglich.
- Abgesicherter Modus: schaltet alle zusätzlichen Plugins auf einmal aus und beim Beenden dieselben wieder ein. So zeigt sich, ob ein Plugin eine Störung verursacht. Auch Kunden merken das, etwa bei Zahlungsarten.
- Nichts geht mehr: `/admin/plugin-rescue` öffnen (die Seite erscheint meist von selbst) und das zuletzt geänderte Plugin ausschalten. Hilft das nicht, „Dateien zurücknehmen“. Ohne Anmeldung auf dem Server im Ordner des Shops: `php bin/console nuevo5:plugin:rescue`.
- Rechte: Ressource „pluginmanager“ mit den Rechten zum Ansehen, Installieren, Aktualisieren und Hochladen. Das Recht zum Hochladen ist so mächtig wie Administratorrechte; nur wenigen geben.
- Hochladen ganz abschalten: in `config.php` `'nuevo5_code_upload' => ['enabled' => false]`. Gilt für Plugins und Themes in beiden Backends.
- „Plugin hochladen“ im klassischen Plugin-Manager öffnet die neue Seite. Eventuell ist dort zuerst eine Anmeldung nötig; danach die Liste im klassischen Plugin-Manager neu laden.
- Themes eines Plugins stehen nach dem Aktivieren im Theme-Manager. Deinstallieren geht erst, wenn kein Shop und kein anderes Theme sie mehr braucht.
- Noch im klassischen Backend: Konfigurationsformulare mit eigenen Schaltflächen oder eigenem Code des Plugins.
- Probestart: Vor dem Aktivieren und Aktualisieren probiert der Shop das Plugin in einem eigenen Prozess aus; das dauert einige Sekunden. Startet er damit nicht, bleibt das Plugin ausgeschaltet, der Shop läuft weiter und du siehst die Fehlermeldung für den Hersteller.
- „Der Server konnte das Plugin nicht vorab ausprobieren“: Der Webserver darf keine Prozesse starten oder findet das passende PHP nicht. Das Plugin ist dann trotzdem aktiv; Shop und Backend gleich prüfen. Abhilfe: in `config.php` unter `plugin_management` → `load_check` → `php_binary` den Pfad zu PHP angeben.
- Kein Probestart möglich: Dann steht schon vor dem Aktivieren und Aktualisieren eine Warnung im Dialog, beim Hochladen auf der Seite. Einschalten geht trotzdem. Lege vorher eine Datensicherung an. Geht danach etwas nicht mehr, hilft der abgesicherte Modus auf der Seite „Plugins“ oder die Notfall-Seite `/admin/plugin-rescue`.
- Grund nachsehen: Einstellungen → „Systemprüfung“ → „Plugins vorher ausprobieren“. „Probestart für Plugins“ probiert es auf Wunsch wirklich aus.
- Viele Hoster sperren PHP-Funktionen wie `proc_open`, damit eingeschleuster Code keine Programme starten kann. Diese Sperre schützt den Shop. Lass sie nur aufheben, wenn dir der Probestart wichtiger ist.
- Ohne Freigabe: das Plugin auf der Konsole einschalten, `php bin/console sw:plugin:activate <Name>`, mit derselben PHP-Version wie der Webserver. Dort sind Prozesse oft erlaubt. Ob es auf deinem Server so ist, zeigt vorher `php -r "var_dump(function_exists('proc_open'));"` mit `bool(true)`. Konnte die Konsole das Plugin nicht ausprobieren, sagt sie das nach dem Einschalten mit dem Grund.
- Update auf dem Server (`php bin/console sw:plugin:update <Name>`): Startet der Shop mit den neuen Dateien nicht, holt die Konsole die vorigen Dateien zurück, wenn sie von einem Hochladen im Backend aufgehoben sind. Sonst schaltet sie das Plugin aus und sagt es. Nach der Reparatur: `php bin/console sw:plugin:activate <Name>`. Startet nicht einmal die Konsole: `php bin/console nuevo5:plugin:rescue <Name> --withdraw` schaltet das Plugin aus und holt die vorigen Dateien zurück oder nimmt die defekten aus dem Plugin-Ordner.
- Die Konsole bricht ab und nennt ein Plugin: `php bin/console nuevo5:plugin:rescue <Name>` schaltet es aus, ohne seinen Code auszuführen. Sind seine Dateien defekt, nimmt `--withdraw` auch sie zurück. Danach die Dateien neu einspielen und das Plugin wieder einschalten.

### Versandarten und Feiertage im neuen Backend

- Wo: Menü „Versandkosten“ unter „Einstellungen“, darunter „Feiertage“; das klassische Modul erreichst du über den Link oben auf der Seite.
- Länder und Zahlungsarten: Ohne Auswahl gilt eine Versandart nirgends. Bei Shop und Kundengruppe bedeutet keine Auswahl „für alle“.
- Kosten: Jede Zeile gilt ab ihrem Wert und endet, wo die nächste beginnt. „Beispiel ausrechnen“ zeigt, was der Shop berechnet.
- Arten: Standard (wählbar), Ausweich-Versandart (springt ein, wenn nichts passt, und ignoriert alle Bedingungen), Aufschlag, Abschlag (Beträge ohne Minus) und Aufschlag als eigene Position.
- Fehlende Versandarten: Über der Liste steht, welche aktiven Lieferländer und Zahlungsarten keine Versandart haben. Vor dem Speichern oder Löschen fragt das Backend nach, wenn eine solche Lücke entsteht, auch wenn sie nur einzelne Shops oder Kundengruppen betrifft.
- Wochentage: Die Seite nennt die Tage, an denen die Versandart gilt. Beginnt der Zeitraum später in der Woche, als er endet, zählen erster und letzter Tag nicht mit.
- Aufschläge mit Wochentagen: Montag zählt jetzt als Montag. Prüfe bestehende Aufschläge, die auf Tage begrenzt sind.
- Eigenes SQL: nur mit dem Recht `sql_rule`. „Ausprobieren“ zeigt das Ergebnis an einem Beispiel, ohne etwas zu speichern. Fehlerhaftes SQL lässt sich nicht speichern.
- Feiertage: fester Tag im Jahr oder Abstand zu Ostersonntag. Bei welcher Versandart sie gelten, wählst du dort unter „Ausnahmen“. Fallen zwei Feiertage auf einen Tag, wähle beide.
- Rechte: `shipping` mit `read`, `create`, `update`, `delete`, `sql_rule`.

### Theme-Manager im neuen Backend

- Was: Aussehen je Shop wählen und anpassen. Wo: Einstellungen > Theme-Manager.
- „Vorschau“ zeigt das Theme nur dir in diesem Browser, „Verwenden“ allen Besuchern. Sprachshops haben das Theme ihres Hauptshops.
- Nach „Verwenden“ und „Speichern“ erzeugt der Shop zuerst das neue Design. Gelingt das nicht, bleibt das bisherige aktiv und die Meldung nennt den Grund.
- „Anpassen“: Farben, Schriften, Logos und Verhalten je Shop. Ist ein Text auf seinem Hintergrund schwer lesbar (WCAG 2.2 AA), steht ein Hinweis am Feld. „Vorlagen“ füllen mehrere Felder auf einmal.
- Für andere Farben oder Logos braucht es kein eigenes Theme. „Neues Theme“ ist für eigene Vorlagen und Stile gedacht.
- „Hochladen“ nimmt ein Theme als ZIP-Datei an und fragt nach deinem Passwort. Ein Theme enthält Programmcode: nur Dateien aus vertrauenswürdiger Quelle verwenden. Ein vorhandenes eigenes Theme wird nur nach Rückfrage ersetzt, seine Einstellungen bleiben.
- „Löschen“ entfernt auch den Ordner auf dem Server. Mitgelieferte und benutzte Themes sind geschützt.
- Rechte: `theme` mit `read`, `preview`, `changeTheme`, `configureTheme`, `configureSystem`, `createTheme` (auch löschen), `uploadTheme`.
- Themes aus Plugins erscheinen, sobald das Plugin aktiv ist. Fehlt eines, hilft „Neu einlesen“.
- Abschalten: `'nuevo5_code_upload' => ['enabled' => false]` in `config.php` sperrt Anlegen und Hochladen in beiden Backends, auch das Hochladen von Plugins.

### Systeminfo

- Was: prüft, ob Server und Installation in Ordnung sind. Wo: „Einstellungen“ > „Systeminfo“.
- Oben stehen Fehler und Warnungen mit Erklärung. Fehler beheben, z. B. mit dem Hoster; Warnungen beobachten.
- „Gesperrte Pfade prüfen“ testet, ob der Webserver interne Dateien ausliefert. Nach jedem Serverumzug ausführen.
- „Verzeichnisse“: Kann der Shop irgendwo nicht schreiben, fehlen z. B. Bilder oder Belege.
- „Dateien“: zeigt Dateien, die vom Original abweichen. Nach einem Einbruch oder bei seltsamem Verhalten prüfen.
- Rechte: Ressource `systeminfo`: `read`.

### Protokolle

- Was: „Änderungen“ zeigt, wer im Backend was geändert hat. „Technische Meldungen“ zeigt Fehler des Shops. Wo: „Einstellungen“ > „Logfile“.
- Änderungen nennen Datensatz und Feldnamen, nie die Werte.
- Einträge gelöscht? Das Löschen steht selbst im Protokoll und lässt sich nicht löschen.
- Aufbewahrung: 30 Tage, einstellbar unter „Grundeinstellungen“ > „Log“. Gelöscht wird nur, wenn das mitgelieferte Plugin „CronRefresh“ installiert und aktiv ist.
- Technische Meldungen: Datei nach Tag wählen, nach Schwere filtern, suchen, herunterladen. Passwörter, Adressen und Kontonummern sind durch `***` ersetzt.
- Vor dem Weitergeben trotzdem durchsehen: Ein Name mitten in einem Satz wird nicht erkannt.
- Jedes Ansehen und Herunterladen steht unter „Änderungen“.
- Rechte: Ressource `log`: `read`, `delete`, `system` (technische Meldungen).
- Einträge über Exporte von Kundendaten und über Löschungen bleiben bis zum Ende ihrer Aufbewahrungsfrist, seit 2026-12-31 auch im klassischen Log-Modul.

### Cronjobs

- Was: Aufgaben, die der Shop regelmäßig von selbst erledigt, z. B. Aufräumen oder Suchindex. Wo: „Grundeinstellungen“ > „Cronjobs“.
- Einrichten: Der Server muss den Shop jede Minute aufrufen. Die Seite zeigt den fertigen Befehl zum Kopieren und meldet, wenn der Aufruf ausbleibt.
- Läuft die „Hintergrundverarbeitung“ nicht, bleiben Importe, Exporte, Massenänderungen und Webhooks stehen.
- „Beim nächsten Aufruf ausführen“: startet einmal zusätzlich. Die regelmäßige Uhrzeit bleibt.
- „Hängt“: Der letzte Lauf hat sich nicht abgemeldet, der Cronjob startet nicht mehr. „Freigeben“ löst das. Ist unklar, ob der Lauf noch arbeitet, warnt die Seite: Er könnte doppelt laufen.
- Das Löschen von Gastkonten und abgebrochenen Bestellungen ist im Auslieferungszustand ausgeschaltet und startet erst nach dem Einschalten.
- Fehlgeschlagen: Der Grund steht im Cronjob und oft genauer in den technischen Meldungen.
- Löschen lassen sich nur eigene Cronjobs und Reste entfernter Plugins. Alles andere ausschalten.
- Rechte: Ressource `config`: `read`, `create`, `update`, `delete`.
- Reihenfolge (seit 23.12.2026): Ein Aufruf startet zuerst den Cronjob, der am längsten wartet. Endet einer mit einem Fehler, endet der Aufruf; die übrigen folgen beim nächsten. Ein Cronjob, der immer scheitert oder lange läuft, hält die anderen deshalb höchstens auf, aber nicht mehr dauerhaft ab. Je Aufruf läuft jeder Cronjob einmal.
- Ein Cronjob, der arbeitet oder abgebrochen ist, wird von weiteren Aufrufen übersprungen. Bei einem Aufruf je Minute stört deshalb auch ein langer Lauf nicht.
- Cronjobs von Plugins (seit 23.12.2026): Ein Plugin-Update behält „Aktiv“ und das eingestellte Intervall. Einen neuen Vorgabewert des Plugins übernimmt der Shop nicht von selbst, bei Bedarf hier eintragen.
- Neuer Shop: Solange der Server die Cronjobs noch nie aufgerufen hat, zeigen Startseite, Systemprüfung und Einrichtung einen blauen Hinweis „noch nicht eingerichtet“ mit dem Weg zur Anleitung. „Die Cronjobs stehen“ erscheint erst, wenn schon einmal welche liefen.

### Blog im neuen Backend

<a id="backend-blog"></a>
- Was: Artikel für Magazin, Ratgeber oder Neuigkeiten und die Kommentare der Besucher.
- Wo: Menüeintrag „Blog“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Voraussetzung: mindestens eine Blogkategorie. Lege sie unter „Kategorien“ an und schalte „Blog“ ein.
- Neuer Artikel: Er ist zuerst inaktiv. Schalte „Aktiv“ ein, wenn er fertig ist.
- Planen: Liegt das Anzeigedatum in der Zukunft, erscheint der Artikel ab dann von selbst. Seine lesbare Adresse entsteht mit dem nächsten Lauf der SEO-URLs danach.
- Vorschaubild: das Bild für Listen, Einkaufswelten und geteilte Links. Es gibt immer genau eines.
- Verschieben: In eine andere Kategorie wechselst du im Artikel. Die alte Adresse leitet auf die neue weiter.
- Kopieren: nimmt Bilder, Tags, Artikel, Freitextfelder und Übersetzungen mit, aber keine Kommentare.
- Kommentare: Neue Kommentare sind unsichtbar, bis du sie freigibst. „Kommentare“ zeigt sie für alle Artikel. Die Suche findet auch E-Mail-Adressen, zum Beispiel wenn jemand die Löschung seiner Daten verlangt.
- Export der Kommentare: ohne E-Mail-Adressen, mit Rückfrage wegen der Namen.
- Emojis: in der Beschreibung möglich, in Titel, Kurzbeschreibung und Tags nicht.
- Rechte: Ressource `blog` mit `read`, `create`, `update`, `delete` und `comments`. Ohne `comments` sieht eine Rolle nur die Zahl der offenen Kommentare.
- Sichtbarkeit: Der Shop zeigt einen Artikel, wenn er aktiv ist, sein Anzeigedatum erreicht ist und seine Kategorie für Shop und Kundengruppe freigegeben ist. Das gilt für Liste, Artikelseite, Kommentare, Einkaufswelten, Suche und Sitemap. Vorher ist auch die direkte Adresse nicht erreichbar.
- Artikel je Sprache abschalten: In der Übersetzung „aktiv“ ausschalten. Der Artikel verschwindet in diesem Sprachshop überall, auch aus Übersicht, RSS, Sitemap und Einkaufswelten.

### Einträge der Inhaltstypen im neuen Backend

<a id="inhaltstypen-eintraege"></a>
- Wo: Menüpunkt des Inhaltstyps, z. B. Inhalte > FAQ, oder „Einträge öffnen“ unter Einstellungen > Inhaltstypen.
- Liste: Die Verwaltung legt fest, welche Felder zuerst zu sehen sind. Weitere blendest du über „Spalten“ ein; der Browser merkt sich die Auswahl. Der Export enthält die eingeblendeten Spalten.
- Speichern erneuert sofort die Seiten und die Adresse im Shop. Die Links unter „Im Shop ansehen“ zeigen den gespeicherten Stand.
- Übersetzen: Weltkugel am Feld oder „Übersetzen“ oben, erst nach dem ersten Speichern.
- Löschen: Die Rückfrage nennt andere Einträge, Einkaufswelten und Freitextfelder, in denen der Eintrag ausgewählt ist. Der Shop lässt ihn dort danach weg.
- „Felder aus einem Plugin“: Manche Plugins bringen eine eigene Eingabe mit. Solche Felder füllst du im klassischen Backend aus, der Link steht auf der Seite. Ihre Werte bleiben beim Speichern erhalten.
- Meldung „Zu lang“ bei einer Auswahl mehrerer Datensätze: Das Feld fasst 255 Zeichen. Weniger auswählen.
- Meldung, dass die Tabelle fehlt oder nicht passt: Inhaltstyp in der Verwaltung öffnen und dort reparieren.
- Rechte: Jeder Inhaltstyp hat eigene Rechte (Einstellungen > Rollen). Ohne „Lesen“ sind Menüpunkt und Seite nicht zu sehen.

### E-Mail-Protokoll im neuen Backend

<a id="backend-mail-protokoll"></a>
- Was: Kopien der E-Mails, die der Shop verschickt hat, zum Nachsehen und erneuten Senden. Das Protokoll ist ab Werk aus; einschalten unter „Einstellungen“ auf der Seite.
- Wo: Menüeintrag „E-Mail-Log“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Links in E-Mails sind nicht anklickbar, geheime Teile stehen als Punkte da. Wer das Protokoll lesen darf, könnte sonst fremde Passwörter zurücksetzen.
- Bilder anderer Server lädt die Seite erst nach „Bilder laden“.
- Erneut senden: Die Rückfrage nennt die Empfänger, andere Adressen sind möglich, höchstens 10 je E-Mail. Das gilt auch im klassischen Modul. E-Mails mit persönlichen Links gehen nur an ihre ursprünglichen Empfänger. Anhänge der Vorlage sind die von heute.
- Datenschutz: Das Protokoll enthält personenbezogene Daten. Aufbewahrung in Tagen festlegen und das automatische Löschen einschalten; die Frist gehört ins Verzeichnis der Verarbeitungstätigkeiten.
- Rechte: Ressource `maillog` mit `read`, `resend` und `manage` (löschen, Einstellungen).

### Bewertungen im neuen Backend

<a id="backend-bewertungen"></a>
- Was: Bewertungen prüfen, freigeben, ausblenden, beantworten und löschen.
- Wo: Menüeintrag „Bewertungen“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Text, Sterne und Name lassen sich nicht ändern. Nur gute Bewertungen freizugeben kann irreführend sein (§ 5 UWG).
- „Verifizierter Kauf“ vergibt nur der Shop, anhand einer Bestellung. Ohne Merkmal ist eine Bewertung nicht geprüft, aber nicht unbedingt falsch.
- Die Antwort steht öffentlich unter der Bewertung. Die Person bekommt dazu keine E-Mail.
- Rechte: Ressource `vote` mit `read`, `accept` (freigeben), `comment` (antworten) und `delete`.

### Benachrichtigungen bei Verfügbarkeit im neuen Backend

<a id="backend-benachrichtigungen"></a>
- Was: Wer auf welchen ausverkauften Artikel wartet. Die E-Mail schickt der Cronjob „Verfügbarkeits-Benachrichtigung“, sobald der Artikel wieder da ist.
- Wo: Menüeintrag „E-Mail Benachrichtigung“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Die Liste nennt je Artikel, warum noch keine E-Mail hinausgeht: Bestand fehlt, Artikel inaktiv, Benachrichtigung beim Artikel aus.
- Aufbewahrung: Nach der E-Mail wird die Adresse nicht mehr gebraucht; empfohlen sind 30 Tage. 0 = nie löschen (Vorgabe in bestehenden Shops).
- Seit diesem Stand bekommen alle Wartenden eine E-Mail, nicht nur die erste Person je Artikel. Wer früher leer ausging, gilt im Shop als benachrichtigt und bekommt keine mehr.
- Rechte: Ressource `notification` mit `read` und `delete` (löschen, Aufbewahrung).

### Systemprüfung

- Was: zeigt, was im Shop Aufmerksamkeit braucht, und was zu tun ist. Wo: „Einstellungen“ > „Systemprüfung“.
- Vier Bereiche: Server, Sicherheit, Shopdaten, Cronjobs. Rot zuerst beheben, Gelb ansehen, Hinweise sind freiwillig.
- Server und Sicherheit prüft die Seite beim Öffnen, Shopdaten jede Nacht und auf Knopfdruck.
- „Ansehen“ listet die Funde mit Verweis zum Artikel, Kunden usw.
- Etwas ist Absicht: auswählen, Grund angeben, „als gewollt kennzeichnen“. Es zählt nicht mehr mit und lässt sich aufheben. Sicherheitshinweise kommen nach höchstens 180 Tagen wieder.
- Zuerst „Zuordnung zu Kategorien“ reparieren; davon hängen „Artikel ohne Kategorie“ und „Leere Kategorien“ ab.
- Die Startseite weist nur auf Fehler, stehende Cronjobs und einen Shop im Wartungsmodus hin.
- Rechte: Ressource `systeminfo`: `read`, `security` (Einzelheiten der Sicherheit), `update` (als gewollt kennzeichnen). Shopdaten zusätzlich mit dem Leserecht des Bereichs.

### Warnung bei stehenden Cronjobs

- Was: E-Mail, wenn Cronjobs stehen, hängen oder scheitern. Ab Werk aus. Wo: „Systemprüfung“ > „Cronjobs“.
- Einschalten: Empfänger eintragen, Schalter an, speichern. Vorher geht eine Bestätigung hinaus; kommt sie nicht durch, wird nichts gespeichert.
- Höchstens eine E-Mail pro Stunde, bis zu drei Erinnerungen, dann eine Entwarnung.
- Der Shop selbst merkt nicht, wenn der Server die Cronjobs gar nicht mehr aufruft. Dafür die angezeigte Zeile zusätzlich in die Crontab eintragen.
- Steht der ganze Server, hilft nur eine Überwachung von außen: Zugangsschlüssel mit einer Rolle anlegen, die nur `systeminfo` / `heartbeat` hat, und die angezeigte Adresse abfragen lassen.
- Kopie des Shops mit anderer Domain: Die Warnung ruht, bis jemand neu speichert.
- Rechte: Ressource `config`: `read`, `update`.

### Import und Export von Artikeln (CSV, XLSX, Vorschau)

- Grundpreis (seit 22.12.2026): Spalten „Maßeinheit“ (`unit`, Kürzel oder Name, z. B. `l` oder `Liter`), „Inhalt“ (`purchaseUnit`, z. B. `0,75`) und „Grundeinheit“ (`referenceUnit`, z. B. `1` für den Preis je Liter). Beispiel: `number;unit;purchaseUnit;referenceUnit` mit der Zeile `WEIN-1;l;0,75;1`.
  - Die Maßeinheit muss schon bestehen (Grundeinstellungen, „Maßeinheiten“); der Import legt keine an. Kennt der Shop sie nicht oder passen mehrere, ist die Zeile im Testlauf ein Fehler. Bei mehreren passenden das eindeutige Kürzel oder den eindeutigen Namen angeben.
  - Fehlt nach dem Import eine der drei Angaben, zeigt der Testlauf einen Hinweis. Die Zeile wird trotzdem gespeichert, wie auf der Artikelseite.
- Maße und Zusatz (seit 22.12.2026): „Breite“, „Höhe“ und „Länge“ in Zentimetern (`width`, `height`, `length`) und „Zusätzlicher Text“ der Variante (`additionalText`).
- Alle diese Spalten gelten je Variante, stehen im Export und lassen sich wieder einlesen. Leere Zellen ändern nichts; mit „Leere Zellen: Feld leeren“ löschen sie den Wert. Gespeicherte Vorlagen bleiben gültig.

### Blogartikel auf der Artikelseite

<a id="blog-am-artikel"></a>
- Was: Unter einem Artikel erscheinen die Blogartikel, die dazu passen, zum Beispiel Anleitungen oder Rezepte.
- Einschalten: Einstellungen, Formular „Blog“, „Anzeigen“. Die Einstellung gilt je Shop und ist zuerst aus.
- Anzahl: 1 bis 12, zuerst 3. Reihenfolge: neueste, älteste oder meistgelesene zuerst.
- Zuordnen am Blogartikel: Artikel unter „Artikel“ auswählen.
- Zuordnen am Artikel: Karte „Blogartikel“ auf der Artikelseite des neuen Backends. Beide Wege pflegen dieselbe Zuordnung.
- Sichtbar sind nur aktive Blogartikel, deren Anzeigedatum erreicht ist und die Shop und Kundengruppe sehen dürfen. Die Karte nennt inaktive und geplante.
- Ein geplanter Blogartikel erscheint zu seiner Zeit von selbst.
- Überschrift ändern: Textbaustein `ProductBlogTitle` im Namespace `frontend/detail/blog_articles`.
- Rechte: `blog` / `read` zum Ansehen, `blog` / `update` zum Zuordnen, dazu `article` / `read`.

### Startseite des neuen Backends

<a id="startseite"></a>
- Was: Überblick über den Tag. „Zu erledigen“ zeigt bezahlte Bestellungen für den Versand, Bestellungen zur Klärung, offene Widerrufe, Artikel unter dem Lagermindestbestand, neue Bewertungen und Händleranfragen, jeweils mit Anzahl und Link zur passenden Liste. Aufgaben ohne Einträge sind ausgeblendet.
- Kacheln wählen: „Startseite anpassen“, Kacheln an- und abhaken, mit den Pfeilen oder der Maus sortieren, speichern. Die Auswahl gilt nur für das eigene Benutzerkonto. „Auf Standard zurücksetzen“ stellt die ursprüngliche Auswahl her.
- Umsatz: Bruttobeträge aller Shops, umgerechnet in die Standardwährung, ohne stornierte Bestellungen.
- Notizzettel: dieselbe Notiz wie im klassischen Backend, nur für das eigene Konto sichtbar. Mit „Notiz speichern“ sichern.
- Findet die Systemprüfung Fehler, stehen Cronjobs still oder ist der Shop geschlossen, erscheint das über den Kacheln mit Link zur Systemprüfung.
- Zeigt eine Kachel einen Fehler, funktionieren die anderen weiter. „Erneut versuchen“ lädt nur diese Kachel.
- Rechte: wie bei den bisherigen Widgets (Ressource `widgets`), für Aufgaben das Leserecht des jeweiligen Bereichs. Ohne Recht erscheint die Kachel nicht.
- „Gefragt und ausverkauft“: die fünf ausverkauften Artikel, auf die am meisten Kundschaft wartet, aus den Benachrichtigungen „wieder verfügbar“. Der Link führt zur vollständigen Liste. Die Kachel ist zunächst ausgeblendet; „Startseite anpassen“ schaltet sie ein. Sie braucht das Leserecht für Benachrichtigungen.

### Globale Suche

<a id="globale-suche"></a>
- Was: ein Suchfeld in der Kopfzeile (Strg+K) für Seiten, Funktionen, Bestellungen, Artikel, Kunden und Einstellungen.
- Suchen lässt sich nach dem Anfang von Bestellnummer, Artikelnummer, Kundennummer, E-Mail-Adresse, Nachname und Firma, nach „Vorname Nachname“ und nach Wörtern im Artikelnamen.
- Die Namen aus dem klassischen Backend funktionieren weiter, zum Beispiel „Plugin Manager“. Unter dem Treffer steht dann der bisherige Ort.
- Tastatur: Pfeiltasten wählen, Enter öffnet, Escape schließt.
- Rechte: Treffer erscheinen nur für Bereiche, die die Rolle sehen darf.

### Händlerfreischaltung

<a id="haendlerfreischaltung"></a>
- Was: Kunden, die sich als Händler registriert haben, einer Händlergruppe zuordnen oder ablehnen.
- Wo: Kunden > Filter „Händleranfrage offen“, oder auf der Startseite „Händler freischalten“.
- So geht es: „Freischalten“ oder „Ablehnen“ öffnet die vorbereitete E-Mail aus der Vorlage der Kundengruppe. Text prüfen, bei Bedarf ändern, senden. Erst wenn die E-Mail verschickt ist, ändert sich der Kunde.
- Rechte: `customer` / `read` und `widgets` / `swag-merchant-widget`.

### Oberfläche des neuen Backends

<a id="backend-oberflaeche"></a>

- Hauptmenü: Heute, Bestellungen, Artikel, Kunden, Inhalte, Marketing, Auswertungen, Einstellungen. Du siehst nur, was Deine Rolle darf. Unter jedem Eintrag steht, wozu er da ist und wo er bisher war; „Erklärungen anzeigen“ schaltet diese Zeilen ab.
- Wo etwas geblieben ist: [Umstiegsanleitung, Abschnitt 11](umstieg-von-shopware-5.md#11-neues-backend-wo-alles-steht).
- Suche: Strg+K öffnet sie von überall. Bisherige Namen wie „Riskmanagement“ funktionieren.
- Heute: Startseite und Deine Favoriten, auch gespeicherte Ansichten. „Favoriten auswählen“ ändert die Auswahl.
- Offene Vorgänge: Geöffnete Bestellungen, Artikel und Kunden bleiben als Reiter unter der Kopfzeile, bis Du sie schließt oder Dich abmeldest. Ungespeicherte Eingaben merkt sich der Reiter nicht; das Backend fragt vorher nach.
- Konto (Knopf mit Deinen Initialen): Profil, Sprache, Darstellung (System, Hell, Dunkel), Abmelden.
- Listen: „Filter“ öffnen, dann „Ansicht speichern“. Ansichten, Spalten und Darstellung gehören zu Deinem Konto und gelten in jedem Browser. Suchbegriffe speichert eine Ansicht nur, wenn Du das ankreuzt.
- Handy: unten die wichtigsten Bereiche und „Menü“ für alles. Listen erscheinen als Karten.
- Plugins: Ihre Einträge stehen dort, wo ihr bisheriger Oberpunkt steht. Plugins mit eigenem Hauptpunkt folgen nach „Einstellungen“, ab drei gemeinsam unter „Weitere“.
- Tastenkürzel: Die bisherigen (Strg+Alt+Buchstabe) gelten weiter. Übersicht: „Hilfe“ > „Tastenkürzel“ oder Strg+Alt+H.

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

### Fehlende Bilder

- Was: Varianten ohne eigenes Bild und Bilder, deren Datei verschwunden ist, mit Verweis zum Artikel und Export. Wo: „Artikel“ > „Fehlende Bilder“ oder „Systemprüfung“ > „Shopdaten“ > „Fehlende Bilder“.
- Varianten: Der Filter „Andere Varianten haben ein Bild“ zeigt, was wahrscheinlich vergessen wurde.
- Dateien: „Suche starten“ sieht im Hintergrund nach und ändert nichts. Danach Bilder beim Artikel neu hochladen und erneut suchen.
- Rechte: Ressource `article`: `read`; Suche starten: `performance`: `update`.

### Nicht gefundene Seiten

- Was: Adressen, die Besucher vergeblich aufgerufen haben, mit Anzahl und Herkunft. Wo: „Systemprüfung“ > „Shopdaten“ > „Nicht gefundene Seiten“ oder „Einstellungen“ > „Alle Einstellungen“.
- Ab Werk aus. Einschalten unter „Einstellungen“, dort auch die Frist zum Löschen (30 Tage).
- „Weiterleiten“ schickt Besucher und Suchmaschinen dauerhaft zu Artikel, Kategorie, Hersteller oder Shopseite.
- Datenschutz: keine IP-Adressen; E-Mail-Adressen, Suchbegriffe und Schlüssel werden entfernt. Namen mitten in einer Adresse erkennt der Shop nicht, solche Einträge löschen.
- Die Zahlen sind Mindestwerte.
- Rechte: Ressource `systeminfo`: `read`, `update`.

### Bibliotheken und Sicherheitsupdates

- Was: Programme anderer Projekte im Shop mit Version und Lizenz, dazu das Ende der Sicherheitsupdates für PHP und Datenbank. Wo: „Systeminfo“ > „Bibliotheken“.
- Die Termine gehören zur Shopversion und nennen ihren Stand. Hoster liefern manchmal länger Updates: nachfragen.
- Rechte: Ressource `systeminfo`: `read`.

### Suchserver

<a id="suchserver"></a>
- Was: OpenSearch 3 ist der empfohlene Suchserver für Suche und Artikellisten. Er ist freiwillig; ohne ihn sucht der Shop in der Datenbank. Elasticsearch 7 funktioniert weiter, bekommt aber keine Sicherheitsupdates mehr.
- Einrichten: Server nur auf `127.0.0.1` hören lassen, mindestens 1 GB Speicher geben, in `config.php` unter `es` einschalten, bei nur einem Server `number_of_replicas` auf 0. Danach Cache leeren und `bin/console sw:es:index:populate`. Schritt für Schritt: `docs/backend/search-server.md`.
- Der Suchserver darf nie aus dem Internet erreichbar sein.
- Umzug von Elasticsearch: Adresse ändern, Cache leeren, Index neu aufbauen. Der Index entsteht immer aus der Datenbank, es ist nichts zu übertragen.
- Die Systemprüfung meldet im Bereich „Server“, wenn der Suchserver nicht antwortet oder seine Version veraltet ist.
- Nach dem Update auf diese Version den Suchindex einmal neu aufbauen: `bin/console sw:es:index:populate`, danach `bin/console sw:es:index:cleanup`. Bis dahin läuft der Shop weiter, Listen mit Varianten können aber falsche Preise, Filter und Reihenfolgen zeigen. Die Systemprüfung meldet einen alten Index.
- Auch Shops, die Varianten einzeln in der Liste zeigen, bekommen mit dem Suchserver dieselben Listen wie mit der Datenbank.
- Nach dem Umschalten von „Abverkaufsartikel ohne Bestand nicht anzeigen“ oder der Einstellungen zum günstigsten Preis den Suchindex neu aufbauen.

### Banner im neuen Backend

<a id="banner"></a>
- Was: ein Bild oben auf der Seite einer Kategorie, mit oder ohne Link. Wo: Marketing > Banner.
- Startseite: die Hauptkategorie des Shops wählen. Unterkategorien brauchen eigene Banner.
- Bild: am besten aus dem Album „Banner“. Der Shop zeigt nur Bilder, für die es Vorschaubilder gibt; fehlen sie, steht ein Hinweis auf der Seite.
- Beschreibung: sagt, was das Bild zeigt. Sie ist der Text für Suchmaschinen und Screenreader.
- Mehrere aktive Banner in einer Kategorie: Der Shop zeigt zufällig eines.
- Zeitraum: mit Uhrzeit. Speichert der Shop fertige Seiten zwischen (HTTP-Cache), laufen die Seiten genau zu Anfang und Ende ab.
- Zahlen: Klicks zählen immer, Einblendungen nur, wenn der Shop die Seite neu erzeugt.
- Rechte: `banner` mit `read`, `create`, `update`, `delete`.

### Partnerprogramm im neuen Backend

<a id="partnerprogramm"></a>
- Was: Partner werben mit einem eigenen Link, der Shop rechnet ihre Provision aus. Auszahlen musst du sie selbst. Wo: Marketing > Partnerprogramm.
- So geht es: Firma, Tracking-Code und Provision eintragen, speichern, den angezeigten Link kopieren und dem Partner schicken.
- Tracking-Code: später möglichst nicht ändern. Bestellungen hängen am Code und zählen sonst nicht mehr für den Partner.
- „Link gilt“: wie lange der Browser sich den Partner merkt. Das geschieht mit einem Cookie; erwähne ihn in der Datenschutzerklärung.
- Kundenkonto: Damit sieht der Partner im Shop seine eigene Statistik.
- Statistik: Netto-Umsatz ohne Versandkosten in der Währung des Hauptshops, ohne stornierte Bestellungen. Die Provision rechnet immer mit dem aktuellen Satz, auch für alte Bestellungen.
- Aufhören: Partner auf inaktiv schalten statt löschen, dann bleibt die Statistik. Neue Bestellungen zählen nicht mehr für ihn, auch nicht nach einem Klick auf seinen Link.
- Nur Codes aktiver Partner zählen. Das gilt auch für die Partner-Kennung in Produktexporten: Lege für jedes Portal einen Partner mit diesem Tracking-Code an, sonst erscheint die Kennung nicht mehr in den Bestellungen.
- Geworbene Kunden dauerhaft zuordnen: Einstellungen > Grundeinstellungen > Anmeldung / Registrierung, ab Werk aus. Eingeschaltet zählen auch spätere Bestellungen neu registrierter Kunden für den Partner, ohne neuen Klick. Du zahlst dann mehr Provision. Schon zugeordnete Kunden bleiben beim Ausschalten zugeordnet. Partner mit reinem Zahlencode bekommen ihre Kunden wie bisher immer dauerhaft.
- Rechte: `partner` mit `read`, `create`, `update`, `delete`, `statistic`. Kundennamen in der Statistik nur mit Leserecht für Kunden oder Bestellungen.

### Newsletter im neuen Backend

<a id="newsletter-backend"></a>
- Wo: Marketing > Newsletter; dort auch „Empfänger“ und „Gruppen und Absender“.
- Ablauf: Text schreiben, Empfänger wählen, Vorschau und Testmail prüfen, speichern, freigeben. Vor der Freigabe steht, wie viele Adressen den Newsletter erhalten.
- Termin: Ohne Termin beginnt der Versand sofort nach der Freigabe, sonst zum gewählten Zeitpunkt.
- Versand: Der Shop verschickt im Hintergrund, du kannst die Seite verlassen. Dafür muss der Cronjob des Shops laufen. Die bisherige Cron-Adresse für Newsletter funktioniert weiter.
- Zurücknehmen: Es geht keine weitere E-Mail hinaus. Nach einer neuen Freigabe erhalten ihn nur die, die ihn noch nicht haben.
- Niemand erhält einen Newsletter doppelt. Wurde der Versand unterbrochen, kann eine Adresse als „unklar“ zählen; sie wird nicht noch einmal angeschrieben.
- Tempo: „E-Mails je Durchlauf“ in den Grundeinstellungen unter „Newsletter“ begrenzt den Versand, im Hintergrund je Minute. Beachte die Grenzen deines E-Mail-Anbieters.
- Hält der Versand an, weil der Mailserver ablehnt, prüfe die E-Mail-Einstellungen und wähle „Versand fortsetzen“.
- Empfänger: „Bestätigt“ heißt, dass die Anmeldung per E-Mail bestätigt wurde (Double-Opt-in). Von Hand hinzugefügte Adressen sind nicht bestätigt; du brauchst einen eigenen Nachweis der Einwilligung.
- Öffnungen und Klicks: Schalter in den Grundeinstellungen unter „Newsletter“. Kläre vor dem Einschalten, ob du eine Einwilligung brauchst. Ohne das Zählen gibt es auch keinen Umsatz je Newsletter.
- Rechte: `newslettermanager` mit `read`, `write`, `delete`.
- „Nur bestätigte Adressen“ (seit 2026-12-31): Der Newsletter geht nur an Adressen, die ihre Anmeldung per E-Mail bestätigt haben. Bei neuen Newslettern und Kopien ist der Schalter an, bei den vorhandenen bleibt er aus. Das gilt auch für Newsletter aus dem klassischen Backend; ändern lässt er sich nur im neuen.
- Verlangt dein Shop für die Newsletter-Anmeldung keine Bestätigung, gibt es keine bestätigten Adressen. Der Newsletter lässt sich dann nicht freigeben, auch nicht im klassischen Backend. Schalte die Bestätigung in den Grundeinstellungen ein. Den Schalter solltest du nur ausschalten, wenn du für die übrigen Adressen einen eigenen Nachweis der Einwilligung hast.

### Produktexporte im neuen Backend

- Was: Artikellisten für Preisvergleiche, Suchmaschinen und Marktplätze anlegen, prüfen und erzeugen.
- Wo: neues Backend, Marketing > Produktexporte. Das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.
- Adresse: Die Adresse für das Portal steht oben zum Kopieren. Sie bleibt beim Speichern gleich, auch mit einem neuen Dateinamen. Wer sie kennt, kann die Datei abrufen. „Neue Adresse vergeben“ (Menü „Mehr“) macht die alte sofort ungültig; die neue muss dann bei allen Portalen eingetragen werden.
- Vorlagen: Kopf (einmal), Artikel (für jeden Artikel) und Fuß (einmal). „Variable einfügen“ setzt Artikeldaten ein, „Beispiel einsetzen“ hilft beim Start. Leerzeichen, Tabulatoren und Zeilenumbrüche bleiben genau erhalten.
- Vorschau: zeigt bis zu zehn Artikel als Tabelle oder Text, auch ohne zu speichern. Bei einem Fehler nennt sie Abschnitt und Zeile. Sie warnt, wenn Zeilen unterschiedlich viele Spalten haben.
- Fehler in Vorlagen: Ein aktiver Export lässt sich damit nicht speichern, ein inaktiver nach Rückfrage als Entwurf.
- Datei erzeugen: läuft im Hintergrund (Cronjob „Hintergrundverarbeitung“). Bis die neue Datei fertig ist, bekommen die Portale die bisherige.
- Eigener Filter (SQL): nur mit dem Sonderrecht `sqli` der Produktexporte. „Ausprobieren“ prüft ihn, ohne zu speichern. Alle anderen sehen nur, dass es einen gibt.
- Kopieren: Die Kopie ist inaktiv und hat eine eigene Adresse.
- Noch im klassischen Backend: einen Schlüssel für die Adresse selbst festlegen.

### Auswertungen im neuen Backend

<a id="auswertungen"></a>
- Was: „Übersicht“ zeigt Umsatz, Bestellungen, Besucher und Neukunden je Tag. „Statistiken / Diagramme“ enthält alle weiteren Berichte: Umsatz nach Monat, Woche, Wochentag, Uhrzeit, Land, Zahlungsart, Versandart, Gerät, Kundengruppe, Kategorie, Hersteller, Partner und Herkunft, dazu verkaufte Artikel, Artikelaufrufe, Neu- und Stammkunden, Alter, Besucher, Bestellquoten und Suchbegriffe.
- Wo: Hauptbereich „Auswertungen“ (bisher Marketing > Auswertungen).
- So geht es: Zeitraum und Shops wählen, „Anzeigen“. Mehrere gewählte Shops stehen nebeneinander. Über „Kennzahl“ wechselt das Diagramm, „Als Tabelle anzeigen“ zeigt seine Werte. Spaltenüberschriften sortieren. „Exportieren“ liefert alle Zeilen als CSV- oder Excel-Datei.
- Beträge: brutto oder netto, immer in der Standardwährung, ohne stornierte Bestellungen. Unter der Tabelle steht, was die Spalten bedeuten.
- Abweichungen vom klassischen Modul sind gewollt: Gewählte Shops begrenzen alle Werte, Tage ohne Bestellung zählen mit 0, Neukunden zählen einmal, Artikelumsätze sind einheitlich brutto oder netto. Vollständige Liste: `docs/backend/reports.md`.
- Dauert ein Bericht länger als 20 Sekunden, bricht er ab. Dann einen kürzeren Zeitraum wählen. Berichte je Tag zeigen höchstens zwei Jahre.
- „Suche ohne Treffer“ kommt mit dem Plugin HQ Enterprise Suche: Begriffe, die im Zeitraum zuletzt gesucht wurden, je Shop. Die Anzahl umfasst alle Suchen seit Beginn der Aufzeichnung.
- Rechte: `overview` / `read` für die Übersicht, `analytics` / `read` für alle Berichte. Exporte von Suchbegriffen werden protokolliert.

### Newsletter abmelden

<a id="newsletter-abmelden"></a>
- Der Link „Vom Newsletter abmelden“ öffnet das Formular mit eingetragener Adresse. Erst das Absenden meldet ab, das Öffnen nie.
- Mailprogramme können zusätzlich einen eigenen Knopf zum Abmelden zeigen; er wirkt sofort. Dafür braucht der Shop https, und dein Mailserver muss die Kopfzeilen `List-Unsubscribe` und `List-Unsubscribe-Post` mit DKIM unterschreiben. Frage dazu deinen E-Mail-Anbieter. Ob der Knopf erscheint, entscheidet das Mailprogramm.
- Ein Passwortschutz vor dem Shop verhindert die Abmeldung per Knopf.
- Testmails und Vorschau enthalten den Link ohne Adresse und keinen Knopf.

### Abgebrochene Bestellungen im neuen Backend

<a id="abgebrochene-bestellungen"></a>
- Was: Bestellungen und Warenkörbe, die nicht abgeschlossen wurden. Ersetzt das klassische Modul „Abbruch-Analyse“.
- Wo: Bestellungen > Abgebrochene Bestellungen.
- Bestellungen: Liste mit Filtern für Zeit, Zahlungsart, Betrag, Shop und gesendete E-Mails, mit Export. Ein Klick öffnet Kunde und Positionen.
- Umwandeln: Die Bestellung bekommt die nächste Bestellnummer, auf Wunsch sinkt der Lagerbestand. Der Kunde hat sie nicht abgeschickt: nur umwandeln, wenn er sie bestätigt hat. Steht eine Transaktionsnummer dabei, zuerst beim Zahlungsanbieter prüfen, ob bezahlt wurde.
- Nach dem Grund fragen, Gutschein- oder Rabattcode senden: mit Vorschau, an die Adresse des Kundenkontos, je Bestellung nur einmal. Für den Code braucht es eine gültige Rabattaktion oder einen gültigen Gutschein mit individuellen Codes. Texte: E-Mail-Vorlagen `sCANCELEDQUESTION` und `sCANCELEDVOUCHER`.
- Einwilligung: Solche E-Mails gelten in der Regel als Werbung. Nur an Kunden senden, die Werbung per E-Mail zugestimmt haben; das Backend verlangt diese Bestätigung. Keine Rechtsberatung.
- Löschen: einzeln oder mehrere ausgewählte, nach Rückfrage und endgültig. Gelöschte Bestellungen fehlen auch in den Auswertungen. Bestellungen mit Belegen bleiben erhalten.
- Auswertungen: Verlauf, Zahlungsarten, Warenkörbe, Artikel, Ausstiegsseiten, jeweils mit Zeitraum, Diagramm und Export. Warenkörbe, die in den letzten 24 Stunden geändert wurden, zählen noch nicht.
- Rechte „canceledorder“: lesen (ansehen), bearbeiten (E-Mails), löschen. Umwandeln braucht zusätzlich „order“ bearbeiten.
- Export der Liste: eigenes Recht `canceledorder` `export`. Die Auswertungen enthalten nur Summen, für ihren Export genügt das Leserecht.

### Einrichtung des Shops

- Was: Checkliste für neue und umgestellte Shops: Shopdaten, Rechtstexte, E-Mail-Absender, Logo, Steuern, Versand, Zahlung, erster Artikel, HTTPS, Cronjobs.
- Wo: neues Backend, Kachel „Einrichtung“ auf der Startseite oder „Alle Einstellungen“ > „Einrichtung“. Recht `config` / `read`, für „nicht nötig“ `config` / `update`.
- Erledigtes erkennt der Shop selbst, nach einer Änderung „Erneut prüfen“. Die Liste sagt nur, was fehlt oder noch aus der Auslieferung stammt. Ob Texte und Angaben rechtlich oder steuerlich stimmen, prüft sie nicht.
- „Nicht nötig“ verlangt einen Grund und gilt für alle Benutzer. Der Punkt lässt sich wieder aufnehmen.
- Fehlt später wieder etwas, erscheint die Kachel erneut.
- Der Assistent im klassischen Backend und `sw:firstrunwizard:disable` funktionieren weiter.
- Zahlung: Ist Vorkasse aktiv, erinnert die Liste an die Bankverbindung in den Stammdaten. In älteren Shops meldet sie außerdem „###“ in der Bestellbestätigung (E-Mail-Vorlage `sORDER`, auch in Übersetzungen); das musst du selbst ersetzen.
- Beispieldaten: Zum Ausprobieren legt „Beispieldaten anlegen“ unten auf der Seite Artikel, Kategorien, einen Blogbeitrag und eine Einkaufswelt an und stellt den Standardshop auf das Theme „nuevo5“ um. Das läuft im Hintergrund, die Seite zeigt den Fortschritt. Dafür müssen die Cronjobs eingerichtet sein; bis dahin wartet der Lauf und lässt sich abbrechen. Nur für neue Shops oder eine Kopie: Kunden sehen die Beispielartikel sofort und können sie bestellen.
- „Beispieldaten entfernen“ löscht nur, was du nicht verändert hast und was nirgends sonst benutzt wird. Schon ein geänderter Preis, eine Übersetzung oder ein eigenes Bild reicht, damit ein Artikel bleibt. Bestellte Artikel werden nur deaktiviert; benutzt du sie in eigenen Inhalten, bleiben sie, wie sie sind. Das Theme bleibt.
- Plugins: Kann eine Zahl in einer Plugin-Tabelle einen Beispieldatensatz meinen, bleibt er. Mit vielen Plugins bleibt deshalb oft mehr als nötig; als Ort der Verwendung steht dann der Name der Tabelle da.
- Die Rückfrage nennt, wie viel bleibt. Danach stehen Namen und Gründe auf der Seite. Was geblieben ist, gehört dir: Ein zweites Entfernen fasst es nicht mehr an, lösche es bei Bedarf selbst.
- Beispieldaten aus einem älteren Entwicklungsstand haben keinen Herkunftsvermerk. Die Seite bietet dafür kein Entfernen an.
- Abgebrochen? „Fehlende Beispieldaten ergänzen“ und „Beispieldaten entfernen“ stehen da, solange es etwas zu tun gibt.
- Rechte zum Anlegen: `config` / `update`, `article` / `save`, `category` / `create`, `emotion` / `create`, `blog` / `create`, `theme` / `changeTheme`. Zum Entfernen: `config` / `update` und `delete` für `article`, `category`, `emotion` und `blog`.
- Dasselbe auf der Konsole: `php bin/console nuevo5:demodata:install`, siehe [Eigene Demodaten](#eigene-demodaten). Dort sind SEO-URLs, Suchindex und Cache eigene Befehle.
- Logo für Belege (seit 31.12.2026): eigener Punkt der Checkliste. Er ist erledigt, sobald die Rechnung im Bereich „Logo“ etwas zeigt.
- Updates von nuevo5 (seit 02.01.2027): eigener Punkt der Checkliste, offen, bis du Updates eingeschaltet oder als nicht nötig gekennzeichnet hast.

### Updates aus dem Backend

<a id="updates-aus-dem-backend"></a>
- Wo: Einstellungen → „Updates“. Die Seite nennt die installierte Version.
- Einschalten: „Updates einschalten“, dann Passwort eingeben. Der Shop sucht danach einmal täglich in den Releases von nuevo5 auf GitHub und zeigt eine neue Version auf der Startseite. Vorher fragt er dort nicht nach. GitHub sieht die IP-Adresse deines Servers, sonst nichts über deinen Shop.
- Installiert wird nur, was du selbst startest.

So geht es:

1. Zuerst in einer Kopie des Shops: Kopie anlegen ([Zuerst mit einer Testkopie üben](./umstieg-von-shopware-5.md#3-zuerst-mit-einer-testkopie-üben)), dort die Seite „Updates“ öffnen und das Update installieren. Funktionieren Shop, Plugins und Theme, ist dein Shop an der Reihe.
2. Meldung auf der Startseite anklicken oder „Jetzt nach Updates suchen“.
3. Paket herunterladen. Der Shop vergleicht Größe und Prüfsumme mit den Angaben im Release.
4. Voraussetzungen prüfen.
5. Sicherung bestätigen. Der Shop legt sie nicht an: Sichere vorher Dateien und Datenbank vom selben Zeitpunkt, außerhalb des Shops. Nur damit geht es zurück.
6. Installieren, Passwort eingeben. Danach führt der Updater durch die restlichen Schritte.

- Während des Updates sehen Kunden eine Wartungsseite. Schließe den Browser nicht. Ist er doch zu, öffne im selben Browser `/recovery/update/`. Geht das nicht mehr, beendet `php recovery/update/index.php` auf der Konsole das Update und öffnet den Shop wieder.
- Der Updater meldet ein Problem und hat noch nichts ersetzt: Datei `files/update/update.json` löschen, dann ist der Shop mit der alten Version wieder da.
- Abbruch beim Herunterladen oder Entpacken: noch einmal klicken, es geht an derselben Stelle weiter.
- „GitHub nimmt gerade keine Anfragen mehr an“: GitHub beantwortet je IP-Adresse nur eine bestimmte Zahl von Anfragen pro Stunde. Auf einem geteilten Server zählen andere mit. Warte eine Stunde. Eine neue Suche fragt vorher nicht nach; beim Herunterladen fragt der Shop bei jedem Klick erneut.
- „Nicht das angekündigte Paket“: Der Shop hat es gelöscht. Lade es noch einmal herunter. Bleibt es dabei, installiere es auch nicht von Hand und melde es beim Projekt.
- Betas und Release Candidates: Ein Shop mit einer Vorabversion bekommt weitere und die fertige Version. Ein Shop mit einer fertigen Version bekommt sie nur mit „Auch Vorabversionen anbieten“.
- Plugins aktualisierst du auf der Seite „Plugins“.
- Updates sperren, z. B. weil der Hoster sie einspielt: `'nuevo5_update' => ['enabled' => false]` in `config.php`.
- Rechte: `swagupdate` mit `read`, `update` und `notification` (Hinweis auf der Startseite).

Andere Möglichkeit, von Hand (die Seite zeigt die Schritte unten):

1. Dateien und Datenbank sichern.
2. In einer Kopie einspielen: Paket ohne `-installation` im Namen über die Dateien hochladen, `/recovery/update/` aufrufen. Der Zugangscode steht in `update-assets/access-code.php`. Danach `update-assets` löschen.
3. Prüfen: Startseite, Kategorien, Artikel, Suche, Testbestellung, Backend, Plugins, Systemprüfung.
4. Im Shop frisch sichern und genauso vorgehen.

In beiden Fällen:

- Der Updater liest nur `config.php`. Steht deine Konfiguration in einer `config_production.php` oder einer `config_<umgebung>.php`, übernimm sie vor dem Update in die `config.php` und verschiebe die andere Datei aus dem Ordner des Shops (`config_secrets.php` bleibt). Sonst kann der Updater eine andere Datenbank ändern als die des Shops.
- Gibt es eine `config_production.php`, meldet es die Seite „Updates“ unter „Voraussetzungen prüfen“ und startet das Update nicht. Auch der Updater hält dann vor dem ersten Schritt an („The updater reads only config.php …“). Dasselbe gilt für die `config_<umgebung>.php`, wenn `SHOPWARE_ENV` auf dem Server gesetzt ist oder du den Updater mit `--env=<umgebung>` startest. Eine andere `config_<umgebung>.php` erkennen beide nicht, weil sie auch ein Überbleibsel sein kann; verschiebe sie vor dem Update selbst.
- Meldet der Updater „Unknown time zone“, steht in der `config.php` unter `phpsettings` bei `date.timezone` ein Name, den PHP nicht kennt. Berichtige ihn und starte das Update erneut, zum Beispiel mit `Europe/Berlin`.
- „The time zone in config.php … is empty“: Trage dort eine Zeitzone ein oder lösche die Zeile. Dann gilt `Europe/Berlin`.

Die tägliche Suche läuft nur, wenn die Cronjobs des Shops laufen. Ohne sie suchst du mit „Jetzt nach Updates suchen“.

Meldungen des Updaters:

- „Das Update ist noch nicht fertig“: Es fehlen Dateien, Schritte an der Datenbank oder Textbausteine; die Meldung nennt den ersten offenen Schritt. Klicke auf „Starten“. Sie erscheint auch, wenn du die Seite „Aufräumen“ sehr lange offen gelassen hast; dann geht es nach kurzer Zeit dort weiter.
- „Die Skripte des Updaters wurden nicht geladen“: JavaScript ist aus, oder ein Werbeblocker oder der Webserver hält die Skripte zurück. Behebe das und lade die Seite neu, oder beende das Update auf der Konsole mit `php recovery/update/index.php`.

### Installer: Systemvoraussetzungen

- Installer, Systeminfo und Systemprüfung lesen dieselbe Liste (`engine/Shopware/Components/Check/Data/System.xml`). Nicht erfüllte Punkte sind Warnungen; nur Dateirechte und die Datenbankversion halten die Installation an.

### Update: Befehle in E-Mail-Vorlagen

- Was: Für Befehle in E-Mail-Vorlagen gilt eine feste Liste. Die mitgelieferten Vorlagen halten sie ein, eigene und die von Plugins fast immer.
- Nach dem Update: Im neuen Backend „Systemprüfung“ öffnen und „Befehle in E-Mail-Vorlagen“ prüfen. Jede genannte Vorlage verschickt der Shop erst wieder, wenn der Befehl entfernt ist. Die Vorschau der Vorlage zeigt Feld und Zeile.
- Vorlage von einem Plugin: beim Hersteller nach einer neuen Fassung fragen. Bis dahin hilft eine Ausnahme in `config.php`, siehe [`docs/backend/mail-templates.md`](../backend/mail-templates.md#erlaubte-befehle).

### Einkaufswelten: freie Flächen mit Artikeln füllen

<a id="einkaufswelten-freie-flaechen"></a>
- Was: Freie Flächen einer Einkaufswelt zeigen Artikel aus Product Streams oder Kategorien. Fest gesetzte Elemente bleiben an ihrem Platz.
- Wo: im neuen Backend unter „Freie Flächen“ einer Einkaufswelt. Das klassische Modul zeigt die Einstellung nicht, behält sie aber beim Speichern und Kopieren.
- Ein Artikel erscheint je Welt nur einmal, auch neben einem fest gesetzten.
- Neue Artikel erscheinen spätestens nach einer Stunde, nach dem Leeren des Shop-Caches sofort.
- Grenzen: nicht mit dem Aufbau „Mosaik“ (Masonry), höchstens fünf Quellen, 100 Artikel auf einmal, 500 insgesamt.
- Danach muss die Einkaufswelt aktiv sein, sonst zeigt der Shop sie nicht.
- Product Streams auszuwählen braucht das Recht, sie zu sehen. Ohne dieses Recht bleiben gewählte Streams erhalten, die Auswahl nennt den Grund.
- Schritt für Schritt: `docs/backend/emotion-autofill-guide.md`.

### Einkaufswelten im neuen Backend

<a id="einkaufswelten-oberflaeche"></a>
- Wo: „Marketing“ → „Einkaufswelten“. Das klassische Modul öffnest du von dort mit „Im klassischen Backend öffnen“.
- Liste: Ansichten Aktiv, Geplant, Inaktiv, Abgelaufen und Landingpages. Den Schalter und die Position änderst du direkt in der Zeile. Bei mehreren Einkaufswelten auf einer Seite stehen kleinere Zahlen weiter oben.
- Anlegen: Name und Kategorie oder „Als Landingpage“ wählen. Neue Einkaufswelten und Kopien sind inaktiv, bis du sie einschaltest.
- Kopieren: mit denselben Geräten oder nur für Smartphone, Tablet oder Desktop. Die Kopie einer Landingpage wird Unterseite derselben Hauptseite.
- Löschen: Unterseiten und Einstellungen wie die Seite für nicht gefundene Adressen schützen eine Landingpage. Die Rückfrage nennt den Grund und bietet „Deaktivieren“ an. Ist die Seite für nicht gefundene Adressen inaktiv, zeigt der Shop dort seine Startseite.
- Einstellungen: Zuordnung, Zeitsteuerung, Zielgruppe, Geräte, Template und Freitextfelder. Aufbau und Spalten stellst du unter „Gestaltung“ ein.
- „Der Shop zeigt sie niemandem“: Es ist eine leere Auswahl von Customer Streams gespeichert. „Für alle sichtbar machen“ behebt das; ist die Einkaufswelt aktiv, kann sie danach sofort im Shop erscheinen.
- Templates: Name und Datei im Theme unter `widgets/emotion`. Löschen geht nur, wenn keine Einkaufswelt das Template verwendet.
- Große Ansicht: „Gestaltung“ öffnet sich ohne Menü, damit viel Platz für die Einkaufswelt bleibt. Mit „Navigation einblenden“ kommt das Menü zurück, mit „Große Ansicht“ verschwindet es wieder. Dein Browser merkt sich die Wahl.
- Spalten: „Elemente“ und „Eigenschaften“ klappen die Spalten links und rechts ein und aus. Die Eigenschaften erscheinen, sobald du ein Element anklickst. Klickst du daneben, gehört der Platz wieder der Einkaufswelt. Ein Doppelklick auf ein Element öffnet die Eigenschaften immer.
- Hat jemand die Einkaufswelt inzwischen geändert, nennt die Meldung Zeit und Namen. Den Namen siehst du nur, wenn du Benutzer oder das Protokoll sehen darfst, sonst nur die Zeit.
- „Meine Fassung als Kopie“ übernimmt alte Links nicht, die heute nicht mehr erlaubt sind. Die Meldung nennt die Elemente und die Links; trage dort gültige ein.

### Einkaufswelten: Vorschau

- Was: ungespeicherte Änderungen im Shop ansehen, bevor Besucher sie sehen.
- Wo: unter „Gestaltung“, „Einstellungen“ und „Freie Flächen“ einer Einkaufswelt oben rechts „Vorschau“. Shop wählen, dann das Gerät. Vorgewählt ist der Shop, zu dem die Kategorien gehören; die Vorschau öffnet sich in einem Fenster dieser Breite.
- „Auf diesem Gerät im Shop nicht sichtbar“: Das Gerät ist in den Einstellungen nicht gewählt. Ansehen kannst du die Breite trotzdem.
- Nach weiteren Änderungen erneut auf „Vorschau“ klicken und das Fenster neu öffnen.
- Die Vorschau gilt höchstens einen Tag und endet, wenn du speicherst oder die Seite verlässt. Öffnet jemand anderes eine Vorschau derselben Einkaufswelt, ersetzt sie deine; „Vorschau erneuern“ holt deine zurück.
- Wer die Adresse der Vorschau kennt, sieht den Entwurf ohne Anmeldung. Gib sie nur an Personen weiter, die ihn sehen dürfen.
- Nach der Vorschau eines Sprachshops zeigt derselbe Browser den Shop in dieser Sprache, bis du sie dort umstellst.
- Öffnet sich kein Fenster, blockiert der Browser Pop-ups für das Backend.

### Einkaufswelten: Vorlagen, Export und Import

<a id="einkaufswelten-vorlagen"></a>
- Was: Aufbau, Einstellungen und Bilder einer Einkaufswelt als Vorlage speichern oder als ZIP-Datei in einen anderen Shop bringen.
- Vorlage speichern: unter „Gestaltung“ über „Als Vorlage speichern“. Die Einkaufswelt selbst ändert sich nicht.
- Wo: in der Liste der Einkaufswelten oben „Vorlagen“ und „Importieren“, in der Zeile „Exportieren“.
- Vorlage verwenden: unter „Vorlagen“ oder beim Anlegen mit „Beginnen mit einer Vorlage“. Name und Kategorie wählen. Die neue Einkaufswelt ist inaktiv.
- Vorlagen aus Plugins lassen sich verwenden, aber nicht ändern oder löschen. Fehlt ein Plugin, nennt die Vorlage es.
- Artikel und Kategorien stehen nur als Verweis in der Datei. Nach dem Import nennt der Shop, was es hier nicht gibt.
- Import: Übersetzungen werden Shops zugeordnet oder mit „nicht übernehmen“ weggelassen. Eine große Datei läuft im Hintergrund weiter; die Importseite zeigt deine laufenden Importe.
- Freie Flächen: Streams, Kategorien und Sortierungen werden über den Namen gefunden, sonst ist das Füllen ausgeschaltet. Das klassische Modul übernimmt diese Einstellung nicht aus Vorlagen und Dateien.
- Bilder, die in HTML-Texten eingebaut sind, sind nicht in der Datei.
- Emojis und andere Sonderzeichen, die der Shop nicht speichern kann, entfallen; ein Hinweis nennt die Stellen. Nicht lesbare Listen bleiben leer.

### Plugins in der Systemprüfung

- Was: Bereich „Plugins“ mit abgeschalteten Erweiterungen und Prüfungen, die Plugins mitbringen. Wo: „Einstellungen“ > „Systemprüfung“.
- Eine Erweiterung ist aus: Der übrige Shop läuft weiter. Den Grund nennt die Seite des Plugins, meist hilft ein Update.
- Rechte: zusätzlich `pluginmanager` / `read` oder die Rechte, die das Plugin nennt.

### Plugins mit Elementen für Einkaufswelten

- Deaktivieren: Der Shop zeigt die Elemente nicht, ihre Inhalte bleiben gespeichert und sind nach dem Aktivieren wieder da.
- Deinstallieren mit „Daten behalten“: wie Deaktivieren. Nach einer neuen Installation sind die Inhalte wieder da.
- Deinstallieren mit „Daten löschen“ oder das Plugin aus der Liste löschen: Die Elemente verschwinden mit ihren Inhalten aus allen Einkaufswelten. Vorher die Einkaufswelten exportieren.

### Spalten von Plugins in Listen

- Was: Plugins können den Listen der Kunden, Bestellungen und Artikel Spalten hinzufügen. Sie sind meist ausgeblendet, höchstens 10 lassen sich gleichzeitig einblenden.
- Wo: Spaltenauswahl über der Liste, Abschnitt „Spalten von Plugins“. Ansichten und Export enthalten die eingeblendeten Spalten.
- Zeigt eine Spalte „–“ und ein Hinweis nennt das Plugin, ließen sich die Werte nicht lesen; Einzelheiten stehen im Log des Shops. Die Liste funktioniert weiter. Für einen Export die Spalte ausblenden.
- Nach diesen Spalten lässt sich nicht sortieren oder filtern.

### Plugin-Teile, die nicht laufen

- Was: Passt ein Plugin nicht zum Plugin-SDK des Shops oder enthält es einen Fehler, schaltet der Shop nur diesen Teil ab. Der Rest des Shops und des Backends läuft weiter.
- Wo: Einstellungen → Plugins; passen SDK-Version oder Angaben des Plugins nicht, steht der Grund mit der Zahl der abgeschalteten Dienste unter dem Status. Andere Fehler stehen im Core-Log und in der Ausgabe von `bin/console nuevo5:extension:check <Plugin>`.
- Löschen: Sollte das Plugin sagen, ob es einen Datensatz noch braucht, lassen sich solche Datensätze so lange nicht löschen. Die Meldung nennt das Plugin.
- Tun: nuevo5 oder das Plugin aktualisieren, sonst den Hersteller fragen oder das Plugin ausschalten.

### Webhooks

<a id="webhooks"></a>
- Was: Der Shop meldet Änderungen an Bestellungen, Kunden, Artikeln, Herstellern und Einstellungen an ein anderes System, etwa eine Warenwirtschaft. Das holt sich die Einzelheiten mit einem Zugangsschlüssel.
- Wo: Einstellungen → Alle Einstellungen → Webhooks.
- Einrichten: „Neuer Webhook“, Name und Adresse des Empfängers eintragen, Ereignisse wählen, anlegen, das Geheimnis beim Empfänger eintragen. Danach Webhooks für den ganzen Shop einschalten und eine Testnachricht senden.
- Vorgabe: aus. Zum Einschalten, Anlegen und für eine neue Adresse ist das eigene Passwort nötig.
- Datenschutz: Übertragen werden IDs, Feldnamen, Statusnummern und Zeit, keine Namen oder E-Mail-Adressen. IDs von Kunden und Bestellungen lassen sich trotzdem auf Personen beziehen; prüfe, ob du mit dem Empfänger eine Vereinbarung brauchst.
- Geheimnis: erscheint nur einmal nach dem Anlegen. Verloren: auf der Seite des Webhooks ein neues erzeugen, das alte gilt noch 24 Stunden.
- Schreibt der Empfänger selbst in den Shop: beim Webhook seinen Zugangsschlüssel wählen, dann werden ihm seine eigenen Änderungen nicht gemeldet.
- Protokoll: zeigt, was gesendet wurde und was der Empfänger geantwortet hat. Gescheiterte Nachrichten ankreuzen und erneut senden.
- Achtung: Nimmt der Empfänger fünf Tage lang nichts an, schaltet der Shop den Webhook ab. Das steht auf der Startseite und in der Systemprüfung. Empfänger prüfen, testen, wieder einschalten. Änderungen aus dieser Zeit meldet der Shop nicht nachträglich.
- Nachrichten anderer Dienste an den Shop nimmt ein Plugin an; Adresse und Geheimnis stehen auf der Seite des Plugins.
- Voraussetzung: der Cronjob für Hintergrundläufe.

### Angaben für Suchmaschinen

<a id="angaben-fuer-suchmaschinen"></a>

- Was: Meta-Angaben, strukturierte Daten (schema.org), Angaben für soziale Netzwerke und Sitemap der Storefront. Adressen, Canonical-Links, hreflang und Robots-Angaben bleiben, wie sie unter Shopware 5.7.20 waren.
- Beschreibung: Der Shop nimmt die Meta-Beschreibung, sonst den Kurztext, sonst den Langtext, und kürzt auf die eingestellte Länge. Schreibe für wichtige Artikel und Kategorien eine eigene Meta-Beschreibung.
- Verfügbarkeit: `InStock` bei Bestand, `PreOrder` vor dem Erscheinungsdatum, `OutOfStock` bei einem ausverkauften Abverkaufsartikel, sonst `LimitedAvailability`.
- Bilder: Ohne Artikelbild bekommen soziale Netzwerke keine Bildangabe. Lege deshalb je Artikel mindestens ein Bild an und beschreibe es; die Beschreibung ist zugleich der Alternativtext.
- Sitemap: Shopseiten, die auf eine andere Website, auf JavaScript oder auf eine Seite mit `noindex` verweisen, stehen nicht darin. Nach dem Update die Sitemap einmal neu erzeugen („Wartungsläufe“).
- Eigene Themes: Wer `detail/data.tpl`, `detail/block_price.tpl` oder die Kopfvorlagen vollständig ersetzt, behält seine Fassung; dort wirken die Korrekturen nicht. Blöcke sind unverändert.
- Eine Zusage über Platzierungen in Suchergebnissen ist damit nicht verbunden.

*English: the storefront's descriptions, structured data, social network data and sitemap were checked and corrected; addresses, canonical links, hreflang and robots stay as in Shopware 5.7.20. Create the sitemap again after the update. Themes that replace the templates completely keep their own version. This is no promise about rankings.*

### Unvollständige Bestellungen

- Was: Bestellungen, deren Speichern abgebrochen wurde, zum Beispiel durch einen Fehler in einem Plugin. Bezahlt sein können sie trotzdem.
- Wo: neues Backend unter Systemprüfung, klassisches Backend unter Einstellungen > Systeminfo, beides mit dem Recht für Bestellungen.
- Tun: Transaktionsnummer beim Zahlungsanbieter vergleichen, beim Kunden nachfragen, Bestellung ergänzen oder stornieren. Die Ursache steht im Log des Shops mit Bestellnummer.
- Grenze: Geprüft werden die neuesten 20.000 Bestellungen.

### PDF-Belege für Screenreader

- Was (seit 25.12.2026): Neue PDF des Shops enthalten eine Struktur, mit der Screenreader sie vorlesen können: Überschriften, Absätze, Tabellen mit Kopfzellen auch über mehrere Seiten, Listen, Links, Alternativtexte, Sprache und Titel. Kopf und Fuß, die sich auf jeder Seite wiederholen, werden einmal vorgelesen, der Fuß am Ende des Belegs. Das ersetzt die Angabe „Seiten werden mit FPDI übernommen“ im Abschnitt zu ZUGFeRD.
- Wofür: Rechnung, Lieferschein, Gutschrift, Stornorechnung, eigene Belegarten, SEPA-Mandat, Gewährleistungshinweis zur Bestellbestätigung und ZUGFeRD-PDFs.
- Nichts zu tun: Die Funktion ist an. Aussehen, Nummern, Buchungen und die Regeln für Stornos bleiben gleich. Schon ausgestellte Belege sind Dateien und bleiben unverändert.
- Eigene Texte und Vorlagen: Bilder brauchen einen Alternativtext, Tabellen Kopfzellen. Fehlt etwas, entsteht der Beleg trotzdem, trägt aber keine Kennzeichnung „PDF/UA-1“; den Grund nennt das Log (`corelogger`, Stufe `info`). Einzelheiten: [`docs/plugins/pdf-belege.md`](../plugins/pdf-belege.md).
- Gewährleistungshinweis: Die Mitteilung der EU ist ein Bild. Vorgelesen wird der Text aus der Einstellung `nuevo5GuaranteeNoticeAlt`, sonst nur der Titel. Trage dort den vollständigen Text der Mitteilung ein.
- Grenzen: Die automatische Prüfung erkennt nur technische Mängel. Ob Reihenfolge und Alternativtexte verständlich sind, zeigt nur ein Test mit einem Screenreader. Die Kennzeichnung sagt nicht aus, dass ein Beleg alle gesetzlichen Anforderungen erfüllt. Keine Rechtsberatung.
- Kontrast der mitgelieferten Vorlagen: Text auf Weiß mit mindestens 4,7:1 (WCAG AA verlangt 4,5:1). Die Fußzeile ist mit etwa 5,8 Punkt klein; WCAG schreibt keine Mindestgröße vor. Größer geht es unter „PDF-Belege“ im Bereich „Fußzeile“.
- Dateigröße: eine Seite wächst um etwa 10 KB, eine Rechnung mit 400 Positionen von 113 auf 478 KB.
- Abschalten: `'pdf' => ['accessible' => false]` in der `config.php`.
- Wenn etwas schiefgeht: Lässt sich ein Beleg nicht mit Struktur erzeugen, entsteht er wie früher ohne, mit einer Warnung im Log. ZUGFeRD fällt ebenso auf den bisherigen Weg mit FPDI zurück.
- Fundstellen: `engine/Nuevo5/Components/Pdf` (`TaggedCanvas`, `TaggedCpdf`, `PageStructure`, `StructureTree`, `StructureCheck`), `HtmlToPdfRenderer::renderTagged()`, `ZugferdPdfWriter`, `.github/scripts/check-pdfa.sh`.

### Komprimierte Übertragung

- Was: Der Webserver schickt HTML, CSS und JavaScript komprimiert. Mit Brotli sind sie etwas kleiner als mit gzip.
- Wo prüfen: „Einstellungen“ > „Systemprüfung“ > „Komprimierte Übertragung“.
- Warnung „unkomprimiert“: an den Hoster geben. Hinweis „ohne Brotli“: freiwillig.
- „Konnte nicht geprüft werden“: Der Server erreicht seine eigene Adresse nicht, oder ein Passwortschutz liegt davor. Besucher sind nicht betroffen.
- Einrichten bei Apache, nginx und Varnish, Messwerte, Prüfung mit curl: [`komprimierung.md`](./komprimierung.md).

### Gespeicherte Kennwörter

- Was: SMTP-Passwort und Geheimnisse der Webhooks stehen verschlüsselt in der Datenbank.
- Wo: Schlüssel in `config_secrets.php` neben der `config.php`; Stand unter „Systemprüfung“ und mit `php bin/console nuevo5:secrets:status`.
- Wichtig: Die Schlüsseldatei getrennt von der Datenbank sichern und bei einem Umzug mitnehmen.
- Anleitung: [`gespeicherte-kennwoerter.md`](./gespeicherte-kennwoerter.md).

### Umstiegs-Assistent

- Was: führt von Shopware 5.7.20 zu nuevo5 und auf Wunsch zurück. `nuevo5-umstieg.php` und `nuevo5-<Version>.zip` in das Hauptverzeichnis des Shops legen, im Browser öffnen oder `php nuevo5-umstieg.php hilfe`. Anleitung: [`umstieg-von-shopware-5.md`](./umstieg-von-shopware-5.md).
- Zugang im Browser nur mit dem Code aus `nuevo5-umstieg-code.php`, die der Assistent anlegt.
- Sicherung: `files/backup/nuevo5-umstieg-…`, übliche Formate (`tar.gz`, `sql.gz`). Sie enthält Kundendaten. `media/` und `files/` nur auf Wunsch, der Umstieg ändert sie nicht.
- Zeigt der Shop nach dem Umstieg nur Fehler: im Assistenten „Alle Plugins abschalten“, Konsole `php nuevo5-umstieg.php plugins-aus`.
- Danach: Prüfbericht im neuen Backend unter `/admin/migration-report`, dann Assistent und Paket löschen.
- Rückmeldung (seit 31.12.2026): „Rückmeldung ansehen“ zeigt die Datei vor dem Herunterladen, Konsole `php nuevo5-umstieg.php rueckmeldung [--datei=PFAD]`. Der Assistent sendet nichts. Vor dem Aufräumen erstellen.

### Überschrift (H1) für Seiten ohne Überschrift

<a id="ueberschrift-h1"></a>
- Was: Startseite, Landingpages, Blog-Übersichten und Kategorien ohne „Überschrift“ hatten keine Hauptüberschrift. Mit der Einstellung erhalten sie ihren Namen als H1, die Startseite den Shopnamen. Suchmaschinen und Vorlesegeräte sehen sie, das Aussehen ändert sich nicht.
- Wo: Einstellungen → SEO → „Name der Seite als Überschrift (H1), wenn eine fehlt“, je Shop einstellbar. Danach den Cache leeren.
- Voreinstellung: an bei neuen Shops, aus bei vorhandenen.
- Vor dem Einschalten prüfen: Enthalten deine Einkaufswelten oder dein Theme schon eine H1? Dann ausgeschaltet lassen, sonst gibt es zwei.
- Kategorien mit eigener Überschrift behalten diese als H1. Zeigt eine solche Kategorie eine Einkaufswelt, ist ihre Überschrift nicht zu sehen; dann gilt der Name.

### Suchmaschinen: Adressen und Angaben

- Jahr des Urheberrechts in den strukturierten Daten: Der Textbaustein `IndexMetaCopyrightYear` (`frontend/index/header`) gibt das laufende Jahr aus. Ein eigener Wert bleibt.
- „Seite nicht gefunden“ hat immer `noindex`, auch wenn dort die Startseite oder eine Landingpage erscheint. Die Einstellung für den HTTP-Status gilt weiter.
- Links zur ersten Seite haben kein `?p=1`. Bei Kategorien mit Einkaufswelt bleibt es: Ohne den Parameter erscheint dort die Einkaufswelt, mit ihm die Artikelliste.
- Kategorieseiten ab Seite 2: Neue Shops geben sie für Suchmaschinen frei, vorhandene nicht. Umstellen: Einstellungen → SEO → „Erweitert“ → „Parameter, deren Seiten nicht in Suchmaschinen sollen“, danach den Cache leeren.
  - Sperren: `sPage` und `p` eintragen.
  - Freigeben: Die Liste der neuen Shops einsetzen und eigene Einträge behalten, nicht nur `sPage` und `p` entfernen. Sonst kommen auch gefilterte Seiten in die Suchmaschinen: `sPerPage,sSupplier,sFilterProperties,n,s,f,sSort,o,priceMin,min,priceMax,max,shippingFree,free,immediateDelivery,delivery,categoryFilter,cf,variants,var,rating,minWeight,maxWeight,minWidth,maxWidth,minHeight,maxHeight,minLength,maxLength,sFilterDate,sFilterAuthor,sFilterTags`.
  - Selbst angelegte Filter brauchen keinen Eintrag, sie richten sich nach `sFilterProperties`. Filter aus Plugins mit eigenen Parametern bei Bedarf ergänzen.
- Mehrere Sprachen: Der „Shop für alle übrigen Sprachen“ steht mit seiner eigenen Sprache und zusätzlich mit `x-default` in den Sprachangaben (hreflang).

### Verfahrensdokumentation

- Was: Muster für die Beschreibung, wie im Onlineshop als Vorsystem der Buchhaltung Belege entstehen, geschützt, korrigiert, übergeben und aufbewahrt werden: [`verfahrensdokumentation-muster.md`](./verfahrensdokumentation-muster.md). Es ist kein Handbuch für die gesamte Buchführung.
- So geht es: kopieren, Angaben in eckigen Klammern ausfüllen, Unpassendes streichen, von der Steuerberatung prüfen lassen.
- Wichtig: Das Muster hat noch keine Steuerberatung geprüft, und es erfüllt die GoBD nicht von selbst. Belege gehören zusätzlich in ein unveränderbares Archiv.

### REST-API: Anmeldung

<a id="rest-api-anmeldung"></a>
- Was: Angebundene Programme melden sich mit Benutzername und API-Schlüssel an der REST-API (`/api`) an. Basic funktioniert immer. Digest ist ein älteres Verfahren (MD5) und lässt sich ein- und ausschalten.
- Empfehlung: nur Basic, und nur über HTTPS.
- Wo: neues Backend → Einstellungen → Backend → „Digest-Anmeldung an der REST-API erlauben“, im klassischen Backend Grundeinstellungen → System → Backend. Gilt für alle Shops.
- Voreinstellung: aus bei neuen Installationen. Hat ein vorhandener Shop beim Update oder Umstieg schon einen Benutzer mit API-Schlüssel, bleibt Digest an, sonst ist es aus.
- Digest ausschalten: erst beim Anbieter jedes angebundenen Programms nachfragen, ob es Basic nutzt, dann umstellen und ausschalten. Meldet ein Programm danach den Status 401, Digest wieder einschalten.
- Die Systemprüfung zeigt einen Hinweis, solange Digest an ist.

### Belege: Schutz, Nummern und Protokoll

- Was: Rechnungen, Gutschriften, Stornorechnungen und eigene Belegarten bleiben in beiden Backends, wie sie erstellt wurden. Sie lassen sich weder löschen noch neu erzeugen; eine Bestellung mit solchen Belegen lässt sich nicht löschen. Lieferscheine sind ausgenommen.
- Korrektur: Stornorechnung oder Gutschrift erstellen. Prüfe vor dem Erzeugen die Vorschau.
- Klassisches Backend: Bei einem vorhandenen Beleg nennt eine Meldung den richtigen Weg. In der Stapelverarbeitung werden nur Lieferscheine neu erstellt.
- Fehlt die PDF-Datei eines Belegs, wird sie nicht neu erzeugt. Stelle sie aus einer Datensicherung wieder her.
- Stornorechnung: Sie bekommt immer eine eigene Nummer aus dem Nummernkreis der Belegart (ab Werk „Stornorechnungen“, Start 40000), auch ohne E-Rechnung. Auf dem Beleg steht, welche Rechnung sie storniert. Ohne Angabe ist es die neueste Rechnung der Bestellung. Ältere Stornorechnungen behalten ihre Nummer. Prüfe nach dem Update den Beginn des Nummernkreises.
- Protokoll: auf der Bestellseite unter „Dokumente“ > „Protokoll anzeigen“. Es zeigt, wer einen Beleg wann erstellt, versendet, geöffnet oder heruntergeladen und endgültig an DATEV exportiert hat. Empfänger stehen nicht darin. Der Benutzername bleibt lesbar, wenn das Konto gelöscht wird.
- Aufbewahrung: Grundeinstellungen > Log > „Protokoll der Belege aufbewahren (Jahre)“, ab Werk 10 Jahre ab Ende des Kalenderjahres, mindestens 8, 0 = nie löschen. Stimme die Frist mit deiner Steuerberatung ab. Das Protokoll gehört ins Verzeichnis der Verarbeitungstätigkeiten.
- Prüfsumme: Weicht die Datei eines neuen Belegs vom Original ab oder fehlt sie, warnt das Protokoll. `bin/console nuevo5:documents:verify` prüft alle Belege.
- Grenzen: Wer Zugriff auf Datenbank oder Server hat, kann Belege weiterhin ändern. Der Shop ist kein revisionssicheres Archiv. Ob dein Betrieb die GoBD einhält, hängt auch von deinen Abläufen ab; dafür gibt es ein [Muster für die Verfahrensdokumentation](verfahrensdokumentation-muster.md).
- Positionen: Jeder neue Beleg speichert seine Positionen mit Prüfsumme. Sie lassen sich nicht ändern; `bin/console nuevo5:documents:verify` prüft sie mit.
- Anschriften: Jeder neue Beleg speichert Rechnungs- und Lieferanschrift. Ändert sich die Bestellung, behalten Stornorechnung und Gutschrift die der Rechnung.
- Datenschutz: Die gespeicherten Anschriften bleiben mit dem Beleg, auch nach dem Löschen des Kundenkontos. Nenne sie im Verzeichnis der Verarbeitungstätigkeiten und im Löschkonzept.
- „Der Beleg hätte einen Betrag unter 0“: Erstelle die Rechnung ohne „Netto (ohne Steuer)“ oder prüfe Gutscheine und Rabatte der Bestellung.

### Text für das Logo auf Belegen

<a id="beleg-logo-text"></a>
- Wo: neues Backend, „Einstellungen“ > „PDF-Belegerstellung“, unter der Liste der Belegarten. Je Shop, gilt für alle Belegarten.
- Was: Screenreader können ein Bild nicht lesen und lesen stattdessen diesen Text vor. Leer: Name des Shops. Das Aussehen der Belege ändert sich nicht.
- Vorrang hat ein eigener Alternativtext im Logo (Zusatzansicht der Belegart). Steht neben dem Logo Text oder gibt eine eigene Vorlage das Logo selbst aus, ändert sich dort nichts.
- Gilt für Belege, die danach entstehen. Vorhandene PDF-Dateien bleiben.

### Suche ohne Suchserver

- Vorgabe „Sofort nach jeder Änderung“: Neue, geänderte, aktivierte, deaktivierte und gelöschte Artikel stimmen in der Suche gleich nach dem Speichern. Nach großen Importen dauert es kurz, bis alles auffindbar ist; mit eingerichteten Cronjobs läuft das im Hintergrund.
- Wo: „Einstellungen“ > „Performance“ > Suche. Nach dem Wechsel von „Nur per Cronjob“ oder „Nur von Hand“ auf „Sofort“ den Suchindex einmal unter „Wartungsläufe“ neu aufbauen.
- Skripte, die Artikel direkt in die Datenbank schreiben: Die Suche zeigt das erst nach dem nächsten Neuaufbau (täglich oder von Hand).

### Installer ersetzt keinen Shop

- Was: Enthält die Datenbank schon Tabellen eines Shops, bricht der Installer vor jeder Änderung ab. Nimm eine leere Datenbank.
- Gilt im Browser und auf der Konsole; die frühere Option `--no-skip-import` wirkt nicht mehr.
- Unterbrochene Installation im Browser: in derselben Sitzung weitermachen. Sonst die Datenbank leeren und neu beginnen.

### Vorgaben für neue Shops

<a id="vorgaben-neue-shops"></a>
- Installer: schlägt weder Namen noch E-Mail-Adressen, Benutzername oder Passwort vor. Alle Felder sind Pflicht. Konsole mit `--no-interaction`: `--shop-name`, `--shop-email`, `--shop-locale`, `--admin-username`, `--admin-password`, `--admin-email`, `--admin-name`, `--admin-locale` angeben (die `--admin-…` nicht mit `--skip-admin-creation`).
- Spamschutz: neue Shops verwenden für alle Formulare „Honeypot“, ein unsichtbares Feld, das nur Programme ausfüllen. Kunden geben nichts ein. Es hält einfache Programme ab, gezielte nicht. Ändern: „Einstellungen“, dort nach „Captcha“ oder „Schutz“ suchen.
- Newsletter: Mit „Honeypot“ genügt die Anmeldung in der Fußzeile, siehe [Newsletter-Anmeldung in der Fußzeile](#newsletter-fusszeile). Bei anderen Schutzarten führt sie auf die Newsletter-Seite und wird dort abgeschlossen.
- Gutschein-E-Mail zu abgebrochenen Bestellungen: nennt Wert und Enddatum des gewählten Gutscheins. Hat er kein Enddatum, steht keine Frist in der E-Mail.
- Bestehende Shops und Umstiege: Spamschutz und E-Mail-Vorlagen bleiben, wie sie sind. In der alten Gutschein-Vorlage steht fest „2 Monate“; ersetzen durch `{$sVouchervalidto|date_format:"%d.%m.%Y"}`.
- Hinweis vor dem Senden: Der Dialog nennt Beträge, Fristen und Daten, die fest in der Vorlage stehen, auch bei der Rückfrage (die mitgelieferte verspricht fest 5,00 €).
- Beispielangaben nur für Testshops: Häkchen „Beispielangaben eintragen“ in den Grundeinstellungen des Installers, auf der Konsole `--example-values`. Beides füllt nur, was leer ist, mit Adressen der reservierten Domain `example.com`; dort kommt keine E-Mail an. Das Passwort musst du immer selbst festlegen.

### Artikel und Gutschein im Newsletter

<a id="newsletter-artikel-gutschein"></a>
- Wo: „Newsletter“ > Newsletter öffnen > „Inhalte und Reihenfolge“.
- Artikel: „Artikel einfügen“, nach Name oder Nummer suchen oder den Shop wählen lassen (zufällig, neu, beliebt). Bild und Preis kommen beim Versand aus dem Shop.
- Rabattaktion oder Gutschein: „Rabattaktion oder Gutschein einfügen“. Nur mit individuellen Codes, höchstens ein Eintrag je Newsletter. An die Stelle von „Code einfügen“ kommt für jeden Empfänger ein eigener Code. Vorschau und Testmail zeigen einen Beispielcode, wenn der Code am geplanten Versandtag gilt.
- Reihenfolge: mit den Pfeilen oder durch Ziehen.
- Freigabe: Die Rabattaktion oder der Gutschein muss am Versandtag gültig sein und genug freie Codes haben, sonst meldet es der Shop vorher, auch im klassischen Modul.
- Codes gehen beim Versand aus: Der Versand hält an und nennt den Grund, niemand erhält eine E-Mail ohne Code. Erzeuge weitere Codes unter „Marketing“ > „Rabattaktionen und Gutscheine“ und wähle im Newsletter „Versand fortsetzen“. Wer ihn schon hat, erhält ihn nicht noch einmal.
- Das klassische Modul zeigt und ändert nur den Text, auch in seiner Vorschau. Artikel und Code bleiben dort erhalten.

### Newsletter-Anmeldung in der Fußzeile

<a id="newsletter-fusszeile"></a>
- Spamschutz „Honeypot“ oder „Kein Captcha“: Adresse in der Fußzeile eintragen und absenden genügt. Bei „Honeypot“ prüft der Shop dabei ein unsichtbares Feld, das nur Programme ausfüllen.
- Andere Schutzarten: Die Newsletter-Seite öffnet sich, dort wird die Anmeldung mit dem Captcha abgeschlossen.
- Ist die Zustimmung zum Datenschutz Pflicht, steht das Kästchen in der Fußzeile.
- Eigene Themes, die `frontend_index_footer_column_newsletter_form_field` oder `frontend_index_footer_column_newsletter_privacy` ersetzen: Fehlt im Formular `first_name_confirmation` oder das vorgeschriebene `privacy-checkbox`, bleibt es bei zwei Schritten. Für einen Schritt `{include file="widgets/captcha/honeypot.tpl"}` in das Formular aufnehmen.

### Zustelldaten der Newsletter

<a id="newsletter-zustelldaten"></a>
- Was: Der Shop merkt sich je Newsletter, welche Adresse ihn erhalten hat (als Prüfsumme), damit ihn niemand doppelt bekommt. Nach dem Versand ist das nicht mehr nötig: Nach der eingestellten Frist bleiben nur Summen.
- Wo: „Einstellungen“ > „Newsletter“ > „Zustelldaten je Empfänger aufbewahren (Tage)“. Neue Shops: 90 Tage. 0 = nie.
- Bestehende Shops: steht nach dem Update auf 0. Trage eine Frist ein, damit alte Zustelldaten verschwinden.
- Voraussetzung: Der Cronjob „Alte Läufe aufräumen“ läuft täglich.
- Folge: Die Auswertung bleibt gleich, spätere Öffnungen zählen nicht mehr. In der Liste der Empfänger ist „Letzter Newsletter“ leer, wenn es dieser war. Der Newsletter lässt sich nicht mehr erneut verschicken; dupliziere ihn dafür. Angehaltene und laufende Newsletter sind nie betroffen.

### Versandkosten einer Bestellung

<a id="versandkosten-einer-bestellung"></a>
- Was: Brutto, netto und Steuer der Versandkosten je Steuersatz werden beim Bestellen festgehalten. Kasse, Bestellbestätigung, Rechnung, E-Rechnung und DATEV-Export zeigen dieselben Beträge.
- Beispiel: Versand 8,90 €, im Warenkorb je 50 € mit 7 % und 19 %. Gespeichert werden 4,45 € mit 7 % (netto 4,16 €, Steuer 0,29 €) und 4,45 € mit 19 % (netto 3,74 €, Steuer 0,71 €), zusammen netto 7,90 € und 1,00 € Steuer.
- Rechenweg: Der Nettobetrag wird nach dem Nettowert der Artikel je Steuersatz aufgeteilt, dann kommt die Steuer dazu. Zusammen ergibt das genau die Versandkosten. Gutscheine, Rabatte und Zuschläge mit festem Betrag folgen derselben Regel.
- Unterschied zu Shopware 5: Dort wurde der Bruttobetrag nach den Nettowerten verteilt (im Beispiel 4,69 € und 4,21 €, netto 7,92 €). Neue Bestellungen können deshalb um wenige Cent Steuer abweichen.
- Wo: Bestellseite, Karte „Bezahlung und Versand“. Die Aufteilung steht unter den Feldern, wenn es mehrere Steuersätze gibt.
- Ändern: Du änderst den Bruttobetrag, netto und Steuer folgen. Mit nur einem Steuersatz kannst du auch netto oder den Satz ändern. Auch geänderte Positionen berechnen die Aufteilung neu.
- Positionen mit Minuspreis, etwa eine Gutschrift, können den Anteil ihres Steuersatzes bis auf null senken. Negative Versandanteile gibt es nicht.
- Ein von Hand gewählter Steuersatz bleibt fest, auch wenn später Artikel mit anderem Steuersatz dazukommen.
- Ältere Bestellungen ohne gespeicherte Aufteilung rechnen wie bisher.

### Beträge in ganzen Cent

- Was: Gutscheine, Kundengruppenrabatte, Mindermengenzuschläge sowie Zu- und Abschläge für Zahlung und Versand werden im Warenkorb auf zwei Nachkommastellen gerundet, in jeder Währung. Zahlung, Bestellung und Rechnung zeigen denselben Betrag.
- Was sich an der Kasse ändert: bei Prozentwerten und Fremdwährungen in seltenen Fällen ein Cent Steuer. Auch der Zahlbetrag kann sich um ein bis zwei Cent ändern: vor allem bei Kunden mit Nettopreisen und Zuschlägen in Prozent oder Fremdwährung, selten bei Bruttopreisen, wenn mehrere Prozentwerte zusammenkommen. Jeder weitere Prozentwert rechnet mit dem gerundeten Betrag davor. Artikelpreise und die Einstellung zur Rundung je Stück bleiben gleich.
- Bestellung ändern: Status, Kommentare oder Tracking-Code lassen alle Beträge stehen, in beiden Backends. Erst geänderte Artikel, Mengen, Preise, Steuersätze oder Versandkosten berechnen die Summe neu.
- Steuersatz einer Position: Er bleibt, wie er beim Kauf war, auch wenn sich der Satz im Shop oder die Lieferadresse später ändert. Soll der heutige Satz derselben Steuer gelten, speichere die Position erst mit einer anderen Steuer und dann wieder mit der richtigen.
- Ältere Bestellungen behalten ihre gespeicherten Beträge, bis du etwas davon änderst.

### Storno und Gutschrift in Teilen

- Was: Kommt Ware nach und nach zurück, erstellst du zu einer Rechnung mehrere Stornorechnungen oder Gutschriften. Jede bekommt eine eigene Nummer und nennt die Rechnung.
- Wo: Bestellseite > „Dokumente“ > „Storno oder Gutschrift“. Recht: „order“ bearbeiten.
- So geht es: Art des Belegs wählen, bei „Jetzt“ die zurückgekommene Menge eintragen, „Vorschau (PDF)“ prüfen, „Erstellen“. „Alles noch Offene“ übernimmt den ganzen Rest.
- Gutscheine, Rabatte und Zuschläge teilt der Shop nach dem Warenwert auf; du kannst den Betrag ändern. Versandkosten bleiben, solange du nichts einträgst.
- Grenze: Alle Belege zusammen sind nie mehr als die Rechnung. In der Liste steht bei der Rechnung, was noch offen ist.
- Widerruf: Hat der Kunde im Widerruf Artikel ausgewählt, sind sie schon eingetragen, ohne das, was du seitdem storniert oder gutgeschrieben hast. Prüfe, was wirklich zurückkam.
- Bestellung nach der Rechnung geändert: Es zählen die Positionen der Rechnung.
- Ältere Rechnungen (vor diesem Update): Stornorechnung und Gutschrift gehen nur, wenn die Bestellung noch genau den Rechnungsbetrag hat. Sonst stelle ihre Positionen wieder so her, wie sie auf der Rechnung stehen. Gibt es schon eine ältere Stornorechnung oder Gutschrift, gilt die Rechnung als erledigt.
- Nicht automatisch: Lagerbestand, Zahlungsstatus und Erstattung ändern sich nicht. Auch die Auswertungen zählen weiter die ganze Bestellung.
- Klassisches Backend und Stapelverarbeitung: wie bisher ein voller Beleg. Gibt es schon eine Stornorechnung oder Gutschrift, verweist die Meldung auf das neue Backend. Im Stapel geht dann keine E-Mail zum Beleg raus, wenn kein Beleg eindeutig zum Anhängen da ist.
- Eine Stornorechnung braucht eine Rechnung. Gibt es keine, erstelle sie zuerst.
- Ob Stornorechnung oder Gutschrift passt, klärst du mit deiner Steuerberatung.

### Uhrzeit der Datenbank

- Was: Shop und Datenbank rechnen seit 02.01.2027 mit derselben Uhrzeit, der von PHP (`phpsettings` > `date.timezone` in der `config.php`, sonst `Europe/Berlin`). Einzustellen ist nichts.
- Lief die Datenbank schon bisher in dieser Zeitzone, ändert sich nichts.
- Lief sie in einer anderen, oft in Weltzeit: Neue Einträge haben ab dem Update die richtige Uhrzeit. **Alte Einträge bleiben, wie sie sind**, bei Weltzeit eine Stunde (Winter) oder zwei Stunden (Sommer) zu früh. Das betrifft z. B. Bestellungen, Statistiken und das Datum von Belegen, die kurz nach Mitternacht entstanden sind. Auswertungen über den Tag des Updates hinweg können deshalb um diese Stunden abweichen.
- Vor einem DATEV-Export: Belege, die in den ersten ein bis zwei Stunden eines Monats entstanden sind, können aus der Zeit vor dem Update noch im Vormonat stehen.
- Einmalig beim Update von Weltzeit: Angemeldete Kundinnen und Kunden müssen sich meist neu anmelden, der Warenkorb bleibt. Links zum Zurücksetzen des Passworts, die kurz vorher verschickt wurden, können abgelaufen sein; dann neu anfordern. Eine laufende Anmeldesperre eines Kundenkontos endet früher. Läuft der Cronjob für Bewertungs-Erinnerungen nachts in den ersten ein bis zwei Stunden, fällt die Erinnerung für die Bestellungen eines Tages aus. Ging die Datenbank vor, gilt das umgekehrt: Sperren und Links gelten einmalig länger, und die Erinnerung kann für einen Tag doppelt kommen.
- Andere Programme, die direkt in die Datenbank schreiben (z. B. eine Warenwirtschaft), haben weiter die Zeitzone des Datenbank-Servers. Stelle sie dort ein.
- Meldet die Systeminfo trotzdem verschiedene Uhren: Zeitzone in der `config.php` prüfen, sonst die Uhren der Server stellen lassen.

### Gutschein und Rabatte über dem Warenwert

- Sind Gutschein und Rabatte zusammen höher als der Warenwert, entfernt der Shop den Gutschein und sagt es dem Kunden. Rabatte sind hier Kundengruppenrabatte und Abschläge für Zahlungs- oder Versandarten. Der Gutschein gilt nicht als eingelöst: Der Kunde kann den Code noch einmal eingeben, wenn weitere Artikel dazukommen. Steht der Abschlag bei freiem Versand in den Versandkosten, bleibt der Gutschein und der Abschlag wird gekürzt.
- Ohne Gutschein gelten Rabatte und Abschläge höchstens bis zum Warenwert. Beispiel: Artikel für 14,18 €, Abschlag der Zahlungsart 50 €: Abgezogen werden 14,18 €, der Kunde zahlt nur den Versand. Wer das nicht möchte, sperrt die Zahlungsart für kleine Warenkörbe über das Risikomanagement.
- Kunden mit Nettopreisen: Hat der Gutschein einen höheren Steuersatz als die Artikel, kann er mit Steuer mehr wert sein als sie, obwohl die Nettobeträge gleich sind. Auch dann entfällt er, außer bei steuerfreien Bestellungen.
- Textbaustein: `VoucherAboveCartValue` in `frontend/checkout/error_messages`. Eigene Themes mit eigener Datei `error_messages.tpl` oder `ajax_cart.tpl` zeigen weiter den allgemeinen Hinweis, dass der Gutschein entfernt wurde.
- Beträge unter 0 sind nur möglich, wenn jemand sie ausdrücklich angibt: in der Detailansicht einer Bestellung über die Positionen oder über `POST /api/orders` mit eigenem `invoiceAmount`. Eine Rechnung gibt es dafür nicht.
- Das gilt für Gutscheine ohne Art. Rabattaktionen werden gekürzt, siehe [Rabattaktionen und ihre Art](#gutschein-arten).

### Rabattaktionen und ihre Art

<a id="gutschein-arten"></a>

- Was: Die Art bestimmt, was geschieht, wenn der Rabatt eines Codes zusammen mit anderen Rabatten höher ist als der Wert der Artikel im Warenkorb.
- Wo: neues Backend, „Marketing“ > „Rabattaktionen und Gutscheine“, Feld „Art“. Die Liste lässt sich nach der Art filtern.
- Rabattaktion (Standard für neue Einträge): Der Shop kürzt den Rabatt auf den Warenwert, der Rest verfällt mit der Bestellung. Beispiel: Rabatt 20 €, Mindestbestellwert 0 €, Artikel für 14,18 €: Abgezogen werden 14,18 €, der Kunde zahlt nur den Versand. Kommen Artikel dazu, steigt der Abzug wieder bis 20 €.
- Mindestbestellwert: Bleibt das Feld beim Anlegen leer, gilt der Betrag, im Beispiel also 20 €. Der Code gilt dann in kleineren Warenkörben gar nicht, und gekürzt wird nur zusammen mit anderen Rabatten oder durch unterschiedliche Steuersätze. Soll er auch in kleinen Warenkörben gelten, trage 0 oder einen Wert unter dem Betrag ein.
- Nicht festgelegt: Der Shop entfernt den Code ganz aus dem Warenkorb und er bleibt gültig. So verhalten sich alle Gutscheine von vor dem Update, aus Shopware 5 und aus dem klassischen Modul. Du kannst die Art nachträglich ändern.
- Verkaufte Gutscheine: Lege sie vorerst mit „Nicht festgelegt“ an, sonst verfällt bei kleinen Bestellungen Guthaben. Gutscheine mit Restguthaben sind geplant. Die steuerliche Einordnung verkaufter Gutscheine hängt vom Sortiment ab und ist mit der Steuerberatung zu klären.
- „Rabatt nur auf die gewählten Artikel“: Die Rabattaktion zählt höchstens bis zum Wert der passenden Artikel.
- Nicht gedeckt sind Versandkosten und Zuschläge, zum Beispiel für kleine Bestellungen oder Nachnahme. Mit „Versandkostenfrei“ entfällt der Versand wie bisher.
- Feste Abschläge für Zahlungs- und Versandarten gehen vor. Erreichen sie schon den Warenwert, entfällt auch eine Rabattaktion und ihr Code bleibt gültig.
- Name: In Warenkorb, Bestellung, E-Mail und Rechnung heißt die Position „Rabatt“, bei Prozent zum Beispiel „Rabatt 10 %“. Ohne Art heißt sie wie bisher „Gutschein“. Textbausteine `discount_promotion_name` und `voucher_name` in `backend/static/discounts_surcharges`, je Sprache. Hast du `voucher_name` geändert, gilt das nur noch für Einträge ohne Art. Für Shops in weiteren Sprachen übersetze beide, sonst heißt die Position in der Ersatzsprache. Die Spalte „Art“ der Bestellseite zeigt für beides „Gutschein- oder Rabattcode“.
- Hinweis: Warenkorb, kleiner Warenkorb und Kasse nennen den genutzten und den vollen Betrag. Textbaustein `VoucherReduced` in `frontend/checkout/error_messages`. Eigene Themes mit eigener Datei `error_messages.tpl` oder `ajax_cart.tpl` müssen den Block `frontend_checkout_error_messages_voucher_reduced` bzw. `frontend_checkout_ajax_cart_voucher_reduced` übernehmen, sonst fehlt der Hinweis.
- Eingabefeld: Warenkorb und Kasse fragen nach einem „Gutschein- oder Rabattcode“. Textbausteine in `frontend/checkout/cart_footer`, Meldungen in `frontend/basket/internalMessages`. Textbausteine, die du selbst geändert hast, bleiben beim Update, wie sie sind.

### Klassische Mehrfachänderung: Emojis

- „Artikel > Übersicht > Mehrfachänderung“ im klassischen Backend nimmt keine Emojis an. Es erscheint eine Meldung, und nichts wird geändert. Andere Zeichen wie „€“ oder „✓“ gehen.

### Rabattaktionen im DATEV-Export

- Was: Eine Rabattaktion mindert im DATEV-Export immer den Erlös. Das gilt auch mit 0 % Steuer, in steuerfreien Bestellungen und wenn die Option „Steuerfreie Gutscheine als Mehrzweckgutscheine“ eingeschaltet ist.
- Konto: dasselbe wie für jeden anderen Rabatt der Bestellung, je Steuerfall einstellbar unter „DATEV-Einstellungen“. Mit 0 % Steuer in einer Bestellung mit Steuer ist das ohne eigenes Rabattkonto das Erlöskonto für 0 %.
- Hinweis in der Vorschau: Steht die Bestellnummer einer Rabattaktion in der Liste der Mehrzweck- oder Einzweckgutscheine, bucht der Export sie trotzdem als Rabatt. Entferne die Nummer dort.
- Woher die Art kommt: Der Shop speichert sie beim Anlegen der Bestellung. In der Bestellung steht dann in der Spalte „Art“ „Rabattaktion“. Spätere Änderungen an der Aktion ändern vorhandene Bestellungen nicht.
- Bestellungen von vor dem Update haben keine Art. Für sie gelten die DATEV-Einstellungen wie bisher, auch für ihre Stornorechnungen und Gutschriften.

---

## 2. Plugin-Anbieter

<a id="plugin-erlaubnisse"></a>

### Plugin-Erlaubnisse

- Was: Plugins, die vollständig selbst geschrieben sind, dürfen unter eigenen Bedingungen weitergegeben werden (nach der nuevo5-Plugin-Erlaubnis auch Themes, siehe unten), sofern diese dem Programm keine zusätzlichen Einschränkungen auferlegen. Dafür gibt es zwei getrennte Zusatzerlaubnisse nach AGPLv3 § 7; welche greift, hängt davon ab, von wem der Code stammt, mit dem das Plugin kombiniert wird:

  | Code | Herkunft erkennbar an | Geltende Erlaubnis bzw. Lizenz | Fundstelle |
  |---|---|---|---|
  | Originalcode der shopware AG (Upstream 5.7.20 und spätere Upstream-Commits) | Kopf „Copyright (c) shopware AG“ | Zusatzerlaubnis der shopware AG für Plugins, im Rahmen ihrer ursprünglichen Voraussetzungen | `license.txt` |
  | Code von nuevo5 (eigene Dateien und nuevo5-Änderungen in Dateien der shopware AG) | SPDX `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` bzw. Änderungsvermerk „Modified by the nuevo5 project“ mit Changelog und Git-Historie | nuevo5-Plugin-Erlaubnis für Plugins und Themes, nur soweit die HQ GmbH oder Mitwirkende sie nach `CONTRIBUTING.md` erteilt haben | `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` |
  | Fremdbibliotheken und andere Dateien unter eigener Lizenz (z. B. `engine/Library/*`, Themes unter MIT, Ext JS unter GPL-3.0) | eigener Lizenzkopf bzw. Lizenzdatei | Lizenz der jeweiligen Bibliothek; keine der beiden Erlaubnisse | `THIRD-PARTY-NOTICES.md` |

- Themes (seit 2026-12-13, Entscheidung der Projektleitung): Die nuevo5-Plugin-Erlaubnis gilt auch für vollständig selbst geschriebene Themes. Theme-Anbieter können solche Themes, z. B. Themes, die per `$extend` von einem Theme des nuevo5-Projekts erben, wie Plugins zu eigenen Bedingungen weitergeben, sofern diese dem Programm keine zusätzlichen Einschränkungen auferlegen. Die Zusatzerlaubnis der shopware AG nennt nur Plugins; für Material der shopware AG bleibt es dabei. Teile, die aus den Themes `Bare` und `Responsive` (MIT) übernommen werden, stehen weiter unter MIT.
- Name: „nuevo5 Plugin Exception“ bzw. „nuevo5-Plugin-Erlaubnis“ und die SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` bleiben trotz der Erweiterung auf Themes unverändert; die Dateiköpfe ändern sich nicht.
- Grenzen: Keine der Erlaubnisse räumt Markenrechte ein. Die Zusatzerlaubnis der shopware AG begründet keine zusätzliche Lizenzierungsmöglichkeit für Änderungen am Shopware-Core. Wie weit die Erlaubnisse bei Ext-JS-basierten Backend-Modulen tragen, ist zu verifizieren (`docs/ROADMAP.md`, „Lizenz von Backend-Erweiterungen“). Keine Rechtsberatung.
- Fundstellen: `license.txt`, `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`, `CONTRIBUTING.md` (Abschnitte 5.1 und 8), `README.md` (Abschnitt „Lizenz“).

<a id="codebeispiele-mit-0"></a>

### Codebeispiele (MIT-0)

- Was (Regel seit 2026-12-12): Eigenständige Codebeispiele der HQ GmbH oder berechtigter Mitwirkender (Dokumentation und Handbuch, Beispiel-Plugins, Plugin-Vorlagen) stehen unter **MIT-0** und dürfen ohne Bedingungen in eigene Plugins übernommen werden. Übernommene oder abgeleitete Shopware-Bestandteile bleiben unter der **AGPL-3.0**; in gemischten Beispielen gilt MIT-0 nur für eindeutig abgrenzbare eigene Teile.
- Erkennbar: Hinweis direkt am Codeblock („MIT-0: frei kopierbarer eigener Beispielcode“ bzw. „AGPL-3.0: Shopware-basierter Code, bleibt unter der AGPL“), bei Dateien SPDX `MIT-0` bzw. die jeweilige Kennung.
- Grenzen: Gilt nicht rückwirkend. Bestehende, ungekennzeichnete Beispiele bleiben unter der AGPL, bis sie auf Shopware-Codefragmente geprüft sind (`docs/ROADMAP.md`, C4). Keine Rechtsberatung.
- Fundstellen: `CONTRIBUTING.md` Abschnitt 5.4a, `LICENSES/MIT-0.txt`, `.github/PROGRAMMIERANWEISUNGEN.md` Abschnitt 1.

<a id="plugin-bruch-mpdf"></a>

### Plugin-Bruch mPDF

- Was: Plugins, die `Mpdf\Mpdf` direkt verwenden, finden die Klasse nicht mehr (mPDF ist nicht mehr Teil von nuevo5). Einstufung im Changelog: Bruch „gering“.
- Migration: mPDF selbst installieren (`composer require mpdf/mpdf`, Lizenz GPL-2.0-only beachten) und `'pdf' => ['renderer' => 'mpdf']` setzen; oder Dompdf über den Dienst `shopware.pdf.html_renderer` nutzen.
- Weiter nutzbar: Konfiguration `mpdf.defaultConfig`, Event `Shopware_Components_Document_Render_FilterMpdfConfig`, mPDF-Tag `<pagebreak />` in Belegvorlagen.
- Fundstellen: `engine/Shopware/Components/Pdf/HtmlToPdfRenderer.php`, `engine/Shopware/Components/Document.php`, `engine/Shopware/Configs/Default.php`.

<a id="jsmin-kompatibilitaetsklasse"></a>

### JSMin-Kompatibilitätsklasse

- Was: `JSMin::minify()` funktioniert für Plugins weiter. `engine/Library/minify/JSMin.php` ist eine eigene Kompatibilitätsklasse (`AGPL-3.0-only` mit der nuevo5-Plugin-Erlaubnis, SPDX `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`), als `@deprecated` markiert. Empfohlen: `Shopware\Components\Theme\Compressor\Js` oder `matthiasmullie/minify` direkt.
- Grenzen: Die Ausgabe ist anders formatiert als beim früheren JSMin-Port, bleibt gültiges JavaScript.
- Fundstellen: `engine/Library/minify/JSMin.php`, `engine/Shopware/Components/Theme/Compressor/Js.php`.

### Anbindungen an externe Systeme

- Geplant (seit 12.12.2026): ERP- und Warenwirtschafts-Anbindungen kommen als eigenständige Plugins von Anbietern, nicht im Kern.
- Odoo: Die HQ GmbH portiert ihre Odoo-Anbindung nach dem ersten Release als separat lizenziertes nuevo5-Plugin.
- Für Plugin-Anbieter: Die Anforderungen an Ereignisse, Admin-API, Hintergrundaufgaben, Webhooks und Konfiguration stehen in `docs/ROADMAP.md` bei C4 (Plugin-SDK). Weitere Anforderungen gern als Discussion im Repository.

### Plugin-Autor ohne Angabe

- Legacy-Plugins, die keinen Autor angeben, erscheinen im Plugin-Manager mit dem Autor „unbekannt“ und ohne Copyright (vorher: „shopware AG“, „Copyright © 2012, shopware AG“).
- Plugin-Anbieter sollten Autor und Copyright in `Info()` bzw. `plugin.json` selbst angeben.

<a id="pluginxml-und-libxml2"></a>

### plugin.xml und libxml2

- Problem (behoben): `plugin.xsd` aus Shopware 5.7.20 erlaubte unbekannte Elemente mit einem `<xsd:any>` am Ende einer Folge optionaler Elemente. Dieses Inhaltsmodell ist nicht eindeutig (Unique Particle Attribution). libxml2 2.15 lädt das Schema nicht („complex type 'pluginType': The content model is not determinist.“), damit scheiterte jede `plugin.xml` beim Lesen (Installieren, Aktualisieren der Plugin-Liste, Prüfung der Plugin-Abhängigkeiten). libxml2 2.9 (z. B. Ubuntu 24.04) meldete den Fehler nicht.
- Jetzt: `plugin.xsd` nennt nur die bekannten Elemente. Die Leser von `plugin.xml` entfernen vor der Schemaprüfung in einer Kopie des Dokuments alle unbekannten Kindelemente von `<plugin>` und prüfen die Kopie (`Nuevo5\Components\Plugin\PluginXmlSchemaValidator`). Das gelesene Dokument bleibt unverändert. Ergebnis mit libxml2 2.9.14 und 2.15.3 gleich (Tests).
- Regeln für `plugin.xml`:
  - `<version>` ist Pflicht.
  - Bekannte Elemente: `label`, `version`, `copyright`, `license`, `link`, `author`, `description`, `changelog`, `requiredPlugins`, `compatibility`. Reihenfolge beliebig, auch vor `<version>`; mehrfach erlaubt, gelesen wird bei Einzelwerten (`version`, `copyright`, `license`, `link`, `author`, `compatibility`, `requiredPlugins`) das erste Vorkommen.
  - Unbekannte Kindelemente von `<plugin>` und Elemente mit Namensraum werden überall ignoriert, auch vor `<version>` und mit eigenem Inhalt.
  - Bekannte Elemente werden immer gegen ihren Typ geprüft, z. B. `lang` als Sprachcode (`de`, `en-GB`), in `<compatibility>` nur `<blacklist>`.
  - Unverändert: Attribute an `<plugin>` außer `xsi:*` sind nicht erlaubt, Text direkt in `<plugin>` ebenso wenig, `<version>` darf keine Unterelemente enthalten.
- Unterschiede zu Shopware 5.7.20 mit libxml2 2.9 (geprüft mit libxml2 2.9.14):
  - Jetzt zusätzlich gültig: unbekannte Elemente oder andere bekannte Elemente als `<label>` vor `<version>` (vorher Fehler „This element is not expected. Expected is one of ( label, version )“); ein unbekanntes Element namens `<plugin>` innerhalb von `<plugin>` (vorher als Plugin geprüft).
  - Jetzt ungültig: ein bekanntes Element mit ungültigem Inhalt hinter einem unbekannten Element oder hinter einem Element außerhalb der alten Reihenfolge, z. B. `<label lang="de_DE">` oder `<compatibility>` mit fremdem Unterelement. libxml2 2.9 hat solche Elemente dort dem Platzhalter zugeordnet und ihren Inhalt nicht geprüft. Vorher an der regulären Stelle waren dieselben Fehler schon Fehler.
  - Unverändert: doppelte Elemente hinter `<version>` sind gültig, fehlende `<version>` ist ein Fehler.
- Für Plugin-Anbieter: Bestehende `plugin.xml` müssen nicht geändert werden, sofern bekannte Elemente gültigen Inhalt haben. Wer `plugin.xml` in der IDE gegen `plugin.xsd` prüft (`xsi:noNamespaceSchemaLocation`), sieht unbekannte Elemente jetzt als Fehler; der Shop ignoriert sie.
- Grenzen: Die Leser für `config.xml`, `menu.xml`, `cronjob.xml` und Inhaltstypen sind nicht betroffen, ihre Schemata laden mit beiden libxml2-Versionen (Test). Die CI läuft mit libxml2 2.9.14; libxml2 2.15 wird bisher nur lokal geprüft.
- Fundstellen: `engine/Shopware/Components/Plugin/schema/plugin.xsd`, `engine/Nuevo5/Components/Plugin/PluginXmlSchemaValidator.php`, `engine/Shopware/Components/Plugin/XmlReader/XmlReaderBase.php` (`getSchema()`), `engine/Shopware/Components/Plugin/XmlReader/XmlPluginReader.php`, `engine/Shopware/Components/Plugin/XmlPluginInfoReader.php` (veraltet), `tests/Unit/Components/Plugin/XmlReader/PluginXmlSchemaValidatorTest.php`, `tests/Unit/Components/Plugin/XmlReader/XmlPluginReaderTest.php`, `tests/Unit/Components/Plugin/XmlReader/examples/plugin/`.
- Auszeichnung in Texten (seit 24.12.2026): `<description>` und `<changes>` dürfen Elemente wie `<br/>` oder `<b>` enthalten, an jeder Stelle der Datei. Der Shop liest nur den Text („a`<br/>`b“ wird „ab“), wie Shopware 5.7.20; Formatierung geht nur als maskierter Text oder in `<![CDATA[…]]>`. In allen anderen Elementen bleiben Unterelemente ein Fehler, ebenso unbekannte Attribute.

<a id="guzzle-promises-2"></a>

### Guzzle-Promises 2

- Was: Seit Phase B, B7 (in Arbeit seit 13.12.2026) liefert nuevo5 `guzzlehttp/promises` 2 statt 1.5 (nötig für Guzzle ab 7.10 und neuere AWS-SDK-Versionen). Version 2 entfernt die Funktionen im Namensraum `GuzzleHttp\Promise`, z. B. `\GuzzleHttp\Promise\all()`, `settle()`, `unwrap()`, `promise_for()`, `rejection_for()`, `queue()`, `coroutine()`.
- Migration: die statischen Methoden nutzen, die es schon ab 1.4 gibt und die damit auf beiden Versionen laufen: `GuzzleHttp\Promise\Utils::all()`, `::settle()`, `::unwrap()`, `::queue()`, `GuzzleHttp\Promise\Create::promiseFor()`, `::rejectionFor()`, `GuzzleHttp\Promise\Coroutine::of()`, `GuzzleHttp\Promise\Each::of()`.
- Außerdem: Die Klassen haben Typangaben und gelten als „soft-final“ (nicht ableiten). `GuzzleHttp\Promise\Is` ist ab 2.6 veraltet, Ersatz `State`.
- Weitere Pakete (B7, Teil 2), für Plugins relevant: `voku/anti-xss` entfernt seit 4.1.50 alle Attribute `on` + Buchstaben, auch wenn ein Plugin sie über `removeEvilAttributes()` erlauben wollte (laut CHANGELOG bleibt nur `removeNeverAllowedOnEventsAfterwards()` dafür); `ramsey/uuid` 4.10 akzeptiert in `Uuid::fromString()` und den Prüfungen nur noch die Standardformen einer UUID; `wikimedia/less.php` 4.3 erklärt `Less_Parser::SetInput()`, `CacheFile()`, `AllParsedFiles()` und die Option `import_callback` für veraltet (der Theme-Compiler nutzt sie nicht).
- Einstufung: kein beabsichtigter Plugin-Bruch des Kerns, aber Bruch für Plugins, die die entfernten Funktionen direkt aufrufen. Kern und übrige Pakete der Sperrdatei rufen sie nicht auf.
- Fundstellen: `composer.json`, `composer.lock`, `vendor/guzzlehttp/promises/CHANGELOG.md`, `vendor/guzzlehttp/promises/UPGRADING.md`.

<a id="symfony-6474-aenderungen-fuer-plugins"></a>

### Symfony 6.4/7.4: Änderungen für Plugins

- Was: Seit Phase D, Schritt D2b (in Arbeit seit 13.12.2026) nutzt nuevo5 Symfony **6.4 LTS** statt 5.4, auch in `recovery/common` (`symfony/console`, `symfony/finder`). 6.4 ist ein Zwischenschritt ohne eigenes Release; es folgt 7.4 LTS (D2c). Grundlage: `UPGRADE-6.0.md` bis `UPGRADE-6.4.md` von Symfony, die Meldungen des `DebugClassLoader` von Symfony („might add native return type“) und die Tests des Kerns. Dieser Abschnitt ist zugleich die Regelliste für das Plugin-Migrationstool (gemeinsame Regel-Engine).
- Unverändert für Plugins: Service-IDs, Enlight-Events, Hook-Proxys, `Shopware()`, `Shopware()->Container()->get('…')` für Dienste, Controller-Tags `shopware.controller`, `Shopware\Components\Plugin` (Methoden `build()`, `boot()`, `registerCommands()`, `install()` usw. ohne Rückgabetypen; `Bundle` hat in 6.4 dort noch keine nativen Typen), `Shopware\Components\DependencyInjection\ContainerAwareInterface` (eigene Schnittstelle von Shopware, nicht die in 6.4 veraltete von Symfony), Enlight-`SubscriberInterface`, Namensraum `ONGR\ElasticsearchDSL` (jetzt aus `handcraftedinthealps/elasticsearch-dsl` 7.5.0, das laut seiner `composer.json` `ongr/elasticsearch-dsl` ersetzt), `Stecman\…\CompletionAwareInterface` (0.15.0, unverändert).
- Brücken im Kern (Plugins müssen nichts ändern):
  - Die Dienste `Psr\Container\ContainerInterface` und `Symfony\Component\DependencyInjection\ContainerInterface` zeigen weiter auf `service_container` (Aliase in `engine/Shopware/Components/DependencyInjection/services.xml`). Symfony 6.0 hat diese Aliase entfernt (`UPGRADE-6.0.md`, DependencyInjection); Plugins, die den Container per Typ-Autowiring oder über diese IDs bekommen, laufen weiter.
  - `Container::set()` nimmt weiter beliebige Werte an, nicht nur Objekte (Brücke aus D2a). Werte, die keine Objekte sind, liegen getrennt von den Diensten; `has()` und `initialized()` berücksichtigen sie.
  - Argument-Resolver des Kerns (`RequestParameterResolver`, `ShopContextResolver`) implementieren `ValueResolverInterface` (seit 6.2) statt des in 6.2 veralteten und in 7.0 entfernten `ArgumentValueResolverInterface`; die öffentliche Methode `supports()` bleibt für bisherige Aufrufer.
  - `LegacyPhpDumper` (Kopie des Symfony-4.4-Dumpers, nötig für die Enlight-Events `Enlight_Bootstrap_InitResource_*`) übersetzt die Ausdrücke `parameter('…')` und `env('…')` in Dienstdefinitionen selbst; Plugins mit `@=parameter("…")` in `services.xml` laufen weiter.
- Brüche für Plugins (Vorher → Nachher):
  - `Container::get()` liefert seit Symfony 6 nur noch Objekte (nativer Rückgabetyp `?object`). Für Werte, die keine Objekte sind, gibt es die neue Methode `Container::getValue()`; `get()` wirft für sie `UnexpectedValueException`. Betroffen im Kern: `sessionid` (Zeichenkette) und `shopware_searchdbal.facet_handlers` (Array).
    ```php
    // vorher
    $sessionId = Shopware()->Container()->get('sessionid');
    // nachher (nuevo5 ab D2b)
    $sessionId = Shopware()->Container()->getValue('sessionid');
    ```
    Eigene Werte, die ein Plugin mit `set()` ablegt (z. B. Zeichenketten, Arrays), ebenfalls mit `getValue()` lesen. Rector kennt `getValue()` nicht; eigene nuevo5-Regel: `->get('<id>')` am Shopware-Container → `->getValue('<id>')`, wenn das Ergebnis kein Objekt ist (statisch nur für bekannte IDs entscheidbar).
  - Native Rückgabetypen an Kernklassen: Der Kern ergänzt an allen Unterklassen von Symfony-Klassen die Rückgabetypen, die Symfony für die nächste Hauptversion ankündigt. Plugin-Klassen, die eine solche **Kernklasse** ableiten und die Methode überschreiben, brechen ohne denselben Typ mit einem Fatal Error („must be compatible“). Betroffen u. a.: Konsolenbefehle des Kerns (`configure(): void`, `execute(): int`, `interact(): void`), Compiler-Pässe (`process(): void`), Validatoren (`validate(): void`), Formulartypen (`buildForm(): void`, `configureOptions(): void`), Daten-Transformer (`transform(): mixed`, `reverseTransform(): mixed`), `Shopware\Kernel`, `Shopware\Components\HttpCache\AppCache` (`handle()`, `invalidate()`, `lookup()`, `forward()`: `Response`), `Store` (`write(): string`, `generateCacheKey(): string`), `BlackHoleStore`, `Enlight_Controller_Request_RequestHttp` (`get(): mixed`, `getBaseUrl(): string`, `getMethod(): string`, `getHttpHost(): string`), `Enlight_Components_Session_Namespace` (`start(): bool`, `clear(): void`).
    ```php
    // vorher (Plugin leitet einen Kernbefehl ab)
    protected function execute(InputInterface $input, OutputInterface $output) { …; return 0; }
    // nachher
    protected function execute(InputInterface $input, OutputInterface $output): int { …; return 0; }
    ```
    Rector: `AddReturnTypeDeclarationRector` bzw. die Symfony-Regeln für Rückgabetypen; eigene nuevo5-Regel für die Enlight- und Shopware-Klassen oben (Liste der Methoden aus diesem Abschnitt).
  - Plugin-Klassen, die Symfony-Klassen **direkt** ableiten, brauchen in 6.4 die nativen Typen der Symfony-Elternklassen: u. a. `Request::get(string $key, mixed $default = null): mixed`, `getMethod(): string`, `Container::get(): ?object`, `has(string $id): bool`, `HttpCache\StoreInterface` (`lookup(): ?Response`, `write(): string`, `invalidate(): void`, `lock(): bool|string`, `unlock(): bool`, `isLocked(): bool`, `purge(): bool`, `cleanup(): void`). Konsolenbefehle, Compiler-Pässe und Validatoren haben in 6.4 noch keine nativen Typen; jetzt ergänzen, in 7.4 sind sie Pflicht (siehe D2c).
  - `psr/container` 2.0: Eigene Implementierungen von `Psr\Container\ContainerInterface` brauchen `get(string $id)` und `has(string $id): bool`. `symfony/service-contracts` 3: `ServiceSubscriberInterface::getSubscribedServices(): array`.
  - Validator-Constraints an Plugin-Modellen: Der Validator liest Constraints nur noch aus PHP-Attributen (`enableAttributeMapping()`). Doctrine-Annotationen `@Assert\…` sind in Symfony 6.4 veraltet und in 7.0 entfernt (`UPGRADE-6.4.md`, `UPGRADE-7.0.md`, Validator); der Kern liest sie deshalb schon jetzt nicht mehr. Eigene Constraint-Klassen brauchen `#[Attribute]`.
    ```php
    // vorher
    /**
     * @Assert\NotBlank()
     * @Assert\Email()
     * @ORM\Column(name="email", type="string")
     */
    protected $email;
    // nachher
    /**
     * @ORM\Column(name="email", type="string")
     */
    #[Assert\NotBlank]
    #[Assert\Email]
    protected $email;
    ```
    Rector: `AnnotationToAttributeRector` (Satz für `symfony/validator`). Doctrine-ORM-Annotationen bleiben bis D1b.
  - E-Mail-Prüfung: `Assert\Email` prüft im Kern im Modus `html5` statt `loose` (`loose` ist seit 6.2 veraltet und in 7.0 entfernt). Erlaubt sind im lokalen Teil nur ASCII-Zeichen ``a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-``, im Domainteil nur ASCII mit mindestens einem Punkt (Umlautdomains nur als Punycode).
  - Argument-Resolver von Plugins: `ArgumentValueResolverInterface` ist veraltet (entfällt in 7.0); `ValueResolverInterface::resolve(): iterable` gibt `[]` zurück, wenn der Resolver nicht zuständig ist.
    ```php
    // vorher
    class MyResolver implements ArgumentValueResolverInterface {
        public function supports(Request $r, ArgumentMetadata $a) { return $a->getType() === Foo::class; }
        public function resolve(Request $r, ArgumentMetadata $a) { yield new Foo(); }
    }
    // nachher
    class MyResolver implements ValueResolverInterface {
        public function resolve(Request $r, ArgumentMetadata $a): iterable { return $a->getType() === Foo::class ? [new Foo()] : []; }
    }
    ```
  - Jetzt wirksam (in D2a als veraltet angekündigt, in 6.0 entfernt): `HttpKernelInterface::MASTER_REQUEST`, `isMasterRequest()`, `getMasterRequest()`; die alten Ereignisklassen (`PostResponseEvent`, `FilterResponseEvent`, `GetResponseEvent` …); `NamespacedAttributeBag`; `InputBag::get()` mit Array-Werten wirft `BadRequestException`; `<deprecated>` ohne `package`/`version` bricht das Laden des Containers ab; `Definition::getDeprecationMessage()`. Vorher/Nachher siehe [Symfony 5.4: Änderungen für Plugins](#symfony-54-aenderungen-fuer-plugins).
  - `Kernel::registerContainerConfiguration()` gibt keinen `ContainerBuilder` mehr zum Zusammenführen zurück (`UPGRADE-6.0.md`, HttpKernel); `Kernel::stripComments()` ist veraltet (entfällt in 7.0).
  - `ContainerAwareInterface`/`ContainerAwareTrait` von **Symfony** sind veraltet (entfallen in 7.0); `BundleInterface` erweitert sie nicht mehr. Plugins nutzen die gleichnamige Schnittstelle von Shopware oder Konstruktor-Injektion.
- Deprecations: Kern, Konsole und Referenz-Testset lösen auf PHP 8.3 keine Symfony-Deprecations aus. Der `DebugClassLoader` meldet für Kernklassen keine fehlenden Rückgabetypen mehr.
- Symfony 7.4 (Phase D, Schritt D2c, seit 13.12.2026): nuevo5 nutzt Symfony **7.4 LTS** (Bugfixes bis 11/2028, Sicherheit bis 11/2029), auch in `recovery/common`. Alle 7.4-Pakete verlangen laut ihrer `composer.json` höchstens PHP 8.2; PHP 8.3 bleibt unterstützt. Grundlage: `UPGRADE-7.0.md` bis `UPGRADE-7.4.md`.
- Unverändert für Plugins in 7.4: `Shopware\Components\Plugin` (`Bundle::build()`, `boot()`, `registerCommands()` haben auch in 7.4 keine nativen Typen), Enlight-Events, Service-IDs.
- Weitere Brücken im Kern (7.4):
  - `Shopware\Components\Console\Application::add()` leitet an `addCommand()` weiter, ohne Deprecation. Symfony 7.4 erklärt `Application::add()` für veraltet und entfernt es in 8.0; Plugins rufen es in `registerCommands()` auf und müssen nichts ändern.
  - Constraints des Kerns mit Optionen (`CustomerEmail`, `FormEmail`, `CurrentPassword`, `UserName`, `UserEmail`, `Unique`, `Exists`) werten das Options-Array selbst aus (`Nuevo5\Components\Validator\LegacyConstraintOptionsTrait`). `new CustomerEmail(['shop' => $shop])` funktioniert weiter ohne Deprecation; Symfony 7.4 erklärt die Auswertung von Optionen in der Basisklasse `Constraint` für veraltet.
- Brüche für Plugins durch 7.4 (Vorher → Nachher):
  - `Container::set()` und `Container::reset()` geben nichts mehr zurück (nativ `void` in Symfony 7). Verkettungen trennen:
    ```php
    // vorher
    Shopware()->Container()->reset('plugins')->load('plugins');
    // nachher
    Shopware()->Container()->reset('plugins');
    Shopware()->Container()->load('plugins');
    ```
  - `Enlight_Controller_Request_RequestTestCase::setMethod()` gibt nichts mehr zurück (nativ `void` in `Request::setMethod()`); in Plugin-Tests `$this->Request()->setMethod('POST')->setPost([...])` in zwei Anweisungen trennen.
  - Konsolenbefehle: `execute()` braucht nativ `: int` (Fatal Error ohne). `protected static $defaultName`/`$defaultDescription` gibt es nicht mehr; Name über `#[AsCommand(name: '…')]`, `setName()` in `configure()` oder das Attribut `command` am Tag `console.command`.
    ```php
    // vorher
    protected function execute(InputInterface $input, OutputInterface $output) { …; return 0; }
    // nachher
    protected function execute(InputInterface $input, OutputInterface $output): int { …; return Command::SUCCESS; }
    ```
  - Eigene Constraints: `validatedBy(): string` und `getTargets(): string|array` sind nativ typisiert. Optionen als Array an Symfony-Constraints sind seit 7.3 veraltet (entfallen in 8.0): `new NotBlank(['message' => ''])` → `new NotBlank(message: '')`, `new Regex(['pattern' => $p, 'match' => false])` → `new Regex(pattern: $p, match: false)`. Eigene Constraints, die sich auf die Optionsauswertung der Basisklasse verlassen, lösen in 7.4 eine Deprecation aus; Abhilfe: eigener Konstruktor mit benannten Argumenten und `#[HasNamedArguments]` (`UPGRADE-7.3.md`, Validator) oder der nuevo5-Trait oben.
    ```php
    // nachher (eigener Constraint)
    #[HasNamedArguments]
    public function __construct(public ?Shop $shop = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }
    ```
  - `Enlight_Controller_Response_ResponseHttp::getBody()` liefert nach `clearBody()` eine leere Zeichenkette statt `null` (`Response::$content` ist in Symfony 7 als `string` typisiert); Prüfungen auf `=== null` durch `=== ''` ersetzen.
  - Daten-Transformer: `transform(mixed $value): mixed` und `reverseTransform(mixed $value): mixed` nativ.
  - `ArgumentValueResolverInterface`, `ContainerAwareInterface`/`ContainerAwareTrait` von Symfony, `Kernel::stripComments()`, `ValidatorBuilder::enableAnnotationMapping()`, `Email::VALIDATION_MODE_LOOSE` und `Request::getContentType()` (→ `getContentTypeFormat()`) sind entfernt (`UPGRADE-7.0.md`).
  - `$request->query->getInt('x')` (ebenso `cookies`, `request`, `getBoolean()`): ungültige Werte (z. B. `abc`) werfen seit 7.0 `BadRequestException` statt `0` zu liefern. Der Kern liest solche Werte mit `(int) $bag->get('x', 0)`; Plugins sollten dasselbe tun, wenn die Eingabe vom Browser kommt (Cookies, Query).
  - Dienst-XML: `<argument type="tagged" …>` ist seit 7.2 veraltet → `type="tagged_iterator"` (der Kern ist umgestellt).
- Verbleibende Deprecations (Vendor, nicht im eigenen Code behebbar ohne Formatwechsel): „XML configuration format is deprecated“ (`symfony/dependency-injection` 7.4) bei jedem Laden einer `services.xml`, auch der Plugins. Vor Symfony 8 müssen Kern und Plugins ihre Dienstdefinitionen auf PHP oder YAML umstellen; bis dahin funktioniert XML unverändert. Eigener Code: `Enlight_Controller_Response_ResponseHttp` überschreibt `Response::isRedirect()`, das Symfony als final markiert (`@final`, Meldung des `DebugClassLoader`).
- Rector (7.4): wie oben über `withComposerBased(symfony: true)` gegen eine Installation mit Symfony 7.4. Eigene nuevo5-Regeln nötig für: Verkettung nach `Container::set()`/`reset()` und `RequestTestCase::setMethod()`, `getInt()` auf Browser-Eingaben, `type="tagged"` in XML.
- Rector (für das Plugin-Migrationstool, nicht im Projekt installiert): wie bei Symfony 5.4 über `RectorConfig::configure()->withComposerBased(symfony: true)` gegen eine nuevo5-Installation mit Symfony 6.4; die Regeln richten sich nach den installierten Paketversionen. Eigene nuevo5-Regeln nötig für `Container::getValue()`, die Rückgabetypen an Shopware- und Enlight-Kernklassen und die E-Mail-Prüfung. Ob die Regeln auf echte Plugins fehlerfrei anwendbar sind, ist zu verifizieren.
- Fundstellen: `composer.json`, `composer.lock`, `recovery/common/composer.json`, `engine/Shopware/Components/DependencyInjection/Container.php`, `engine/Shopware/Components/DependencyInjection/services.xml`, `engine/Shopware/Components/DependencyInjection/LegacyPhpDumper.php`, `engine/Shopware/Components/DependencyInjection/Bridge/Validator.php`, `engine/Shopware/Bundle/ControllerBundle/ArgumentResolver/`, `engine/Shopware/Kernel.php`, Liste aller Änderungen in `CHANGELOG.md`.
- Konfiguration des Plugins als Dienst (Stand 22.12.2026): Ein Dienst mit `<factory service="shopware.plugin.cached_config_reader" method="getByPluginName"/>` ist ein Array. Als Argument anderer Dienste funktioniert er unverändert, auch öffentlich; aus dem Container liest ihn `getValue()` statt `get()`.

<a id="symfony-54-aenderungen-fuer-plugins"></a>

### Symfony 5.4: Änderungen für Plugins

- Was: Seit Phase D, Schritt D2a (in Arbeit seit 13.12.2026) nutzt nuevo5 Symfony **5.4 LTS** statt 4.4, auch in `recovery/common` (`symfony/console`, `symfony/finder`). 5.4 ist ein Zwischenschritt ohne eigenes Release; es folgen 6.4 (D2b) und 7.4 LTS. Grundlage: `UPGRADE-5.0.md` bis `UPGRADE-5.4.md` von Symfony und die Tests des Kerns.
- Unverändert für Plugins: Service-IDs, Enlight-Events, Hook-Proxys, `Shopware()`, `Shopware()->Container()->get('…')`, die Dienste `kernel`, `request_stack`, `events`, Controller-Tags `shopware.controller`, Parameter `kernel.name` und `kernel.root_dir` (Shopware stellt beide weiter selbst bereit), `Kernel::getName()` und `Kernel::getRootDir()`.
- Brücken im Kern (Plugins müssen nichts ändern):
  - `Container::set()` nimmt weiter beliebige Werte an, nicht nur Objekte (Symfony 5 erlaubt nur `?object`; der Kern setzt z. B. `sessionid` als Zeichenkette). In D2b (Symfony 6.4, `get(): ?object`) wird das neu bewertet.
  - Controller mit dem Tag `shopware.controller` bekommen automatisch auch den Tag `controller.service_arguments` (`Nuevo5\Components\DependencyInjection\Compiler\ControllerServiceArgumentsTagPass`). `RegisterControllerArgumentLocatorsPass` darf seit Symfony 5.3 nicht mehr mit eigenem Tag konfiguriert werden; ab 6.0 gilt nur noch `controller.service_arguments`.
- Brüche für Plugins, die Symfony direkt nutzen (Vorher → Nachher):
  - Form-Erweiterungen: `getExtendedType()` gibt es nicht mehr.
    ```php
    // vorher (Symfony 4.4)
    public function getExtendedType() { return FormType::class; }
    // nachher (ab 4.2 möglich, ab 5.0 Pflicht)
    public static function getExtendedTypes(): iterable { return [FormType::class]; }
    ```
  - Enlight-Event `kernel.terminate` (`KernelEvents::TERMINATE`, ausgelöst von `Shopware\Kernel::terminate()`): Der Parameter `postResponseEvent` enthält jetzt ein `Symfony\Component\HttpKernel\Event\TerminateEvent` statt `PostResponseEvent` (gleiche Methoden `getRequest()`, `getResponse()`, `getKernel()`). Name des Ereignisses und der Parameter bleiben. Typprüfungen auf `PostResponseEvent` anpassen. Ebenso entfallen `FilterResponseEvent` → `ResponseEvent`, `GetResponseEvent` → `RequestEvent`, `GetResponseForExceptionEvent` → `ExceptionEvent`, `FilterControllerEvent` → `ControllerEvent`.
  - `HttpKernelInterface::MASTER_REQUEST` → `MAIN_REQUEST`, `isMasterRequest()` → `isMainRequest()`, `RequestStack::getMasterRequest()` → `getMainRequest()` (alte Namen veraltet seit 5.3, entfallen in 6.0).
  - Validator-Annotationen:
    ```php
    // vorher                          // nachher
    @Assert\Email(strict=false)        @Assert\Email
    @Assert\DateTime()                 @Assert\Type("DateTimeInterface")   // für DateTime-Objekte; DateTime prüft seit 5.0 nur Zeichenketten
    new NotBlank(['message' => null])  new NotBlank(['message' => ''])     // message muss ein String sein
    ```
  - `Request::getSession()` wirft seit 5.0 `SessionNotFoundException`, wenn keine Session gesetzt ist (z. B. auf der Konsole oder in Tests). Vorher `hasSession()` prüfen.
    ```php
    // vorher
    $session = $request->getSession(); if ($session === null) { … }
    // nachher
    if (!$request->hasSession()) { … } $session = $request->getSession();
    ```
  - `$request->query->get('x')`, `->request->get()`, `->cookies->get()` (`InputBag`): Arrays sind seit 5.1 veraltet, ab 6.0 wirft der Aufruf `BadRequestException`. Für Arrays `->all('x')` (ab 5.1) bzw. `->all()['x'] ?? null`. `Enlight_Controller_Request_RequestHttp::getParam()` und `::get()` liefern Arrays weiter wie bisher.
  - Dienst-XML: `<deprecated>` braucht seit 5.1 die Attribute `package` und `version`; ohne sie meldet Symfony eine Deprecation, ab 6.0 bricht das Laden des Containers ab.
    ```xml
    <!-- vorher --> <deprecated>The "%service_id%" service is deprecated.</deprecated>
    <!-- nachher --> <deprecated package="mein/plugin" version="1.2.0">The "%service_id%" service is deprecated.</deprecated>
    ```
    `Definition::getDeprecationMessage($id)` → `getDeprecation($id)['message']`.
  - Sessions: `NamespacedAttributeBag` ist veraltet (entfällt in 6.0); der Kern nutzt `AttributeBag` mit demselben Speicherschlüssel (`Shopware`, `ShopwareBackend`). Schlüssel mit „/“ werden nicht mehr als verschachtelter Pfad gelesen: `$session->get('a/b')` liefert nicht mehr `$session->get('a')['b']`. Der Kern nutzt keine solchen Schlüssel.
  - Konsole: `execute()` muss eine Ganzzahl zurückgeben (sonst `TypeError`), z. B. `return Command::SUCCESS;` bzw. `return 0;`. Alle Kernbefehle tun das.
  - `Response::setContent()` nimmt nur noch `?string` (z. B. `json_encode()` mit `(string)` absichern, `true` → `'1'`).
  - `Container::set()` in eigenen Symfony-Containern bzw. in `ContainerBuilder`: nur Objekte oder `null`. Der Shopware-Container ist davon ausgenommen (Brücke, siehe oben).
  - Symfony-EventDispatcher: `dispatch($event, $eventName)` (Ereignisobjekt zuerst; die alte Reihenfolge entfällt in 5.0). Enlight-Events (`Enlight_Event_EventManager::notify()` usw.) sind nicht betroffen.
  - `symfony/process`: `new Process('befehl --option')` mit Zeichenkette gibt es nicht mehr; `new Process(['befehl', '--option'])` oder `Process::fromShellCommandline('…')`.
  - Wegfallende Pakete: `symfony/debug` (Ersatz `symfony/error-handler`, z. B. `Symfony\Component\ErrorHandler\Debug::enable()`), `symfony/intl` (nicht mehr enthalten; ext-intl ist Pflicht) und `symfony/http-client-contracts`. `symfony/mime` ist ausdrücklich enthalten. Wer diese Pakete selbst braucht, bringt sie im Plugin mit.
- Deprecations: Kern und Referenz-Testset lösen auf PHP 8.3 keine Symfony-Deprecations mehr aus (Funktionstests, Konsolenbefehle, Bestellprozess). Symfony meldet aber für Klassen, die Symfony-Klassen ableiten, „might add native return type … in the next major version“. Der Kern ergänzt diese Rückgabetypen bewusst erst in D2b gebündelt, weil Plugin-Unterklassen der Kernklassen (z. B. eigene Konsolenbefehle, `RequestHttp`, `AppCache`) sonst schon jetzt brechen würden. Für Plugin-Anbieter: eigene Unterklassen von Symfony-Klassen jetzt mit Rückgabetypen versehen, z. B. `protected function execute(InputInterface $input, OutputInterface $output): int`.
- Rector (für das Plugin-Migrationstool, nicht im Projekt installiert): In `rectorphp/rector-symfony` (Stand `main` vom 10.12.2026) stecken die versionsabhängigen Regeln im Satz `config/sets/symfony/composer-based.php`, aktiviert über `RectorConfig::configure()->withComposerBased(symfony: true)`; die früheren Sätze `SymfonySetList::SYMFONY_50` … `SYMFONY_54` gibt es dort nicht mehr. Rector wählt die Regeln nach den installierten Paketversionen (`InstalledPackageResolver` in `rectorphp/rector`), muss also gegen eine nuevo5-Installation mit Symfony 5.4 laufen. Laut Quelltext abgedeckt: `PostResponseEvent` → `TerminateEvent` und die übrigen Ereignisklassen (Regel für `symfony/http-kernel` ab 4.3), `getExtendedType` → `static getExtendedTypes(): iterable` (Form ab 4.2), `MASTER_REQUEST` → `MAIN_REQUEST` und `isMasterRequest` → `isMainRequest` (HttpKernel ab 5.3), `getDeprecationMessage` → `getDeprecation` (DI und Config ab 5.1), Rückgabe `int` in `execute()` (`ConsoleExecuteReturnIntRector`, Konsole ab 4.4), Reihenfolge von `dispatch()` (`MakeDispatchFirstArgumentEventRector`), Cookie-Vorgaben (`CookieConstructorDefaultsRector`). Nicht abgedeckt (eigene nuevo5-Regeln nötig): Validator-Optionen `strict`, `DateTime` für Objekte und `message => null`, `getSession()` ohne `hasSession()`, `InputBag::get()` mit Arrays, `package`/`version` an XML-`<deprecated>`, `NamespacedAttributeBag`. Ob die Regeln auf echte Plugins fehlerfrei anwendbar sind, ist zu verifizieren.
- Fundstellen: `composer.json`, `composer.lock`, `recovery/common/composer.json`, `engine/Shopware/Kernel.php`, `engine/Shopware/Components/DependencyInjection/Container.php`, `engine/Nuevo5/Components/DependencyInjection/Compiler/ControllerServiceArgumentsTagPass.php`, `engine/Shopware/Bundle/FormBundle/Extension/EventExtension.php`, `engine/Library/Enlight/Controller/Request/RequestHttp.php`, `engine/Shopware/Components/DependencyInjection/Bridge/Session.php`, Liste aller Änderungen in `CHANGELOG.md`.

<a id="plugin-bruch-storeclient"></a>

### Plugin-Bruch StoreClient

- Was: Der Konstruktor von `StoreClient` nimmt keinen `UniqueIdGeneratorInterface` mehr entgegen. Plugins, die `StoreClient` selbst konstruieren oder den Dienst überschreiben, müssen angepasst werden. Neu: Parameter `bool $enabled` (aus `store.enabled`).
- Hinweis: Ist `store.enabled = false`, wirft der Zugriff auf die Store-API `StoreDisabledException`; Plugins, die den Store ansprechen, müssen das abfangen.
- Fundstellen: `engine/Shopware/Bundle/PluginInstallerBundle/StoreClient.php`, `engine/Shopware/Bundle/PluginInstallerBundle/DependencyInjection/services.xml`.

### Footer-Logo im Theme

- Was: Der Footer gibt das Icon `icon--shopware` (Codepunkt `\e602`, Bildmarke der shopware AG) nicht mehr aus. Block `frontend_index_shopware_footer_logo`, `div.footer--logo`, die CSS-Klasse und die Schriftdateien bleiben erhalten; seit 2026-12-12 gibt die Klasse `icon--shopware` kein Zeichen mehr aus (siehe [Neutrale Grafiken](#neutrale-grafiken)). Themes, die ein Logo zeigen wollen, überschreiben den Block. Snippet-Schlüssel sind unverändert.
- Fundstellen: `themes/Frontend/Bare/frontend/index/footer.tpl`.

### Composer-Paketname

- Was: Paketname `hq-gmbh/nuevo5` statt `shopware/shopware`, mit `"replace": {"shopware/shopware": "5.7.20"}` für Projekte oder Plugins, die das Upstream-Paket verlangen. Beschreibung, Homepage und Support-Links zeigen auf dieses Projekt; `content-hash` in `composer.lock` ist neu berechnet.
- Grenzen: Ob Plugin-Installationen per Composer mit der `replace`-Angabe in allen Konstellationen auflösen, ist zu verifizieren.
- Fundstellen: `composer.json`, `composer.lock`.

<a id="praemien-rueckgabe-sgetpremiums"></a>

### Prämien: Rückgabe von sGetPremiums

- Was: `sMarketing::sGetPremiums()` (Smarty-Variable `$sPremiums` im Warenkorb) liefert nur noch Prämien, deren Artikeldaten geladen werden konnten. Prämien ohne ladbaren Artikel fehlen in der Liste; vorher enthielten sie `sArticle = false`. Die Liste ist fortlaufend nummeriert (`list`).
- Inaktive Prämienartikel: `sArticle` enthält dann nur die Grunddaten `articleID`, `articleDetailsID`, `ordernumber`, `articleName`, `additionaltext`, `image` (wie bei `sGetPromotionById()`) und `linkDetails` als leere Zeichenkette (keine Detailseite). Preise, Eigenschaften, Bewertungen und Hersteller fehlen. Aktive Artikel liefern wie bisher die volle Struktur von `sArticles::sGetPromotionById()`.
- Unverändert: Schlüssel der Prämie (`premium_ordernumber`, `startprice`, `subshopID`, `articleID`, `main_detail_id`, `available`, `sDifference`, `sArticle`, `sVariants`), Smarty-Blöcke und Variablennamen in `premiums.tpl`, Event `Shopware_Modules_Articles_GetPromotionById_Start` (unterdrückt es die Daten eines aktiven Artikels, erscheint die Prämie nicht). Neu in `premiums.tpl`: Bild-Link ohne `href`, wenn `linkDetails` leer ist; `aria-label` an Variantenauswahl und Pfeil-Knopf.
- Für Plugins: Wer `$sPremiums` oder `linkDetails` in eigenen Templates ausgibt, prüft auf leere Links. Wer `sArticle === false` ausgewertet hat, braucht das nicht mehr.
- Fundstellen: `engine/Shopware/Core/sMarketing.php`, `themes/Frontend/Bare/frontend/checkout/premiums.tpl`.

### Eigene Migrationen ab 3000

- Was: Eigene Migrationen dieses Projekts beginnen bei Nummer 3000, getrennt von der Upstream-Nummerierung (Upstream zuletzt 1726). Vorhanden: 3000 (Menü), 3001 (Hilfe-Links), 3002 (Belegvorlagen-Logo), 3003 (nuevo5 News), 3004 (Mailvorschau), 3005 (Storefront-Texte), 3006 (Shopname), 3007 (Backend-Texte), 3008 (Filter- und Sortiernamen), 3009 (Store abgeschaltet: Hinweis „nuevo5-Store folgt bald“, Menü, Lizenzformular, Update-Assistent), 3010 (Belegvorlage ohne externes Logo), 3011 (Links auf nuevo5.de), 3012 (Store-Texte), 3013 (sichtbare Texte ohne „Shopware“), 3014 (Google-Produktexporte), 3015 (Meldung bei Prämien), 3016 (Schreibweise in der Fußzeile), 3030 (E-Rechnung).
- Fundstellen: `_sql/migrations/3000-project-menu-links.php`, `_sql/migrations/3001-project-help-links.php`, `_sql/migrations/3002-document-logo-without-external-url.php`, `_sql/migrations/3003-nuevo5-news-widget.php` bis `_sql/migrations/3016-footer-snippet-typography.php`, `tests/Functional/_sql/migrations/Migrations_Migration3000Test.php` bis `…3016Test.php`.

<a id="smarty-4-aenderungen-fuer-themes-und-plugins"></a>

### Smarty 4: Änderungen für Themes und Plugins

- Was: Seit Phase D, D3 (in Arbeit seit 13.12.2026) nutzt nuevo5 Smarty 4.6.1 aus Composer (`smarty/smarty`, LGPL-3.0) statt der eingebetteten, gepatchten Kopie von Smarty 3.1.12 (`engine/Library/Smarty` entfällt). Die Anpassungen von Shopware sind keine Patches an Smarty mehr, sondern Unterklassen und Erweiterungen über die Schnittstellen von Smarty: Enlight (`engine/Library/Enlight/Template`, `engine/Library/Enlight/Components/Snippet/Resource.php`) und neue Klassen im Namespace `Nuevo5\Components\Template` (`engine/Nuevo5/Components/Template`).
- Bleibt für Themes und Plugins gleich (Kompatibilitätsschicht des Kerns, getestet in `tests/Unit/Components/Template/Smarty4CompatibilityTest.php`):
  - Snippets `{s}`, `{se}`, `{namespace}` in allen Vorlagen (Datei, `string:`, Erweiterungen); jetzt als Prefilter beim Kompilieren.
  - `$view->extendsTemplate()` und `$view->extendsBlock()` mit `append` und `prepend`; Vorlagen, die über `extendsTemplate()` angehängt werden, liefern wie bisher nur ihre Blöcke, ein `{extends}` darin wird ignoriert.
  - Blöcke der Vererbungskette ersetzen auch Blöcke in eingebundenen Vorlagen, die selbst eine andere Vorlage erweitern (z. B. `frontend/listing/header.tpl`, das `frontend/index/header.tpl` erweitert). Smarty 4 allein würde dafür eine eigene, unabhängige Vererbung beginnen.
  - Ressource `parent:` (gleiche Vorlage aus dem nächsten Template-Verzeichnis), Theme-Vererbung, Template-Verzeichnisse und Plugin-Verzeichnisse der Plugins.
  - Zeilenumbrüche wie in Smarty 3.1 nach `{* Kommentar *}`, nach `{include}`, nach dem schließenden Tag von Block-Plugins (`{/s}`, `{/snippet}`, eigene Block-Plugins) und am Anfang einer Vorlage (wichtig für Text-Mails und Produktexporte).
  - PHP-Funktionen der Sicherheitsliste (`engine/Shopware/Configs/smarty_functions.php`) bleiben als Modifier und in Ausdrücken nutzbar; der Kern registriert sie, damit Smarty 4 keine Deprecation meldet. Ein Modifier-Plugin gleichen Namens (auch aus einem später ergänzten Plugin-Verzeichnis) hat weiter Vorrang. Die Klasse `DateTime` ist registriert (`{$date->format(DateTime::ATOM)}`).
- Ändert sich für Themes und Plugins (Belege: `vendor/smarty/smarty/CHANGELOG.md`; für die Vererbung `INHERITANCE_RELEASE_NOTES.txt` im Smarty-Repository, Tag `v3.1.33`):
  - `{php}` und `{include_php}` gibt es nicht mehr (4.0.0); eingebettetes PHP wird als Text ausgegeben. Vorher `{php}echo date('Y');{/php}`, nachher `{$smarty.now|date_format:'Y'}` oder ein eigenes Plugin (`registerPlugin()`).
  - PHP-Funktionen, die nicht in der Sicherheitsliste stehen und nicht registriert sind, meldet Smarty als veraltet (4.3.0, `E_USER_DEPRECATED`, im Shop-Log). Das gilt auch für Aufrufe in Ausdrücken wie `{date('Y')}`, wenn es ein gleichnamiges Modifier-Plugin gibt (`date`, `count` ist ausgenommen). Vorher `{date('Y')}`, nachher `{$smarty.now|date_format:'Y'}` (die Vorlagen im Theme `Bare` sind so umgestellt). Ohne `%` im Format nutzt `date_format` das Format von `date()`; mit `%` ruft Smarty `strftime()` auf, das seit PHP 8.1 veraltet ist. Eigene Funktionen registriert das Plugin selbst, z. B. `$template->registerPlugin('modifier', 'meinFormat', [MeinFormat::class, 'format'])`.
  - Zugriff auf Klassen in Vorlagen (Konstanten, statische Methoden) ist ohne Registrierung veraltet (4.5.1). Vorher `{MeinPlugin\Helper::preis($x)}`, nachher im Plugin `$template->registerClass('PreisHelper', MeinPlugin\Helper::class)` und in der Vorlage `{PreisHelper::preis($x)}`.
  - Code außerhalb von `{block}` in einer erweiternden Vorlage wird ausgeführt, seine Ausgabe verworfen (seit 3.1.28). Eine Zuweisung wie `{$sMeinWert = 1}` vor dem ersten Block wirkt jetzt in der Elternvorlage; vorher wurde sie ignoriert.
  - Entfernte Smarty-Schnittstellen (4.0.0): `getVariable()` (Ersatz `getTemplateVars()`), `registerResource()` mit einem Array von Callbacks (Ersatz: Klasse auf Basis von `Smarty_Resource_Custom`), `muteExpectedErrors()`, Konstanten `SMARTY_RESOURCE_CHAR_SET` und `SMARTY_RESOURCE_DATE_FORMAT`, Smarty-BC-Schnittstellen. Die Konstante `DS` definiert nur noch nuevo5 (veraltet, Ersatz `DIRECTORY_SEPARATOR`).
  - Interne Strukturen von Smarty 3.1 gibt es nicht mehr, z. B. `$template->block_data`, `getSubTemplate()`, `$smarty->_tag_stack`, die Eigenschaften `$_file_perms` und `$_dir_perms` und `Smarty_Resource_Parent::$index`. Plugins, die davon abhängen, müssen auf die öffentlichen Schnittstellen umgestellt werden.
  - Kompilierte Vorlagen liegen unter anderen Dateinamen; nach dem Update den Template-Cache leeren (`bin/console sw:cache:clear`).
  - `$SCRIPT_NAME` wird nicht als globale Template-Variable gesetzt (wie bisher bei Enlight).
- Grenzen: Leerraum kann in seltenen Fällen anders ausfallen als mit Smarty 3.1 (z. B. ein `{block}` direkt vor `{/strip}`); Zeilenenden `\r\n` in Vorlagen gibt Smarty 4 als `\n` aus. Im Vergleich der Seiten des Demo-Shops, der Mails, Belege und Produktexporte vor und nach der Umstellung unterschied sich nur Leerraum; Mails und Exporte waren byteweise gleich.
- Werkzeug: Das Paket nennt in `CHANGELOG.md` kein Umstellungswerkzeug für Vorlagen. Die Regeln für das Plugin-Migrationstool von nuevo5 (siehe `docs/ROADMAP.md`) sind diese Liste; seit 14.12.2026 meldet die Regel-Engine davon `smarty-php-tag`, `smarty-class-access`, `smarty-removed-api`, `smarty-ds-constant` und `smarty5-block-parent-child` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Ausblick (Roadmap, entschieden am 13.12.2026): Nach dem ersten Release folgt Smarty 5 (D6). Weitere Brüche dann: Namespaces `\Smarty\…`, in Vorlagen nur registrierte PHP-Funktionen, `{block_parent}`/`{block_child}` entfallen (Ersatz `{$smarty.block.parent}`/`{$smarty.block.child}`), ebenso `{insert}` und `{make_nocache}`, geänderte Plugin-Schnittstelle. Wer jetzt schon `{$smarty.block.parent}` nutzt und PHP-Funktionen registriert, hat später weniger anzupassen. Smarty 4 erhält weiterhin Sicherheitsupdates.
- Fundstellen: `composer.json`, `engine/Library/Enlight/Template/Manager.php`, `engine/Library/Enlight/Template/Default.php`, `engine/Nuevo5/Components/Template/` (`Inheritance`, `CodeFrame`, `WriteFile`, `ExtendsChildResource`, `ExtendsBlockResource`), `engine/Library/Enlight/Template/Plugins/resource.parent.php`, `engine/Library/Enlight/Components/Snippet/Resource.php`, `engine/Shopware/Components/DependencyInjection/Bridge/Template.php`.

<a id="phpunit-12"></a>

### PHPUnit 12

- Was: Seit Phase D, Schritt D5e (14.12.2026) laufen die Tests mit PHPUnit 12.5.48 statt 9.6.39 (nur `require-dev`, nicht im Shop-Paket). PHPUnit 12 läuft ab PHP 8.3; PHPUnit 13 verlangt PHP 8.4 und ist deshalb nicht gewählt. Plugin-Bruch: gering (kein Laufzeitcode; betrifft nur Plugin-Testsuiten).
- Bleibt gleich: Aufruf `php tests/phpunit.php --config …`, die Basisklassen `Enlight_Components_Test_TestCase`, `Enlight_Components_Test_Controller_TestCase` und `Enlight_Components_Test_Plugin_TestCase` (neu in `Enlight_Components_Test_TestCase`: nach jedem Test werden die Fehlerbehandlungen des Plugins ErrorHandler entfernt, die ein Dispatch registriert; sonst meldet PHPUnit 12 den Test als „risky“), Prophecy über `phpspec/prophecy-phpunit` 2.5.
- Ändert sich für Plugin-Tests (Beleg: Quelltext von PHPUnit 12.5 unter `vendor/phpunit/phpunit/src/`, z. B. `Framework/TestCase.php` und `Framework/MockObject/`; die Änderungslisten zu 10.0 bis 12.0 liegen bei PHPUnit auf GitHub):
  - Annotationen werden nicht mehr ausgewertet. Vorher `/** @dataProvider provideDaten */`, nachher `#[DataProvider('provideDaten')]` mit `use PHPUnit\Framework\Attributes\DataProvider;`; ebenso `@depends` → `#[Depends]`, `@group` → `#[Group]`, `@covers` → `#[CoversClass]`/`#[CoversMethod]`, `@runInSeparateProcess` → `#[RunInSeparateProcess]` (nur an Methoden).
  - Datenprovider müssen `public static` sein und dürfen kein `$this` nutzen. Vorher `public function provideDaten(): array { return [[$this->createMock(A::class)]]; }`, nachher `public static function provideDaten(): array { return [[true]]; }` und den Mock im Test anlegen (Stubs: `self::createStub()`/`self::createConfiguredStub()`).
  - Entfallen: `getMockForAbstractClass()`, `getMockForTrait()`, `setMethods()`, `addMethods()`, `withConsecutive()`, `at()`, `returnValue()`/`returnCallback()` (aus `TestCase` bzw. dem Mock-Builder). Vorher `$this->getMockForAbstractClass(Basis::class)`, nachher `new class() extends Basis { … }` oder `$this->createMock(Schnittstelle::class)`; vorher `->setMethods(['a'])`, nachher `->onlyMethods(['a'])`.
  - Der Konstruktor von `TestCase` ist `final`; Vorbereitung gehört in `setUp()`.
  - Schlüssel eines Datensatzes werden als benannte Argumente übergeben. Vorher `yield 'Fall' => ['shopId' => 2, 'pfad']` (Schlüssel wurden ignoriert), nachher `yield 'Fall' => [2, 'pfad']` oder Schlüssel exakt wie die Parameter.
  - Fehlerbehandlungen, die ein Test hinterlässt (`set_error_handler()` ohne `restore_error_handler()`), machen den Test „risky“.
  - Mocks ohne `expects()` lösen einen PHPUnit-Hinweis aus („No expectations were configured“): dafür `createStub()` nehmen oder die Klasse mit `#[AllowMockObjectsWithoutExpectations]` kennzeichnen. `with()` auf einem Stub ist veraltet.
  - XML-Konfiguration: Schema 12.5, `<coverage><include>` → `<source><include>`, `verbose` entfällt.
- Werkzeug: Rector mit `withComposerBased(phpunit: true)` und `withAttributesSets(phpunit: true)` erledigt Annotationen und statische Provider weitgehend; Provider mit `$this` und abstrakte Mocks bleiben Handarbeit. Rector ist kein Teil des Projekts.
- Regelkandidaten für das Plugin-Migrationstool: Annotationen `@dataProvider`, `@depends`, `@covers`, `@group` in Klassen unter `Tests/` melden und als Attribut vorschlagen; nicht statische Datenprovider, `getMockForAbstractClass`, `setMethods`, `withConsecutive`, `->at(` melden.
  - Umgesetzt in der Regel-Engine (nur melden, 14.12.2026): `phpunit-annotations` (Annotationen in Dateien unter `tests/`), `phpunit-removed-mock-api` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.json` (`require-dev`), `tests/phpunit.xml.dist`, `tests/phpunit_unit.xml.dist`, `recovery/common/phpunit.xml.dist`, `tests/`, `recovery/tests/`.
<a id="google-auth-php-jwt-7"></a>

### google/auth und firebase/php-jwt 7

- Was: Seit Phase D, Schritt D5f (14.12.2026) nutzt der Medienspeicher Google Cloud Storage `google/auth` 1.56.0 statt 1.37.2 und `firebase/php-jwt` 7.3.0 statt 6.11.1 (behebt GHSA-2x45-7fc3-mxwq / CVE-2025-45769). Für Betreiber ändert sich nichts: Speichertyp `gcp` mit `projectId`, `keyFilePath` und `bucket` wie bisher. Plugin-Bruch: gering.
- Stand seit 18.12.2026: `google/cloud-storage` 1.51.0, `google/cloud-core` 1.75.1, `google/auth` 1.56.1, `firebase/php-jwt` 7.3.1 (neuester Stand der Hauptversion 1; Version 2 von `google/cloud-storage` bewusst nicht). Neu als Laufzeit-Abhängigkeiten: `google/gax` 1.52.2 und `google/protobuf` 5.37.0 (BSD-3-Clause), `grpc/grpc` 1.86.1, `google/common-protos` 4.15.0, `google/longrunning` 0.9.1, `google/grpc-gcp` 0.5.0 (Apache-2.0). Voraussetzung: `psr/http-message` 2.0. Der Medienspeicher nutzt weiter die REST-Schnittstelle; die PHP-Erweiterung `grpc` ist nicht nötig. Ob Medien auf einem echten GCS-Bucket weiter fehlerfrei hochgeladen und ausgeliefert werden, ist nicht geprüft (**zu verifizieren**, die CI hat keinen Zugang).
- Ändert sich für Plugins, die `Firebase\JWT` selbst nutzen (Beleg: `vendor/firebase/php-jwt/CHANGELOG.md`, Abschnitt 7.0.0, und `src/JWT.php`):
  - Zu kurze Schlüssel werden mit `DomainException('Provided key is too short')` abgelehnt: RSA unter 2048 Bit, HMAC kürzer als die Hash-Länge (HS256: 32 Byte, HS384: 48 Byte, HS512: 64 Byte), EC kürzer als die Kurve. Vorher: `JWT::encode($daten, 'geheim', 'HS256')`. Nachher: `JWT::encode($daten, $schluesselMitMindestens32Byte, 'HS256')`, z. B. `random_bytes(32)` einmalig erzeugt und gespeichert.
  - `iat` und `nbf` müssen Zahlen sein, sonst `UnexpectedValueException` (beim Erzeugen und beim Prüfen eines Tokens).
  - `ExpiredException` enthält den Zeitpunkt (`getTimestamp()`).
- Regelkandidaten für das Plugin-Migrationstool: Aufrufe von `JWT::encode(`/`new Key(` mit einem Zeichenkettenliteral als Schlüssel melden (Schlüssellänge prüfen); keine automatische Umschreibung.
  - Umgesetzt in der Regel-Engine (nur melden, 14.12.2026): `php-jwt-literal-key` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.lock`, `engine/Shopware/Bundle/MediaBundle/Adapters/GoogleStorageFactory.php`, `tests/Unit/Components/Filesystem/Adapter/GoogleAuthJwtTest.php`.

<a id="flysystem-3-aenderungen-fuer-plugins"></a>

### Flysystem 3: Änderungen für Plugins

- Was: Seit Phase D, Schritt D5d (14.12.2026) nutzt nuevo5 Flysystem 3.36.0 statt 1.1.10 (behebt GHSA-cxf4-7mrp-vvpr / CVE-2026-102601). Die Adapter kommen aus eigenen Paketen: `league/flysystem-local`, `league/flysystem-aws-s3-v3` 3.35.3, `league/flysystem-ftp` und `league/flysystem-google-cloud-storage` (statt `superbalist/flysystem-google-storage`). Plugin-Bruch: gering bis mittel. Wer Dateien über die Dateisysteme des Kerns oder des eigenen Plugins schreibt und liest, merkt außer Deprecations nichts; betroffen sind Plugins mit eigenen Speicher-Adaptern. Dieser Abschnitt ist zugleich die Regelliste für das Plugin-Migrationstool.
- Für Betreiber: Konfiguration in `config.php` (`cdn`, `filesystem`) bleibt gleich, ebenso die Speichertypen `local`, `s3`, `gcp` und `ftp`, Dateirechte und URLs der Medien. Der Speichertyp `ftp` braucht wie bisher die PHP-Erweiterung `ftp` (Systemanforderung). Amazon S3, Google Cloud Storage und FTP sind nach dem Update nicht gegen echte Server geprüft (zu verifizieren).
- Bleibt gleich:
  - Dienste `shopware.filesystem.public`, `shopware.filesystem.private`, `<plugin>.filesystem.public`, `<plugin>.filesystem.private` und das Dateisystem des Medienspeichers (`MediaServiceInterface::getFilesystem()`). Die Dateisysteme sind `Nuevo5\Components\Filesystem\CompatibleFilesystem`, eine Unterklasse von `League\Flysystem\Filesystem`; Typangaben mit `League\Flysystem\Filesystem`, `League\Flysystem\FilesystemOperator` oder (Alias, siehe unten) `League\Flysystem\FilesystemInterface` passen.
  - `MediaServiceInterface` (Medienspeicher) mit denselben Methoden und Rückgabewerten.
  - Methoden mit gleichem Namen in beiden Versionen: `has()`, `read()`, `readStream()`, `write()`, `writeStream()`, `delete()`, `copy()`, `setVisibility()`, `listContents()` (Rückgabe siehe unten). `has('')` (leerer Pfad, also die Wurzel) liefert an den Dateisystemen des Kerns wie in Flysystem 1 `false`; ein reines `League\Flysystem\Filesystem` meldet dort `true`.
- Brücke: Methoden von Flysystem 1 an den Dateisystemen des Kerns und an `PrefixFilesystem` (je Methode eine Deprecation mit der Kennung `…/STICHPUNKTE.md#flysystem-<methode>`). Vorher (läuft weiter, veraltet) → Nachher:

  | Kennung | Vorher (Flysystem 1) | Nachher (Flysystem 3) |
  |---|---|---|
  | <a id="flysystem-put"></a>`flysystem-put` | `$fs->put($pfad, $inhalt)` | `$fs->write($pfad, $inhalt)` (überschreibt) |
  | <a id="flysystem-putstream"></a>`flysystem-putstream` | `$fs->putStream($pfad, $stream)` | `$fs->writeStream($pfad, $stream)` |
  | <a id="flysystem-update"></a>`flysystem-update` | `$fs->update($pfad, $inhalt)` | `$fs->write($pfad, $inhalt)` |
  | <a id="flysystem-updatestream"></a>`flysystem-updatestream` | `$fs->updateStream($pfad, $stream)` | `$fs->writeStream($pfad, $stream)` |
  | <a id="flysystem-rename"></a>`flysystem-rename` | `$fs->rename($alt, $neu)` | `$fs->move($alt, $neu)` |
  | <a id="flysystem-getsize"></a>`flysystem-getsize` | `$fs->getSize($pfad)` | `$fs->fileSize($pfad)` |
  | <a id="flysystem-gettimestamp"></a>`flysystem-gettimestamp` | `$fs->getTimestamp($pfad)` | `$fs->lastModified($pfad)` |
  | <a id="flysystem-getmimetype"></a>`flysystem-getmimetype` | `$fs->getMimetype($pfad)` | `$fs->mimeType($pfad)` |
  | <a id="flysystem-getvisibility"></a>`flysystem-getvisibility` | `$fs->getVisibility($pfad)` | `$fs->visibility($pfad)` |
  | <a id="flysystem-getmetadata"></a>`flysystem-getmetadata` | `$fs->getMetadata($pfad)['size']` | `$fs->fileSize($pfad)`, `lastModified()`, `mimeType()` |
  | <a id="flysystem-createdir"></a>`flysystem-createdir` | `$fs->createDir($pfad)` | `$fs->createDirectory($pfad)` |
  | <a id="flysystem-deletedir"></a>`flysystem-deletedir` | `$fs->deleteDir($pfad)` | `$fs->deleteDirectory($pfad)` |
  | <a id="flysystem-readanddelete"></a>`flysystem-readanddelete` | `$fs->readAndDelete($pfad)` | `$inhalt = $fs->read($pfad); $fs->delete($pfad);` |

  Die Brückenmethoden geben `true` zurück; Fehler melden sie wie Flysystem 3 mit einer Ausnahme (alle implementieren `League\Flysystem\FilesystemException`) statt mit `false`.
- <a id="flysystem-listcontents-keys"></a><a id="flysystem-listcontents-count"></a>**Brücke: Ergebnis von `listContents()`** (Kennungen `flysystem-listcontents-keys` und `flysystem-listcontents-count`). Flysystem 3 liefert eine `League\Flysystem\DirectoryListing` mit Objekten (`FileAttributes`, `DirectoryAttributes`) statt eines Arrays von Arrays. An den Dateisystemen des Kerns funktionieren weiter: `foreach`, `$eintrag['path']`, `$eintrag['type']` (in Flysystem 3 selbst), die alten Schlüssel `basename`, `dirname`, `filename`, `extension`, `timestamp`, `size`, `mimetype` (veraltet) und `count($liste)` (veraltet). Vorher: `foreach ($fs->listContents('export') as $datei) { if ($datei['type'] === 'file') { $namen[] = $datei['basename']; } }` Nachher: `foreach ($fs->listContents('export') as $datei) { if ($datei->isFile()) { $namen[] = basename($datei->path()); } }`.
- Alte Klassennamen als Alias (ohne Deprecation, weil Typangaben und `catch` den Autoloader nicht auslösen; `Nuevo5\Components\Filesystem\LegacyFlysystemClasses`): `League\Flysystem\FilesystemInterface` → `League\Flysystem\FilesystemOperator`; `League\Flysystem\Exception`, `FileNotFoundException`, `FileExistsException`, `RootViolationException` → `League\Flysystem\FilesystemException` (das Interface aller Ausnahmen von Flysystem 3; `catch` fängt damit eher mehr als vorher). Nicht mehr möglich: `new FileNotFoundException(…)` (Interface).
- Ändert sich, nicht überbrückbar (Beleg: Quelltexte der Pakete unter `vendor/league/flysystem*` in den eingesetzten Versionen, verglichen mit 1.1.10):
  - Eigene Speicher-Adapter: vorher `class MeinAdapter extends League\Flysystem\Adapter\AbstractAdapter` bzw. `implements League\Flysystem\AdapterInterface`, nachher `implements League\Flysystem\FilesystemAdapter` (andere Methoden, z. B. `fileExists()`, `write(string $path, string $contents, Config $config): void`). Adapter-Fabriken (`Shopware\Bundle\MediaBundle\Adapters\AdapterFactoryInterface`, Tag `shopware_media.adapter`) und Abonnenten von `Shopware_Collect_MediaAdapter_<typ>` müssen einen `FilesystemAdapter` liefern; sonst meldet nuevo5 beim Erzeugen des Dateisystems eine Ausnahme mit dem Typ. Die Adapter von Flysystem 1 (`League\Flysystem\Adapter\Local`, `Ftp`, `AwsS3v3\AwsS3Adapter`, `Superbalist\Flysystem\GoogleStorage\GoogleStorageAdapter`) gibt es nicht mehr; Ersatz `League\Flysystem\Local\LocalFilesystemAdapter`, `League\Flysystem\Ftp\FtpAdapter`, `League\Flysystem\AwsS3V3\AwsS3V3Adapter`, `League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter`.
  - `listContents()`: Array-Funktionen (`array_filter()`, `array_map()`, `$liste[0]`, `empty($liste)`, `is_array($liste)`) gehen nicht mehr; `$liste->toArray()` liefert ein Array von Objekten. `listContents()` von Dateisystemen, die ein Plugin selbst mit `new League\Flysystem\Filesystem(…)` erzeugt, hat die alten Schlüssel nicht.
  - Verhalten: `write()` überschreibt vorhandene Dateien (vorher `FileExistsException`), `move()`/`rename()` überschreibt das Ziel, `delete()` einer fehlenden Datei meldet beim lokalen Speicher keinen Fehler mehr.
  - Entfernt: Flysystem-Plugins (`addPlugin()`, `League\Flysystem\Plugin\*`; Aufruf meldet `BadMethodCallException`), Handler (`get()`, `League\Flysystem\File`, `Directory`), `League\Flysystem\Util` (Ersatz für `Util::normalizePath()`: `(new League\Flysystem\WhitespacePathNormalizer())->normalizePath()`), `League\Flysystem\AdapterInterface::VISIBILITY_PUBLIC`/`VISIBILITY_PRIVATE` (Ersatz `League\Flysystem\Visibility::PUBLIC`/`PRIVATE`, gleiche Werte `'public'`/`'private'`), `League\Flysystem\Config` mit anderer Schnittstelle.
  - Unterklassen von `Shopware\Components\Filesystem\PrefixFilesystem` brauchen die Signaturen von `FilesystemOperator` (z. B. `write(string $location, string $contents, array $config = []): void`).
- Regelkandidaten für das Plugin-Migrationstool: Methodennamen gemäß Tabelle oben (`->put(` → `->write(`, `->getSize(` → `->fileSize(`, `->getTimestamp(` → `->lastModified(`, `->getMimetype(` → `->mimeType(`, `->rename(` → `->move(`, `->createDir(` → `->createDirectory(`, `->deleteDir(` → `->deleteDirectory(`) an Werten vom Typ `FilesystemInterface`/`FilesystemOperator`; `['basename']`, `['timestamp']`, `['size']` an Einträgen von `listContents()` → `basename($e->path())`, `$e->lastModified()`, `$e->fileSize()`; `['type'] === 'file'`/`'dir'` → `->isFile()`/`->isDir()`; `League\Flysystem\FilesystemInterface` → `League\Flysystem\FilesystemOperator`; `FileNotFoundException`/`FileExistsException` in `catch` → `FilesystemException` (oder `UnableToReadFile`, `UnableToWriteFile` …); `AdapterInterface::VISIBILITY_*` → `Visibility::*`; `Util::normalizePath(` → `WhitespacePathNormalizer`; Klassen mit `extends AbstractAdapter`/`implements AdapterInterface` als Bruch melden (Handarbeit).
  - Umgesetzt in der Regel-Engine (14.12.2026): je Methode der Tabelle eine Regel mit der ID der Brücke (`flysystem-put` … `flysystem-readanddelete`), dazu `flysystem-legacy-class-aliases`, `flysystem-visibility-constants` (seit M1b mit Umbau), `flysystem-adapter-classes`. Noch nicht erkannt: Schlüssel an Einträgen von `listContents()` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.json`, `engine/Nuevo5/Components/Filesystem/` (`CompatibleFilesystem`, `LegacyFilesystemMethods`, `LegacyDirectoryListing`, `LegacyFileAttributes`, `LegacyDirectoryAttributes`, `LegacyAttributeKeys`, `LegacyFlysystemClasses`), `engine/Shopware/Components/Filesystem/`, `engine/Shopware/Bundle/MediaBundle/` (`Adapters/`, `MediaService.php`, `MediaServiceFactory.php`), `engine/Shopware/Shopware.php`, `engine/Shopware/Components/DependencyInjection/services.xml`, `tests/Functional/Components/Filesystem/Flysystem3Test.php`, `tests/Unit/Components/Filesystem/`, `tests/Functional/Helper/CoreBridgeGuard.php`.

<a id="monolog-3-aenderungen-fuer-plugins"></a>

### Monolog 3: Änderungen für Plugins

- Was: Seit Phase D, Schritt D5c (14.12.2026) nutzt nuevo5 Monolog 3.13.0 statt 2.11.1 und `psr/log` 2.0.0 statt 1.1.4. In Monolog 3 ist ein Log-Eintrag ein Objekt `Monolog\LogRecord` statt eines Arrays, Stufen sind das Enum `Monolog\Level`. Plugin-Bruch: gering bis mittel. Wer nur Meldungen schreibt (`$logger->error(…)`), merkt nichts; betroffen sind eigene Handler, Formatter und Prozessoren. Dieser Abschnitt ist zugleich die Regelliste für das Plugin-Migrationstool.
- Bleibt gleich:
  - Dienste `corelogger`, `pluginlogger`, `eslogger`, `<plugin>.logger` (Klasse `Shopware\Components\Logger`, unterstützt `table()` und `trace()`), Logdateien `var/log/<kanal>_<umgebung>-<datum>.log` mit gleichem Zeilenformat, Log-Ansicht im Backend, Parameter `<plugin>.logger.level` und `<plugin>.logger.max_files`.
  - Stufen: `Monolog\Logger::DEBUG` bis `EMERGENCY` gibt es weiter als Ganzzahl (in Monolog 3 als veraltet markiert, ohne Meldung zur Laufzeit), ebenso Namen wie `'error'` und `Psr\Log\LogLevel::ERROR`. Neu möglich: `Monolog\Level::Error`.
  - Eigene Logger-Klassen für `psr/log` 1 (`log($level, $message, array $context = [])` ohne Typen) laden weiter, weil nuevo5 `psr/log` 2 einsetzt (Parametertypen `string|\Stringable $message`, noch keine Rückgabetypen).
- <a id="monolog-array-processor"></a>**Brücke: Prozessoren mit Array-Parameter** (Deprecation mit der Kennung `…/STICHPUNKTE.md#monolog-array-processor`). Vorher (läuft weiter, veraltet):
  `$logger->pushProcessor(function (array $record) { $record['extra']['plugin'] = 'MeinPlugin'; return $record; });`
  Nachher: `$logger->pushProcessor(function (Monolog\LogRecord $record): Monolog\LogRecord { $record->extra['plugin'] = 'MeinPlugin'; return $record; });`
  Gilt für `pushProcessor()` an den Loggern des Kerns (`Shopware\Components\Logger`); übernommen werden Änderungen an `message`, `context`, `extra` und `level`. Nicht überbrückt: Prozessoren ohne Typangabe (sie erhalten ein `LogRecord`; `$record['extra']['x'] = …` hat dann keine Wirkung und meldet „Indirect modification“, Ersatz `$record->extra['x'] = …`) und Prozessoren an Handlern (`$handler->pushProcessor()`).
- Ändert sich, nicht überbrückbar (Beleg: `vendor/monolog/monolog/CHANGELOG.md`, Abschnitte 3.0.0-RC1 und 3.0.0, und die Quelltexte des Pakets):
  - Eigene Handler: vorher `protected function write(array $record): void`, nachher `protected function write(Monolog\LogRecord $record): void`; ebenso `isHandling(LogRecord $record)`, `handle(LogRecord $record)`, `handleBatch(array $records)` mit `LogRecord[]`. Klassen mit alter Signatur enden beim Laden mit einem Fatal Error.
  - Eigene Formatter: vorher `public function format(array $record)`, nachher `public function format(Monolog\LogRecord $record)`. Lesender Zugriff `$record['message']`, `$record['level']` (Ganzzahl), `$record['level_name']`, `$record['context']`, `$record['extra']` funktioniert über `ArrayAccess` weiter; schreibend nur `extra` und `formatted`. Ganzes Array: `$record->toArray()`.
  - Eigene Prozessorklassen (`Monolog\Processor\ProcessorInterface`): vorher `public function __invoke(array $record)`, nachher `public function __invoke(Monolog\LogRecord $record): Monolog\LogRecord`.
  - Unterklassen von `Shopware\Components\Logger` oder `Monolog\Logger`, die `addRecord()` überschreiben: vorher `addRecord(int $level, string $message, array $context = [], ?Monolog\DateTimeImmutable $datetime = null)`, nachher `addRecord(int|Monolog\Level $level, string $message, array $context = [], ?Monolog\JsonSerializableDateTimeImmutable $datetime = null)`. `Monolog\DateTimeImmutable` heißt jetzt `JsonSerializableDateTimeImmutable` (alter Name als veralteter Alias in Monolog).
  - `Logger::toMonologLevel()` gibt ein `Level` zurück statt einer Ganzzahl (`->value` für die Zahl); `Logger::getLevelName()` ist veraltet (`Level::from($zahl)->getName()`), `Logger::getLevels()` entfällt (`Level::cases()`).
  - Eigene Klassen, die `Psr\Log\LoggerInterface` mit Typen von `psr/log` 3 implementieren (`: void`), sind mit `psr/log` 2 verträglich.
  - Entfernt: `SwiftMailerHandler` (Ersatz `SymfonyMailerHandler`); im Kern nicht genutzt. `ResettableInterface::reset()` verlangt `: void`; Eigenschaften der Monolog-Klassen haben Typen, Unterklassen, die dieselbe Eigenschaft deklarieren, brauchen denselben Typ.
- Regelkandidaten für das Plugin-Migrationstool: `function (array $record)` an `pushProcessor(` → `function (LogRecord $record): LogRecord` und `$record['extra'][…] =` → `$record->extra[…] =`; Unterklassen von `AbstractProcessingHandler`/`AbstractHandler`/`HandlerInterface` mit `array $record` → `LogRecord`; Formatter mit `format(array $record)` → `format(LogRecord $record)`; `ProcessorInterface::__invoke(array …)` → `LogRecord`; `Monolog\DateTimeImmutable` → `Monolog\JsonSerializableDateTimeImmutable`; Vergleiche mit dem Ergebnis von `toMonologLevel()` als Ganzzahl → `->value`; `getLevelName(` → `Level::…->getName()`.
  - Umgesetzt in der Regel-Engine (nur melden, 14.12.2026): `monolog-array-processor`, `monolog-record-signatures`, `monolog-datetime-class`, `monolog-level-api` (`getLevels()`), `monolog-level-return` (`toMonologLevel()`, `getLevelName()`). Noch nicht erkannt: Schreibzugriffe `$record['extra'][…]` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.json`, `engine/Shopware/Components/Logger.php`, `engine/Nuevo5/Components/Log/LegacyArrayProcessor.php`, `engine/Shopware/Components/Log/`, `engine/Shopware/Components/DependencyInjection/logger.xml`, `engine/Shopware/Components/DependencyInjection/Compiler/PluginLoggerCompilerPass.php`, `engine/Shopware/Plugins/Default/Core/ErrorHandler/Bootstrap.php`, `tests/Unit/Components/Log/Monolog3Test.php`, `tests/Functional/Helper/CoreBridgeGuard.php`.
<a id="psr-http-message-2-aenderungen-fuer-plugins"></a>

### psr/http-message 2: Änderungen für Plugins

- Was: nuevo5 verlangt `psr/http-message` ab Version 2.0 statt 1.1 (Roadmap, erstes Release, entschieden am 17.12.2026). Version 2.0 ergänzt an den Methoden der PSR-7-Interfaces Rückgabetypen (z. B. `getBody(): StreamInterface`). Plugin-Bruch: gering. Stand: `composer.json` verlangt `^2.0`, die `composer.lock` enthält 2.0 (seit 18.12.2026).
- Bleibt gleich: Code, der PSR-7-Objekte nur aufruft (Guzzle, `guzzlehttp/psr7`, Flysystem-Adapter, Google-Cloud-Storage-Client). Der Kern und die Admin-API implementieren keines der Interfaces `Psr\Http\Message\*` (geprüft mit Suche in `engine/`, `tests/` und `custom/`: keine Treffer); alle Pakete in `composer.lock`, die `psr/http-message` verlangen, erlauben 2.0 (`^1.0 || ^2.0` bzw. `^1.1 || ^2.0`).
- Ändert sich für Plugins, die PSR-7-Interfaces selbst implementieren (eigene Request-, Response-, Stream-, URI- oder UploadedFile-Klassen):
  - Alle Methoden der Interfaces `MessageInterface`, `RequestInterface`, `ServerRequestInterface`, `ResponseInterface`, `StreamInterface`, `UriInterface` und `UploadedFileInterface` mit Rückgabetyp in 2.0 brauchen denselben Typ in der Klasse. Vorher `public function getBody() { … }`, nachher `public function getBody(): StreamInterface { … }`. Ohne Typ endet das Laden der Klasse mit einem Fatal Error.
  - Ohne Rückgabetyp bleiben in 2.0 u. a. `getParsedBody()`, `getAttribute()`, `detach()` und `getMetadata()`.
  - Eine Brücke für beide Versionen gibt es nicht (pro Interface-Name nur eine Definition). Klassen mit den Rückgabetypen von 2.0 laufen aber auch unter 1.1; angepasste Plugins laufen daher mit beiden Versionen.
  - Die Liste der Methoden ist gegen `vendor/psr/http-message/src/` in Version 2.0 abgeglichen (18.12.2026).
- Regelkandidaten für das Plugin-Migrationstool: fehlende Rückgabetypen an Methoden von Klassen, die die PSR-7-Interfaces implementieren; Umbau (Typ ergänzen) wäre möglich, setzt aber die Klassen der Typen als `use`-Anweisung voraus.
  - Umgesetzt in der Regel-Engine (nur melden, 18.12.2026): `psr7-return-types` (Schritt D5). Noch kein automatischer Umbau.
- Grenze: nicht gegen eine Installation mit `psr/http-message` 2.0 geprüft, weil die Sperrdatei noch 1.1 enthält.
- Fundstellen: `composer.json`, `composer.lock`, `engine/Nuevo5/PluginMigration/Resources/rules.php`.
<a id="react-promise-3"></a>

### react/promise 3

- Was: Seit Phase D, Schritt D5b (14.12.2026) liefert nuevo5 `react/promise` 3.3.0 statt 2.11.0 aus. Das Paket kommt nur über `ezimuel/ringphp`, den HTTP-Unterbau des Elasticsearch-Clients 7.17.3; der Kern nutzt es nicht direkt. Plugin-Bruch: gering (nur Plugins, die `react/promise` selbst verwenden, ohne es mitzubringen).
- Bleibt gleich: Elasticsearch-Anbindung (`elasticsearch/elasticsearch` 7.17.3, Dienst `shopware_elastic_search.client`, `EsClientBuilder`, Futures mit `['client' => ['future' => 'lazy']]`), `handcraftedinthealps/elasticsearch-dsl` 7.5.0.
- Ändert sich für Plugins, die `React\Promise` nutzen (Beleg: `vendor/react/promise/CHANGELOG.md`, Abschnitt 3.0.0):
  - Entfallen: `ExtendedPromiseInterface`, `CancellablePromiseInterface`, `PromisorInterface`, `LazyPromise`, Fortschritt (`notify()`, `progress()`, drittes Argument von `then()`), `done()`. Vorher `$promise->done($ok, $fehler)`, nachher `$promise->then($ok, $fehler)`.
  - `otherwise()` und `always()` sind veraltet: vorher `$promise->otherwise($f)->always($g)`, nachher `$promise->catch($f)->finally($g)`.
  - `FulfilledPromise` und `RejectedPromise` sind intern (`React\Promise\Internal\…`): vorher `new FulfilledPromise($wert)`, nachher `React\Promise\resolve($wert)`; `reject()` verlangt ein `Throwable`.
  - Nicht behandelte Ablehnungen werden beim Aufräumen als Fehler gemeldet (`set_rejection_handler()`).
- Regelkandidaten für das Plugin-Migrationstool: `->done(` → `->then(`; `->otherwise(` → `->catch(`; `->always(` → `->finally(`; `new FulfilledPromise(`/`new RejectedPromise(` → `resolve(`/`reject(`; Verweise auf `ExtendedPromiseInterface`, `CancellablePromiseInterface`, `PromisorInterface`, `LazyPromise`, `->progress(`, `->notify(` melden.
  - Umgesetzt in der Regel-Engine (nur melden, 14.12.2026): `react-promise-removed` (Klassen). Noch nicht erkannt: `->done(`, `->otherwise(`, `->always(`, `->progress(`, `->notify(` (ohne Typangabe zu allgemein) ([Plugin-Migrationstool](#plugin-migrationstool)).
- Grenze: gegen einen echten Elasticsearch-Server nicht geprüft; geprüft mit einem Fake-Handler (`tests/Unit/Bundle/ESIndexingBundle/RingPhpPromiseTest.php`) und lokal mit einem Fake-Server und dem cURL-Handler von ringphp.
- Fundstellen: `composer.lock`, `vendor/ezimuel/ringphp`, `engine/Shopware/Bundle/ESIndexingBundle/ClientFactory.php`, `tests/Unit/Bundle/ESIndexingBundle/RingPhpPromiseTest.php`.
<a id="less-php-5-aenderungen-fuer-themes-und-plugins"></a>

### less.php 5: Änderungen für Themes und Plugins

- Was: Seit Phase D, Schritt D5a (14.12.2026) kompiliert nuevo5 die LESS-Dateien der Themes mit `wikimedia/less.php` 5.5.2 statt 4.4.1 (Apache-2.0). less.php 5 folgt Less.js 3.13 statt 2.5.3. Plugin-Bruch: gering (nur Plugins, die `Less_Parser` direkt nutzen).
- Bleibt gleich:
  - Rechenregeln: Divisionen außerhalb von Klammern werden weiter ausgerechnet. less.php 5 hat dafür die Option `math` mit der Vorgabe `parens-division` (`@breite / 2` bliebe als Text stehen); der Theme-Compiler setzt `'math' => 'always'`. Ein Plugin kann den Wert über das Ereignis `Theme_Compiler_Configure` ändern, z. B. auf `parens-division` wie in Less.js 4.
  - Theme-Variablen, `Theme_Compiler_Collect_Plugin_Less`, LESS-Definitionen mit Importverzeichnis, die Funktion `swhash()`, Source Maps und Komprimierung.
  - CSS der Themes Bare und Responsive mit Vorgabewerten: gleich bis auf die Rundung einzelner Nachkommastellen (sechs Werte, z. B. `27.333333333333332px` → `27.33333333px`).
- Ändert sich (Beleg: `vendor/wikimedia/less.php/CHANGES.md`, Abschnitte 5.0.0 bis 5.5.2):
  - Wer `Less_Parser` direkt nutzt (Dienst `oyejorge_compiler_lib`, Alias `Less_Parser`): `SetImportDirs()` verlangt `Verzeichnis => URL`. Vorher (lief, wurde aber ignoriert) `$parser->SetImportDirs(['/pfad/zu/less/'])`, nachher `$parser->SetImportDirs(['/pfad/zu/less/' => ''])`; eine Liste endet mit einem `TypeError`. Über den Kerndienst `less_compiler` (`setImportDirectories()`) bleibt die Liste möglich.
  - Entfernt: Option `import_callback` (Ersatz: eine Funktion als Wert in `SetImportDirs()`, die `[Pfad, URL]` zurückgibt), `Less_Parser::AllParsedFiles()`, öffentliche Methoden `SetInput()`, `CacheFile()`, `UnsetInput()`, `save()`; Backtick-Ausdrücke in Zeichenketten (JavaScript-Auswertung) werden nicht mehr ausgewertet.
  - `Less_Version::less_version` meldet `3.13.3`. Neu verfügbar: CSS-Grid-Syntax, `if()`/`boolean()`, Farben `#RRGGBBAA`, Eigenschaftszugriffe (`$prop`) und weitere Funktionen von Less.js 3.
  - `Less_Parser::SetCacheDir()` ist veraltet (Option `cache_dir`); der Kern nutzt den Cache von less.php nicht.
- Regelkandidaten für das Plugin-Migrationstool: `SetImportDirs([...])` mit Liste → `Verzeichnis => ''`; Aufrufe von `AllParsedFiles()`, `SetInput()`, `CacheFile()`, `UnsetInput()`, `save()` und Option `import_callback` melden; Division außerhalb von Klammern in eigenen LESS-Dateien melden, falls ein Plugin `math` auf `parens-division` stellt.
  - Umgesetzt in der Regel-Engine (nur melden, 14.12.2026): `lessphp-removed-api` (`SetImportDirs()` mit Liste, `AllParsedFiles()`, `SetInput()`, `CacheFile()`, `UnsetInput()`). Noch nicht erkannt: `save()`, Option `import_callback`, Division in LESS-Dateien ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.json`, `engine/Shopware/Components/Theme/Compiler.php` (`getCompilerConfiguration()`), `engine/Shopware/Components/Theme/LessCompiler/Oyejorge.php`, `tests/Functional/Components/Theme/LessPhpTest.php`.
<a id="zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins"></a>

### Zend Framework 1 aus zf1-future: Änderungen für Plugins

- Was: Seit Phase D, Schritt D4a (14.12.2026) kommt Zend Framework 1 aus dem Composer-Paket `shardj/zf1-future` 1.28.0 (BSD-3-Clause, gepflegte Fortführung von ZF1, unterstützt PHP 7.4 bis 8.5) statt aus der eingebetteten, von Shopware und nuevo5 gepatchten Kopie von ZF 1.12.3 in `engine/Library/Zend`. Die Klassennamen `Zend_*` bleiben gleich. Die schrittweise Ablösung von Zend Framework 1 ist ein späterer Schritt (D4, Rest offen; Zend_Db in D6). Grundlage dieser Liste: Abgleich jeder Datei der alten Kopie mit ZF 1.12.3, ZF 1.12.20 und zf1-future 1.28.0, die Git-Historie von Shopware und `CHANGELOG.md` von nuevo5. Dieser Abschnitt ist zugleich die Regelliste für das Plugin-Migrationstool (gemeinsame Regel-Engine).
- Bleibt gleich (Anpassungen von Shopware als Überschreibung oder in Enlight, getestet in `tests/Unit/Library/Zf1FutureTest.php` und `tests/Functional/Library/ZendDBTest.php`):
  - `Shopware()->Db()` und alle Unterklassen in Enlight (`Enlight_Components_Db_Adapter_Pdo_Mysql`, `Enlight_Components_Table`, `Enlight_Components_Mail`, `Enlight_Components_Auth`, Cache, ACL).
  - Ausgabe von Preisen, Zahlen und Datumsangaben (`Zend_Currency`, `Zend_Locale_Format`, `Zend_Date`, Smarty-Modifier `currency`, `number`, `date`): Die Gebietsschema-Daten (CLDR 25 aus ZF 1.12.20 mit Anpassungen von Shopware) bleiben in `engine/Library/Zend/Locale/Data`. Die neueren CLDR-48-Daten des Pakets würden z. B. „14.12.2025, 11:30:45“ statt „14.12.2025 11:30:45“ ausgeben, in `de_AT` ein Leerzeichen statt des Punkts als Tausendertrenner setzen und für `nb_NO`/`nn_NO` keine Währung finden; deshalb liest `Zend_Locale_Data` (unveränderte Kopie aus 1.28.0) die bisherigen Daten.
  - `new Zend_Auth_Storage_Session($session)` mit einer `Enlight_Components_Session_Namespace` und `Zend_Auth_Adapter_Http` mit Request und Response von Enlight (`setRequest()`, `setResponse()`; REST-API) bleiben, als Überschreibungen in `engine/Library/Zend/Auth`.
  - Cache-Backends `apcu`, `redis` und `file` (Konfiguration `cache.backend`), Ergänzungen von Shopware in `engine/Library/Zend/Cache/Backend`.
  - Message-Id mit dem Hostnamen aus `mailer_hostname`: `new Enlight_Components_Mail($charset, $hostname)` wie bisher (vorher in `Zend_Mail` gepatcht, jetzt in `Enlight_Components_Mail`).
  - Tabellen und Views ohne Primärschlüssel nutzen in `Enlight_Components_Table` die Spalte `id` (vorher in `Zend_Db_Table_Abstract` gepatcht, jetzt in `Enlight_Components_Table`).
  - SMTP mit TLS: gleiche TLS-Versionen (1.0 bis 1.3 je nach Server), Zertifikatsprüfung wie bisher eingeschaltet; neu abschaltbar über die Optionen `verify_peer`/`verify_peer_name` des Transports.
- Neu verfügbar: alle Komponenten von zf1-future, auch die, die Shopware aus der Kopie entfernt hatte (z. B. `Zend_Session`, `Zend_Controller_*`, `Zend_Validate_*`). Der Kern nutzt sie nicht. Plugins, die eigene Kopien solcher Zend-Klassen mitbringen, laden ab jetzt je nach Ladereihenfolge die Fassung des Kerns oder ihre eigene; eigene Kopien sollten entfernt werden.
- Ändert sich für Plugins (Belege: `vendor/shardj/zf1-future/README.md` und die Release-Hinweise des Pakets, Abgleich der Quelltexte):
  - <a id="zend-db-select-order-expression"></a>**Brücke: `Zend_Db_Select::order()` und `group()` mit Funktionsaufrufen als Zeichenkette** (seit 14.12.2026, Entscheidung der Projektleitung). zf1-future 1.27.2 übernimmt Zeichenketten, die wie ein Funktionsaufruf aussehen, nicht mehr als SQL-Ausdruck, sondern löst eine `Zend_Db_Select_Exception` aus (Schutz vor SQL-Injection über Sortierparameter). nuevo5 nimmt solche Aufrufe für Plugins weiter an wie ZF 1.12 und Shopware 5.7.20 (z. B. `RAND()`, `FIELD(id, 3, 1, 2)`, `COALESCE(a.x, b.y) DESC`), auch als `$order` von `Zend_Db_Table::fetchAll()`/`fetchRow()`, und meldet jede Nutzung als Doctrine-Deprecation mit der Kennung `…/STICHPUNKTE.md#zend-db-select-order-expression`. Vorher (weiter möglich, veraltet) `$select->order('RAND()')`, nachher `$select->order(new Zend_Db_Expr('RAND()'))`; mit `Zend_Db_Expr` gibt es keine Meldung. Spaltennamen mit `ASC`/`DESC` sind wie bisher keine Ausdrücke. Sicherheitsabwägung: Die Brücke lässt nicht mehr zu als die alte Kopie (gleiches Erkennungsmuster: ein einzelner Funktionsaufruf mit ausgeglichenen Klammern; alles andere wird als ein Spaltenname maskiert). Seit 21.12.2026 nimmt sie nur noch Aufrufe bekannter SQL-Funktionen an (Konstante `Zend_Db_Select::BRIDGE_FUNCTIONS`: `ABS`, `AVG`, `CAST`, `CEIL`, `CEILING`, `CHAR_LENGTH`, `COALESCE`, `CONCAT`, `CONCAT_WS`, `CONVERT`, `COUNT`, `DATE`, `DATE_FORMAT`, `DAY`, `DAYOFMONTH`, `DAYOFWEEK`, `FIELD`, `FIND_IN_SET`, `FLOOR`, `GREATEST`, `HOUR`, `IF`, `IFNULL`, `ISNULL`, `LCASE`, `LEAST`, `LEFT`, `LENGTH`, `LOWER`, `LTRIM`, `MAX`, `MIN`, `MONTH`, `NULLIF`, `RAND`, `RIGHT`, `ROUND`, `RTRIM`, `SIGN`, `SUBSTR`, `SUBSTRING`, `SUM`, `TRIM`, `UCASE`, `UNIX_TIMESTAMP`, `UPPER`, `WEEK`, `YEAR`, `YEARWEEK`); jede Funktion im Aufruf, auch verschachtelt, muss in der Liste stehen. Ein Plugin, das weitere Funktionen braucht, stellt auf `Zend_Db_Expr` um oder gibt sie einmalig mit `Zend_Db_Select::allowBridgeFunctions(['SOUNDEX'])` frei (nur feste Namen, nie aus der Anfrage; `SLEEP` und die übrigen gesperrten Wörter lassen sich nicht freigeben). Zusätzlich lehnt sie mit `Zend_Db_Select_Exception` ab, was nur einem Angriff dient: `;`, Kommentare (`--`, `#`, `/*`, `*/`), `@` (Servervariablen), `\`, Nullbyte und die Wörter `SELECT`, `UNION`, `INTO`, `OUTFILE`, `DUMPFILE`, `SLEEP`, `BENCHMARK`, `LOAD_FILE`, `GET_LOCK`; ein Semikolon oder `#` in einem Text innerhalb des Aufrufs gilt dabei ebenfalls als gefährlich. Grenze: Wer Eingaben aus der Anfrage ungeprüft an `order()`/`group()` übergibt, bleibt auch mit der Brücke angreifbar (z. B. Rückschlüsse auf Spalten der abgefragten Tabelle über `IF(…)`); solche Plugins müssen auf eine Liste erlaubter Spalten oder `Zend_Db_Expr` umstellen. `Zend_Db_Select::setStringExpressionsAllowed(true)` schaltet alle Prüfungen ab (Verhalten von zf1-future, nicht empfohlen). Der Kern selbst nutzt die Brücke nicht (in den Funktionstests geprüft, `CoreBridgeGuard`). Umsetzung als Überschreibung `engine/Library/Zend/Db/Select.php` (Kopie aus 1.28.0, nur `_stringExpression()` erweitert).
  - **Plugin-Bruch für Unterklassen von `Zend_Db_Table_Rowset_Abstract` und `Zend_Db_Table_Row_Abstract`:** Die Methoden haben native Rückgabetypen (`rewind(): void`, `next(): void`, `key(): int`, `valid(): bool`, `count(): int`, `seek($position): void`, `offsetExists($offset): bool`, `offsetSet($offset, $value): void`, `offsetUnset($offset): void`; Row: `offsetExists(): bool`, `offsetSet(): void`, `getIterator(): \Traversable`). Unterklassen, die diese Methoden ohne passenden Rückgabetyp überschreiben, enden mit einem Fatal Error. Vorher `public function count() { … }`, nachher `public function count(): int { … }`. `rewind()` und `seek()` geben nicht mehr `$this` zurück: vorher `$rowset->rewind()->current()`, nachher `$rowset->rewind(); $rowset->current();`.
  - Meldungen von `Zend_Db_Statement_Exception` enthalten am Ende die Abfrage („…, query was: SELECT …“, mit Platzhaltern, ohne gebundene Werte). Code, der Meldungen vergleicht, sollte `getCode()` oder `getPrevious()` nutzen. Die Abfrage steht damit auch im Log.
  - Code von `Zend_Db_Adapter_Exception` und `Zend_Db_Statement_Exception`: Der SQLSTATE wird als Ganzzahl übernommen (`'42S02'` → `42`); vorher war der Code bei nicht numerischem SQLSTATE `0`. Den vollständigen SQLSTATE liefert `$e->getPrevious()->getCode()` (`PDOException`).
  - `Zend_Db_Adapter_Abstract::quoteInto()`: Werte, die selbst ein `?` enthalten, werden jetzt richtig eingesetzt (vorher konnte ein `?` im Wert durch den nächsten Wert ersetzt werden).
  - `Zend_Http_Response::fromString()`/`extractHeaders()` sind strenger (HTTP-Response-Splitting, aus ZF 1.12.20): Kopfzeilen müssen mit `\r\n` getrennt sein, ungültige Kopfzeilen lösen eine Ausnahme aus. `Zend_Http_Client` mit echten Servern ist nicht betroffen.
  - `Zend_Mail`: Der Transport `Zend_Mail_Transport_Sendmail` trennt Kopfzeilen mit `\r\n` statt `PHP_EOL`; Absender- und Empfängernamen mit Punkt werden in Anführungszeichen gesetzt (`"Dr. Muster" <…>`, wie RFC 5322 es verlangt); die Message-Id von `Zend_Mail` selbst (ohne Enlight) nutzt keinen Hostnamen aus der Konfiguration, ein zweites Argument an `new Zend_Mail()` wird ignoriert: `Enlight_Components_Mail` oder den Dienst `mail` verwenden.
  - `Zend_Locale_Format::getNumber()` akzeptiert jetzt Zahlen mit Leerzeichen als Tausendertrenner („1 234,56“). Zeitformate in `en`, `en_US`, `el`, `ar` und `zh` geben AM/PM aus (vorher fehlte es, die Uhrzeit endete mit einem Leerzeichen). Bei Währungen mit dem Symbol links (z. B. `fr`, `pl`) steht der Tausendertrenner jetzt auch dort richtig.
  - Entfernt: Cache-Backends `Zend_Cache_Backend_Xcache` und `Zend_Cache_Backend_ZendPlatform` (für PHP 8 gibt es die Erweiterungen nicht mehr; `cache.backend` = `xcache` führt zu einer Ausnahme) und `Zend_Http_UserAgent_Features_Adapter_TeraWurfl`.
  - `Zend_Cache_Backend_File` legt Unterverzeichnisse nach einem Hash der Cache-ID an (Standard von ZF1); Shopware hatte dafür Teile der ID verwendet. Wer Cache-Dateien direkt über ihren Pfad anspricht, muss die Schnittstelle von `Zend_Cache` nutzen. Nach dem Update den Cache leeren (`bin/console sw:cache:clear`).
- Regelkandidaten für die gemeinsame Regel-Engine (Umstiegs-Check, Plugin-Migrationstool): `->order('…(…)')`/`->group('…(…)')` und `fetchAll(…, '…(…)')`/`fetchRow(…, '…(…)')` mit Funktionsaufruf in einer Zeichenkette → `new Zend_Db_Expr(…)` (läuft über die Brücke noch, meldet aber eine Deprecation); Sortier- oder Gruppierwerte aus der Anfrage → Liste erlaubter Spalten; Unterklassen von `Zend_Db_Table_Rowset_Abstract`/`Zend_Db_Table_Row_Abstract` ohne native Rückgabetypen → Typen ergänzen; Verkettung `->rewind()->`/`->seek(…)->` → getrennte Aufrufe; Vergleich von Meldungen oder Codes einer `Zend_Db_*_Exception` → `getPrevious()->getCode()`; `new Zend_Mail($charset, $host)` → `Enlight_Components_Mail`; Cache-Backend `xcache`/`ZendPlatform` → `apcu`, `redis` oder `file`; mitgelieferte Kopien von `Zend_*`-Klassen im Plugin → entfernen.
  - Umgesetzt in der Regel-Engine (14.12.2026): `zend-db-select-order-expression` (seit M1b mit Umbau zu `new Zend_Db_Expr(…)`), `zend-rowset-return-types`, `zend-rowset-chaining`, `zend-mail-hostname`, `zend-removed-classes`, `zend-bundled-copy`. Noch nicht erkannt: Sortier- oder Gruppierwerte aus der Anfrage, Vergleiche von Meldungen einer `Zend_Db_*_Exception` ([Plugin-Migrationstool](#plugin-migrationstool)).
- Fundstellen: `composer.json` (`shardj/zf1-future`, `include-path`, `exclude-from-classmap` für die überschriebenen Dateien des Pakets), `engine/Library/Zend/` (`Auth/Adapter/Http.php`, `Auth/Storage/Session.php`, `Db/Select.php`, `Locale/Data.php`, `Locale/Data/*.xml`, `Cache/Backend/Apcu.php`, `Cache/Backend/Redis.php`, `Mail/Protocol/ProtocolTrait.php`), `engine/Library/Enlight/Components/Mail.php`, `engine/Library/Enlight/Components/Table.php`, `tests/Unit/Library/Zf1FutureTest.php`, `tests/Functional/Library/ZendDBTest.php`, `tests/Functional/Helper/CoreBridgeGuard.php`. Nach einem Update von zf1-future meldet `Zf1FutureTest`, wenn sich eine überschriebene Datei des Pakets geändert hat; die Änderung ist dann in die Überschreibung zu übernehmen.

<a id="doctrine-dbal-3-orm-2-20"></a>

### Doctrine DBAL 3 / ORM 2.20: Änderungen für Plugins

- Was: Seit Phase D, D1a (in Arbeit seit 13.12.2026) liefert nuevo5 `doctrine/dbal` 3.10 statt 2.13 und `doctrine/orm` 2.20 statt 2.15 (dazu `beberlei/doctrineextensions` 1.5). Zwischenschritt zu ORM 3 und DBAL 4 (D1b). Einstufung: Bruch für Plugins, die die unten genannten entfernten Methoden aufrufen; Kern-Schnittstellen bleiben.
- Unverändert: `Shopware()->Db()` (Zend-Adapter, teilt sich weiter die PDO-Verbindung mit DBAL), `Shopware()->Models()`, Dienst-IDs `dbal_connection` und `Doctrine\DBAL\Connection`, `Shopware()->Container()->get('db')`, Repository-Methoden, Ereignisse. Der Dienst `dbal_connection` ist jetzt eine Instanz von `Nuevo5\Components\Dbal\Connection` (Unterklasse von `Doctrine\DBAL\Connection`).
- Entfernt in DBAL 3 (Aufruf führt zu einem Fehler):
  - `Connection::fetchAll()`, `fetchAssoc()`, `fetchArray()`, `fetchColumn()` → `fetchAllAssociative()`, `fetchAssociative()`, `fetchNumeric()`, `fetchOne()`.
  - Ergebnis von `executeQuery()`/`QueryBuilder` ist `Doctrine\DBAL\Result`: `fetch()`, `fetchAll()`, `fetchColumn()` und PDO-Abrufmodi (`PDO::FETCH_*`, `FetchMode`) gibt es nicht mehr. Ersatz: `PDO::FETCH_ASSOC` → `fetchAssociative()`/`fetchAllAssociative()`, `PDO::FETCH_COLUMN` → `fetchOne()`/`fetchFirstColumn()`, `PDO::FETCH_NUM` → `fetchNumeric()`/`fetchAllNumeric()`, `PDO::FETCH_KEY_PAIR` → `fetchAllKeyValue()`, `PDO::FETCH_GROUP|PDO::FETCH_UNIQUE` → `fetchAllAssociativeIndexed()`. Für `PDO::FETCH_GROUP` (ohne `UNIQUE`) gibt es in DBAL keinen Ersatz; der Kern nutzt dafür `Nuevo5\Components\Dbal\GroupedResult::fetchAllAssociativeGrouped()` bzw. `::fetchAllColumnGrouped()` (für `PDO::FETCH_GROUP|PDO::FETCH_COLUMN`), Plugins dürfen sie mitbenutzen.
  - Typ-Konstanten an `Doctrine\DBAL\Types\Type` (`Type::TARRAY`, `Type::DATE`, `Type::DATETIME`, …) → `Doctrine\DBAL\Types\Types` (`Types::ARRAY`, `Types::DATE_MUTABLE`, `Types::DATETIME_MUTABLE`, …).
  - Spaltentyp `json_array` → `json`. Übergangsweise registriert nuevo5 `json_array` selbst (`Nuevo5\Components\Dbal\Types\JsonArrayType`, wie bisher leeres Array bei leerer Spalte, als veraltet markiert; bleibt auch unter DBAL 4 registriert).
  - `Doctrine\DBAL\DBALException` → `Doctrine\DBAL\Exception`.
  - `Doctrine\DBAL\Driver\Statement`, `Driver\ResultStatement`, `ForwardCompatibility\*` → `Doctrine\DBAL\Statement` bzw. `Doctrine\DBAL\Result`.
  - `Doctrine\DBAL\Connection` erfüllt nicht mehr `Doctrine\DBAL\Driver\Connection`. Typangaben auf `Driver\Connection` für den Dienst `dbal_connection` schlagen fehl → `Doctrine\DBAL\Connection` verwenden.
  - Eine eigene PDO-Verbindung kann DBAL nicht mehr per Parameter `pdo` übernehmen. Der Kern löst das mit einem eigenen Treiber (`Nuevo5\Components\Dbal\SharedPdoMySqlDriver`). Wer die native Verbindung braucht: `$connection->getNativeConnection()` statt `getWrappedConnection()`.
  - Hilfsklasse `Doctrine\DBAL\Tools\Console\Helper\ConnectionHelper` entfernt (Konsole nutzt die Befehle der ORM-Konsole direkt).
- Übergangslösung im Kern: DBAL 3 akzeptiert keine Parameternamen mit führendem Doppelpunkt mehr (`[':id' => 1]` → Fehler „Named parameter "id" does not have a bound value“). `Nuevo5\Components\Dbal\Connection` entfernt den Doppelpunkt bei `executeQuery()`, `executeCacheQuery()` und `executeStatement()` (damit auch bei allen `fetch*()`-Methoden und dem DBAL-QueryBuilder) und meldet das als Doctrine-Deprecation (`nuevo5/nuevo5`). Plugins sollten die Namen ohne Doppelpunkt schreiben (`['id' => 1]`, `->setParameter('id', 1)`); die Übergangslösung bleibt auch unter DBAL 4 (D1b). Nicht abgedeckt: `Statement::bindValue()` nach `prepare()`.
  - Kern ohne Doppelpunkt (seit 14.12.2026, D1b-Rest): Der Kern selbst übergibt keine Parameternamen mit führendem Doppelpunkt mehr; die Übergangslösung bleibt nur für Plugins. Umgestellt sind die Such-Bedingungen in `engine/Shopware/Bundle/SearchBundleDBAL/ConditionHandler/` (u. a. Preis, Hersteller, Kundengruppe, Bestellnummer, Artikel-ID, Abmessungen, Erscheinungs- und Anlagedatum, Abverkauf, Eigenschaften, Kategorie und `DynamicConditionParserTrait` für Freitextfelder-Bedingungen der Artikel- und Kundensuche), `SearchBundleDBAL/VariantHelper.php`, `StoreFrontBundle/Gateway/DBAL/VariantCheapestPriceGateway.php`, die Kundensuche (`CustomerSearchBundleDBAL/ConditionHandler/IsInCustomerGroupConditionHandler.php`, `IsNotInCustomerGroupConditionHandler.php`) und `PluginInstallerBundle/Service/PluginLocalService.php`. Wirkung zeigten sie über die Abfragen der Artikel- und Kundensuche und der Filter (Facetten).
  - Nicht betroffen (geprüft): Doctrine ORM (DQL, `Shopware\Components\Model\QueryBuilder`) entfernt den Doppelpunkt selbst (`Doctrine\ORM\Query\Parameter::normalizeName()`, ohne Deprecation) und übergibt der Verbindung nur Positionsparameter; `Shopware()->Db()` (Zend_Db) und direkte PDO-Aufrufe (`PDOStatement::execute()`/`bindValue()`, z. B. in Migrationen unter `_sql/migrations`, im Installer und Updater unter `recovery/`) akzeptieren beide Schreibweisen und laufen nicht über die Übergangslösung.
  - Absicherung: In den Funktionstests (`tests/Functional/bootstrap.php`) meldet `Shopware\Tests\Functional\Helper\CoreBridgeGuard` jede Nutzung der Übergangslösung (seit 14.12.2026 ebenso der Brücke für Offset und Limit, Abschnitt „Doctrine ORM 3 / DBAL 4: Änderungen für Plugins“) als Fehler mit Datei und Zeile des aufrufenden Codes (`LogicException`, außerdem Exit-Code 1 am Ende des Laufs, falls ein Fehler abgefangen wurde). Ausgenommen sind nur die Tests der Übergangslösung selbst (`tests/Functional/Components/Dbal/Dbal4BridgeTest.php`, `CoreBridgeGuard::allow()`).
  - Plugins sollten ebenfalls umstellen; die Übergangslösung meldet jede Nutzung als Doctrine-Deprecation mit der Kennung `…/STICHPUNKTE.md#dbal-parameter-colon`. Typisches Muster in Bedingungen mit erzeugten Namen (MIT-0: frei kopierbarer eigener Beispielcode):

    ```php
    // vorher: Name mit Doppelpunkt, als Platzhalter und als Parametername verwendet
    $key = ':minPrice' . $suffix;
    $query->andWhere('price >= ' . $key);
    $query->setParameter($key, $minPrice);

    // nachher: Name ohne Doppelpunkt, der Doppelpunkt steht nur im SQL
    $key = 'minPrice' . $suffix;
    $query->andWhere('price >= :' . $key);
    $query->setParameter($key, $minPrice);
    ```
- Veraltet in DBAL 3, entfernt in DBAL 4 (funktioniert noch, bitte umstellen):
  - `QueryBuilder::execute()` → `executeQuery()` (SELECT) bzw. `executeStatement()` (INSERT/UPDATE/DELETE, liefert die Anzahl Zeilen).
  - `Connection::executeUpdate()`, `exec()` → `executeStatement()`; `query()` → `executeQuery()`.
  - Parameter an `Statement::execute()`/`executeQuery()`/`executeStatement()` und `bindParam()` → Parameter direkt an `Connection::executeQuery()`/`executeStatement()` bzw. `bindValue()`.
  - `Connection::PARAM_INT_ARRAY`, `PARAM_STR_ARRAY` → `Doctrine\DBAL\ArrayParameterType::INTEGER`, `::STRING`; `PDO::PARAM_INT`, `PDO::PARAM_STR` → `Doctrine\DBAL\ParameterType::INTEGER`, `::STRING`.
  - `ExpressionBuilder::andX()`, `orX()` → `and()`, `or()`; `QueryBuilder::resetQueryPart('where'|'groupBy'|'orderBy'|…)` → `resetWhere()`, `resetGroupBy()`, `resetOrderBy()`, …; `getQueryPart()` und `QueryBuilder::getConnection()` ohne Ersatz in DBAL (seit D1b als Brücke erhalten; für die Select-Ausdrücke gibt es `getSelectExpressions()`).
  - `Connection::getSchemaManager()` → `createSchemaManager()`; `listTableDetails()` → `introspectTable()`; `createSchema()` → `introspectSchema()`; `Comparator::compare()`/`SchemaDiff::toSql()` → `$schemaManager->createComparator()->compareSchemas()` und `$platform->getAlterSchemaSQL($diff)`; `ForeignKeyConstraint::getColumns()` → `getLocalColumns()`; `Type::getName()` → `Type::getTypeRegistry()->lookupName($type)`.
  - Spaltentypen `array` und `object` (in DBAL 4 entfernt; nuevo5 registriert beide seit D1b selbst, Abschnitt „Doctrine ORM 3 / DBAL 4: Änderungen für Plugins“).
- ORM 2.20 (funktioniert noch, entfällt mit ORM 3):
  - `Doctrine\ORM\ORMException` → `Doctrine\ORM\Exception\ORMException` (Kern umgestellt; `catch (Doctrine\ORM\ORMException)` fängt weiterhin auch die neuen Ausnahmen).
  - `LifecycleEventArgs::getEntity()`, `getEntityManager()` → `getObject()`, `getObjectManager()`.
  - `EntityManager::getPartialReference()` → `getReference()`; `EntityManager::merge()` ohne Ersatz (Objekt neu laden).
  - Caches: `Configuration::setMetadataCacheImpl()`, `setQueryCacheImpl()`, `setResultCacheImpl()` und die `get…Impl()`-Gegenstücke → PSR-6 (`setMetadataCache()`, …). Der Kern übergibt seine Doctrine-Caches jetzt per `Doctrine\Common\Cache\Psr6\CacheAdapter`. Der Dienst `models_metadata_cache` liefert weiter den Doctrine-Cache (`Configuration::getDoctrineCache()`).
  - Cache-Namensraum (seit 14.12.2026, siehe [Zwischenspeicher nach Updates](#zwischenspeicher-nach-updates)): `Shopware\Components\Model\Configuration` nimmt als optionales fünftes Argument den Fingerabdruck des Codes (`%nuevo5.cache_fingerprint%`) und nennt den Namensraum über `getCacheNamespace()`; ohne Argument zählen die Versionen von `doctrine/orm`, `doctrine/dbal` und `doctrine/persistence`. `Bridge\Cache::factory()` nimmt den Fingerabdruck ebenfalls als optionales Argument. Plugins, die eigene Daten in APCu oder Redis ablegen, sollten den Parameter `nuevo5.cache_fingerprint` (oder eine eigene Versionsangabe) in ihre Schlüssel aufnehmen, damit nach einem Update keine Daten im alten Format gelesen werden.
  - Annotationen (`@ORM\…`): unter ORM 3 nur noch Attribute oder XML; seit D1b sind die Kern-Modelle umgestellt, Plugin-Modelle mit Annotationen liest eine Brücke (Abschnitt „Doctrine ORM 3 / DBAL 4: Änderungen für Plugins“).
  - Reihenfolge beim `flush()` (seit ORM 2.16): Doctrine sortiert Einfügungen und Löschungen pro Objekt statt pro Klasse. Wer in einem `flush()` Objekte löscht, die nur über Fremdschlüssel der Datenbank voneinander abhängen (ohne ORM-Zuordnung), muss in getrennten `flush()`-Aufrufen löschen. Automatisch vergebene IDs können in anderer Reihenfolge entstehen.
  - Gegenseitige Verweise zwischen Objekten (z. B. Artikel ↔ Hauptvariante, Kunde ↔ Standardadresse) meldet ORM 2.16+ beim Löschen als Kreis (`CycleDetectedException`), wenn keine Seite nachgeben kann. Der Kern kennzeichnet dafür `Article::$mainDetail`, `Customer::$defaultBillingAddress` und `Customer::$defaultShippingAddress` mit `onDelete="SET NULL"` (nur Hinweis für die Reihenfolge, die Spalten haben keinen Fremdschlüssel; Datenbankschema unverändert). Eigene Modelle mit gegenseitigen Verweisen brauchen auf einer Seite dasselbe.
- Beispiele (MIT-0: frei kopierbarer eigener Beispielcode):

  ```php
  // vorher (DBAL 2)
  $rows = $connection->fetchAll('SELECT id, name FROM s_articles WHERE id IN (:ids)', [':ids' => $ids], [':ids' => Connection::PARAM_INT_ARRAY]);
  $name = $connection->fetchColumn('SELECT name FROM s_articles WHERE id = ?', [$id]);
  $pairs = $builder->execute()->fetchAll(\PDO::FETCH_KEY_PAIR);
  $builder->update('s_articles')->set('active', '0')->where('id = :id')->setParameter(':id', $id)->execute();

  // nachher (DBAL 3, auch DBAL 4)
  $rows = $connection->fetchAllAssociative('SELECT id, name FROM s_articles WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
  $name = $connection->fetchOne('SELECT name FROM s_articles WHERE id = ?', [$id]);
  $pairs = $builder->executeQuery()->fetchAllKeyValue();
  $builder->update('s_articles')->set('active', '0')->where('id = :id')->setParameter('id', $id)->executeStatement();
  ```

  ```php
  // vorher: vorbereitete Anweisung mit Parametern an execute()
  $statement = $connection->prepare('INSERT INTO s_plugin_example (name) VALUES (:name)');
  foreach ($names as $name) {
      $statement->execute([':name' => $name]);
  }

  // nachher
  foreach ($names as $name) {
      $connection->executeStatement('INSERT INTO s_plugin_example (name) VALUES (:name)', ['name' => $name]);
  }
  ```

  ```php
  // vorher: PDO::FETCH_GROUP
  $grouped = $builder->execute()->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_ASSOC);

  // nachher
  $grouped = \Nuevo5\Components\Dbal\GroupedResult::fetchAllAssociativeGrouped($builder->executeQuery());
  ```

- Rector (automatische Umstellung, nicht Teil von nuevo5; Stand des Pakets `rector/rector-doctrine`, Regelsatz `Rector\Doctrine\Set\DoctrineSetList::COMPOSER_BASED`, geprüft im Quelltext auf GitHub am 13.12.2026, nicht ausgeführt). Die Regeln greifen je nach der Doctrine-Version, die im untersuchten Projekt installiert ist (Bedingung je Regel, z. B. `doctrine/dbal >=3.6`); ein Plugin muss also gegen die Abhängigkeiten von nuevo5 (DBAL 3.10, ORM 2.20) geprüft werden.
  - Enthalten: `ReplaceFetchAllMethodCallRector` (`fetchAll`/`fetchColumn` mit PDO-Modus), `StatementExecuteToExecuteQueryOrExecuteStatementRector`, `QueryBuilderExecuteToExecuteQueryOrExecuteStatementRector`, `MigrateQueryBuilderResetQueryPartRector`, `PdoParamTypeToParameterTypeRector`, `ExecuteQueryParamsToBindValueRector`, Umbenennungen `fetchAssoc`/`fetchArray`/`fetchColumn`/`fetchAll`/`executeUpdate`/`exec`/`query`/`andX`/`orX`, `getSchemaManager` → `createSchemaManager` (ab DBAL 3.1), `Comparator::compare` → `compareSchemas` (ab 3.2), `listTableDetails` → `introspectTable` (ab 3.5), `Connection::PARAM_*_ARRAY` → `ArrayParameterType` (ab 3.6), `Type::*` → `Types::*`, `DBALException` → `Exception`, `LifecycleEventArgs::getEntity` → `getObject`.
  - Erst ab ORM 3 aktiv (mit nuevo5 D1a also noch nicht): `Doctrine\ORM\ORMException` → `Doctrine\ORM\Exception\ORMException`, Entfernen des Arguments von `flush()`.
  - Derselbe Regelsatz wandelt ab ORM 2.9 `@ORM\…`-Annotationen in PHP-Attribute um (`AnnotationToAttributeRector`). Bis D1a las nuevo5 nur Annotationen; seit D1b liest es Attribute und Annotationen (Abschnitt „Doctrine ORM 3 / DBAL 4: Änderungen für Plugins“).
  - Im Regelsatz nicht gefunden: Parameternamen mit Doppelpunkt, `PDO::FETCH_GROUP`, `json_array`, Typangaben auf `Driver\Connection`, `getPartialReference()`. Rector erkennt Aufrufe nur, wenn der Typ bekannt ist; bei `$this->get(...)` oder `Shopware()->Container()->get(...)` ohne Typangabe greift er nicht.
- Fundstellen: `composer.json`, `composer.lock`, `engine/Nuevo5/Components/Dbal/`, `engine/Shopware/Components/DependencyInjection/Bridge/Db.php`, `engine/Library/Enlight/Components/Db/Adapter/Pdo/Mysql.php`, `engine/Shopware/Components/Model/Configuration.php`, `engine/Shopware/Components/Model/DBAL/Result.php`, `engine/Library/Doctrine/ORM/Persisters/Entity/BasicEntityPersister.php` (auf ORM 2.20.14 nachgezogen, Shopware-Anpassung erhalten), `vendor/doctrine/dbal/UPGRADE.md`, `vendor/doctrine/orm/UPGRADE.md`.

<a id="doctrine-orm-3-dbal-4-aenderungen-fuer-plugins"></a>

### Doctrine ORM 3 / DBAL 4: Änderungen für Plugins

- Was: Seit Phase D, D1b (13.12.2026) liefert nuevo5 `doctrine/orm` 3.8 statt 2.20 (Teil 1, D1b-1) und `doctrine/dbal` 4.6 statt 3.10 (Teil 2, D1b-2; Angaben ab „DBAL 4 (Teil 2, D1b-2)“ weiter unten). Mit ORM 3 angehoben: `doctrine/persistence` 4, `doctrine/collections` 2, `doctrine/event-manager` 2, `doctrine/lexer` 3, `doctrine/annotations` 2 (nur noch für die Annotation-Brücke, auf Packagist als aufgegeben markiert). `doctrine/common` ist nicht mehr installiert. Einstufung: Bruch für Plugins, die die unten genannten entfernten APIs nutzen; Plugin-Modelle mit Docblock-Annotationen und die Kern-Schnittstellen bleiben nutzbar. Quelle der Doctrine-Angaben: `vendor/doctrine/orm/UPGRADE.md` (Abschnitte „Upgrade to 3.0“ und folgende) und der Quelltext von `doctrine/orm` 3.8.0.
- Unverändert: `Shopware()->Models()` und der Dienst `models` (`Shopware\Components\Model\ModelManager`, weiter Unterklasse von `Doctrine\ORM\EntityManager`; die Klasse ist in ORM 3 nur per Docblock `@final`, nicht nativ final), Repository-Methoden, Enlight-Ereignisse der Modelle (`<Modellklasse>::prePersist`, `::postUpdate` usw.), Attribut-Modelle (`Shopware\Models\Attribute\*`, werden jetzt mit PHP-Attributen erzeugt), Dienst `modelannotations` (jetzt `Nuevo5\Components\Model\ModelMappingDriver`), Aliase `Doctrine\ORM\Mapping\Driver\AnnotationDriver` und `models.annotations_reader` im Container.
- Brücken im Kern (funktionieren weiter und melden eine Doctrine-Deprecation mit Paket `nuevo5/nuevo5`; bitte umstellen):
  - Plugin-Modelle mit Docblock-Annotationen (`@ORM\Entity`, `@ORM\Column`, …): ORM 3 liest nur noch PHP-Attribute und XML. `Nuevo5\Components\Model\ModelMappingDriver` entscheidet je Klasse: Trägt die Klassendeklaration ein Mapping-Attribut (`#[ORM\Entity]`, `#[ORM\MappedSuperclass]`, …), liest der Attribut-Treiber von Doctrine; sonst liest die Annotation-Brücke (`engine/Library/Doctrine/Nuevo5`, MIT) die Docblocks und erzeugt dieselben Metadaten. `@ORM\JoinColumns({…})` und die Optionen `indexes`/`uniqueConstraints` von `@ORM\Table` werden umgesetzt; `@ORM\JoinTable` auf der inversen Seite (`mappedBy`) einer ManyToMany-Zuordnung wird wie in ORM 2 ignoriert (ORM 3 würde es ablehnen). Unbekannte Annotationen außerhalb von `Doctrine\ORM\Mapping` werden übersprungen. Eine Klasse wird entweder über Attribute oder über Annotationen gelesen, nicht gemischt; Elternklassen (`MappedSuperclass`) dürfen die andere Schreibweise nutzen.
  - `ModelManager::flush($entity)` bzw. `flush([$a, $b])`: ORM 3 kennt nur noch `flush()` ohne Argument und speichert alle Änderungen (UPGRADE.md: „Removed ability to partially flush/commit entity manager and unit of work“). Der `ModelManager` nimmt das Argument weiter an und speichert alles. Achtung: Wer in einem Lifecycle-Ereignis (`postPersist`, `preUpdate`, …) `flush()` aufruft, speichert jetzt auch die übrigen Änderungen des laufenden Vorgangs; dort nicht `flush()` aufrufen (der Kern schreibt den Lagerbestand bei neuen Bestellpositionen deshalb direkt, `StockService::addProductDetail()`).
  - `ModelManager::clear($entityName)`: ORM 3 wirft bei einem Argument (UPGRADE.md: „Removed ability to partially clear entity manager and unit of work“). Der `ModelManager` löst weiter nur die Objekte dieser Klasse.
  - Klassennamen, die ORM 3 bzw. `doctrine/common` nicht mehr liefern, gibt es als Alias: `Doctrine\ORM\Event\LifecycleEventArgs` → `Doctrine\Persistence\Event\LifecycleEventArgs` (ORM 3 übergibt `PostLoadEventArgs`, `PrePersistEventArgs` usw., alle Unterklassen davon), `Doctrine\ORM\Mapping\ClassMetadataInfo` → `Doctrine\ORM\Mapping\ClassMetadata`, `Doctrine\ORM\Proxy\Proxy` → `Doctrine\Persistence\Proxy`, `Doctrine\ORM\ORMException` → `Doctrine\ORM\Exception\ORMException` (seit ORM 3 ein Interface; `catch` funktioniert), `Doctrine\Common\Util\ClassUtils` → `Nuevo5\Components\Model\ClassUtils` (`getClass()`, `getRealClass()`, `getParentClass()`, `newReflectionClass()`, `newReflectionObject()`).
  - Konsole: `Doctrine\ORM\Tools\Console\Helper\EntityManagerHelper` ist entfernt; der Kern registriert `Nuevo5\Components\Console\EntityManagerHelper` unter dem Namen `em` (Methode `getEntityManager()`).
  - `Shopware\Components\Model\QueryBuilder::setParameters()` nimmt weiter ein Array (war schon seit 5.4 veraltet); der QueryBuilder von Doctrine nimmt nur noch eine `ArrayCollection` (UPGRADE.md: „Enforce ArrayCollection Type on `\Doctrine\ORM\QueryBuilder::setParameters()`“).
  - `Shopware\Components\Model\QueryBuilder::setFirstResult()`/`setMaxResults()` mit Zeichenkette (seit 14.12.2026): ORM 3 verlangt `int|null` (Quelltext `QueryBuilder.php` von `doctrine/orm` 3.8.0), ORM 2 nahm jeden Wert. Request-Werte wie `$request->getParam('start')` sind Zeichenketten; in Dateien mit `declare(strict_types=1)` wirft PHP dann einen `TypeError` (im Kern war das bis 14.12.2026 z. B. die Kundenliste im Backend, Fehler 500). Der QueryBuilder des Kerns nimmt numerische Zeichenketten (auch mit Leerzeichen, `'20.0'`, `'1e2'`) und Gleitkommazahlen ohne Nachkommastellen weiter an, wandelt sie in `int` um und meldet das mit der Kennung `…/STICHPUNKTE.md#orm-querybuilder-result-limit`. Andere Werte (`'abc'`, `''`, `'2.5'`, `true`, Arrays) werfen weiter einen `TypeError`. Ohne `strict_types` hat PHP numerische Zeichenketten schon bisher selbst umgewandelt; diese Aufrufe melden jetzt ebenfalls die Deprecation.
  - Nicht überbrückt: `Doctrine\ORM\Query::setFirstResult(int)` und `setMaxResults(?int)` (z. B. nach `getQuery()` oder `createQuery()`): Das Objekt erzeugt Doctrine selbst, die Klasse ist per Docblock `@final`. In Dateien mit `strict_types` führen Zeichenketten zu einem `TypeError`, in allen Dateien `null` bei `setFirstResult()`. → Werte vor dem Aufruf umwandeln.
  - Umstellung für Offset und Limit (MIT-0: frei kopierbarer eigener Beispielcode):

    ```php
    // vorher (ORM 2 / DBAL 3; mit nuevo5 am QueryBuilder weiter lauffähig, aber veraltet)
    $builder->setFirstResult($this->Request()->getParam('start'))
        ->setMaxResults($this->Request()->getParam('limit'));

    // nachher
    $builder->setFirstResult((int) $this->Request()->getParam('start', 0))
        ->setMaxResults((int) $this->Request()->getParam('limit', 25));

    // nachher, wenn ein fehlendes Limit „alle“ bedeuten soll (null und '' → kein Limit)
    $builder->setMaxResults(\Nuevo5\Components\ResultLimit::toNullableInt($this->Request()->getParam('limit')));
    ```

    `Nuevo5\Components\ResultLimit` nutzt der Kern selbst; Plugins dürfen die Klasse mitbenutzen. Der Kern übergibt seit 14.12.2026 an allen Stellen selbst Ganzzahlen (250 Aufrufe in 72 Dateien) und nutzt die Brücke nicht; abgesichert durch `CoreBridgeGuard` und `tests/Functional/Controllers/Backend/ListActionsWithStringPagingTest.php` (71 Listenaktionen des Backends mit `start`/`limit` als Zeichenketten wie in den Ext-JS-Stores).
- Entfernt in ORM 3 ohne Brücke (Aufruf führt zu einem Fehler):
  - `EntityManager::merge()`, Kaskade `merge`, `EntityManager::getPartialReference()`; `detach()` bleibt. Ersatz für `merge()`: das Objekt neu laden (`find()`/`getReference()`) oder, wenn es noch verwaltet ist, direkt weiterverwenden.
  - `Doctrine\ORM\Mapping\Driver\AnnotationDriver`, `Configuration::newDefaultAnnotationDriver()`, `AnnotationRegistry::registerLoader()` (`doctrine/annotations` 2). Eigene `MappingDriverChain`-Konfigurationen mit Annotationen → `ModelMappingDriver` des Kerns (Dienst `modelannotations`) oder PHP-Attribute.
  - Mapping-Arrays sind Objekte: `ClassMetadata::getAssociationMapping()`, `getAssociationMappings()`, `$associationMappings`, `getFieldMapping()` und `$fieldMappings` liefern `Doctrine\ORM\Mapping\*Mapping`-Objekte (`FieldMapping`, `ManyToOneAssociationMapping`, `JoinColumnMapping`, …). Lesen per Array-Zugriff (`$mapping['fieldName']`) funktioniert noch, ist aber veraltet; `$mapping['type'] === ClassMetadataInfo::MANY_TO_ONE` → `$mapping->isManyToOne()`, `$mapping['isOwningSide']` → `$mapping->isOwningSide()`, `$mapping['joinColumns'][0]['name']` → `$mapping->joinColumns[0]->name`, ganzes Array → `$mapping->toArray()`. `ClassMetadata::$reflFields` ist veraltet → `getPropertyAccessor($feld)`.
  - Vererbung: Eine Entity-Klasse, die von einer anderen Entity-Klasse erbt, braucht eine Vererbungsdeklaration (`InheritanceType`), sonst wirft ORM 3 eine `MappingException`. Im Kern betraf das `Shopware\Models\Emotion\LandingPage`; die Klasse ist keine Entity mehr (die Backend-Suche bildet sie auf `Emotion` mit `isLandingPage = 1` ab). Abfragen auf `LandingPage::class` → `Emotion::class` mit dieser Bedingung.
  - `QueryBuilder::setMaxResults()`/`setFirstResult()` auf `DELETE`- oder `UPDATE`-Abfragen wirft `RuntimeException` („Setting a limit is not supported for delete or update queries“, Quelltext `QueryBuilder.php`); ORM 2 hat die Angabe ignoriert. Aufruf entfernen.
  - Ausnahmen: Nicht alle Ausnahmen von ORM 3 erfüllen `Doctrine\ORM\Exception\ORMException`. Beispiel: `find()` ohne ID wirft `MissingIdentifierField` (implementiert `ManagerException`, erbt von `LogicException`); `catch (ORMException $e)` fängt sie nicht mehr → `ManagerException` oder `Throwable` fangen.
  - Proxys: Ab PHP 8.4 nutzt der Kern native Lazy Objects (`Configuration::enableNativeLazyObjects(true)`, ohne das meldet ORM 3.5+ eine Deprecation). Ein noch nicht geladenes Objekt ist dann eine Instanz der Entity-Klasse selbst, keine Proxy-Unterklasse: `instanceof Proxy` ist falsch, `get_parent_class($objekt)` liefert die Elternklasse der Entity, `__load()` und `__isInitialized()` gibt es nicht. Ersatz: `$em->isUninitializedObject($objekt)`, `$em->initializeObject($objekt)`, `ClassUtils::getClass($objekt)`. Auf PHP 8.3 erzeugt ORM 3 weiter Proxy-Klassen (`Proxies\__CG__\…`, Lazy Ghosts aus `symfony/var-exporter`).
  - Rückgabetypen: Unterklassen von Doctrine-Klassen brauchen die nativen Typen von ORM 3, z. B. `EntityRepository::createQueryBuilder(string $alias, ?string $indexBy = null): QueryBuilder` (gilt für Repositories, die `ModelRepository` erweitern und die Methode überschreiben), `SqlWalker::walkSelectClause(SelectClause $selectClause): string`, `RepositoryFactory::getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository`.
  - `doctrine/collections` 2: Die Methoden `exists()`, `forAll()`, `partition()`, `findFirst()` rufen ihre Closure mit strikten Typen auf. Ein Schlüssel-Parameter `string $key` führt bei numerischen Schlüsseln zu einem `TypeError` → `int|string $key` oder ohne Typ.
  - PARTIAL in DQL funktioniert mit ORM 3.8 wieder (UPGRADE.md: „PARTIAL DQL syntax is undeprecated“, ab 3.3 für Array- und Objekt-Hydrierung).
- Beispiele (MIT-0: frei kopierbarer eigener Beispielcode):

  ```php
  // vorher (Docblock-Annotationen, ORM 2; mit nuevo5 weiter lesbar, aber veraltet)
  /**
   * @ORM\Entity(repositoryClass="Repository")
   * @ORM\Table(name="s_plugin_example")
   */
  class Example extends ModelEntity
  {
      /**
       * @ORM\Id
       * @ORM\Column(name="id", type="integer")
       * @ORM\GeneratedValue(strategy="IDENTITY")
       */
      private $id;

      /**
       * @ORM\ManyToOne(targetEntity="Shopware\Models\Article\Article")
       * @ORM\JoinColumn(name="article_id", referencedColumnName="id", onDelete="CASCADE")
       */
      private $article;
  }

  // nachher (PHP-Attribute, ORM 3)
  #[ORM\Entity(repositoryClass: Repository::class)]
  #[ORM\Table(name: 's_plugin_example')]
  class Example extends ModelEntity
  {
      #[ORM\Id]
      #[ORM\Column(name: 'id', type: 'integer')]
      #[ORM\GeneratedValue(strategy: 'IDENTITY')]
      private $id;

      #[ORM\ManyToOne(targetEntity: \Shopware\Models\Article\Article::class)]
      #[ORM\JoinColumn(name: 'article_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
      private $article;
  }
  ```

  ```php
  // vorher
  $this->modelManager->persist($example);
  $this->modelManager->flush($example);
  $country = $this->modelManager->merge($country);
  if ($mapping['type'] === ClassMetadataInfo::MANY_TO_ONE) {
      $column = $mapping['joinColumns'][0]['name'];
  }
  if ($entity instanceof Proxy) {
      $entity->__load();
  }

  // nachher
  $this->modelManager->persist($example);
  $this->modelManager->flush();
  $country = $this->modelManager->find(Country::class, $country->getId());
  if ($mapping->isManyToOne()) {
      $column = $mapping->joinColumns[0]->name;
  }
  $this->modelManager->initializeObject($entity);
  ```

- Rector: nuevo5 hat die Kern-Modelle mit Rector 2.9.4 umgestellt (`RectorConfig::configure()->withAttributesSets(doctrine: true)`, nicht Teil von nuevo5). Rector setzt relative Klassennamen in `targetEntity` und `repositoryClass` ohne Namensraum ein (`targetEntity="Detail"` wird zu `\Detail::class`); diese Stellen danach von Hand mit dem Namensraum der Modellklasse ergänzen. `JoinTable` auf inversen ManyToMany-Seiten entfernen. Den `flush()`-Aufruf ohne Argument und `Doctrine\ORM\Exception\ORMException` stellen die ORM-3-Regeln von `rector/rector-doctrine` um (siehe Abschnitt „Doctrine DBAL 3 / ORM 2.20“).
- Fundstellen: `composer.json`, `composer.lock`, `engine/Nuevo5/Components/Model/` (`ModelMappingDriver`, `LegacyDoctrineClasses`, `ClassUtils`), `engine/Nuevo5/Components/Console/EntityManagerHelper.php`, `engine/Library/Doctrine/Nuevo5/` (Annotation-Brücke), `engine/Library/Doctrine/ORM/Proxy/ProxyFactory.php` und `engine/Library/Doctrine/ORM/Persisters/Entity/BasicEntityPersister.php` (Überschreibungen auf ORM 3.8.0 übertragen), `engine/Shopware/Components/Model/` (`Configuration`, `ModelManager`, `QueryBuilder`, `ModelRepository`, `Generator`), `tests/Unit/Components/Model/ModelMappingDriverTest.php`, `vendor/doctrine/orm/UPGRADE.md`.
- DBAL 4 (Teil 2, D1b-2): `doctrine/dbal` 4.6 statt 3.10. Quelle der Doctrine-Angaben: `UPGRADE.md` von `doctrine/dbal` 4.6.0 (Abschnitte „Upgrade to 4.0“ und folgende; nicht im Paket enthalten, im Quell-Repository von Doctrine) und der Quelltext von `doctrine/dbal` 4.6.0. Unverändert: `Shopware()->Db()` (Zend-Adapter auf derselben PDO-Verbindung), Dienste `dbal_connection` und `Doctrine\DBAL\Connection` (weiter `Nuevo5\Components\Dbal\Connection`), `ModelManager::getDBALQueryBuilder()`, der Search-QueryBuilder (`Shopware\Bundle\SearchBundleDBAL\QueryBuilder`, `getConnection()` bleibt dort Teil der Such-API).
- Brücken für DBAL 4 im Kern (gelten für die Verbindung des Kerns und alles, was sie erzeugt; melden eine Doctrine-Deprecation mit Paket `nuevo5/nuevo5`, jede Brücke mit eigener Kennung im Link, z. B. `…/STICHPUNKTE.md#dbal-querybuilder-execute`, damit `doctrine/deprecations` sie getrennt meldet. Doctrine-Deprecations sind standardmäßig aus; mit der Umgebungsvariablen `DOCTRINE_DEPRECATIONS=trigger` (z. B. `SetEnv` im Webserver oder vor `bin/console`) werden sie als PHP-Deprecation ausgegeben und landen im Shop auf Stufe DEBUG im Log `var/log/core_<Umgebung>-<Datum>.log`; bitte umstellen):
  - Verbindung: `executeUpdate()`, `exec()` → `executeStatement()`; `query()` → `executeQuery()`; `getSchemaManager()` → `createSchemaManager()`; `getExpressionBuilder()` → `createExpressionBuilder()`; `getWrappedConnection()` → `getNativeConnection()` (PDO).
  - `lastInsertId('name')`: Das Argument wird ignoriert. Ohne Identitätswert wirft DBAL 4 eine Ausnahme (UPGRADE.md: „`Connection::lastInsertId()` throws an exception when there's no identity value“); der Kern liefert wie DBAL 3 unter MySQL `"0"`.
  - `quote($wert)` mit Zahl, `null` oder zweitem Argument (Parametertyp): DBAL 4 nimmt nur Zeichenketten (UPGRADE.md: „`Statement::quote()` only accepts strings“). Der Kern wandelt den Wert in eine Zeichenkette (`null` → `''`) und ignoriert den Typ. Besser: Parameter statt `quote()`.
  - Parametertypen als Ganzzahl (`\PDO::PARAM_INT`, `\PDO::PARAM_STR`, `\PDO::PARAM_BOOL`, `\PDO::PARAM_NULL`, `\PDO::PARAM_LOB` und die Zahlenwerte von `Connection::PARAM_INT_ARRAY`/`PARAM_STR_ARRAY` aus DBAL 3) an `executeQuery()`, `executeStatement()`, allen `fetch*()`-Methoden, `insert()`/`update()`/`delete()`, `QueryBuilder::setParameter()`/`setParameters()` und `Statement::bindValue()`: DBAL 4 verlangt die Enums `Doctrine\DBAL\ParameterType` und `Doctrine\DBAL\ArrayParameterType`. Der Kern wandelt die Zahlen um (`Nuevo5\Components\Dbal\LegacyParameterTypes`).
  - Ergebnis (`Nuevo5\Doctrine\Dbal\Result`, Unterklasse von `Doctrine\DBAL\Result`): `fetch()` und `fetchAll()` mit `PDO::FETCH_ASSOC` (Standard), `PDO::FETCH_NUM` oder `PDO::FETCH_COLUMN` bzw. den Konstanten von `Doctrine\DBAL\FetchMode` (Klasse als Alias wieder vorhanden: `ASSOCIATIVE`, `NUMERIC`, `COLUMN`). Andere Abrufmodi werfen wie in DBAL 3 eine Ausnahme. Ersatz: `fetchAssociative()`, `fetchNumeric()`, `fetchOne()`, `fetchAllAssociative()`, `fetchAllNumeric()`, `fetchFirstColumn()`.
  - Vorbereitete Anweisung (`Nuevo5\Doctrine\Dbal\Statement`, aus `prepare()`): `execute($params)`, `executeQuery($params)` und `executeStatement($params)` mit Parametern (DBAL 4: `execute()` privat, Parameter nur noch per `bindValue()`). `bindParam()` ist entfernt und nicht überbrückt → `bindValue()`.
  - QueryBuilder (`Nuevo5\Components\Dbal\QueryBuilder`, aus `createQueryBuilder()`): `execute()` (SELECT/UNION → `Result`, sonst Anzahl Zeilen) → `executeQuery()` bzw. `executeStatement()`; `getConnection()` → die Verbindung, die den QueryBuilder erzeugt hat; `select(['a', 'b'])`, `addSelect([...])`, `groupBy([...])`, `addGroupBy([...])` mit Array → variable Argumente (`select('a', 'b')` bzw. `select(...$felder)`); `update('tabelle', 'alias')`, `delete('tabelle', 'alias')` → `update('tabelle alias')` bzw. Spalten ohne Alias (`delete('tabelle')` mit `tabelle.spalte` oder `spalte` in den Bedingungen); `delete()` mit Alias erzeugt seit 19.12.2026 die Mehrtabellen-Form `DELETE alias FROM tabelle alias WHERE …`, die MySQL und MariaDB annehmen, ebenso ohne Deprecation `delete('tabelle alias')` bzw. `delete('tabelle AS alias')` (einfache Bezeichner ohne Anführungszeichen; MariaDB vor 11.6 lehnt `DELETE FROM tabelle alias` mit Fehler 1064 ab; `ORDER BY` und `LIMIT` gibt DBAL bei DELETE ohnehin nicht aus); `resetQueryPart('where'|'groupBy'|'having'|'orderBy')` und `resetQueryParts([...])` → `resetWhere()`, `resetGroupBy()`, `resetHaving()`, `resetOrderBy()` (andere Teile werfen eine `LogicException`); `getQueryPart('select')`/`getQueryParts()` (nur noch der Teil `select`) → `getSelectExpressions()` (Ergänzung von nuevo5, nicht veraltet; DBAL 4 gibt die Teile nicht mehr heraus).
  - QueryBuilder `setFirstResult()`/`setMaxResults()` mit Zeichenkette oder Gleitkommazahl ohne Nachkommastellen, `setFirstResult(null)` (seit 14.12.2026): DBAL 4 verlangt `int` bzw. `int|null` (Quelltext `Query/QueryBuilder.php` von `doctrine/dbal` 4.6.0). Der QueryBuilder des Kerns (auch der Such-QueryBuilder `Shopware\Bundle\SearchBundleDBAL\QueryBuilder`) wandelt um (`null` → 0) und meldet das mit der Kennung `…/STICHPUNKTE.md#dbal-querybuilder-result-limit`; andere Werte werfen einen `TypeError`. Umstellung wie beim ORM-QueryBuilder (Abschnitt „Brücken im Kern“ zu ORM 3 oben).
  - `ExpressionBuilder::andX()`, `orX()` → `and()`, `or()`. Das Ergebnis kennt weiter `add()` und `addMultiple()` (`null` und leere Ausdrücke werden wie in DBAL 3 übersprungen), `count()` und `__toString()`. Ersatz für schrittweises Aufbauen: Bedingungen in einem Array sammeln und `$expr->and(...$bedingungen)` bzw. `CompositeExpression::with()`.
  - Spaltentypen `array` und `object` (in DBAL 4 entfernt, UPGRADE.md: „Removed `ArrayType`, `ObjectType`“): Der Kern registriert beide selbst, `array` wie bisher mit `Shopware\Components\Model\DBAL\Types\AllowInvalidArrayType` (unlesbare Werte → leeres Array), `object` mit `Nuevo5\Doctrine\Dbal\ObjectType` (Kopie aus `doctrine/dbal` 3.10.7, MIT). Format in der Datenbank unverändert (PHP-`serialize()`), keine Datenmigration. Geprüft: Alle Werte der Kern-Spalten mit diesen Typen (`s_core_config_values.value`, `s_core_config_elements.value` und `.options`, `s_core_config_mails.context`, `s_core_templates_config_elements.default_value`/`.selection`/`.attributes`, `s_core_templates_config_set.element_values`, `s_core_templates_config_layout.attributes`, `s_core_templates_config_values.value`) liefern unter DBAL 3 und DBAL 4 dieselben PHP-Werte. Für neue Spalten trotzdem `json` verwenden (PHP-`unserialize()` auf Datenbankwerten ist ein Sicherheitsrisiko). `json_array` bleibt ebenfalls registriert (`Nuevo5\Components\Dbal\Types\JsonArrayType`, veraltet).
  - Datumsspalten: DBAL 4 liest die Spaltenarten `DATE`, `DATETIME`, `TIMESTAMP`, `TIME` und `YEAR` beim Einlesen des Schemas als `date_immutable` usw. (UPGRADE.md, Tabelle „Doctrine type“). Der Kern ordnet sie wie bisher `date`, `datetime` und `time` zu (Attribut-Verwaltung, erzeugte Attribut-Modelle, `TypeMapping`).
- Entfernt in DBAL 4 ohne Brücke (Aufruf führt zu einem Fehler):
  - Konstanten `Connection::PARAM_INT_ARRAY`, `PARAM_STR_ARRAY`, `PARAM_ASCII_STR_ARRAY` (Konstanten einer Doctrine-Klasse lassen sich nicht nachrüsten) → `ArrayParameterType::INTEGER`, `::STRING`, `::ASCII`. Ebenso die Ganzzahl-Konstanten von `ParameterType` (jetzt ein Enum, `ParameterType::INTEGER` ist kein `int` mehr).
  - Typ-Unterklassen brauchen die nativen Signaturen von DBAL 4: `convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed`, `convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed`, `getSQLDeclaration(array $column, AbstractPlatform $platform): string`. `getName()` und `requiresSQLCommentHint()` ruft DBAL nicht mehr auf (Kommentare `(DC2Type:…)` an Spalten entfallen; vorhandene Kommentare schaden nicht). Name des Typs einer Spalte: `$column->getTypeName()` (DBAL 4.6; `Type::getTypeRegistry()->lookupName()` geht noch, ist aber veraltet).
  - `Connection::getEventManager()`, das dritte Argument `$eventManager` von `DriverManager::getConnection()` und die DBAL-Ereignisse (`postConnect`, Transaktions- und Schema-Ereignisse; Namensraum `Doctrine\DBAL\Event` entfernt) → Treiber-Middlewares; Sitzungsvariablen über `config.php` (`db` → `session`). Der Ereignis-Manager des ORM (`Shopware()->Models()->getEventManager()`) bleibt.
  - `Connection::connect()` ist geschützt (UPGRADE.md: „Removed `Connection::getWrappedConnection()`, `Connection::connect()` made `protected`“); eine Verbindung baut DBAL bei der ersten Abfrage selbst auf.
  - `CompositeExpression::add()`, `addMultiple()` an selbst erzeugten Ausdrücken (`new CompositeExpression(...)`, `CompositeExpression::and(...)`) → `with()`.
  - `QueryBuilder::getType()`, `getState()`, `add()` (`->add('where', …)` → `where(…)`) und die Konstanten `QueryBuilder::SELECT`, `DELETE`, `UPDATE`.
  - `serverVersion` in `config.php` (`db` → `serverVersion`, Standard leer) muss drei Zahlen haben (`'8.0.31'` statt `'8.0'`); das Präfix `mariadb-` ist nicht mehr erlaubt (`'10.11.6-MariaDB'`).
  - Datenbank-Versionen: DBAL 4 unterstützt MySQL ab 5.7 und MariaDB ab 10.4.3 (UPGRADE.md: „Removed support for MySQL 5.6 and older“, „Removed support for MariaDB 10.4.2 and older“); ältere MariaDB-Versionen bekommen die allgemeine MariaDB-Plattform ohne Gewähr. Veraltet und mit DBAL 5 entfallend: MySQL 5.7 bis 8.3 und MariaDB vor 10.11 (Deprecation von `doctrine/dbal` beim Verbindungsaufbau). Die Systemprüfung von nuevo5 (`System.xml` für Web-Installer und Systeminfo, dazu der Umstiegs-Check) verlangt seit 21.12.2026 MySQL ab 8.0 und MariaDB ab 10.6 (vorher 5.7.0 bzw. 10.4.3), siehe `docs/SYSTEMANFORDERUNGEN.md`.
  - MySQL-Tabellen ohne Angabe von Zeichensatz, Sortierung und Speicher-Engine (z. B. per `SchemaTool` oder `Schema::createTable()`) übernehmen die Vorgaben der Datenbank; DBAL setzt keine eigenen mehr. Der Kern gibt über `db` → `defaultTableOptions` weiter `utf8`/`utf8_unicode_ci` vor.
  - Ganzzahlen aus `BIGINT`-Spalten liefert die ORM-Hydrierung als `int` (vorher Zeichenkette), soweit der Wert in einen PHP-`int` passt. Direkte Abfragen über die Verbindung liefern weiter Zeichenketten (Verbindung ohne native Typen).
  - Schema-API: `AbstractSchemaManager::listTableDetails()` → `introspectTable()`, `createSchema()` → `introspectSchema()`, `Comparator::compare()` → `$schemaManager->createComparator()->compareSchemas()`, `SchemaDiff::toSql()` → `$platform->getAlterSchemaSQL($diff)`, `AbstractPlatform::getName()` → `instanceof`-Prüfung der Plattform (z. B. `AbstractMySQLPlatform`).
- Veraltet in DBAL 4.6 (funktioniert noch, entfällt mit DBAL 5; der Kern nutzt einige davon noch): statische Methoden von `Doctrine\DBAL\Types\Type` (`getType()`, `addType()`, `overrideType()`, `hasType()`, `lookupName()`, `getTypeRegistry()`) → Typen über den `TypeProvider` der Verbindung (`$connection->getConfiguration()->getTypeProvider()->get('money')`); `AbstractAsset::getName()` an Tabellen, Spalten und Indizes → `getObjectName()`; `Table::addColumn()` u. a. → Editoren (`Table::editor()`); `Types::DATE_MUTABLE`, `DATETIME_MUTABLE`, `TIME_MUTABLE` (veränderliche Datumstypen) → `*_IMMUTABLE`.
- Beispiele DBAL 4 (MIT-0: frei kopierbarer eigener Beispielcode):

  ```php
  // vorher (DBAL 3; mit nuevo5 weiter lauffähig, aber veraltet)
  $rows = $connection->executeQuery(
      'SELECT id, name FROM s_articles WHERE id IN (:ids)',
      ['ids' => $ids],
      ['ids' => Connection::PARAM_INT_ARRAY]
  )->fetchAll(\PDO::FETCH_ASSOC);
  $query = $connection->createQueryBuilder();
  $query->select(['product.id', 'product.name'])
      ->from('s_articles', 'product')
      ->where($query->expr()->andX('product.active = 1', 'product.id > :id'))
      ->setParameter('id', 5, \PDO::PARAM_INT);
  $ids = $query->execute()->fetchAll(\PDO::FETCH_COLUMN);
  $connection->executeUpdate('UPDATE s_articles SET changetime = NOW() WHERE id = ?', [$id]);

  // nachher (DBAL 4)
  $rows = $connection->executeQuery(
      'SELECT id, name FROM s_articles WHERE id IN (:ids)',
      ['ids' => $ids],
      ['ids' => ArrayParameterType::INTEGER]
  )->fetchAllAssociative();
  $query = $connection->createQueryBuilder();
  $query->select('product.id', 'product.name')
      ->from('s_articles', 'product')
      ->where($query->expr()->and('product.active = 1', 'product.id > :id'))
      ->setParameter('id', 5, ParameterType::INTEGER);
  $ids = $query->executeQuery()->fetchFirstColumn();
  $connection->executeStatement('UPDATE s_articles SET changetime = NOW() WHERE id = ?', [$id]);
  ```

  ```php
  // vorher (eigener Spaltentyp, DBAL 3)
  public function convertToPHPValue($value, AbstractPlatform $platform)
  {
      return $value === null ? null : new Money((int) $value);
  }

  public function getName()
  {
      return 'money';
  }

  // nachher (DBAL 4)
  public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Money
  {
      return $value === null ? null : new Money((int) $value);
  }
  ```

- Fundstellen DBAL 4: `engine/Nuevo5/Components/Dbal/` (`Connection`, `QueryBuilder`, `ExpressionBuilder`, `LegacyCompositeExpression`, `LegacyParameterTypes`, `Types/JsonArrayType.php`), `engine/Library/Doctrine/Nuevo5/Dbal/` (`Result`, `Statement`, `ObjectType`, `FetchMode`; Kopien aus `doctrine/dbal` 3.10.7, MIT), `engine/Shopware/Components/Model/Configuration.php` (Typen `array`, `object`, `json_array`), `engine/Shopware/Components/DependencyInjection/Bridge/Models.php` (Datumstypen), `tests/Functional/Components/Dbal/Dbal4BridgeTest.php`.
- `SchemaTool::updateSchema($klassen, true)` (Stand 22.12.2026): ORM 3 hat das zweite Argument (`$saveMode`) entfernt; PHP übergeht es ohne Meldung, und ORM 3 löscht dann alle Tabellen, die nicht zu den übergebenen Klassen gehören. Die Verbindung von nuevo5 verhindert das mit `Nuevo5\Components\Dbal\SchemaToolTableFilter`: `updateSchema()` und `getUpdateSchemaSql()` vergleichen nur die Tabellen der übergebenen Klassen. An einer selbst aufgebauten Verbindung (`DriverManager::getConnection()`) fehlt dieser Schutz, ebenso wenn ein Plugin den Filter mit `setSchemaAssetsFilter()` durch einen eigenen ersetzt, der alles zulässt; ein eigener Filter ruft deshalb den vorhandenen mit auf. Alle Tabellen der Datenbank auf einmal abzugleichen, ist damit nicht mehr möglich.
- `Statement::bindParam()` und `rowCount()` (Stand 22.12.2026): Anders als oben angegeben, sind beide jetzt überbrückt und melden eine Deprecation (`dbal-statement-bindparam`, `dbal-statement-rowcount`). `bindParam()` liest die Variable erst beim Ausführen; ein späteres `bindValue()` für denselben Parameter ersetzt sie. Ersatz: `bindValue()` bzw. der Rückgabewert von `executeStatement()`.
- Sortierung neuer Tabellen (Stand 22.12.2026): DBAL 4 liest nur `defaultTableOptions.collation`. Der Kern übernimmt dafür `collate`, wenn `collation` fehlt; ohne das galt die Vorgabe `utf8_unicode_ci` nicht. Passt die Sortierung nicht zum Zeichensatz (`config.php` ändert nur `charset`), gilt die Standardsortierung des Zeichensatzes. Tabellen, die ein Plugin vorher angelegt hat, behalten ihre Sortierung; bei „Illegal mix of collations“ umstellen mit `ALTER TABLE … CONVERT TO CHARACTER SET utf8 COLLATE utf8_unicode_ci`.

<a id="plugin-migrationstool"></a>

### Plugin-Migrationstool

- Was: Gemeinsame Regel-Engine für das Plugin-Migrationstool, den Plugin-Import, die Prüfung beim Store-Upload und später den Umstiegs-Check (`docs/ROADMAP.md`, Zeile „parallel“). Stand 14.12.2026 (in Arbeit): Engine und Regeln (M1a), Konsolenbefehle `nuevo5:plugin:migrate:check` und `nuevo5:plugin:migrate:apply` mit automatischem Umbau für neun Regeln (M1b). Die Backend-Oberfläche im Plugin „Plugin-Migration“ folgt (M1c); ihre Admin-API gibt es seit 17.12.2026 (M1c1, siehe unten „Admin-API“).
- Wie: Die Engine liest einen entpackten Plugin-Ordner. Plugin-Wurzel ist der Ordner mit `plugin.xml`, `plugin.json` oder `Bootstrap.php`, auch bis zu vier Ebenen tiefer (z. B. der oberste Ordner eines ZIP-Archivs). PHP-Dateien liest `nikic/php-parser` (Syntax von PHP 8.3); Plugin-Code wird nie ausgeführt oder eingebunden. Smarty-Vorlagen (`.tpl`) prüfen reguläre Ausdrücke, Smarty-Kommentare und `{literal}`-Blöcke ausgenommen. XML-Dateien lädt DOM ohne Netzwerkzugriff; Dateien mit DOCTYPE werden übersprungen. Dazu kommen die Shopware-Versionen in `plugin.xml`/`plugin.json` (Prüfung wie der Plugin-Manager in `RequirementValidator`) und die PHP-Bedingung in `composer.json`.
- Ergebnis je Fund und je Plugin: „geht“ (läuft unverändert, ggf. mit Deprecation), „geht nach Anpassung“ (das Tool baut den Code mit `nuevo5:plugin:migrate:apply` um), „blockiert“ (Handarbeit oder neue Fassung vom Hersteller). Das Plugin bekommt das schlechteste Ergebnis seiner Funde. Jeder Fund nennt Regel-ID, Stufe (D1–D5, PHP, nuevo5), Schwere (Hinweis, Warnung, Fehler), Datei und Zeile, die Codezeile, einen Hinweis und den Anker in diesen Stichpunkten.
- Typen: Ob ein Aufruf einer DBAL-Verbindung, einem Dateisystem oder einem Smarty-Objekt gilt, leitet die Engine statisch ab: Parameter- und Eigenschaftstypen, `@var`, Zuweisungen in derselben Funktion, Dienst-IDs (z. B. `Shopware()->Container()->get('dbal_connection')`, `<plugin>.filesystem.private`), bekannte Rückgabetypen des Kerns und die Vererbung der Klassen des Plugins selbst (zwei Durchläufe über alle Dateien). Ist der Typ unbekannt, meldet eine Regel nur, wenn der Methodenname eindeutig genug ist (je Regel in `rules.php` festgelegt). Fehlalarme und übersehene Stellen sind möglich; der Bericht ersetzt keinen Test des Plugins.
- Verschlüsselte Dateien (ionCube, SourceGuardian, Zend Guard, phpBolt; Erkennung aus dem Umstiegs-Check) ergeben den Fund `encoded-file` („blockiert“), auch unter `vendor/`. Mitgelieferte Fremdbibliotheken unter `vendor/` und `node_modules/` prüft die Engine sonst nicht.
- Grenzen: höchstens 20.000 Dateien (darüber bricht die Prüfung ab, Ergebnis „blockiert“), Dateien über 2 MB werden nicht gelesen, symbolische Verknüpfungen nicht verfolgt, versteckte Ordner (`.git` …) übersprungen; der Bericht nennt sie unter „Nicht geprüft“.
- Lizenz: Lizenzangaben aus `plugin.xml` (`<license>`), `plugin.json`, `composer.json` und einer Lizenzdatei (`LICENSE`, `COPYING` …). Als offen gelten nur bekannte Open-Source-Lizenzen (Liste in `LicenseClassifier`; seit 18.12.2026 auch `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception`, die Kennung von nuevo5 für AGPL-3.0-only mit der Plugin-Erlaubnis nach AGPLv3 § 7); fehlt eine Angabe oder ist sie unbekannt, meldet der Bericht „Anpassen nur mit schriftlicher Zustimmung des Herstellers“ (die Konsolenbefehle brechen dann ohne `--vendor-consent` ab und zeigen eine Vorlage für die Anfrage an den Hersteller zum Kopieren; sie versenden nichts; siehe `docs/handbuch/plugin-anpassen.md`). Keine Rechtsberatung.
- Konsole: `bin/console nuevo5:plugin:migrate:check <pfad-oder-zip> [--json] [--vendor-consent]` gibt den Bericht aus. `bin/console nuevo5:plugin:migrate:apply <pfad-oder-zip> [--output=<neues-verzeichnis>] [--vendor-consent]` zeigt die Umbauten als Vergleich (unified diff); erst mit `--output` schreibt er eine angepasste Kopie des Plugins in ein neues Verzeichnis, prüft die Kopie erneut und listet, was nicht automatisch angepasst wurde. Das Original bleibt unverändert, ein vorhandenes Ausgabeverzeichnis wird nicht überschrieben. Rückgabewert 0: nichts blockiert, 1: mindestens ein Fund „blockiert“, 2: nicht geprüft (Zustimmung fehlt, Archiv unzulässig).
- Voraussetzung: Die Befehle brauchen `nikic/php-parser`. Seit 17.12.2026 ist es eine Laufzeit-Abhängigkeit des Kerns und damit auch im Release-Paket. Fehlt es trotzdem (z. B. eigene Installation ohne das Paket), melden die Befehle das und enden mit Rückgabewert 2.
- Umbau: Regeln mit Umbau nennen in `rules.php` einen Fixer (`'fix' => ['fixer' => …]`, Klassen unter `Fix/Fixer/`). Ein Fixer ändert nur Zeilen, für die die Regel einen Fund gemeldet hat; damit gelten die Typprüfungen der Regel auch für den Umbau. Die Fixer arbeiten auf dem Syntaxbaum von `nikic/php-parser` und drucken nur geänderte Knoten neu (Formatierung und Kommentare bleiben). Methoden werden nicht umbenannt, wenn das Plugin selbst eine Methode dieses Namens deklariert. Eine Regel mit Ergebnis „blockiert“ und Umbau zählt als „geht nach Anpassung“; bei „geht“ ist der Umbau eine Modernisierung, die die Deprecation vermeidet. Neuer Fixer: Klasse unter `Fix/Fixer/`, Eintrag in `FixerRegistry`, Testfall in `tests/Unit/PluginMigration/PluginFixerTest.php` (der Test bricht sonst ab).
- ZIP-Dateien: Die Befehle entpacken nur in ein eigenes Arbeitsverzeichnis unter `var/plugin-migration/` (zufälliger Name, wird danach gelöscht; `.htaccess` sperrt den Webzugriff). Abgelehnt werden Pfade mit `..`, absolute Pfade, Laufwerksbuchstaben, Backslashes, Steuerzeichen, doppelte Einträge (auch nur in Groß-/Kleinschreibung verschieden), symbolische Verknüpfungen und verschlüsselte Einträge. Grenzen: 20.000 Einträge, 64 MB je Datei, 256 MB insgesamt; die Größen werden beim Entpacken gezählt, nicht aus dem Archiv übernommen. Dateien werden ohne Ausführungsrecht geschrieben.
- Bericht: Text (Deutsch) und JSON (`formatVersion` 1; je Fund `rule`, `title`, `step`, `severity`, `outcome`, `file`, `line`, `subject`, `message`, `hint`, `documentation`, `fixable`, `code`).
- Admin-API (Stand 17.12.2026, Schritt M1c1): Upload als ZIP-Datei, Bericht, Bestätigung der Zustimmung des Herstellers, Vergleich, angepasste Kopie und Download unter `/admin-api/v1/plugin-migration/jobs` (`docs/admin-api/plugin-migration.md`).
  - Standardmäßig aus. Einschalten nur in einer Testumgebung, in `config.php`: `'plugin_migration' => ['enabled' => true]`.
  - Nur für Administratoren, angemeldet im Backend; nicht mit Zugangsschlüssel.
  - Uploads liegen je Benutzer unter `var/plugin-migration/jobs/` (einstellbar mit `'directory' => …` im selben Abschnitt), höchstens 10 je Benutzer, nach 24 Stunden gelöscht. Das Verzeichnis darf nicht über das Web erreichbar sein: Apache sperrt es über die mitgelieferte `.htaccess`, bei nginx sperrt es die Vorlage `nginx.conf.dist` (eigene Konfiguration: `docs/SYSTEMANFORDERUNGEN.md`, Abschnitt „nginx: `var/` sperren“) oder das Verzeichnis außerhalb des Web-Verzeichnisses wählen.
  - Plugins ohne erkannte Open-Source-Lizenz: Bericht und Änderungen erst nach der Bestätigung; die Vorlage für die Anfrage an den Hersteller steht im Upload, versendet wird nichts.
  - Die angepasste Kopie wird im Upload erstellt. Seit 17.12.2026 (Schritt M1c3) kann sie direkt im Testshop installiert werden: `…/{id}/install` kopiert sie nach `custom/plugins/<Name>` (alte Plugins nach `engine/Shopware/Plugins/Community/<Frontend|Backend|Core>/<Name>`; fehlt dieser Ordner im Archiv, wählt der Administrator ihn aus, `code` `namespace_required`) und trägt sie im Plugin-Manager ein; `…/{id}/activate` installiert und aktiviert sie in einer zweiten Anfrage (der Kernel kennt neue Plugins erst ab der nächsten Anfrage). Ein vorhandenes Plugin gleichen Namens wird nie überschrieben (`409`, `plugin_exists`); eine kopierte Kopie wird nicht mehr neu erstellt (`already_installed`). Scheitert die Installation, bleiben die Dateien im Shop (`422`, `install_failed`). Fundstellen: `engine/Nuevo5/PluginMigration/Job/TestShopInstaller.php`, Dienst über eine Service-Closure, damit der Plugin-Manager nicht bei jeder API-Anfrage gebaut wird.
- Oberfläche (Stand 17.12.2026, Schritt M1c2): im neuen Backend unter „Plugin anpassen“. Upload, Liste der eigenen Uploads, Bericht (schlechtestes Ergebnis zuerst), Zustimmung mit Vorlage zum Kopieren, Änderungen als Vergleich, angepasste Kopie, Download als ZIP, Installation im Testshop (mit Bestätigung, ruft `install` und `activate` nacheinander auf), Löschen. Ist das Tool aus, zeigt die Seite, wie es sich einschalten lässt. Der Menüeintrag erscheint nur für Administratoren (`/v1/me` liefert dafür `role.admin`).
- Voraussetzung: `nikic/php-parser` 5 (BSD-3-Clause) steht seit 17.12.2026 in `require` von `composer.json` (vorher `require-dev`), damit das Tool auch im Release-Paket läuft; Lizenz geprüft gegen `.github/license-policy.json`, SBOM aktualisiert. Der Umbau braucht kein weiteres Werkzeug.
- Regel ergänzen: Eintrag in `engine/Nuevo5/PluginMigration/Resources/rules.php` (ID, Titel, Stufe, Schwere, Ergebnis, Anker, Hinweis, Matcher), ein Testfall mit der Markierung `// expect: <regel-id>` (in Vorlagen `{* expect: … *}`, in XML `<!-- expect: … -->`) in einem Fixture-Plugin unter `tests/Unit/PluginMigration/Fixtures/` und eine Zeile in der Tabelle unten; die Tests brechen sonst ab. Die Liste der entfernten und veralteten PHP-Funktionen erzeugt `build/plugin-migration/generate-php-functions.php` aus den PHP-Binärdateien 8.3 bis 8.5 (nur Funktionen der dort geladenen Erweiterungen).
- Wiederverwendung im Umstiegs-Check: Die Engine nutzt Erkennungen des Umstiegs-Checks (verschlüsselte Dateien, `plugin.xml`/`plugin.json`, PHP-Bedingung) über `Support/UmstiegsCheckLibrary.php`, damit beide gleich urteilen. Umgekehrt kann der Umstiegs-Check (eine Datei, PHP 7.4, ohne Composer) die Regeln nicht direkt laden, weil die PHP-Regeln einen Parser brauchen.
- Fundstellen: `engine/Nuevo5/PluginMigration/` (`Rule/`, `Scanner/`, `Plugin/`, `Report/`, `Fix/`, `Archive/`, `Migration/`, `Resources/rules.php`, `Resources/types.php`, `Resources/php-functions.php`, `Support/UmstiegsCheckLibrary.php`), `engine/Nuevo5/Commands/PluginMigrate*Command.php`, `build/plugin-migration/generate-php-functions.php`, `tests/Unit/PluginMigration/`, `tests/Functional/Commands/PluginMigrateCommandTest.php`.

<a id="plugin-migrationstool-regeln"></a>

#### Regeln des Plugin-Migrationstools

- Stand 14.12.2026: „Ergebnis“ ist das Ergebnis eines Fundes; „(Umbau)“ markiert die zwölf Regeln, die `nuevo5:plugin:migrate:apply` automatisch umbaut (Stand 18.12.2026 mit `dbal-fetch-methods`: `fetchAll()`, `fetchAssoc()`, `fetchArray()`, `fetchColumn()` der Verbindung werden zu `fetchAllAssociative()`, `fetchAssociative()`, `fetchNumeric()`, `fetchOne()`, solange die Argumente `($sql, $params, $types)` bzw. bei `fetchColumn()` `($sql, $params)` bleiben können; ein Spaltenindex bei `fetchColumn()` und weitere Argumente ergeben den Fund `dbal-fetch-methods-arguments` („blockiert“, Handarbeit); Aufrufe am Ergebnis einer Abfrage baut die Regel `dbal-result-fetch` um, siehe unten).
- Abrufmethoden am Ergebnis (Stand 18.12.2026): Das Ergebnis von `executeQuery()`, `QueryBuilder::execute()` und `Statement::execute()` ist ein `Doctrine\DBAL\Result`; `fetch()`, `fetchAll()` und `fetchColumn()` gibt es dort in DBAL 4 nicht mehr. Die Verbindung von nuevo5 bietet `fetch()` und `fetchAll()` für die Modi ASSOC, NUM und COLUMN als Brücke (Deprecation `dbal-result-fetch`, `dbal-result-fetchall`), andere Modi und `fetchColumn()` am Ergebnis führen zu einem Fehler. Das Tool baut um und entfernt das Modus-Argument (`\PDO::X` und `PDO::X` mit `use PDO`): `fetchAll()` und `fetchAll(PDO::FETCH_ASSOC)` → `fetchAllAssociative()`, `FETCH_NUM` → `fetchAllNumeric()`, `FETCH_COLUMN` → `fetchFirstColumn()`, `FETCH_KEY_PAIR` → `fetchAllKeyValue()`, `FETCH_UNIQUE | FETCH_ASSOC` → `fetchAllAssociativeIndexed()`; `fetch()`/`FETCH_ASSOC` → `fetchAssociative()`, `FETCH_NUM` → `fetchNumeric()`, `FETCH_COLUMN` → `fetchOne()`; `fetchColumn()` ohne Spaltenindex → `fetchOne()`. `$query->execute()->fetchAll(PDO::FETCH_COLUMN)` wird zu `$query->executeQuery()->fetchFirstColumn()`. Nicht umgebaut und als `dbal-result-fetch-manual` („blockiert“) gemeldet: `FETCH_GROUP`, `FETCH_OBJ`, `FETCH_CLASS`, `FETCH_BOTH`, Spaltenindex ungleich 0, mehr als ein Argument und Aufrufe an einer vorbereiteten Anweisung (`prepare()`), die erst später ausgeführt wird. Aufrufe, deren Empfänger der Typ-Erkennung unbekannt ist (z. B. Parameter ohne Typangabe, Rückgabe eigener Methoden), meldet und ändert das Tool nicht. Die Spalte „Was“ ist der Titel der Regel; Hinweis und Ersatz stehen im Bericht und im verlinkten Abschnitt.
- Regeln ohne eigenen Abschnitt verweisen hierher: `plugin-max-version` (`compatibility` in `plugin.xml`/`plugin.json` schließt Shopware 5.7.20 aus; der Plugin-Manager installiert das Plugin dann nicht), `plugin-composer-php`, `encoded-file`, `php-parse-error`, `php-removed-functions`, `php-deprecated-functions`, `php84-implicit-nullable`, `php84-e-strict`, `php83-get-class-without-argument`.

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-fetch-methods` | D1 | geht (Umbau) | Entfernte Abrufmethoden der DBAL-Verbindung |
| `dbal-fetch-methods-arguments` | D1 | blockiert | Entfernte Abrufmethoden der DBAL-Verbindung mit Spaltenindex oder zusätzlichen Argumenten |
| `dbal-result-fetch` | D1 | geht (Umbau) | Abrufmethoden fetch() und fetchAll() am DBAL-Ergebnis |
| `dbal-result-fetch-removed` | D1 | geht nach Anpassung (Umbau) | Entfernte Abrufmethoden am DBAL-Ergebnis |
| `dbal-result-fetch-manual` | D1 | blockiert | Entfernte Abrufmethoden am DBAL-Ergebnis mit anderem Abrufmodus |
| `dbal-parameter-colon` | D1 | geht (Umbau) | Parametername mit Doppelpunkt |
| `dbal-type-constants` | D1 | blockiert | Typ-Konstanten an Doctrine\DBAL\Types\Type |
| `dbal-array-parameter-constants` | D1 | geht nach Anpassung (Umbau) | Konstanten Connection::PARAM_\*_ARRAY |
| `dbal-removed-classes` | D1 | blockiert | Entfernte Klassen von Doctrine DBAL |
| `dbal-driver-connection-type` | D1 | blockiert | Typangabe Doctrine\DBAL\Driver\Connection |
| `dbal-connection-legacy-methods` | D1 | geht | Veraltete Methoden der DBAL-Verbindung |
| `dbal-querybuilder-execute` | D1 | geht | QueryBuilder::execute() von DBAL |
| `dbal-querybuilder-removed` | D1 | blockiert | Entfernte Konstanten des DBAL-QueryBuilders |
| `dbal-type-signatures` | D1 | blockiert | Eigener Spaltentyp ohne die Rückgabetypen von DBAL 4 |
| `orm-annotations` | D1 | geht | Doctrine-Annotationen an Modellen |
| `orm-removed-methods` | D1 | blockiert | Entfernte Methoden des EntityManagers |
| `orm-flush-argument` | D1 | geht | flush() mit Argument |
| `orm-legacy-classes` | D1 | geht | Klassennamen, die ORM 3 nicht mehr liefert |
| `orm-annotation-driver` | D1 | blockiert | Annotation-Treiber von Doctrine |
| `symfony-container-get-value` | D2 | blockiert | Container::get() für Werte, die keine Objekte sind |
| `symfony-removed-event-classes` | D2 | blockiert | Entfernte Ereignisklassen von Symfony |
| `symfony-master-request` | D2 | geht nach Anpassung (Umbau) | MASTER_REQUEST und isMasterRequest() |
| `symfony-removed-interfaces` | D2 | blockiert | In Symfony 7.0 entfernte Schnittstellen |
| `symfony-command-execute-return-type` | D2 | blockiert | Konsolenbefehl ohne Rückgabetyp int an execute() |
| `symfony-command-default-name` | D2 | blockiert | Statische Eigenschaft $defaultName im Konsolenbefehl |
| `symfony-container-chaining` | D2 | blockiert | Verkettung nach Container::set()/reset() oder setMethod() |
| `symfony-request-content-type` | D2 | geht nach Anpassung (Umbau) | Request::getContentType() |
| `symfony-process-string` | D2 | blockiert | new Process() mit Zeichenkette |
| `symfony-form-extended-type` | D2 | blockiert | Form-Erweiterung mit getExtendedType() |
| `symfony-validator-annotations` | D2 | blockiert | Validator-Constraints als Annotation |
| `symfony-xml-deprecated-without-package` | D2 | blockiert | <deprecated> ohne package und version in services.xml |
| `symfony-xml-tagged` | D2 | geht | argument type="tagged" in services.xml |
| `smarty-php-tag` | D3 | blockiert | {php} oder {include_php} in Vorlagen |
| `smarty-class-access` | D3 | geht | Zugriff auf PHP-Klassen in Vorlagen |
| `smarty-removed-api` | D3 | blockiert | Entfernte Schnittstellen von Smarty |
| `smarty-ds-constant` | D3 | geht (Umbau) | Konstante DS |
| `smarty5-block-parent-child` | D3 | geht | {block_parent} oder {block_child} (entfällt mit Smarty 5) |
| `zend-db-select-order-expression` | D4 | geht (Umbau) | Funktionsaufruf als Zeichenkette in order()/group() |
| `zend-rowset-return-types` | D4 | blockiert | Rowset- oder Row-Unterklasse ohne native Rückgabetypen |
| `zend-rowset-chaining` | D4 | blockiert | Verkettung nach rewind() oder seek() |
| `zend-mail-hostname` | D4 | geht | new Zend_Mail() mit Hostname |
| `zend-removed-classes` | D4 | blockiert | Entfernte Klassen von Zend Framework 1 |
| `zend-bundled-copy` | D4 | blockiert | Mitgelieferte Kopie einer Zend-Klasse |
| `flysystem-adapter-classes` | D5 | blockiert | Adapter, Plugins und Hilfsklassen von Flysystem 1 |
| `flysystem-visibility-constants` | D5 | geht nach Anpassung (Umbau) | AdapterInterface::VISIBILITY_\* |
| `flysystem-legacy-class-aliases` | D5 | geht | Alte Klassennamen von Flysystem 1 |
| `monolog-array-processor` | D5 | geht | Prozessor mit Array-Parameter |
| `monolog-record-signatures` | D5 | blockiert | Handler, Formatter oder Prozessor mit array $record |
| `monolog-level-api` | D5 | blockiert | Logger::getLevels() (entfernt in Monolog 3) |
| `monolog-level-return` | D5 | geht | Stufen-API von Monolog 3 (Level statt Zahl) |
| `monolog-datetime-class` | D5 | geht | Monolog\DateTimeImmutable |
| `react-promise-removed` | D5 | blockiert | Entfernte Klassen von react/promise 2 |
| `lessphp-removed-api` | D5 | blockiert | Entfernte Methoden von Less_Parser |
| `php-jwt-literal-key` | D5 | blockiert | JWT-Schlüssel als Zeichenkettenliteral |
| `phpunit-annotations` | D5 | blockiert | PHPUnit-Annotationen in Plugin-Tests |
| `phpunit-removed-mock-api` | D5 | blockiert | Entfernte Mock-Methoden von PHPUnit |
| `nuevo5-store-client` | nuevo5 | geht | Zugriff auf die Store-Anbindung (StoreClient) |
| `nuevo5-store-client-constructor` | nuevo5 | blockiert | new StoreClient() |
| `nuevo5-store-commands` | nuevo5 | geht | Aufruf der Store-Konsolenbefehle |
| `nuevo5-rounding` | nuevo5 | geht | round() oder number_format() (Rundung von Geldbeträgen) |
| `nuevo5-mpdf` | nuevo5 | blockiert | Direkte Nutzung von mPDF |
| `nuevo5-core-namespace` | nuevo5 | blockiert | Klasse im Namensraum des Kerns |
| `nuevo5-core-service-override` | nuevo5 | blockiert | Dienst des Kerns ohne decorates ersetzt |
| `plugin-max-version` | nuevo5 | blockiert | Plugin nur bis zu einer älteren Shopware-Version freigegeben |
| `plugin-composer-php` | PHP | blockiert | composer.json schließt PHP 8.3 bis 8.5 aus |
| `encoded-file` | nuevo5 | blockiert | Verschlüsselte Datei |
| `php-parse-error` | PHP | blockiert | PHP-Datei lässt sich nicht lesen |
| `php-removed-functions` | PHP | blockiert | PHP-Funktion gibt es nicht mehr |
| `php-deprecated-functions` | PHP | geht | Veraltete PHP-Funktion |
| `php84-implicit-nullable` | PHP | geht (Umbau) | Parameter implizit nullable (= null ohne ?) |
| `php84-e-strict` | PHP | geht | Konstante E_STRICT |
| `php83-get-class-without-argument` | PHP | geht (Umbau) | get_class() ohne Argument |
| `flysystem-put` | D5 | geht | Flysystem-1-Methode put() |
| `flysystem-putstream` | D5 | geht | Flysystem-1-Methode putStream() |
| `flysystem-update` | D5 | geht | Flysystem-1-Methode update() |
| `flysystem-updatestream` | D5 | geht | Flysystem-1-Methode updateStream() |
| `flysystem-rename` | D5 | geht | Flysystem-1-Methode rename() |
| `flysystem-getsize` | D5 | geht | Flysystem-1-Methode getSize() |
| `flysystem-gettimestamp` | D5 | geht | Flysystem-1-Methode getTimestamp() |
| `flysystem-getmimetype` | D5 | geht | Flysystem-1-Methode getMimetype() |
| `flysystem-getvisibility` | D5 | geht | Flysystem-1-Methode getVisibility() |
| `flysystem-getmetadata` | D5 | geht | Flysystem-1-Methode getMetadata() |
| `flysystem-createdir` | D5 | geht | Flysystem-1-Methode createDir() |
| `flysystem-deletedir` | D5 | geht | Flysystem-1-Methode deleteDir() |
| `flysystem-readanddelete` | D5 | geht | Flysystem-1-Methode readAndDelete() |
| `dbal-exception-name` | D1 | geht nach Anpassung (Umbau) | Doctrine\DBAL\DBALException in use, catch, instanceof oder Typangabe |
| `dbal-statement-legacy-methods` | D1 | geht | bindParam() und rowCount() an vorbereiteten Anweisungen |
| `dbal-sql-logger` | D1 | blockiert | SQLLogger von Doctrine DBAL |
| `orm-schema-tool-save-mode` | D1 | geht | SchemaTool::updateSchema() mit zweitem Argument |
| `symfony-container-get-value-manual` | D2 | blockiert | get() für Werte, die keine Objekte sind, an einem unbekannten Objekt |
| `symfony-private-service` | D2 | geht nach Anpassung (Umbau) | Eigener Dienst ist nicht öffentlich, wird aber aus dem Container gelesen |
| `symfony-command-execute-return-manual` | D2 | blockiert | Konsolenbefehl ohne Rückgabetyp int an execute(), Rückgabewert unklar |
| `library-return-type` | D2 | geht nach Anpassung (Umbau) | Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns |
| `library-return-type-manual` | D2 | blockiert | Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns, Umbau unklar |
| `library-class-missing` | D5 | blockiert | Klasse, die nuevo5 nicht enthält |
| `symfony-process-argument` | D2 | geht | new Process() mit unbekanntem Argument |
| `smarty-bundled-copy` | D3 | blockiert | Eigene Kopie von Smarty im Plugin |
| `php-implode-order` | PHP | geht nach Anpassung (Umbau) | implode() mit dem Trennzeichen als zweitem Argument |

Geändert am 22.12.2026 nach einem Praxistest mit echten Plugins; wo die Tabelle oben abweicht, gilt:

- `symfony-container-get-value`, `symfony-command-execute-return-type` und `symfony-process-string` baut das Tool jetzt um („geht nach Anpassung“). Stellen, bei denen der Umbau nicht sicher ist, melden die Regeln mit der Endung `-manual` bzw. `symfony-process-argument`.
- `plugin-composer-php` und `nuevo5-core-service-override` ergeben „geht“. Die PHP-Bedingung wertet der Plugin-Manager nicht aus; ein ersetzter Kerndienst läuft, solange die Klasse zur Schnittstelle passt. Die zweite Regel meldet nur noch Dienste, die es im Kern gibt (`Resources/core-services.php`).
- `dbal-removed-classes` meldet `DBALException` nur noch dort, wo der Code sie erzeugt oder erweitert (`new`, `extends`), und `new Doctrine\DBAL\Exception` (ein Interface). `dbal-parameter-colon` gilt nicht für den QueryBuilder des ORM.
- `nuevo5-rounding` meldet nur Stellen, an denen nach den Namen oder zwei Nachkommastellen Geldbeträge gerundet werden können.
- Testsuite: Funde unter `tests/` in der Plugin-Wurzel zählen als „geht“, weil dieser Code nicht im Shop läuft; die Meldung nennt das.
- Rückgabetypen: `Resources/signatures.php` enthält die nativen Rückgabetypen der Methoden von Kern, Symfony, Doctrine, Monolog, PSR, Flysystem und Laminas, die ein Plugin überschreiben kann. Fehlt der Typ im Plugin, bricht PHP beim Laden der Klasse ab, im ungünstigen Fall in jeder Anfrage. Das Tool ergänzt ihn nur, wenn jeder Weg durch die Methode einen passenden Wert liefert (Literale, Vergleiche, Funktionen und Methoden mit bekanntem Typ, Weitergabe an dieselbe Methode eines umhüllten Objekts). Bei `void` bleibt ein zurückgegebener Aufruf als Anweisung stehen; bei `execute()` werden fehlende Werte, `null` und Wahrheitswerte zu 0.
- Fehlende Klassen: Geprüft wird über den Autoloader von Composer, ohne eine Klasse zu laden. Bringt das Plugin `vendor/autoload.php` mit oder prüft es mit `class_exists()`, entfällt der Fund. In einer Entwicklungsinstallation (mit den Paketen aus `require-dev`) kann eine Klasse vorhanden sein, die im Release-Paket fehlt.
- Name: Der Plugin-Name kommt aus der Hauptklasse (`<Name>.php` mit Namensraum und Klasse `<Name>`), sonst aus dem Ordner.
- Nach einem Update von Composer-Paketen: `php build/plugin-migration/generate-core-data.php`.
- Neue Regeln aus vier Zahlungs-Plugins (24.12.2026). „(Umbau)“: baut `nuevo5:plugin:migrate:apply` selbst um.

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-querybuilder-value` | D1 | geht nach Anpassung (Umbau) | `QueryBuilder::set()`/`setValue()` mit Zahl oder Wahrheitswert |
| `dbal-driver-connection-type` | D1 | geht nach Anpassung (Umbau) | Typangabe oder Import `Doctrine\DBAL\Driver\Connection` |
| `dbal-driver-connection-class` | D1 | blockiert | `Doctrine\DBAL\Driver\Connection` im Code (eigene Treiberklasse, `::class`) |
| `dbal-driver-statement-type` | D1 | blockiert | Typangabe `Doctrine\DBAL\Driver\Statement` |
| `dbal-driver-statement-import` | D1 | geht | Import von `Doctrine\DBAL\Driver\Statement`, der im Code nicht vorkommt |
| `orm-decimal-precision` | D1 | geht nach Anpassung (Umbau) | Spalte `decimal` ohne `precision` oder `scale` |
| `orm-metadata-cache-impl` | D1 | geht nach Anpassung (Umbau) | `getMetadataCacheImpl()`, `getQueryCacheImpl()`, `getResultCacheImpl()` |
| `orm-event-args-entity` | D1 | geht nach Anpassung (Umbau) | `getEntity()`, `getEntityManager()` an Doctrine-Ereignissen |
| `symfony-xml-deprecated-without-package` | D2 | geht nach Anpassung (Umbau) | `<deprecated>` ohne `package` und `version` |
| `smarty-inner-block-parent` | D3 | geht nach Anpassung (Umbau) | Neuer `{block}` mit `{$smarty.block.parent}` in einem überschriebenen Block |
| `monolog-processor-array-call` | D5 | blockiert | Prozessor von Monolog mit einem Array aufgerufen |
| `nuevo5-attribute-type-int` | nuevo5 | geht (Umbau) | Freitextfeld mit dem unbekannten Typ `int`; wird zu `string`, die vorhandene Textspalte bleibt |
| `nuevo5-backend-controller-rights` | nuevo5 | geht | Controller des klassischen Backends ohne eigenes Recht: [so geht es](#plugin-backend-rechte) |

- `dbal-querybuilder-value`: DBAL 4 verlangt eine Zeichenkette. Gemeldet wird nur in Dateien mit `declare(strict_types=1)`; ohne die Angabe wandelt PHP den Wert um. `values()` prüft die Werte nicht und nimmt weiter Zahlen an.
- `orm-decimal-precision`: Shopware 5.7.20 (Doctrine DBAL 2.13.9) legte solche Spalten als `NUMERIC(10, 0)` an, also ohne Nachkommastellen; Beträge rundet die Datenbank auf ganze Einheiten. Das Tool schreibt `precision=10, scale=0` und ändert damit nichts am Verhalten. Für Beträge mit Cent muss der Hersteller `scale` erhöhen und vorhandene Tabellen selbst anpassen.
- `fetchAll(PDO::FETCH_GROUP | PDO::FETCH_UNIQUE)` und `FETCH_UNIQUE` allein werden zu `fetchAllAssociativeIndexed()`; `FETCH_GROUP` ohne `FETCH_UNIQUE` bleibt eine Meldung mit Beispiel. `$x->execute()->fetchAll(PDO::FETCH_…)` meldet das Tool auch, wenn der Typ von `$x` unbekannt ist, und es liest `@return` an Methoden derselben Klasse.
- `smarty-inner-block-parent`: Der Umbau entfernt nur die Tags des inneren Blocks. Fremde Themes und Plugins verlieren damit diesen Block als Ansatzpunkt. Blöcke mit weiteren Angaben (`append`, `nocache` …) meldet das Tool nur. Gemeldet wird nur, wenn der innere Name in keiner Vorlage des Shops und in keiner anderen Vorlage des Plugins steht.
- Zweige, die nie laufen: `if` mit `version_compare()` auf die Shopware-Version, mit `assertMinimumVersion()` oder mit `!class_exists()`/`!interface_exists()` auf eine vorhandene Klasse des Kerns (nicht `Shopware_Plugins_…`). Die Version nimmt das Tool aus den Release-Angaben des Shops, in dem es läuft. In einer Installation aus dem Git-Repository steht dort nur ein Platzhalter; `version_compare()` hält ihn für älter als jede Version, deshalb laufen dort die alten Zweige, und das Tool meldet sie weiter.
- Lizenzdatei: Der Bericht (Text, JSON-Feld `plugin.licenseFile`) weist darauf hin, wenn im Plugin-Ordner keine Lizenzdatei liegt. Manche Hersteller veröffentlichen sie nur in ihrem Repository.
- Große Plugins (Stand 31.12.2026): Was in der Anfrage nicht in etwa 15 Sekunden fertig wird, übernimmt die Hintergrundverarbeitung (Lauf `plugin_migration`, Cronjob oder `nuevo5:runs:work`). Die Seite zeigt den Fortschritt und lässt sich schließen. Einzelheiten: `docs/backend/plugin-migration.md`.
- Anonyme Klassen (Stand 31.12.2026): werden wie benannte geprüft und umgebaut, auch über Variablen, denen sie zugewiesen sind.

---

<a id="neues-backend"></a>
### Neues Backend

- Was: neue Oberfläche des Backends unter `https://<shop>/admin/` (Stand 17.12.2026, Schritt C1b, Grundgerüst). Das bisherige Backend unter `/backend/` bleibt unverändert nutzbar.
- Anmeldung: mit Benutzer und Passwort des Backends; eine Anmeldung gilt für beide Backends.
- Erscheinungsbild (seit 18.12.2026): Anmeldeseite mit nuevo5-Signet und Wortmarke, Signet in der Kopfleiste und als Favicon, Hauptfarbe Petrol `#0B6E69`. Vorlage aller Logos: `build/branding/nuevo5-signet.svg`.
- Menü: zeigt die Bereiche, für die die Rolle Rechte hat. Module, die es im neuen Backend noch nicht gibt, öffnen sich aus dem bisherigen Backend eingebettet in die Seite (Kompatibilitätsmodus, Stand 17.12.2026: C1c in Arbeit); das gilt auch für Menüeinträge von Plugins. Oben rechts im Modul: „In neuem Tab öffnen“.
- Bisheriges Backend in fremden Seiten: Es lässt sich nur noch von der eigenen Domain einbetten.
- Sprache: Deutsch oder Englisch, oben rechts umschaltbar.
- Einrichten: Die Dateien des neuen Backends werden gebaut, nicht eingecheckt. Auf Entwicklungs- und Testshops `make admin-build` (Node.js 24). Fehlt der Build, zeigt `/admin/` einen Hinweis (Status 503).
- Webserver: Die mitgelieferte `.htaccess` sperrt den Quelltext unter `/admin-app/`. Bei nginx sperrt ihn die Vorlage `nginx.conf.dist` (Antwort 404); Prüfung in der Systeminfo, Gruppe „Webserver“ (siehe [Webserver-Vorlage und Selbsttest](#webserver-vorlage-und-selbsttest)).
- Pfad ändern: wie bei der Admin-API in `config.php` unter `'admin' => ['path' => …]`.

<a id="zugangsschluessel"></a>
### Zugangsschlüssel

- Was: Zugang zur Admin-API für Anbindungen wie Warenwirtschaft, Skripte oder Assistenten, ohne Benutzername und Passwort (Stand 17.12.2026, Schritt C1d).
- Anlegen: im neuen Backend unter „Zugangsschlüssel“ mit Name, Rolle und Ablaufdatum (Vorschlag: ein Jahr, höchstens zwei Jahre, auch unbegrenzt möglich). Der Schlüssel erscheint nur einmal; danach ist nur noch sein Anfang zu sehen.
- Rechte: die der gewählten Rolle. Für jede Anbindung eine eigene Rolle mit genau den nötigen Rechten anlegen, nicht die Administrator-Rolle.
- Widerrufen: in derselben Liste; wirkt ab der nächsten Anfrage. Wird die Rolle deaktiviert, gelten auch ihre Schlüssel nicht mehr.
- Wer darf: Benutzer mit den Rechten der Benutzerverwaltung, nur nach Anmeldung im Backend. Ein Schlüssel kann keine Schlüssel verwalten.
- Sicherheit: Schlüssel nicht per E-Mail, Ticket oder Chat weitergeben und nicht in Repositories ablegen. Gespeichert wird nur ein Hash.
- Einzelheiten: `docs/admin-api/README.md`, Abschnitt „Anbindungen mit Zugangsschlüssel“.

<a id="plugin-konfiguration"></a>
### Plugin-Konfiguration im neuen Backend

- Plugin-Liste: im neuen Backend unter „Plugins“ (Stand 17.12.2026, Schritt C2b), mit Suche nach Name, Bezeichnung und Hersteller, Filtern „Aktiv“, „Installiert“, „Konfiguration“ und Sortierung per Klick auf die Spaltenköpfe. Installieren, Aktualisieren und Entfernen: Abschnitt „Plugins verwalten im neuen Backend“ (seit 22.12.2026).
- Was: Einstellungen installierter Plugins aus ihrer `config.xml` im neuen Backend unter „Plugin-Konfiguration“ (Stand 17.12.2026, Schritt C2a). Das Formular entsteht automatisch aus der Beschreibung des Plugins; Plugins brauchen dafür keinen eigenen Code.
- Shops: Auswahl des Shops über dem Formular. Felder ohne eigenen Wert sind als „geerbt“ markiert; „Zurücksetzen“ entfernt den eigenen Wert des Shops. Einstellungen für alle Shops sind nur im Hauptshop änderbar.
- Passwörter: werden nie angezeigt, auch nicht im Netzwerkverkehr. Leer lassen behält das gespeicherte Passwort.
- Datum, Uhrzeit und Intervall (seit 17.12.2026): im neuen Backend bearbeitbar. Gespeichert wird genau wie im klassischen Backend: Datum als `2026-12-17T00:00:00`, Datum mit Uhrzeit als `2026-12-17T10:30:00` (Ortszeit des Browsers, ohne Zeitzone), Uhrzeit als `2008-01-01T10:30:00` (das Ext-JS-Zeitfeld rechnet vom 1.1.2008), Intervall in Sekunden. Plugins lesen also unverändert dieselben Werte. Intervall: Auswahl wie im klassischen Backend (2 Minuten bis 1 Woche) oder eigene Sekundenzahl. Fundstelle: `engine/Nuevo5/AdminApi/Form/ConfigValueFormat.php`.
- HTML-Felder (seit 17.12.2026): Editor mit Symbolleiste (Fett, Kursiv, Unterstrichen, Durchgestrichen, Überschriften, Listen, Zitat, Link, Rückgängig) und Umschalter „HTML-Quelltext“. Gespeichert wird wie im klassischen Backend ungefiltert, was im Feld steht.
  - Der Editor selbst erzeugt kein Script, keine Styles und keine Event-Attribute (`onclick` usw.); Links nur zu Webadressen, `mailto:`, `tel:` und Pfaden im Shop. Im Quelltext kann weiterhin beliebiges HTML eingegeben werden; wer das Recht „config“ hat, kann also wie bisher auch Script in die Ausgabe des Plugins bringen.
  - Bilder, Tabellen und Ausrichtung kann der Editor auch (seit 22.12.2026). Enthält ein Wert anderes Markup, das er nicht kennt (z. B. Kommentare oder weitere Styles), öffnet das Feld im Quelltext und der Umschalter bleibt gesperrt. Ein Hinweis nennt das Markup. Grund: Der Editor würde es beim Speichern entfernen.
  - Beim Speichern aus dem Editor wird das Markup vereinheitlicht, z. B. `<b>` zu `<strong>`. Felder, die nicht geändert werden, bleiben unverändert.
  - Bibliothek: Tiptap 3 (MIT), lokal ausgeliefert, kein CDN. Fundstellen: `admin-app/src/components/HtmlEditor.vue`, `admin-app/src/html.ts`.
- Nicht im neuen Backend: Baumauswahl, Schaltflächen und Felder mit eigenem Ext-JS-Code. Ein Hinweis nennt sie und führt zum Plugin-Manager im klassischen Backend.
- Rechte: wie im klassischen Backend das Recht „config“ (lesen bzw. ändern).
- Über die Admin-API: `GET`/`PUT /admin-api/v1/plugins/{name}/config`, auch mit Zugangsschlüssel. Einzelheiten: `docs/admin-api/plugin-config.md`.

<a id="kunden-vorschau"></a>

<a id="kunden-vorschau"></a>
### Kunden im neuen Backend

- Was: Kundenliste im neuen Backend unter „Kunden“ (Stand 17.12.2026, Schritt C3a1). Detailansicht, Adressen, Bestellungen, Aktionen und Customer Streams folgen (C3a2 bis C3a7); bis dahin über den Link auf der Seite im Kundenmodul des klassischen Backends.
- Standard bleibt vorerst das klassische Kundenmodul, bis die neue Seite in den Dev-Shops geprüft ist.
- Suche: Kundennummer, E-Mail-Adresse, Firma, Vor- und Nachname, PLZ und Ort der Standard-Rechnungsadresse.
- Filter: dieselben Textfelder einzeln, Kundengruppe, Shop, Land, erstes und letztes Login ab, gesperrt bis spätestens, Geburtstag von/bis, aktiv, Gast, Newsletter.
- Löschen: einzelne oder markierte Kunden (bis 100 auf einmal) nach Bestätigung. Adressen, Zuordnungen zu Customer Streams und der Suchindex des Kunden werden mit gelöscht, wie im klassischen Backend. Nicht rückgängig zu machen.
- Detail (seit 17.12.2026, Schritt C3a2): Klick auf Kundennummer oder Nachname. Stammdaten, persönliche Daten, Kommentar und Freitextfelder bearbeiten; rechts Kennzahlen, Customer Streams und Standardadressen. Hat jemand anderes den Kunden inzwischen gespeichert, fragt die Seite, ob neu geladen oder überschrieben werden soll.
- Passwort: „Neues Passwort“ leer lassen behält das Passwort. „Passwort erzeugen“ füllt beide Felder und zeigt das Passwort einmal an. Mindestlänge wie in den Grundeinstellungen (Minimale Passwortlänge).
- Kundennummer: Vergibt der Shop die Nummern (Grundeinstellungen, Nummernkreise), ist das Feld nicht änderbar; ein Kunde ohne Nummer bekommt beim Speichern eine.
- Kunde anlegen: Schaltfläche in der Liste. Pflicht sind E-Mail-Adresse, Kundengruppe, Shop, Vor- und Nachname, Passwort und eine Adresse (Straße, PLZ, Ort, Land; weitere je nach Grundeinstellungen). Die Adresse wird Rechnungs- und Lieferadresse; Anrede und Name werden aus den persönlichen Daten übernommen, wenn sie in der Adresse leer bleiben. Es wird keine E-Mail an den Kunden versendet.
- Adressen (seit 17.12.2026, Schritt C3a3): Karte „Adressen“ auf der Detailseite. Adressen anlegen, bearbeiten und löschen, als Standard-Rechnungs- oder Lieferadresse setzen, Freitextfelder der Adresse. Standardadressen lassen sich nicht löschen; erst eine andere Adresse zum Standard machen. Beim Bearbeiten werden leer gelassene Felder geleert.
- Bestellungen (seit 17.12.2026, Schritt C3a4): Karte „Bestellungen“ auf der Detailseite. Oben der Umsatz je Monat (Standard: letzte zwölf Monate; Zeitraum mit „Von“/„Bis“ und „Anzeigen“; „Als Tabelle“ zeigt die Werte als Tabelle), darunter die Bestellungen mit Suche (Bestellnummer, Zahlungsart, Versandart, Betrag) und Sortierung. Das Symbol am Ende der Zeile öffnet die Bestellung im Bestellmodul des klassischen Backends. Bestellungen mit Status „Abgebrochen“ oder „Storniert / Abgelehnt“ erscheinen nicht; Beträge ohne Umrechnung der Währung. Braucht zusätzlich das Recht „order“ lesen.
- Aktionen (seit 17.12.2026, Schritt C3a5): Bei einem nach zu vielen Fehlversuchen gesperrten Konto steht unter den Stammdaten „Entsperren“. Bei einem Gast (Schnellbesteller) steht rechts „Kundenkonto erstellen“: Der Gast wird ein Kundenkonto und bekommt eine Kundennummer, wenn der Shop sie vergibt; es wird keine E-Mail versendet, ein Passwort vergibt der Kunde über „Passwort vergessen“ oder Sie setzen ein neues. Nutzt bereits ein anderes Kundenkonto die E-Mail-Adresse, kommt ein Hinweis. Beides braucht das Recht „customer“ bearbeiten.
- Zahlung (seit 17.12.2026, Schritt C3a7): Karte „Zahlung“ mit der Zahlungsart des Kunden. Bei SEPA erscheinen IBAN, BIC (je nach Grundeinstellung Pflicht oder optional), Bankname und „Rechnungsadresse in das Mandat übernehmen“, bei Lastschrift Kontoinhaber, Kontonummer, Bankleitzahl und Bankname. Zu jeder Zahlungsart bleiben die eigenen Bankdaten gespeichert. Eine falsche IBAN (Prüfziffer) oder ein ungültiger BIC wird am Feld angezeigt. Eine hier gesetzte Zahlungsart prüft die Risikoverwaltung nicht. Beim Anlegen ohne Auswahl gilt die Standard-Zahlungsart des Shops.
- Prüfung: Anders als im klassischen Backend prüft der Server beim Speichern (Pflichtfelder, E-Mail-Adresse gültig und nicht von einem anderen Kundenkonto belegt, Standardadressen). Fehler stehen am jeweiligen Feld.
- Als Kunde einloggen (seit 18.12.2026, Schritt C3a8): Schaltfläche „Als Kunde einloggen“ rechts unter „Weitere Informationen“. Öffnet den Shop des Kunden (seinen Sprach-Shop) in einem neuen Tab, angemeldet als dieser Kunde, z. B. um für ihn zu bestellen. Braucht das Recht „customer“ „Bestellung durchführen“ (perform_order); ohne das Recht erscheint die Schaltfläche nicht. Der Link gilt nur einmal und nur 60 Sekunden; danach zeigt der Shop „Der Anmeldelink ist ungültig oder abgelaufen“. Inaktive oder gesperrte Kundenkonten erst aktivieren bzw. entsperren. Blockiert der Browser den Tab, Pop-ups für das Backend erlauben. Jeder Vorgang steht im Backend-Log (Einstellungen > Logfile, Eintrag „Login as customer“) mit Backend-Benutzer, Kunde, Shop und Zeit. Das Passwort des Kunden wird nicht verwendet oder geändert. Die bisherige Sitzung im Shop-Tab (z. B. Warenkorb) wird dabei beendet.
- Die Customer Streams eines Kunden stehen rechts auf der Detailseite; ein Klick öffnet den Stream (siehe Customer Streams im neuen Backend).
- Abweichungen: Plugins, die über das Event `Shopware_Controllers_Backend_CustomerQuickView_listQuerySearchFields` weitere Suchfelder ergänzen, wirken in der neuen Liste nicht. Eine Elasticsearch-Suche nutzt die neue Liste nicht.
- Rechte: wie im klassischen Backend „customer“: lesen (Liste), Details, bearbeiten, anlegen, löschen. Adressen ändern braucht „bearbeiten“.
- Über die Admin-API: `GET /admin-api/v1/customers` usw. Einzelheiten: `docs/admin-api/customers.md`.

<a id="customer-streams-vorschau"></a>
### Customer Streams im neuen Backend

- Was: Customer Streams im neuen Backend unter „Customer Streams“ (Stand 17.12.2026, Schritt C3a6).
- Liste: Name mit Beschreibung, Art (dynamisch, statisch, eingefroren), Einfrierzeitpunkt, Anzahl Kunden und Newsletter-Empfänger; Suche und Sortierung; Löschen nach Bestätigung (die Zuordnung der Kunden geht verloren).
- „Kunden analysieren“: berechnet die Kennzahlen der noch nicht analysierten Kunden und indiziert danach alle dynamischen, nicht eingefrorenen Streams, jeweils in Schritten mit Fortschrittsanzeige. Daneben steht der Zeitpunkt der letzten Analyse. Die Seite muss dabei geöffnet bleiben.
- „Umsatz je Stream“: Tabelle mit dem Umsatz der letzten zwölf Monate je Stream und für Kunden ohne Stream. Ein Kunde in mehreren Streams zählt in jedem davon.
- Stream anlegen oder öffnen: Name, Beschreibung, „Statischer Stream“, bei statischen Streams Einfrieren ab Datum und Uhrzeit (nur in der Zukunft). Freitextfelder des Streams, falls angelegt.
- Bedingungen: „Bedingung hinzufügen“ bietet die 35 Bedingungen des klassischen Backends, gruppiert nach Kunde, Bestellungen und Artikel; jede Bedingung höchstens einmal. Ein Kunde gehört zum dynamischen Stream, wenn er alle Bedingungen erfüllt. Fehler stehen am jeweiligen Feld. Bedingungen aus Plugins zeigt die Seite als Hinweis; sie bleiben beim Speichern erhalten.
- Vorschau: zeigt die Kunden, auf die die Bedingungen im Formular zutreffen, auch ungespeichert, mit Sortierung und Seiten.
- Zugeordnete Kunden: Liste mit Suche. Bei dynamischen Streams berechnet „Stream indizieren“ die Zuordnung aus den gespeicherten Bedingungen neu (vorher speichern). Bei statischen Streams Kunden über die Kunden-ID zuordnen oder einzeln entfernen.
- „Bestellungen je Monat“: Säulendiagramm der Bestellungen der zugeordneten Kunden in den letzten zwölf Monaten; „Als Tabelle“ zeigt zusätzlich kleinsten und größten Betrag und den Durchschnittspreis eines Artikels. Ohne Bestellungen mit Status „Abgebrochen“, Beträge in der Standardwährung.
- Rechte: wie im klassischen Backend „customerstream“: lesen, speichern, löschen, Suchindex (Kunden analysieren), Diagramme.
- Über die Admin-API: `GET /admin-api/v1/customer-streams` usw. Einzelheiten: `docs/admin-api/customer-streams.md`.

<a id="bestellungen-vorschau"></a>
### Bestellungen im neuen Backend

- Was: Bestellübersicht und Bestellseite im neuen Backend unter „Bestellungen“ (Stand 18.12.2026, Schritte C3b1 bis C3b7).
- Liste: Bestellzeit, Bestellnummer, Kunde (mit Firma), Betrag in der Währung der Bestellung, Bestell- und Zahlungsstatus, Zahlungs- und Versandart, Shop; Sortierung und Seiten. Abgebrochene Bestellungen (Modul „Abbruch-Analyse“) stehen nicht in der Liste.
- Filter: Zeitraum (der Tag „bis“ zählt ganz mit), Bestell- und Zahlungsstatus, Zahlungs- und Versandart (inaktive sind gekennzeichnet), Shop, Kundengruppe, Land der Rechnungs- und der Lieferadresse, Hersteller und Artikelnummer der Positionen, Partner. Der Filter-Knopf zeigt, wie viele Filter gesetzt sind.
- Suche: Bestellnummer, Transaktions-ID, Kommentare, Kundennummer, E-Mail-Adresse, Name und Firma, Rechnungs- und Lieferadresse, Dokumentnummern.
- Klick auf eine Bestellung: Kunde (verlinkt, wenn das Kundenkonto noch besteht), E-Mail-Adresse, Transaktions-ID, Kommentare, Positionen mit Art, Menge, Preis, Steuersatz, Status und Lagerbestand, Dokumente mit Datum, Art, Nummer und Betrag. „Im klassischen Modul bearbeiten“ öffnet die Bestellung dort.
- Löschen: nach Bestätigung mit Positionen, Adressen, Lieferscheinen und Statusverlauf. Der Lagerbestand der Positionen wird zurückgebucht. Die PDF-Dateien der Lieferscheine werden mit gelöscht.
- Bestellungen mit Rechnung, Gutschrift, Stornorechnung oder einer eigenen Dokumentart lassen sich nicht löschen, weil diese Belege aufbewahrt werden müssen (GoBD). Die Meldung nennt die Dokumentnummern; solche Bestellungen stornieren statt löschen. Seit 31.12.2026 gilt das auch im klassischen Modul.
- Bestellung öffnen (Bestellnummer in der Liste oder „Bestellung öffnen“, Schritt C3b2): Angaben zur Bestellung (Bestellzeit, Betrag brutto und netto, Shop, Zahlungs- und Versandart, Transaktions-ID, Partner, Herkunft, gekürzte IP-Adresse, Gerät, zuletzt geändert), Kunde, Rechnungs- und Lieferadresse, Positionen und Dokumente, Statusverlauf.
- Auf der Bestellseite änderbar: „Bezahlt am“, Tracking-Code, Versandkosten brutto und netto, Steuersatz der Versandkosten (nicht bei anteiliger Steuerberechnung), Kommentar des Kunden, Ihr Kommentar an den Kunden (erscheint im Kundenkonto bei der Bestellung), interner Kommentar, Freitextfelder. Geänderte Versandkosten berechnen den Gesamtbetrag neu; brutto und netto werden nicht gegenseitig umgerechnet.
- Hat jemand die Bestellung inzwischen gespeichert, fragt die Seite: neu laden oder überschreiben.
- Status ändern (Schritt C3b3): „Status ändern“ auf der Bestellseite oder bei der gewählten Bestellung in der Liste; Bestell- und Zahlungsstatus wählen und speichern. Gibt es für den neuen Status eine E-Mail-Vorlage („Bestellstatus“ in den E-Mail-Vorlagen), öffnet sich danach der Entwurf der Statusmail. Der Statusverlauf hält fest, wer den Status geändert hat.
- Statusmail und andere Mails: Vorlage wählen (alle Dokument- und Statusvorlagen des Shops wie im klassischen Modul, dazu die im Mail-Modul selbst angelegten Vorlagen; diese bekommen die Bestellvariablen wie `{$sOrder}` und `{$sUser}`), Betreff, Text und HTML-Quelltext anpassen, HTML-Vorschau (ohne Skripte und externe Bilder), Dokumente der Bestellung anhängen; „Senden“ oder „Nicht senden“. Empfänger ist der Kunde der Bestellung, Absender der Shop, wie in der Vorlage. Mails ohne Statuswechsel über „E-Mail senden“ auf der Bestellseite. Ist in den Grundeinstellungen eine „Bestellstatus - Änderungen CC-Adresse“ gesetzt, erhält sie eine Blindkopie.
- Shop, Zahlungs- und Versandart, Adressen (Schritt C3b4): auf der Bestellseite änderbar, auch inaktive Zahlungs- und Versandarten. Gesamtbetrag und Versandkosten bleiben dabei unverändert; bei Bedarf die Versandkosten oben anpassen. Rechnungs- und Lieferadresse mit Freitextfeldern; geprüft wird wie bei Kundenadressen (Pflichtfelder laut Grundeinstellungen, Land, Bundesland). Die Änderung gilt nur für diese Bestellung, nicht für die Adressen im Kundenkonto. Gespeichert wird mit „Speichern“ zusammen mit den übrigen Feldern der Seite.
- Positionen (Schritt C3b5): auf der Bestellseite unter „Positionen und Dokumente“. „Position hinzufügen“ öffnet einen Dialog mit Artikelsuche (Nummer, Name oder Hersteller); ein gewählter Artikel füllt Nummer, Bezeichnung, Steuersatz und den Preis der Kundengruppe für die eingetragene Menge, auch Staffelpreise. Alle Werte bleiben änderbar; eine Nummer ohne Artikel ergibt eine freie Position (etwa eine Gebühr). Der Preis wird gespeichert, wie er im Feld steht: Wer die Menge später ändert, prüft den Preis selbst.
- Ändern über den Stift in der Zeile (Menge, Preis, Steuersatz, Positionsstatus, Freitextfelder); löschen über die Auswahlkästchen und „Löschen“, auch mehrere auf einmal. Lagerbestand und Beträge der Bestellung werden sofort angepasst; ungesicherte Eingaben oben auf der Seite bleiben erhalten.
- Dokumente (Schritt C3b6): auf der Bestellseite in der Karte „Dokumente“. Liste mit Datum, Art, Nummer, Betrag; Buchungsbelege sind mit „Beleg“ markiert. Je Dokument: öffnen (neuer Tab), herunterladen, per E-Mail senden (der Mail-Dialog öffnet sich mit dem Dokument als Anhang und, falls vorhanden, der E-Mail-Vorlage der Dokumentart, z. B. „document_invoice“), Lieferscheine löschen. Unter der Bestellliste lassen sich Dokumente öffnen.
- Dokument erzeugen: Dokumentart, Rechnungsnummer (Nummer der zugehörigen Rechnung, wird auf Lieferschein und Gutschrift angegeben), Datum auf dem Dokument (Standard heute), Lieferdatum, Rabattaktion oder Gutschein (mit freien individuellen Codes; ein Code wird dem Kunden zugeordnet und aufgedruckt), Netto, Dokumentkommentar (reiner Text, Zeilenumbrüche bleiben). „Vorschau“ zeigt das PDF in einem neuen Tab, ohne etwas zu speichern oder eine Nummer zu vergeben (ohne Code). „Erzeugen“ speichert das Dokument mit der nächsten Nummer des Nummernkreises der Dokumentart (Grundeinstellungen > Nummernkreise), wie im klassischen Modul. Aussehen und Texte kommen wie bisher aus den Dokumentvorlagen (Grundeinstellungen > Shopeinstellungen > PDF-Belegerstellung).
- Stornorechnung: bekommt eine eigene Nummer aus ihrem Nummernkreis und nennt die stornierte Rechnung. Ohne Angabe nimmt die Seite die neueste Rechnung der Bestellung; hat die Bestellung keine Rechnung, muss die Nummer eingetragen werden.
- Buchungsbelege bleiben unverändert erhalten (GoBD, § 147 AO, § 14b UStG): Rechnung, Gutschrift, Stornorechnung und eigene Dokumentarten lassen sich nicht löschen und nicht ein zweites Mal erzeugen. Seit 31.12.2026 gilt das auch im klassischen Modul und für Plugins. Korrektur einer Rechnung: Stornorechnung oder Gutschrift erzeugen. Mehrere Gutschriften zu einer Bestellung sind damit nicht möglich (zu verifizieren, ob das im Betrieb gebraucht wird).
- Lieferscheine: erneut erzeugen nach Rückfrage (gleiche Nummer, ersetzt die PDF-Datei); löschen nach Bestätigung, mit der PDF-Datei.
- Rechtlicher Hinweis: keine Rechtsberatung; die Einordnung eigener Dokumentarten als Buchungsbeleg ist eine vorsichtige Annahme des Projekts.
- Stapelverarbeitung (Schritt C3b7): in der Bestellliste Bestellungen mit den Kästchen wählen, dann „Stapelverarbeitung“. Wählbar: Bestellstatus, Zahlungsstatus, Dokument erzeugen (bei Lieferscheinen auch „vorhandene neu erzeugen“), E-Mail vorbereiten (Statusmail, sonst die Vorlage der Dokumentart, sonst die Standardvorlage), E-Mails sofort senden, Dokument anhängen, am Ende alle Dokumente als ein PDF. „Starten“ bearbeitet eine Bestellung nach der anderen mit Fortschrittsanzeige; „Anhalten“ stoppt nach der laufenden Bestellung, bereits bearbeitete bleiben gespeichert. Danach zeigt die Tabelle je Bestellung das Ergebnis; nicht gesendete E-Mails lassen sich einzeln ansehen, ändern und senden.
- Im Stapel gilt für Dokumente: Buchungsbelege, die schon vorhanden sind, bleiben unverändert (Ergebnis „Beleg vorhanden“). Eine Stornorechnung bekommt eine eigene Nummer und storniert die neueste Rechnung der jeweiligen Bestellung; Bestellungen ohne Rechnung melden „Keine Rechnung zum Stornieren“. Dokumente bekommen das Datum des Tages.
- Rechte für C3b7: Stapelverarbeitung mit „order“ bearbeiten; das PDF aller Dokumente mit „order“ lesen.
- Rechte: wie im klassischen Backend „order“: lesen (Liste, Bestellung, Positionen, Dokumente öffnen, Statusverlauf), bearbeiten (auch Positionen, Artikelsuche, Dokumente erzeugen und Vorschau), löschen; Dokumente löschen mit dem Recht „deleteDocument“.
- Für Plugin-Anbieter: Dokumente entstehen wie bisher über `Shopware_Components_Document`; die Ereignisse `Shopware_Models_Order_Document_Filter_Config`, `Shopware_Components_Document_Render_FilterHtml`, `…_FilterMpdfConfig` und `Shopware_Controllers_Order_OpenPdf_FilterName` laufen auch im neuen Backend. Neu: `renderHtml()` und `renderPdf(string $html)` liefern HTML bzw. PDF ohne Ausgabe; `render()` verhält sich unverändert. Hooks auf `Shopware_Controllers_Backend_Order::createDocumentAction` oder `deleteDocumentAction` greifen im neuen Backend nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/OrderDocumentController.php`, `engine/Nuevo5/AdminApi/Controller/OrderBatchController.php`, `engine/Nuevo5/AdminApi/Order/OrderDocuments.php`, `admin-app/src/features/orders/OrderDocuments.vue`, `admin-app/src/features/orders/OrderBatchDialog.vue`, `admin-app/src/features/cancelled-orders/CancelledOrdersView.vue`; erzeugt wird über `engine/Shopware/Components/Document.php`.
- Über die Admin-API: `GET /admin-api/v1/orders` usw. Einzelheiten: `docs/admin-api/orders.md`.
- Mehrere Stornorechnungen und Gutschriften zu einer Rechnung sind seit 01.01.2027 möglich, über „Storno oder Gutschrift“ in der Karte „Dokumente“ oder `POST /v1/orders/{id}/corrections`. Die Aussage oben, das gehe nicht, gilt nur noch für das Dokumentformular.
- Plugins erzeugen Belege weiter mit `Shopware_Components_Document`. Stornorechnung und Gutschrift bekommen dabei die Positionen der Rechnung, außer das Plugin ändert Mengen oder Beträge über `Shopware_Models_Order_Document_Filter_Parameters` oder setzt `_allowMultipleDocuments`. Gibt es schon eine, folgt `DocumentLockedException` mit dem Grund `corrected`. Passt der Betrag nicht zur Rechnung, weil deren Positionen nicht bekannt sind, folgt `CorrectionException`, ebenso bei einer Stornorechnung ohne Rechnung.
- Auf Rechnungen gleicht der Kern `amount`, `amount_netto`, `price` und `netto` der Versandkosten sowie Summen und Steuern an die gespeicherten Werte an, nur bei Rundungsdifferenzen. Von Plugins geänderte Werte und eigene Felder der Positionen bleiben.

<a id="artikel-vorschau"></a>

<a id="artikel-vorschau"></a>
### Artikel im neuen Backend

- Was: Artikelübersicht im neuen Backend unter „Artikel“ (Stand 19.12.2026, Schritt C3c1), wie „Artikel > Übersicht“ im klassischen Backend, und Artikelseite mit Stammdaten, Preisen, Kategorien, Bildern und Varianten (Schritte C3c2 bis C3c11, siehe unten), dazu erweiterter Filter und Massenbearbeitung (C3c12, siehe unten) sowie Zeilenbearbeitung und Freitextfelder als Spalten (C3c13, Stand 20.12.2026, siehe unten). Was fehlt (z. B. die geteilte Ansicht), bleibt im klassischen Backend (über das Stiftsymbol bzw. den Link auf der Seite).
- Zeilen: eine Zeile je Variante. Ohne „Varianten anzeigen“ nur Hauptvarianten (einfache Artikel und Standardvarianten); mit dem Schalter alle Varianten und die Spalte „Variante aktiv“.
- Spalten: Artikelnummer, Artikelname mit Variantentext (bei Varianten ohne eigenen Text die Namen der Optionen), Hersteller, aktiv, Preis (brutto, Kundengruppe „EK“ ab Menge 1, ohne Währung), Steuer, Lagerbestand (grün über null, sonst rot und fett), Info (ohne Bild, hat Varianten, ohne Kategorie). Über „Spalten“ zusätzlich ID, Pseudopreis, Mindestbestand, EAN, Herstellernummer, Abverkauf, hervorheben, angelegt am, Erscheinungsdatum; die Auswahl merkt sich der Browser.
- Suche: Artikelname, Artikelnummer, Hersteller.
- Filter: Hersteller, Kategorie (Namen eintippen, mindestens 2 Zeichen; Unterkategorien zählen mit), Steuer, „Mit Preisen der Kundengruppe“ (z. B. Händlerpreise), Lagerbestand höchstens (0 = nicht auf Lager), EAN, Herstellernummer, angelegt ab/bis, dazu Ja/Nein für aktiv, Variante aktiv, Abverkauf, hervorheben, Konfigurator-Artikel, mit Bild, mit Kategorie, mit Staffelpreisen. Der Filter-Knopf zeigt, wie viele Filter gesetzt sind.
- Die mitgelieferten Filter des klassischen Moduls nachbilden: „Abverkauf, nicht auf Lager“ = Abverkauf Ja und Lagerbestand höchstens 0; „Hauptartikel“ = Schalter aus; „Mit Staffelpreisen“, „Highlight“, „Konfigurator-Artikel“, „Ohne Kategorie“, „Artikel ohne Bilder“ über die Ja/Nein-Filter; „Artikel mit Händlerpreisen“ über die Kundengruppe. Filter auf Bewertungen, Eigenschaften, Konfiguratoroptionen und reguläre Ausdrücke gibt es nur im klassischen Modul.
- Abverkauf: geprüft wird die Einstellung der Variante, wie der Shop rechnet. Der mitgelieferte Filter des klassischen Moduls prüfte das Feld am Artikel; die Ergebnisse können bei Altdaten abweichen.
- Bearbeiten: Ein Klick auf eine Zeile oder den Namen öffnet die neue Artikelseite (bei Varianten ihren Artikel). Das Stiftsymbol öffnet den Artikel im klassischen Artikelmodul im neuen Backend. Es erscheint für jede Rolle, die Artikel lesen darf (Recht `article` / `read`, Entscheidung vom 19.12.2026); speichern kann im klassischen Modul nur, wer das Recht `article` / `save` hat. Die Liste braucht `articlelist` / `read`, Löschen `article` / `delete`.
- Löschen: Zeilen markieren, „Markierte löschen“, bestätigen (bis 100 auf einmal). Eine Hauptvariante löscht den ganzen Artikel mit allen Varianten, Preisen und Übersetzungen, eine andere Variante nur sich selbst, wie im klassischen Modul. Nicht rückgängig zu machen. Bestellungen bleiben unverändert (sie enthalten Nummer und Bezeichnung als Text).
- Rechte: Liste wie das Modul „Artikel > Übersicht“: „articlelist“ lesen. Löschen braucht „article“ löschen; anders als im klassischen Modul prüft das der Server.
- Nicht übernommen: Abfragesprache und gespeicherte Filter (ersetzt durch den erweiterten Filter mit Vorlagen, siehe [Erweiterter Filter und Massenbearbeitung](#artikel-massenbearbeitung)), geteilte Ansicht; Plugins, die Spalten über `SwagMultiEdit_Product_DqlHelper_getColumnsForProductListing_filterColumns` ergänzen, wirken in der neuen Liste nicht; keine Elasticsearch-Suche.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleController.php`, `admin-app/src/features/articles/ArticlesView.vue`, `admin-app/src/features/articles/articles.ts`.
- Über die Admin-API: `GET /admin-api/v1/articles` usw. Einzelheiten: `docs/admin-api/articles.md`.

<a id="artikelseite-vorschau"></a>
### Artikelseite: Stammdaten und Preise

- Was: Seite eines Artikels im neuen Backend (Stand 19.12.2026, Schritte C3c2 und C3c3), aufgerufen aus der Artikelübersicht oder über „Artikel anlegen“. Bearbeitet den Artikel und seine Hauptvariante; alles andere über „Im klassischen Modul öffnen“.
- Stammdaten: Name, Artikelnummer, Hersteller (auswählen oder neuen Namen eintippen; ein neuer Hersteller wird angelegt), zusätzlicher Text, Steuersatz, aktiv, hervorheben, EAN, Herstellernummer, angelegt am, Erscheinungsdatum, Pseudo-Verkäufe, Template, gesperrte Kundengruppen, Preisgruppe, E-Mail-Benachrichtigung.
- Artikelnummer: wird schon beim Tippen geprüft – eindeutig über alle Varianten, nur Buchstaben, Ziffern, „-“, „_“ und „.“ (Muster einstellbar über den Parameter `shopware.product.orderNumberRegex`). Neue Artikel bekommen die nächste Nummer aus dem Nummernkreis mit dem Präfix der Grundeinstellungen; der Nummernkreis rückt nur weiter, wenn diese Nummer gespeichert wird.
- Beschreibung: Kurzbeschreibung als Text, Beschreibung im HTML-Editor (mit Quelltextansicht), Meta-Titel, Keywords. Das HTML wird gespeichert, wie es ist.
- Lager und Versand: Lagerbestand, Mindestbestand, Abverkauf, versandkostenfrei, Lieferzeit, Mindest- und Maximalabnahme, Staffelung, Gewicht und Maße. Einkauf und Grundpreis: Einkaufspreis, Maßeinheit, Inhalt, Grundeinheit, Verpackungseinheit.
- Freitextfelder: wie in der Freitextfeld-Verwaltung für Artikel angelegt.
- „Aktiv“ gilt auch für die Hauptvariante, „Abverkauf“ auch für den Artikel, wie im klassischen Modul.
- Preise: ein Reiter je Kundengruppe, darin eine Tabelle mit „ab Menge“, „bis“ (ergibt sich aus der nächsten Zeile, die letzte ist „beliebig“), Preis, Pseudopreis, Rabatt %, Preis vorher. „Staffel hinzufügen“ hängt eine Zeile an; die erste Zeile beginnt immer bei 1. Preise brutto bei Kundengruppen mit „Bruttopreise eingeben“, sonst netto; unter dem Preis steht der jeweils andere Betrag. Rabatt und Preis einer Staffel rechnen sich gegen die erste Zeile. Gespeichert werden Nettopreise; bei einem Wechsel des Steuersatzes bleiben die Bruttopreise gleich.
- Kundengruppen ohne eigene Preise: Hinweis „Keine eigenen Preise – es gelten die Preise der Gruppe …“ und „Eigene Preise anlegen“ (übernimmt die Preise der Standardgruppe als Ausgangspunkt). Die Kundengruppe des Shops (meist „Shopkunden“) muss Preise haben.
- Fehler: erste Staffel nicht ab 1, Mengen nicht steigend, Preis 0 oder leer, Rabatt über 100 % werden sofort angezeigt; der Server prüft dasselbe.
- Hinweis statt Fehler: Ist eine höhere Staffel nicht günstiger als die Staffel davor, steht in der Zeile „Hinweis: nicht günstiger als die Staffel ab …“. Speichern geht trotzdem (im klassischen Modul war das gesperrt).
- Preishistorie: rechts der niedrigste Preis der letzten 30 Tage je Kundengruppe und Staffel, wie der Shop ihn nach § 11 PAngV anzeigt, und der Verlauf der Preise. Nur lesen. „noch unbekannt“, solange der Verlauf kürzer als 30 Tage ist.
- Duplizieren: kopiert den Artikel mit Hauptvariante, Preisen, Freitextfeldern, Kategorien, Bildern, Eigenschaften, Zubehör, ähnlichen Artikeln, Links, Downloads und Übersetzungen; Name mit „-Copy“, nächste Artikelnummer. Vorher speichern. Bei Artikeln mit Varianten erhält die Kopie einen eigenen Konfigurator und alle Varianten mit Preisen, Bestand, Freitextfeldern, Übersetzungen und Variantenbildern; die Variantennummern erhalten die neue Artikelnummer vorne (`SW10.1` wird `SW20.1`). Höchstens 10.000 Varianten. (Im klassischen Modul wird nur die Hauptvariante kopiert.)
- Gleichzeitiges Bearbeiten: Hat jemand anderes den Artikel inzwischen gespeichert, erscheint ein Hinweis mit „Neu laden“ und „Überschreiben“.
- Rechte: Lesen `article` / `read`, Speichern, Anlegen und Duplizieren `article` / `save` (wie im klassischen Modul). Ohne Speicherrecht ist die Seite nur lesbar.
- Nicht übernommen: verfügbar von/bis (wird vom Shop nicht ausgewertet). ESD und Statistik haben eigene Karten (C3c11, siehe unten). Kategorien, Bilder, Varianten, Eigenschaften, Cross-Selling, rechtliche Angaben, Übersetzungen, SEO und Vorschau im Shop: siehe unten.
- Für Plugin-Anbieter: Gespeichert wird über die Artikel-Ressource der REST-API; Doctrine-Ereignisse der Modelle (`Shopware\Models\Article\Article::postUpdate` usw.) laufen wie im klassischen Backend. Hooks auf `Shopware_Controllers_Backend_Article::saveAction` greifen auf der neuen Seite nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleDetailController.php`, `engine/Nuevo5/AdminApi/Form/ArticleInput.php`, `engine/Nuevo5/AdminApi/Form/ArticlePriceInput.php`, `admin-app/src/features/articles/ArticleDetailView.vue`, `admin-app/src/features/articles/articleDetail.ts`.
- Über die Admin-API: `GET`/`PUT /admin-api/v1/articles/{id}`, `POST /admin-api/v1/articles`, `POST /admin-api/v1/articles/{id}/duplicate`, `GET /admin-api/v1/articles/{id}/price-history` usw. Einzelheiten: `docs/admin-api/articles.md`.

<a id="artikel-varianten"></a>
### Artikelseite: Varianten und Konfigurator

- Was: Bereich „Varianten“ unten auf der Artikelseite im neuen Backend (Stand 19.12.2026, Schritt C3c6), wie der Reiter „Varianten“ im klassischen Artikelmodul.
- Konfigurator: Gruppen hinzufügen (vorhandene wählen oder neue anlegen), je Gruppe Optionen wählen oder neu anlegen. Reihenfolge der Gruppen mit den Pfeilen nach oben/unten, der Optionen mit den Pfeilen nach vorne/hinten. Die Reihenfolge gilt im ganzen Shop, Namen von Gruppen und Optionen ebenso (wie im klassischen Modul). Art des Konfigurators: Standard, Auswahl oder Bild. „Konfigurator speichern“ speichert Auswahl, Art, Abhängigkeiten und Aufpreise; die Varianten ändern sich erst beim Erzeugen.
- Gespeicherte Konfiguratoren: „Als Vorlage speichern“ (Name, unter „Konfigurator laden“ anbieten) und „Konfigurator laden“ (übernimmt Gruppen, Optionen und Art; vorhandene Varianten außer der Hauptvariante werden dafür nach Rückfrage gelöscht).
- Abhängigkeiten: „Wenn Option … dann nicht Option …“ – Kombinationen mit beiden Optionen werden nicht erzeugt.
- Aufpreise: Betrag (brutto oder netto) für Varianten mit allen gewählten Optionen. Er wird beim Erzeugen auf die Preise der Hauptvariante aufgeschlagen, nicht nachträglich auf vorhandene Varianten (wie im klassischen Modul).
- Varianten erzeugen: „Fehlende Varianten ergänzen“ oder „Alle Varianten neu erzeugen“ (vorhandene werden gelöscht, die Hauptvariante bleibt und erhält die erste Kombination). Wählbar, was neue Varianten von der Hauptvariante übernehmen: Bestand, Einstellungen (Gewicht, Maße, Lieferzeit, EAN …), Grundpreis, Einkaufspreis, Freitextfelder; Preise immer. Nummernschema mit `{mainDetail.number}`, `{n}` (Zähler, Pflicht) und `{options.name}`, Standard `{mainDetail.number}.{n}`; belegte Nummern werden übersprungen.
- Große Konfiguratoren: Die Seite zeigt vorher die Zahl der Kombinationen (abzüglich Abhängigkeiten und vorhandener Varianten). Ab 250 Kombinationen kommt eine Rückfrage, über 10.000 ist das Erzeugen gesperrt. Erzeugt wird in Schritten zu 50 mit Fortschrittsbalken; „Anhalten“ beendet nach dem laufenden Schritt, bereits erzeugte Varianten bleiben.
- Variantenliste: Nummer, Zusatztext, aktiv, Bestand, EAN und Lieferzeit direkt in der Zeile ändern, dann „Änderungen speichern“; bei einem Fehler wird nichts gespeichert und die Zeile zeigt den Fehler. „Ausgewählte bearbeiten“ setzt aktiv, Bestand, Lieferzeit oder Zusatztext für alle markierten Varianten. Der Preis (erste Staffel der Shopkunden) und das Stiftsymbol öffnen die Variante mit allen Feldern, Staffelpreisen je Kundengruppe (wie bei der Hauptvariante, mit denselben Prüfungen und Hinweisen) und Freitextfeldern.
- Hauptvariante: Stern-Symbol in der Zeile. Änderungen an der Hauptvariante gelten auch für die Artikelseite; sie lädt den Artikel neu, wenn dort nichts ungespeichert ist.
- Löschen: einzeln (Papierkorb), „Ausgewählte löschen“ oder „Alle Varianten löschen“ (außer der Hauptvariante), jeweils nach Rückfrage. Die Optionen bleiben im Konfigurator.
- „Nummern neu erzeugen“: alle Varianten außer der Hauptvariante bekommen nach ihrer Reihenfolge eine Nummer nach dem Schema; belegte Nummern werden gemeldet und nicht geändert.
- „Stammdaten übernehmen“: überträgt gewählte Daten der Hauptvariante (Einstellungen, Bestand, Preise, Grundpreis, Einkaufspreis, Freitextfelder, auf Wunsch Übersetzungen) auf ausgewählte oder alle Varianten.
- Rechte: Lesen `article` / `read`; Konfigurator, Erzeugen und Bearbeiten `article` / `save`; Löschen von Varianten `article` / `delete`. Ohne Speicherrecht ist der Bereich nur lesbar.
- Bilder je Variante: Neue Varianten erhalten die Bilder nach den Regeln im Bereich „Bilder“.
- Nicht übernommen: Sortieren per Ziehen, Löschen von Gruppen und Optionen (nur über die Admin-API).
- Für Plugin-Anbieter: Varianten werden über die Varianten-Ressource der REST-API angelegt, geändert und gelöscht; Doctrine-Ereignisse laufen wie im klassischen Backend. Das Ereignis `Shopware_Controllers_Article_CreateConfiguratorVariants_FilterData` wird beim Erzeugen je Variante ausgelöst, die Daten haben aber das Format der Varianten-Ressource (nicht das des Doctrine-Modells), `subject` ist der Controller der Admin-API. Hooks auf `Shopware_Controllers_Backend_Article` greifen im neuen Bereich nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleConfiguratorController.php`, `engine/Nuevo5/AdminApi/Controller/ArticleVariantController.php`, `engine/Nuevo5/AdminApi/Article/`, `admin-app/src/features/articles/components/VariantsTab.vue`, `admin-app/src/features/articles/articleVariants.ts`.
- Über die Admin-API: `/admin-api/v1/articles/configurator/…`, `/admin-api/v1/articles/{id}/configurator`, `/admin-api/v1/articles/{id}/variants…`. Einzelheiten: `docs/admin-api/article-variants.md`.
<a id="artikel-kategorien-bilder"></a>
### Artikelseite: Kategorien und Bilder

- Was: Karten „Kategorien“ und „Bilder“ auf der Artikelseite im neuen Backend (Stand 19.12.2026, Schritte C3c4 und C3c5), nur bei gespeicherten Artikeln. Jede Karte hat ihr eigenes „Speichern“ und „Verwerfen“; Änderungen an Stammdaten oder Preisen werden damit nicht gespeichert und umgekehrt.
- Kategorien: Liste der zugeordneten Kategorien mit Pfad und „Entfernen“. Zuordnen über die Suche (ab 2 Zeichen, Treffer mit Pfad) oder über den Kategoriebaum: Ebenen klappen per Pfeil auf und laden erst dann nach, große Ebenen mit „Weitere laden“.
- SEO-Kategorie je Shop: bestimmt den Pfad der Artikel-URL in diesem Shop. Wählbar sind nur zugeordnete Kategorien aus dem Kategoriebaum des Shops (Sprachshops: des Hauptshops). Wird eine Kategorie entfernt, entfällt auch ihre SEO-Zuordnung. Ohne Auswahl nimmt der Shop eine der Kategorien.
- Bilder hochladen: „Bilder hochladen“ oder Dateien auf die Karte ziehen. Die Dateien landen im Album „Artikel“ der Medienverwaltung mit deren Prüfungen (erlaubte Dateiarten, Upload-Limit des Servers); Vorschaubilder erzeugt der Shop. Als Artikelbild gehen nur Bilddateien, keine SVG oder PDF. Zugeordnet werden sie erst mit „Bilder speichern“.
- Dateityp: Der Inhalt jeder hochgeladenen Datei muss zur Endung passen (z. B. keine umbenannte HTML-Datei als `.jpg`); sonst meldet die Karte einen Fehler. Als Artikelbild gehen jpg, png, gif, webp, avif, bmp und tif; SVG nicht. Bei Downloads werden Bilder, PDF und ZIP genauso geprüft.
- Aus der Medienverwaltung wählen: Dialog mit Suche und Album, mehrere Bilder ankreuzen, „Ausgewählte hinzufügen“.
- Reihenfolge: Bild ziehen oder „Nach oben“/„Nach unten“ (auch per Tastatur; die neue Position wird Screenreadern angesagt). Die Reihenfolge ändert das Hauptbild nicht; „Als Hauptbild“ legt es fest (das erste Bild eines Artikels wird es von selbst).
- Alternativtext: Das Feld „Alternativtext (Beschreibung)“ ist der Text, den Screenreader im Shop vorlesen. Fehlt er, steht „Hinweis: Alternativtext fehlt“ am Bild und die Anzahl („2 ohne Alternativtext“) neben der Überschrift. Speichern geht trotzdem.
- Entfernen: nimmt das Bild nur vom Artikel; die Datei bleibt in der Medienverwaltung.
- Varianten: Bei Artikeln mit Varianten legt „Varianten“ fest, bei welchen Varianten das Bild erscheint: je Regel eine Option je Gruppe (z. B. „Farbe: Rot und Größe: L“); mehrere Regeln gelten mit „oder“. Ohne Regel gilt das Bild für alle Varianten.
- Vorschauen erscheinen nur bei Medienablage auf dem eigenen Server; bei externer Ablage (z. B. S3) steht „Keine Vorschau“.
- Gleichzeitiges Bearbeiten: wie bei den Stammdaten Hinweis mit „Neu laden“ und „Überschreiben“.
- Rechte: Lesen `article` / `read`, Speichern `article` / `save`. Bilder aus der Medienverwaltung wählen zusätzlich `mediamanager` / `read`, hochladen `mediamanager` / `upload`; fehlt das Recht, fehlt die Schaltfläche.
- Nicht übernommen: Bildbearbeitung und Freitextfelder der Bilder (klassisches Modul bzw. Medienverwaltung).
- Für Plugin-Anbieter: Gespeichert wird über die Artikel-Ressource der REST-API und die Doctrine-Modelle; die Tabelle `s_articles_categories_ro` pflegt der Kern. Hooks auf `Shopware_Controllers_Backend_Article::saveAction`, `saveMediaMappingAction` und `Shopware_Controllers_Backend_MediaManager::uploadAction` greifen auf der neuen Seite nicht; die Doctrine-Ereignisse der Modelle (Artikel, Bild, Medium) laufen wie dort.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleCategoryController.php`, `engine/Nuevo5/AdminApi/Controller/ArticleImageController.php`, `engine/Nuevo5/AdminApi/Form/ArticleCategoryInput.php`, `engine/Nuevo5/AdminApi/Form/ArticleImageInput.php`, `admin-app/src/features/articles/components/`.
- Über die Admin-API: `GET`/`PUT /admin-api/v1/articles/{id}/categories`, `GET`/`PUT /admin-api/v1/articles/{id}/images`, `GET`/`POST /admin-api/v1/articles/media`, `GET /admin-api/v1/articles/category-tree`, `GET /admin-api/v1/articles/category-search`. Einzelheiten: `docs/admin-api/articles.md`.

<a id="artikelseite-eigenschaften-crossselling-recht"></a>
### Artikelseite: Eigenschaften, Cross-Selling, Links, Downloads und rechtliche Angaben

- Was: drei weitere Karten auf der Artikelseite im neuen Backend (Stand 19.12.2026, Schritte C3c7 bis C3c9): „Eigenschaften“, „Cross-Selling, Links und Downloads“ und „Rechtliche Angaben“. Jede Karte hat einen eigenen Knopf „Speichern“ und speichert nur ihren Teil; „Verwerfen“ setzt die Karte auf den gespeicherten Stand zurück.
- Eigenschaften: Set wählen, dann je Eigenschaft Werte wählen oder einen neuen Wert eintippen und mit Enter übernehmen. Neue Werte werden erst beim Speichern angelegt (im klassischen Modul sofort). Gibt es den Text schon, wird der vorhandene Wert genommen. Die Werte erscheinen in der Reihenfolge des Shops (Sortierung der Gruppe). Wechselt die Gruppe, fallen beim Speichern die Werte der Eigenschaften weg, die nicht zur neuen Gruppe gehören; die Karte weist vorher darauf hin. Sets und Eigenschaften selbst werden im neuen Backend unter „Eigenschaften“ angelegt (seit 22.12.2026).
- Zubehör und ähnliche Artikel: Artikel per Nummer oder Name suchen und hinzufügen. „Gegenseitig“ ordnet diesen Artikel auch beim anderen Artikel zu; das Häkchen zeigt, ob die Zuordnung dort besteht. Häkchen entfernen löscht die Zuordnung beim anderen Artikel; eine Zeile entfernen lässt sie dort bestehen (wie im klassischen Modul). Nummer anklicken öffnet den anderen Artikel.
- Product Streams: per Suche hinzufügen, über das Kreuz entfernen. Sie erscheinen auf der Produktseite als weitere Reiter.
- Links: Bezeichnung, Adresse und „In neuem Fenster öffnen“. Erlaubt sind nur Adressen mit `http://` oder `https://` (entschieden am 19.12.2026); andere wie `javascript:` lehnen Seite und Server mit Fehler am Feld ab. Ältere Links mit anderer Adresse werden angezeigt und müssen vor dem nächsten Speichern korrigiert oder entfernt werden.
- Downloads: „Datei wählen“ öffnet die Medienverwaltung: Datei suchen und auswählen oder eine neue hochladen (Album „Dateien“, mit den Prüfungen der Medienverwaltung, z. B. gesperrte Dateiendungen). Ohne Bezeichnung zeigt der Shop den Dateinamen. Andere Pfade als Dateien der Medienverwaltung sind nicht möglich.
- Rechtliche Angaben: Produktkennung (Typ, Charge, Serien- oder Modellnummer) und Warn- und Sicherheitshinweise nach Art. 19 GPSR; Haltbarkeitsgarantie in Jahren (z. B. 5 oder 3,5; bei 2 Jahren oder weniger speichert die Karte mit einer Warnung, weil die gesetzliche Gewährleistung schon 2 Jahre beträgt und das Label nur für längere Garantien gilt) und Garantie-Label (Bild aus der Medienverwaltung). Die Felder sind dieselben Freitextfelder wie bisher und erscheinen deshalb nicht mehr in der Karte „Freitextfelder“. Seit 2026-12-20 zusätzlich „Hinweis zur Preisermäßigung“ bei verderblichen Waren (§ 11 Abs. 4 Nr. 2 PAngV, siehe „Niedrigster Preis der letzten 30 Tage“). Keine Rechtsberatung.
- Herstellerangaben: Name bzw. Handelsname, Anschrift, elektronische Adresse und ggf. verantwortliche Person in der EU gehören zum Hersteller und gelten für alle seine Artikel. Die Karte zeigt sie und verlinkt „Hersteller bearbeiten (klassisches Modul)“. Fehlen Pflichtangaben, nennt die Karte sie, mit derselben Prüfung wie die Übersicht „Artikel mit fehlenden Herstellerangaben“ (hier auch für inaktive Artikel). Das ist nur ein Hinweis; Speichern geht trotzdem.
- Hinweise: Label ohne Garantiedauer oder Garantiedauer ohne Label (der Shop zeigt dann nichts bzw. braucht die Dauer für den Alternativtext). Ist die Anzeige im Shop in den Grundeinstellungen ausgeschaltet, sagt die Karte das.
- Gleichzeitiges Bearbeiten: wie bei den Stammdaten; jede Karte prüft, ob der Artikel inzwischen gespeichert wurde, und bietet „Seite neu laden“ oder „Trotzdem speichern“. Nach dem Speichern einer Karte lassen sich die Stammdaten ohne Hinweis weiter speichern.
- Rechte: Lesen `article` / `read`, Speichern `article` / `save`. Dateien auswählen braucht zusätzlich „Medienverwaltung“ lesen, hochladen „Medienverwaltung“ hochladen.
- Nicht übernommen: Eigenschaften und rechtliche Angaben je Variante eines Variantenartikels (die Karten bearbeiten die Hauptvariante), Übersetzungen von Links, Downloads und Warnhinweisen (seit C3c10 in der Karte „Übersetzungen“, siehe unten), eigene Sortierung von Zubehör und Product Streams. Dafür bleibt „Im klassischen Modul öffnen“.
- Für Plugin-Anbieter: gespeichert wird über die Artikel-Ressource der REST-API (`filterGroupId`, `propertyValues`, `related`, `similar`, `links`, `downloads`, `relatedProductStreams`); Doctrine-Ereignisse der Modelle laufen wie dort. Hochladen über `Shopware\Models\Media\Media` wie die Medienverwaltung.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticlePropertyController.php`, `ArticleCrossSellingController.php`, `ArticleLegalController.php` (Dateiauswahl und Upload über `ArticleImageController.php`), `engine/Nuevo5/AdminApi/Article/ArticleTabWriter.php`, `admin-app/src/features/articles/components/`.
- Über die Admin-API: `GET`/`PUT /admin-api/v1/articles/{id}/properties`, `…/cross-selling`, `…/legal`, `GET /admin-api/v1/articles/media?type=any`, `POST /admin-api/v1/articles/media` mit `purpose=download` usw. Einzelheiten: `docs/admin-api/articles.md`, Abschnitt „Eigenschaften, Cross-Selling, Links, Downloads und rechtliche Angaben“.

<a id="artikelseite-uebersetzungen-seo-vorschau"></a>
### Artikelseite: Übersetzungen, SEO und Vorschau im Shop

- Was: zwei weitere Karten auf der Artikelseite im neuen Backend (Stand 19.12.2026, Schritt C3c10): „Übersetzungen“ und „SEO und Vorschau im Shop“.
- Übersetzungen: oben den Shop wählen (alle Shops außer dem Standard-Shop; Sprachshops stehen unter ihrem Hauptshop, „übersetzt“ zeigt, ob es schon eine Übersetzung gibt). Dann Artikelname, Beschreibung, Verpackungseinheit, Lieferzeit, Meta-Titel, Kurzbeschreibung (im Shop die Meta-Beschreibung), Keywords, übersetzbare Freitextfelder (z. B. Warnhinweise), Bezeichnungen von Links und Downloads und die Titel der Bilder eintragen. Unter jedem Feld steht das Original. Ein leeres Feld heißt: Der Shop zeigt das Original oder, wenn eingestellt, die Übersetzung des Ersatz-Shops (die Karte nennt ihn). „Speichern“ speichert die Texte dieses Shops.
- Welche Freitextfelder: die in der Freitextfeld-Verwaltung als „übersetzbar“ markierten Textfelder des Artikels.
- Varianten: Bei Variantenartikeln steht der Zusatztext der Hauptvariante bei den Texten; die übrigen Varianten stehen darunter in einer Tabelle (Zusatztext, Verpackungseinheit, Lieferzeit, übersetzbare Freitextfelder) mit Suche nach Nummer oder Zusatztext und eigenem Knopf „Variantentexte speichern“. Gespeichert werden die Zeilen der angezeigten Seite.
- Konfigurator-Gruppen und -Optionen: Bei Variantenartikeln stehen unten die Gruppen (Name, Beschreibung) und Optionen des Artikels mit eigenem Knopf „Konfigurator-Übersetzungen speichern“. Achtung: Gruppen und Optionen gelten für alle Artikel; die Übersetzung ändert sie überall, wo sie genutzt werden (die Karte nennt die Zahl der Artikel je Gruppe). Recht dafür wie beim Bearbeiten der Gruppen: `article` / `save`.
- Shop wechseln mit ungespeicherten Änderungen: Die Karte fragt, ob verworfen werden soll.
- Anders als im klassischen Modul: alle Texte eines Shops in einer Karte statt einzelner Übersetzungsfenster je Formular; Texte, die die Karte nicht zeigt (z. B. von Plugins), bleiben beim Speichern erhalten.
- SEO: je aktivem Shop die SEO-Adressen des Artikels (die gültige zuerst; ältere leiten weiter) und Name, Meta-Titel, Meta-Beschreibung und Keywords, wie der Shop sie zeigt, mit Herkunft (Übersetzung, Ersatz-Shop, Original) und Zeichenzahl. Nur lesen: Die Adressen entstehen bei der SEO-Aktualisierung des Shops (Einstellungen > Caches/Performance bzw. Cronjob), die Texte ändert man in den Stammdaten oder den Übersetzungen. Fehlt der Artikel in den Kategorien eines Shops, weist die Karte darauf hin; der Shop zeigt dort seine Fehlerseite.
- Vorschau im Shop: Shop wählen, „Vorschau im Shop“ öffnet den Artikel in einem neuen Tab. Der Link gilt einmal und 60 Sekunden, nur für diesen Artikel und Shop; niemand wird angemeldet. Auch inaktive Artikel lassen sich so ansehen; ohne Link bleiben sie verborgen. Bei inaktiven Artikeln funktionieren in der Vorschau Variantenwechsel und Warenkorb nicht; Neuladen der Seite zeigt den Hinweis „Vorschaulink ungültig“, dann einfach neu öffnen. Blockiert der Browser den Tab, Pop-ups für das Backend erlauben.
- Rechte: Lesen und Vorschau `article` / `read`, Speichern `article` / `save`. Die Vorschau gibt es nur mit Anmeldung im Backend, nicht mit einem Zugangsschlüssel.
- Nicht übernommen: Übersetzungen gespeicherter Konfiguratoren und der Freitextfelder von Bildern, Gruppen und Optionen. Dafür bleibt „Im klassischen Modul öffnen“.
- Protokoll: Jede Vorschau (Link erzeugt, gezeigt, abgewiesen) steht im Systemlog des Backends (Eintrag „Article preview“ mit Artikel, Shop und Backend-Benutzer).
- Für Plugin-Anbieter: gespeichert wird über `Shopware_Components_Translation` (Typen `article`, `variant`, `link`, `download`, `articleimage`, `configuratorgroup`, `configuratoroption`); die Zeit der Änderung des Artikels über die Artikel-Ressource. Die Produktabfrage des Shops (`ListProductQueryHelper`) hat ein optionales viertes Argument `ArticlePreviewScope`; Plugins, die den Dienst ersetzen, zeigen inaktive Artikel in der Vorschau nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleTranslationController.php`, `ArticleSeoController.php`, `engine/Nuevo5/Components/ArticlePreview/`, `engine/Nuevo5/Frontend/ArticlePreviewController.php`, `admin-app/src/features/articles/components/ArticleTranslationsTab.vue`, `ConfiguratorTranslations.vue`, `ArticleSeoTab.vue`.
- Über die Admin-API: `GET /admin-api/v1/articles/{id}/translations`, `GET`/`PUT …/translations/{shopId}`, `GET`/`PUT …/translations/{shopId}/variants`, `GET`/`PUT …/translations/{shopId}/configurator`, `GET …/seo`, `POST …/preview`. Einzelheiten: `docs/admin-api/articles.md`.
<a id="artikel-massenbearbeitung"></a>
### Artikelübersicht: erweiterter Filter und Massenbearbeitung

- Was: in „Artikel“ der „Erweiterte Filter“ (Filterbaukasten mit Vorlagen) und „Mehrere Artikel bearbeiten“ (Stand 19.12.2026, Schritt C3c12), statt Abfragesprache, gespeicherter Filter, „Mehrfachänderung“ und Sicherungen des klassischen Moduls.
- Erweiterter Filter: „Bedingung hinzufügen“, Feld wählen (Artikel, Variante, Preise, Freitextfelder), Vergleich und Wert. Oben wählen, ob alle oder mindestens eine Bedingung zutreffen müssen; „Gruppe hinzufügen“ für eine Untergruppe mit eigener Verknüpfung (z. B. „aktiv und (Lagerbestand höchstens 0 oder Abverkauf)“). „Filter anwenden“ übernimmt die Bedingungen in die Liste; sie gelten zusätzlich zu den Filtern und der Suche oben. Unvollständige Bedingungen werden nicht angewendet.
- Werte: Zahlen mit Komma oder Punkt; Preise je Kundengruppe ab Menge 1, so wie die Kundengruppe sie eingibt (brutto oder netto); „ist nicht gleich“, „enthält nicht“ und „ist keins von“ treffen auch Artikel ohne Wert; Kategorien mit mindestens 2 Zeichen suchen, Unterkategorien zählen mit.
- Vorlagen: „Als Vorlage speichern“ mit Namen, wahlweise für alle Benutzer sichtbar; über „Filtervorlage“ laden, „Vorlage ändern“ (übernimmt die aktuellen Bedingungen, Name, Sichtbarkeit) und „Vorlage löschen“. Private Vorlagen sieht nur, wer sie gespeichert hat. Die gespeicherten Filter des klassischen Moduls werden nicht übernommen.
- Massenbearbeitung: Knopf „Mehrere Artikel bearbeiten“, dann „Gewählte bearbeiten“ (markierte Zeilen) oder „Alle Treffer bearbeiten“ (alles, was Filter, Suche und erweiterter Filter zeigen; ohne „Varianten anzeigen“ nur Hauptvarianten). Änderungen hinzufügen: Feld, Änderung (setzen, erhöhen, senken, um Prozent, leeren, Kategorien hinzufügen oder entfernen), Wert. Artikelfelder (aktiv, hervorheben, Hersteller, Kategorien) gelten für den ganzen Artikel.
- Preise: je Kundengruppe; „setzen“ ändert den Preis ab Menge 1, erhöhen, senken und Prozent ändern alle Staffeln. Pflichtpreise bleiben Pflicht; Staffelpreise, die danach nicht niedriger als die vorige Staffel sind, werden als Hinweis gemeldet und trotzdem gespeichert. Preishistorie und niedrigster Preis (R7) laufen wie beim Speichern auf der Artikelseite mit.
- Ablauf: erst „Vorschau“ (Anzahl Zeilen und Artikel, erste Zeilen mit vorher → nachher), dann „Ausführen“. Es wird in Schritten von 20 Zeilen gespeichert, mit Fortschritt; „Anhalten“ hält nach dem laufenden Schritt an, „Fortsetzen“ macht weiter. Zeilen, die der Shop ablehnt, werden mit Grund gelistet; die übrigen werden trotzdem geändert.
- Rückgängig machen: jeder Lauf sichert die Werte vor der Änderung. „Rückgängig machen“ setzt die geänderten Zeilen in Schritten zurück; danach lässt sich der Lauf nicht mehr fortsetzen. Unter „Läufe“ stehen die letzten 50 Läufe zum Öffnen, Fortsetzen, Rückgängigmachen oder Löschen (gelöschte Läufe lassen sich nicht mehr zurücksetzen).
- Aufbewahrung: Läufe werden mit ihren Sicherungen nach 90 Tagen automatisch gelöscht (gerechnet ab dem Abschluss, bei nie abgeschlossenen ab dem Anlegen), danach ist kein Rückgängigmachen mehr möglich. Einstellen unter Grundeinstellungen > Weitere Einstellungen > Mehrfachänderung > „Läufe der Massenbearbeitung aufbewahren (Tage)“, 0 = nie löschen. Läufe, die gerade zurückgesetzt werden, bleiben. Gelöscht wird täglich vom Cronjob „Mass editing: delete old runs“; von Hand auf der Konsole `bin/console nuevo5:mass-edit:cleanup` (zeigt nur an) bzw. mit `--force` (löscht).
- Rechte wie im klassischen Modul „Artikel > Übersicht“: Filter und Vorschau mit „articlelist“ lesen; Vorlagen speichern „Filter anlegen“, ändern und für alle sichtbar machen „Filter bearbeiten“, löschen „Filter löschen“; Ausführen „Mehrfachänderung“, Rückgängig machen und Löschen von Läufen „Sicherungen“; Ausführen und Rückgängig machen zusätzlich „article“ speichern.
- Ohne das Recht „Mehrfachänderung“ (`doMultiEdit`) oder „Artikel“ „Speichern“ fehlen „Gewählte/Alle Treffer bearbeiten“; „Läufe“ bleibt mit „Sicherungen“ (`doBackup`) erreichbar, ohne beides fehlt der Knopf ganz (seit 20.12.2026); die Admin-API prüft weiter selbst. Das Freitextfeld „Preisermäßigung wegen Verderb oder Haltbarkeit: Hinweis“ lässt sich hier setzen oder leeren (höchstens 255 Zeichen); die übrigen rechtlichen Angaben bleiben der Artikelseite vorbehalten.
- Anders als im klassischen Modul: gespeichert wird jede Zeile über den Kern (wie auf der Artikelseite) statt mit einer Datenbank-Massenänderung, dadurch langsamer, aber mit allen Prüfungen und Ereignissen. Änderbar sind ausgewählte Felder statt aller Spalten; Preise ändern sich je Kundengruppe statt in allen. Läuft seit 20.12.2026 im Hintergrund weiter, auch wenn die Seite geschlossen wird (siehe [Hintergrundverarbeitung](#hintergrundverarbeitung)). Höchstens 50 000 Zeilen je Lauf, 1000 gewählte Zeilen, 20 Änderungen.
- Zeilenbearbeitung direkt in der Liste und Freitextfelder als Spalten: siehe [Zeilenbearbeitung und Freitextfelder als Spalten](#artikel-zeilenbearbeitung) (C3c13). Nicht übernommen: geteilte Ansicht; die Sicherungen des klassischen Moduls bleiben dort. Geplant als späterer Zusatz: Übernahme einfacher gespeicherter Filter des klassischen Moduls in Filtervorlagen.
- Für Plugin-Anbieter: Speichern über die Artikel- und Varianten-Ressource der REST-API (Doctrine-Ereignisse der Modelle laufen); die Ereignisse von `SwagMultiEdit`/`ArticleList` (z. B. `…_DqlHelper_…`) wirken hier nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Filter/`, `engine/Nuevo5/AdminApi/Article/ArticleFilterFields.php`, `ArticleMassEditor.php`, `MassEditOperations.php`, `engine/Nuevo5/AdminApi/Controller/ArticleFilterTemplateController.php`, `ArticleMassEditController.php`, `MassEditRunCleaner.php` (Aufbewahrung), `engine/Nuevo5/Commands/MassEditCleanupCommand.php`, `admin-app/src/components/FilterBuilder.vue`, `admin-app/src/features/articles/components/ArticleAdvancedFilter.vue`, `MassEditDialog.vue`, `MassEditRunsDialog.vue`.
- Über die Admin-API: `GET /admin-api/v1/articles?conditions=…`, `/admin-api/v1/articles/filter-fields`, `…/filter-templates`, `…/mass-edit/…`. Einzelheiten: `docs/admin-api/article-mass-edit.md`.

<a id="artikel-zeilenbearbeitung"></a>
### Artikelübersicht: Zeilenbearbeitung und Freitextfelder als Spalten

- Was: in „Artikel“ Werte direkt in der Zeile ändern und Freitextfelder als Spalten zeigen (Stand 20.12.2026, Schritt C3c13), wie „Artikel > Übersicht“ im klassischen Backend.
- Zeile bearbeiten: Symbol „Zeile bearbeiten“ am Ende der Zeile (statt Doppelklick im klassischen Modul). Die sichtbaren, änderbaren Spalten werden zu Eingabefeldern: Artikelnummer, Name, aktiv, Variante aktiv, Preis, Lagerbestand, dazu, wenn eingeblendet, Pseudopreis, Mindestbestand, EAN, Herstellernummer, Abverkauf, hervorheben, Erscheinungsdatum und Freitextfelder. Nicht änderbar: ID, Hersteller, Steuer, angelegt, Info; dafür die Artikelseite.
- Bedienung: Enter oder Haken speichert, Escape oder Kreuz verwirft; eine andere Zeile zu öffnen verwirft die offene. Der Fokus springt ins erste Feld, danach zurück auf das Symbol der Zeile; das Ergebnis wird für Screenreader angesagt. Fehler stehen am Feld (z. B. „Diese Artikelnummer ist schon vergeben.“).
- Preise: Preis und Pseudopreis der Kundengruppe „Shopkunden“ (EK) ab Menge 1, brutto wie in der Liste; gibt die Kundengruppe netto ein, wird umgerechnet. Pseudopreis leer lassen entfernt ihn.
- „Aktiv“ gilt für den ganzen Artikel (setzt wie auf der Artikelseite auch die Hauptvariante); „Variante aktiv“, Lager, Nummern und Erscheinungsdatum für die Variante der Zeile. Bei „Varianten anzeigen“ übernehmen die anderen Zeilen des Artikels Name, aktiv und hervorheben sofort.
- Gleichzeitiges Bearbeiten: Hat jemand den Artikel inzwischen gespeichert (Artikelseite, andere Zeile, Massenbearbeitung), erscheint ein Hinweis mit „Liste neu laden“ oder „Trotzdem speichern“.
- Gespeichert wird wie auf der Artikelseite über den Kern (mit Prüfungen, Preishistorie, Cache, Ereignissen), nicht direkt in der Datenbank wie im klassischen Modul.
- Rechte wie im klassischen Modul: „Artikel > Übersicht“ „Einzelnen Artikel bearbeiten“ (`articlelist` / `editSingleArticle`) und „Artikel“ „Speichern“ (`article` / `save`). Ohne eins davon fehlt das Symbol.
- Freitextfelder als Spalten: im Menü „Spalten“ unter „Freitextfelder“ wählen (alle, die die Freitextfeld-Verwaltung im Backend anzeigt; Auswahl bleibt im Browser gespeichert, bis 30). Spalten lassen sich sortieren; filtern über den erweiterten Filter. Langer Text und HTML werden gekürzt als Text gezeigt.
- Freitextfelder in der Zeilenbearbeitung: Text, Auswahl, Zahlen, Ja/Nein und Datum, sofern die Massenbearbeitung sie ändern darf; langer Text und HTML nur auf der Artikelseite.
- Für Plugin-Anbieter: Spalten, die Plugins im klassischen Modul über `SwagMultiEdit_Product_DqlHelper_getColumnsForProductListing_filterColumns` ergänzen, gibt es hier nicht. Gespeichert wird über die Artikel- und Varianten-Ressource (Doctrine-Ereignisse der Modelle laufen), die Ereignisse von `ArticleList::saveSingleEntity` wirken nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Article/ArticleRowEditor.php`, `ArticleMassEditor.php`, `engine/Nuevo5/AdminApi/Controller/ArticleRowController.php`, `ArticleController.php`, `admin-app/src/features/articles/articleRowEdit.ts`, `admin-app/src/features/articles/components/RowEditCell.vue`, `admin-app/src/features/articles/ArticlesView.vue`.
- Über die Admin-API: `PUT /admin-api/v1/articles/rows/{id}` (Variante der Zeile), `GET /admin-api/v1/articles?attributes=attr.attr1,…`. Einzelheiten: `docs/admin-api/article-mass-edit.md`, Abschnitt „Zeilenbearbeitung und Freitextfelder als Spalten (C3c13)“.

<a id="hintergrundverarbeitung"></a>
### Hintergrundverarbeitung (Massenbearbeitung, Import, Export)

- Was: Massenbearbeitungen, Importe und Exporte von Artikeln laufen auf dem Server weiter, auch wenn die Seite im Browser geschlossen wird (Stand 20.12.2026). Die Seite zeigt nur den Fortschritt; „Anhalten“ und „Fortsetzen“ bleiben.
- Voraussetzung: Der Cronjob „Background processing (mass editing, import, export)“ (`Nuevo5BackgroundRuns`, jede Minute) muss laufen, oder ein Worker. Ohne beides bleiben die Läufe stehen; das Backend zeigt dann einen Hinweis mit dem Zeitpunkt, zu dem zuletzt gearbeitet wurde.
- Cron einrichten (empfohlen): auf dem Server einen Cronjob für den Benutzer des Shops anlegen, der jede Minute die fälligen Cronjobs des Shops startet, z. B. mit `crontab -e`: `* * * * * cd /pfad/zum/shop && php bin/console sw:cron:run >/dev/null 2>&1` (Pfad und PHP-Aufruf an den Server anpassen; die PHP-Version muss die des Shops sein). Bei Hostern ohne `crontab` den Cron im Kundenmenü des Hosters einrichten. Ob dafür zusätzlich das mitgelieferte Plugin „Cron“ aktiv sein muss, ist zu verifizieren. Kontrolle: `bin/console sw:cron:list` zeigt den Eintrag `Nuevo5BackgroundRuns` mit nächster Ausführung; im Backend zeigt die Liste der Cronjobs dasselbe (Menüpfad zu verifizieren).
- Arbeitszeit je Aufruf: Grundeinstellungen > Weitere Einstellungen > „Hintergrundverarbeitung“ > „Arbeitszeit je Aufruf des Cronjobs (Sekunden)“, Standard 45. Unter 60 Sekunden lassen, damit sich die Aufrufe nicht stauen; höchstens `max_execution_time` von PHP auf der Konsole.
- Worker statt Cron (für große Shops, schneller): `bin/console nuevo5:runs:work` dauerhaft laufen lassen, z. B. mit Supervisor oder einem systemd-Dienst, der ihn bei Ende neu startet. Optionen: `--time=30` (Sekunden je Durchgang), `--max-runtime=3600` (endet danach, der Dienst startet neu), `--memory-limit=256` (MB), `--sleep=5` (Wartezeit ohne Arbeit), `--once` (ein Durchgang wie der Cronjob). Cron und Worker dürfen gleichzeitig eingerichtet sein; es arbeitet immer nur einer.
- Anhalten: „Anhalten“ beendet den laufenden Schritt und lässt den Lauf liegen; „Fortsetzen“ übergibt ihn wieder. Kann die Hintergrundverarbeitung einen Lauf nicht fortsetzen (z. B. weil ein Hersteller der Massenbearbeitung inzwischen gelöscht wurde), hält sie ihn an und das Backend nennt den Grund.
- Ein Export wird abgebrochen und gelöscht, wenn der Dialog vor dem Ende geschlossen wird.
- Für Plugin-Anbieter: weitere Arten von Läufen über das Interface `Nuevo5\AdminApi\Runs\BackgroundRunHandler` und das Tag `nuevo5.background_run_handler`, siehe `docs/backend/background-runs.md`.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Runs/`, `engine/Nuevo5/Commands/BackgroundRunsWorkCommand.php`, `engine/Nuevo5/AdminApi/Article/MassEditRuns.php`, `_sql/migrations/3181-background-runs.php`, `admin-app/src/backgroundRuns.ts`, `admin-app/src/components/BackgroundRunsHint.vue`.
- Über die Admin-API: `GET /admin-api/v1/background-runs/status`; `"background": true` beim Anlegen und an den Schritten, `POST …/pause`. Einzelheiten: `docs/admin-api/background-runs.md`.

<a id="artikel-import-export"></a>
### Import und Export von Artikeln (CSV, XLSX, Vorschau)

- Was: Artikel aus einer CSV- oder Excel-Datei (XLSX) anlegen und ändern, Artikel als Datei exportieren (Stand 20.12.2026, erste Stufe). Ersetzt das Plugin „Import/Export“ der shopware AG, das nicht mitgeliefert wird. Import: neues Backend, Menü „Artikel importieren“ (auch „Artikel“ > „Import/Export“). Export: „Artikel“ > „Import/Export“ > „Gewählte exportieren“ oder „Alle Treffer exportieren“ (Filter, Suche und erweiterter Filter gelten; ohne „Varianten anzeigen“ nur Hauptvarianten).
- Ablauf Import: 1. Datei wählen (die erste Zeile enthält die Spaltennamen), 2. Spalten den Feldern zuordnen (Vorschlag nach Spaltennamen, auch deutsch/englisch; Vorlage wählen oder speichern), Optionen, 3. Testlauf: jede Zeile wird wie auf der Artikelseite geprüft, ohne zu speichern; Ergebnis je Zeile „Neu“, „Geändert“ (mit vorher → nachher), „Unverändert“, „Fehler“ (Feld und Grund), „Übersprungen“, 4. „Jetzt importieren“ nach Bestätigung, mit Fortschritt und „Anhalten“. Testlauf und Import laufen im Hintergrund, siehe [Hintergrundverarbeitung](#hintergrundverarbeitung). Zeilen mit Fehlern werden übersprungen.
- Erkannt wird jeder Artikel an der Artikelnummer der Variante. Nur zugeordnete Spalten ändern etwas; leere Zellen ändern nichts (Option „Leere Zellen: Feld leeren“ leert Texte, EAN, Pseudopreis usw.).
- Felder: Artikelname, aktiv, hervorheben, Hersteller, Steuersatz (nur beim Anlegen), Kurzbeschreibung, Beschreibung, Keywords, Meta-Titel, Kategorien (IDs, getrennt durch `|`), Variante aktiv, Lagerbestand, Mindestbestand, Abverkauf, versandkostenfrei, Lieferzeit, Erscheinungsdatum, Gewicht, Einkaufspreis, EAN, Herstellernummer, Verpackungseinheit, Mindest-/Maximalabnahme, Staffelung, Preis und Pseudopreis je Kundengruppe, rechtliche Angaben (Produktkennung, Warnhinweise, Garantie in Jahren, Hinweis „schnell verderblich“) und Freitextfelder. An jedem Feld erklärt ein Info-Symbol Inhalt und Format.
- Preise: wie auf der Artikelseite (brutto oder netto je nach Kundengruppe); `19,99` oder Staffelpreise `1:19,99|10:17,99`. Die Liste ersetzt alle Staffeln der Kundengruppe; Pflichtpreise der Kundengruppen der Shops bleiben Pflicht.
- Neue Artikel: brauchen Artikelname, Hersteller, Steuersatz und die Preise der Kundengruppen der Shops; sie sind inaktiv, solange die Datei keine Spalte „Aktiv“ hat. Unbekannte Hersteller werden beim Anlegen erzeugt, bei bestehenden Artikeln sind sie ein Fehler.
- Varianten: jede Zeile ist eine Variante; Artikelfelder (Name, Beschreibungen, Hersteller, Kategorien, rechtliche Angaben) gelten für den ganzen Artikel und werden aus der ersten Zeile des Artikels genommen.
- Neue Varianten und Konfiguratoren: Spalten „Hauptartikelnummer“ (`mainNumber`) und „Variantenoptionen“ (`configurator`, z. B. `Farbe: Rot|Größe: XL`, je Gruppe eine Option).
  - Neuer Artikel mit Variantenoptionen: bekommt einen eigenen Konfigurator mit diesen Gruppen und Optionen; fehlende Gruppen und Optionen werden angelegt.
  - Unbekannte Artikelnummer mit Hauptartikelnummer: wird eine weitere Variante dieses Artikels. Die Hauptvariante darf weiter oben in derselben Datei angelegt werden. Je Gruppe des Konfigurators genau eine Option; eine Kombination, die es schon gibt, ist ein Fehler. Neue Optionen werden angelegt und in den Konfigurator aufgenommen.
  - Ohne Preisspalten erhält die neue Variante die Preise der Hauptvariante, ohne „Variante aktiv“ ist sie inaktiv. Artikelfelder in ihrer Zeile werden nicht übernommen (Hinweis im Testlauf).
  - Nicht über den Import: Optionen bestehender Varianten ändern, Gruppen hinzufügen, einem Artikel ohne Konfigurator einen geben, Konfiguratoren mehrerer Artikel ändern – dafür die Artikelseite (Reiter „Varianten“).
  - Beispiel: `number;mainNumber;configurator;name;supplier;tax;price.EK` mit den Zeilen `SHIRT;;Farbe: Rot|Größe: M;Shirt;Muster;19;19,99`, `SHIRT.2;SHIRT;Farbe: Blau|Größe: M;;;;` und `SHIRT.3;SHIRT;Farbe: Blau|Größe: L;;;;21,99`.
  - Der Export enthält beide Spalten; die Datei lässt sich geändert wieder einspielen.
- Eigenschaften: Spalten „Eigenschaftengruppe“ (`propertyGroup`, Name einer bestehenden Gruppe aus der Eigenschaftenverwaltung) und „Eigenschaften“ (`properties`, z. B. `Farbe: Rot|Farbe: Blau|Material: Baumwolle`; mehrere Werte einer Eigenschaft durch Wiederholen). Gelten für den ganzen Artikel (erste Zeile des Artikels). Die Liste ersetzt alle Werte des Artikels; fehlende Eigenschaften und Werte werden in der Gruppe angelegt, vorhandene in der Schreibweise des Shops genommen. „Rückgängig machen“ stellt die vorherigen Werte wieder her.
- Bilder: Spalte „Bilder“ (`images`), z. B. `media/image/schuh.jpg|schuh-seite.png`: die Bilder des Artikels in ihrer Reihenfolge, das erste ist das Vorschaubild. Je Bild der Pfad (wie im Export) oder der Dateiname aus der Medienverwaltung; gibt es den Dateinamen mehrmals, den Pfad angeben. Gilt für den ganzen Artikel (erste Zeile). Die Liste ersetzt die Bilder des Artikels, entfernte Bilder bleiben in der Medienverwaltung; „Rückgängig machen“ stellt die vorherigen Bilder wieder her. Bilder von Internetadressen (http/https) nur, wenn die Grundeinstellung „Bilder von Internetadressen laden“ (Formular „Artikel-Import und -Export“) eingeschaltet ist (Standard: aus). Der Shop lädt sie dann beim Import selbst: nur öffentliche Adressen, höchstens 3 Weiterleitungen, 20 Sekunden, Größe und Dateityp wie beim Hochladen; das Bild kommt ins Album „Artikel“. Bilder je Variante werden auf der Artikelseite festgelegt, nicht im Import.
- Rückgängig machen: mit „Sicherung anlegen“ (Standard) werden je Zeile die Werte vor der Änderung gespeichert; „Rückgängig machen“ schreibt sie zurück. Neu angelegte Artikel und Varianten bleiben. Importe und Sicherungen werden wie die Läufe der Massenbearbeitung nach deren Aufbewahrungsfrist gelöscht (Standard 90 Tage).
- Vorlagen und Beispieldatei: Zuordnung und Optionen unter einem Namen für alle Benutzer mit dem Recht zum Import; „Beispieldatei“ (XLSX oder CSV) enthält die Spalten der Vorlage bzw. die wichtigsten Spalten mit zwei Beispielzeilen. Eine Exportdatei lässt sich geändert direkt wieder importieren (die Spaltennamen sind die Feldnamen).
- Grenzen (Grundeinstellungen > Weitere Einstellungen > „Artikel-Import und -Export“): größte Datei (Standard 20 MB), Zeilen je Import und je Export (Standard je 10 000). Es gelten zusätzlich `upload_max_filesize` und `post_max_size` von PHP.
- Feste Grenzen für XLSX (seit 21.12.2026, unabhängig von den Grundeinstellungen; Fehler `size`): entpackter Inhalt höchstens das 20-Fache der größten Datei und höchstens 1 GB; jeder Teil der Datei wird höchstens bis zu der Größe gelesen, die im Inhaltsverzeichnis der Datei steht; höchstens 1 000 000 verschiedene Texte (Shared Strings) mit zusammen höchstens 64 MB bzw. einem Viertel von `memory_limit`; höchstens 8 MB Text je Zeile. Größere Tabellen als CSV importieren.
- Sicherheit: Formeln in Excel-Dateien werden nicht berechnet (Zelle mit Formel = Fehler). Texte, die mit `=`, `+`, `-`, `@` oder Tabulator beginnen, schreibt der Export mit einem führenden `'`, damit Tabellenprogramme sie nicht als Formel ausführen; der Import entfernt es wieder. Dateien liegen außerhalb des Web-Verzeichnisses in `var/nuevo5/article-import-export/` und werden gelöscht, sobald ihre Zeilen übernommen sind, Exporte nach einem Tag.
- Rechte: „Artikel > Übersicht“ „Import“ (`articlelist` / `import`, dazu „Artikel“ „Speichern“) und „Export“ (`articlelist` / `export`), in der Benutzerverwaltung zu vergeben (Migration 3180). Administratoren haben beide.
- Konsole: `bin/console nuevo5:article:import <Datei> [--template=<id>] [--mapping="number=Artikelnummer,inStock=Bestand"] [--dry-run]` (erst Testlauf, dann Import; mit `--dry-run` nur Testlauf) und `bin/console nuevo5:article:export <Datei.xlsx|.csv> [--fields=name,inStock,price.EK] [--main-only]`.
- Systemvoraussetzung: PHP-Erweiterungen `xmlreader` und `xmlwriter` (neu), `zip`.
- Große Dateien (seit 21.12.2026): Testlauf und Import arbeiten in Schritten zu höchstens 200 Zeilen. Je Schritt werden die Artikelnummern mit einer Abfrage geladen; Hersteller, Steuersätze, Kategorien und die Hauptartikelnummer eines Artikels werden je Schritt nur einmal abgefragt; die Ergebnisse eines Testlauf-Schritts werden in einer Transaktion geschrieben. Beim Import wird jede Zeile direkt nach dem Speichern als erledigt markiert, damit ein unterbrochener Schritt keine Zeile doppelt speichert; Werte, die eine gespeicherte Zeile ändern kann (Artikel, Hersteller), werden danach neu gelesen. Weiterhin je Zeile: die Prüfung und das Speichern über die Ressourcen der REST-API, Eigenschaften und Bilder.
- Mengentest: Workflow „Artikelimport Mengentest“ (`.github/workflows/import-volume.yml`, nur von Hand unter Actions > „Run workflow“, 10 000 oder 50 000 Zeilen) installiert einen Shop mit Demodaten und führt `.github/scripts/import-volume.sh` aus: Testlauf neuer Artikel, Anlegen und anschließendes Ändern aller Zeilen über `nuevo5:article:import`; Dauer je Zeile und Datenbankabfragen je Zeile (Zähler „Questions“ des Servers) stehen in der Zusammenfassung des Laufs. Lokal in einem Testshop: `MYSQL="mysql -uroot -p…" bash .github/scripts/import-volume.sh 10000` (legt Artikel mit dem Präfix `vol…` an; nicht in einem Produktivshop). Vor einem Release-Kandidaten mit beiden Größen auf `main` laufen lassen.
- Für Plugin-Anbieter: gespeichert wird über die Artikel- und Varianten-Ressource der REST-API (Doctrine-Ereignisse, Preishistorie, Cache wie auf der Artikelseite); eigene Ereignisse des Imports gibt es noch nicht.
- Fundstellen im Code: `engine/Nuevo5/AdminApi/ImportExport/`, `engine/Nuevo5/AdminApi/Controller/ArticleImportController.php`, `ArticleExportController.php`, `engine/Nuevo5/Commands/ArticleImportCommand.php`, `ArticleExportCommand.php`, `admin-app/src/features/article-import/ArticleImportView.vue`, `admin-app/src/features/articles/components/ArticleExportDialog.vue`, `admin-app/src/features/article-import/ImportExportHint.vue`.
- Über die Admin-API: `/admin-api/v1/articles/import-export/fields`, `/admin-api/v1/articles/import/…`, `/admin-api/v1/articles/export/…`. Einzelheiten: `docs/admin-api/article-import-export.md`.

<a id="artikelseite-esd-statistik"></a>
### Artikelseite: Download (ESD) und Statistik

- Was: zwei weitere Karten auf der Artikelseite im neuen Backend (Stand 19.12.2026, Schritt C3c11): „Download (ESD)“ und „Statistik“. Anders als die übrigen Karten speichert „Download (ESD)“ jede Aktion sofort, wie der Reiter „ESD“ im klassischen Modul.
- Download anlegen: „Variante als Download anlegen“, Variante wählen (bei vielen Varianten über die Suche), „Anlegen“. Je Variante gibt es einen Download.
- Datei: aus dem ESD-Ordner wählen oder hochladen. Der Ordner liegt im geschützten Dateibereich des Shops (Grundeinstellung „ESD-Key“), nicht im öffentlichen Web-Verzeichnis. Gibt es den Dateinamen schon, fragt die Karte: ersetzen, umbenennen (`name-1.zip`) oder abbrechen. Gesperrt sind wie im klassischen Modul ausführbare Dateien (`.php`, `.sh`, `.bat`, `.py` …) und Dateien ohne Endung. „Herunterladen“ lädt die gewählte Datei zur Kontrolle herunter. Fehlt eine Datei im Ordner, steht „Datei fehlt im ESD-Ordner“ in der Liste.
- Seriennummern: Schalter „Seriennummern verwalten“, dann „Speichern“. Seriennummern einfügen, eine je Zeile (aus einer Liste kopierbar), „Hinzufügen“; Leerzeilen, doppelte und schon vorhandene werden übergangen, die Karte nennt die Zahl. Mit Seriennummern folgt der Lagerbestand der Variante der Zahl der freien Seriennummern (wie im klassischen Modul).
- Seriennummern ansehen: aus Gründen der Vertraulichkeit erst nach „Seriennummern anzeigen“. Filter „Alle / Frei / Vergeben“, Suche nach Seriennummer oder Bestellnummer, Seiten zu 25. Vergebene zeigen die Bestellung (Link auf die Bestellung, wenn die Rolle Bestellungen lesen darf) und das Datum; die Kundin oder den Kunden zeigt die Liste nicht (im klassischen Modul die E-Mail-Adresse).
- Löschen: einzelne freie Seriennummern auswählen und „Ausgewählte löschen“ oder „Alle freien löschen“ (mit Rückfrage). Vergebene Seriennummern lassen sich nicht löschen (im klassischen Modul möglich).
- Knappe Seriennummern: Sind höchstens so viele frei wie in der Grundeinstellung „ESD-Min-Serials“ (Standard 5), zeigt die Karte einen Hinweis; der Shop schickt dann wie bisher bei jedem Kauf die Mail „sNOSERIALS“ an die ESD-Mailadresse bzw. die Shop-Adresse.
- Download entfernen: mit Rückfrage. Freie Seriennummern werden gelöscht, vergebene bleiben bei ihren Bestellungen. Haben Kunden den Download gekauft, nennt die Rückfrage die Zahl: Sie können ihn danach in ihrem Konto nicht mehr herunterladen.
- Statistik: Umsatz und verkaufte Menge des Artikels (alle Varianten) je Monat, Zeitraum frei wählbar (Standard die letzten zwölf Monate, höchstens 120 Monate). Umschalter „Brutto / Netto“, Säulendiagramm wie beim Kunden, „Als Tabelle“ zeigt alle Werte (auch für Screenreader). Gezählt werden die Bestellpositionen ohne Bestellungen mit Status „Abgebrochen“ oder „Storniert / Abgelehnt“, wie im klassischen Modul; Beträge in der Standardwährung.
- Unterschiede zum klassischen Modul: Die Statistik zeigt Monate statt einer Tagesliste und rechnet Netto- und Bruttobeträge aus dem Steuersatz der Position (dort wurden gespeicherte Brutto- und Nettopreise gemischt addiert, ohne Währungsumrechnung). Der Lagerbestand wird nur bei Downloads mit Seriennummern angepasst (dort auch ohne, dann auf 0).
- Rechte: Lesen (auch Seriennummern und Statistik) `article` / `read`, Ändern `article` / `save`. Ohne Leserecht sind Seriennummern nirgends sichtbar; sie werden nicht protokolliert.
- Für Plugin-Anbieter: gespeichert wird über die Doctrine-Modelle `Shopware\Models\Article\Esd`, `EsdSerial` und `Detail` wie im Ext-JS-Controller. Das Filterereignis `Shopware_Controllers_Backend_Article_UploadEsdFile_Filter_EsdFileUploadBlacklist` gilt auch für Uploads im neuen Backend (`subject` ist dort der Admin-API-Controller).
- Fundstellen im Code: `engine/Nuevo5/AdminApi/Controller/ArticleEsdController.php`, `ArticleStatisticController.php`, `engine/Nuevo5/AdminApi/Form/ArticleEsdInput.php`, `admin-app/src/features/articles/components/ArticleEsdTab.vue`, `ArticleStatisticTab.vue`, `admin-app/src/features/articles/articleEsd.ts`, `admin-app/src/features/articles/i18n/articleEsdStatistic.ts`; Diagramm `admin-app/src/components/SalesChart.vue` (aus C3a4).
- Über die Admin-API: `GET`/`POST /admin-api/v1/articles/{id}/esd`, `PUT`/`DELETE …/esd/{esdId}`, `GET`/`POST …/esd/{esdId}/serials`, `POST …/serials/delete`, `GET`/`POST /admin-api/v1/articles/esd-files`, `GET …/esd-files/download`, `GET /admin-api/v1/articles/{id}/statistic`; Beschreibung in `docs/admin-api/articles.md`.

<a id="rechte-im-klassischen-backend"></a>
### Rechte im klassischen Backend

- Seit: 21.12.2026.
- Was: Jede Funktion des klassischen Backends verlangt ein Recht des zugehörigen Moduls. Ohne das Recht meldet das Backend, dass die Berechtigung fehlt.
- Wen es betrifft: nur Rollen ohne „alle Rechte“. Administratoren merken nichts.
- Umstieg: Nach dem Update mit einem Benutzer jeder Rolle die täglichen Aufgaben durchgehen und fehlende Rechte ergänzen (*Einstellungen > Benutzerverwaltung > Regeln und Berechtigungen*).
- Neue Rechte, einmalig an alle Rollen vergeben, die die Funktion bisher nutzen konnten (Migration 3197):
  - `productstream` (`read`, `create`, `update`, `delete`): Product Streams.
  - `property` (`read`, `create`, `update`, `delete`): Eigenschaften.
  - `canceledorder` `update`: Mails an Kunden abgebrochener Bestellungen, Umwandeln in eine Bestellung.
- Vorhandene Rechte, die jetzt zusätzlich gebraucht werden:

| Funktion | Recht |
|---|---|
| Cache leeren, Themes neu kompilieren | `performance` `clear` (Einstellungen: `update`) |
| Suchindex, SEO-Adressen, Topseller, „Kunden kauften auch“ neu aufbauen | `performance` `update` |
| Freitextfeld-Verwaltung | `attributes` `read` bzw. `update` |
| Filter und Sortierungen (Grundeinstellungen) | `config`; Lesen auch mit `category` `read` |
| Einträge der Grundeinstellungen anlegen, ändern, löschen | `config` `create`, `update`, `delete` |
| Plugins installieren, hochladen, aktualisieren | `pluginmanager` `install`, `upload`, `update` |
| Dateien der Medienverwaltung umbenennen, verschieben | `mediamanager` `update` |
| Kundenkonto eines Partners anzeigen, auswählen | zusätzlich `customer` `read` oder `detail` bzw. `order` `read` |
| Einkaufswelten und Vorlagen speichern, importieren | `emotion` `create` bzw. `update` |
| Bewertungen freigeben, beantworten | `vote` `accept` bzw. `comment` |
| Bestellmails und Belege | `order` `update` |
| Widgets der Startseite | jeweiliges Recht unter `widgets` |

- Anlegen und Ändern sind getrennt: Wer nur `update` hat, kann vorhandene Datensätze ändern, aber keine neuen anlegen.
- Benutzerverwaltung: Vergeben lassen sich nur Rechte, die der angemeldete Benutzer selbst hat. Eine Rolle zuweisen und Benutzer mit dieser Rolle ändern, entsperren oder löschen kann nur, wer alle Rechte dieser Rolle hat; Rechte einer übergeordneten Rolle zählen mit. Rollen mit allen Rechten ändert nur ein Benutzer mit allen Rechten. Eine Ressource löschen kann nur, wer alle ihre Rechte hat.
- Suche in Auswahlfeldern, Freitextfelder und Übersetzungen (auch die der Freitextfelder): Es zählt das Recht des Moduls, zu dem die Daten gehören. Artikel, Kategorien, Shops und andere Stammdaten für Auswahlfelder bleiben für alle Benutzer lesbar. Daten von Plugins sind nicht eingeschränkt.
- Ohne Anmeldung erreichbar bleiben Anmeldung, Cronjob-, Newsletter- und Export-Adressen.
- Hochgeladene ZIP-Dateien (Plugins, Themes, Einkaufswelten): Alle Pfade müssen im Verzeichnis des Plugins oder Themes liegen; sonst wird die Datei abgelehnt.
- Für Plugin-Hersteller: `initAcl()` und `addAclPermission()` funktionieren unverändert. Aktionen ohne Regel verlangen wie bisher `read` der Ressource des Controllers, sofern es die Ressource gibt. Neue Hilfsmethoden in `Shopware_Controllers_Backend_ExtJs`:
  - `addAclPermissions('update', ['save', 'move'])`: ein Recht für mehrere Aktionen, dritter Parameter: andere Ressource.
  - `addAclPermissionAnyOf([['order', 'read'], ['customer', 'read']], ['getList'])`: eines der Rechte genügt.
  - `allowForSignedInUsers(['get'])`: jeder angemeldete Benutzer.
  - `denyUnlessAllowed('update', 'order')`: Prüfung in der Aktion, wenn das Recht vom Datensatz abhängt.
- Fehlt das Recht, antwortet das Backend mit HTTP 403; 401 bedeutet, dass die Anmeldung abgelaufen ist.
- Entwicklung: `tests/Unit/Controllers/Backend/ActionRulesCoverageTest.php` verlangt für jede Aktion des Kerns eine Regel.
- Dateien: `engine/Nuevo5/Components/Acl/ActionRules.php`, `EntityAccess.php`, `RoleRights.php`, `engine/Nuevo5/Components/Filesystem/ZipEntries.php`, `engine/Shopware/Controllers/Backend/ExtJs.php`; Tests `tests/Functional/Controllers/Backend/BackendAccessTest.php`, `BackendDataKeptTest.php`.
- Stand 23.12.2026: `productstream` und `property` behalten nur Rollen, die auch ein Recht für `article`, `articlelist` oder `category` haben (Migration 3226). Andere Rollen, z. B. nur für Einkaufswelten, bekommen sie bei Bedarf von Hand.

<a id="freitextfelder"></a>
### Freitextfelder im neuen Backend

- Was: Die Admin-API beschreibt die Freitextfelder einer Tabelle, z. B. Artikel oder Bestellungen (Stand 17.12.2026, Schritt C2c). Die Formulare der Module im neuen Backend zeigen sie, sobald die Module umgestellt sind (C3).
- Welche Felder: alle, die in der Freitextfeld-Verwaltung angelegt und „im Backend anzeigen“ markiert sind, in der dort eingestellten Reihenfolge. „Nur lesbar“ markierte Felder werden angezeigt, aber nicht bearbeitet.
- Sprache: Bezeichnungen und Hilfetexte in der Sprache des Benutzers, wenn dafür Textbausteine gepflegt sind (Namespace `backend/attribute_columns`), sonst wie in der Freitextfeld-Verwaltung angegeben.
- Verwaltung: „Freitextfelder verwalten“ im Kapitel Betreiberinnen und Betreiber. Nur im klassischen Backend auszufüllen sind Auswahlfelder, deren Datensätze das neue Backend noch nicht suchen kann; das Formular nennt sie.
- Rechte: wie im klassischen Backend darf jeder angemeldete Backend-Benutzer die Beschreibungen lesen; die Werte gehören zu den Datensätzen und deren Rechten.
- Über die Admin-API: `GET /admin-api/v1/attributes/{tabelle}`, z. B. `s_articles_attributes`. Einzelheiten: `docs/admin-api/attributes.md`.

<a id="admin-api"></a>
### Admin-API

- Was: Schnittstelle des neuen Backends unter `https://<shop>/admin-api/v1/` (Stand 17.12.2026, Schritt C1a): Anmeldung, Abmeldung, angemeldeter Benutzer, Menü. Weitere Bereiche folgen mit den Modulwellen. Die bisherige REST-API unter `/api/` bleibt unverändert.
- Anmeldung: mit Benutzer und Passwort des Backends. Wer sich über die Admin-API anmeldet, ist auch im bisherigen Backend angemeldet, und umgekehrt; Abmelden beendet beides.
- Gemeinsame Sitzung: Tabelle `s_core_sessions_backend`, für beide Backends derselbe Speicher-Handler (`Shopware\Components\Session\PdoSessionHandler`). Fehler 500 mit „Unknown column 'sess_lifetime'“ beim Öffnen von `/admin/` (Admin-App blieb weiß) ist seit 18.12.2026 behoben.
- Rechte: die Rollen der Benutzerverwaltung gelten unverändert.
- Pfad ändern: in `config.php` unter `'admin' => ['path' => …, 'api_path' => …]`. Ein eigener Pfad verringert automatisierte Anmeldeversuche, ersetzt aber kein sicheres Passwort.
- Für Plugin-Hersteller: eigene Endpunkte mit dem DI-Tag `nuevo5.admin_api.controller`; alle Routen zeigt `bin/console nuevo5:admin-api:routes`.
- Einzelheiten: `docs/admin-api/README.md` (Grundlagen, Liste der Seiten je Modul), `docs/admin-api/plugins.md`, `docs/admin-api/openapi.yaml`.

<a id="barrierefreiheit-aenderungen-fuer-themes-und-plugins"></a>

### Barrierefreiheit: Änderungen für Themes und Plugins

- Seit 2026-12-18 (Roadmap R5). Betrifft Themes und Plugins, die Templates von Bare überschreiben oder per CSS/JavaScript auf die Navigation zugreifen.
- `role="menubar"`, `role="menu"` und `role="menuitem"` sind aus den Navigationslisten entfernt (Hauptmenü, Shop-Navigation, Top-Bar, Fußzeile, Brotkrumen, Seitenleiste, Vergleich, Service-Menü, Kategorie- und Shopseiten-Widgets), ebenso `aria-haspopup` an der Suche, am Vergleich und am Service-Menü. CSS-Selektoren auf `[role="menuitem"]` greifen nicht mehr; Klassen sind unverändert. Eigene Templates sollten Linklisten ebenfalls ohne Menürollen ausgeben.
- Neuer Block `frontend_index_skip_link` in `frontend/index/index.tpl` (direkt nach `frontend_index_after_body`); der Inhaltsbereich `div.content--wrapper` hat jetzt `id="content"`. Themes, die `frontend_index_content_wrapper` überschreiben, sollten das Sprungziel `id="content"` beibehalten.
- Service-Menü der Top-Bar: Text und Symbol stehen in `button.entry--service-toggle` (mit `aria-expanded`). Das jQuery-Plugin `swDropdownMenu` setzt `aria-expanded` am ersten Element mit diesem Attribut innerhalb des Menüs und schließt mit Escape; neue Methoden `updateExpanded()` und `onKeyDown()`.
- Auswahlfelder haben `aria-label`; wer die Blöcke überschreibt, sollte das Attribut oder ein `<label for>` übernehmen.
- Formulare aus „Inhalte > Formulare“ (`Shopware_Controllers_Frontend_Forms::_createInputElement()`): Auswahlfelder und Kontrollkästchen haben `aria-label` mit der Feldbeschriftung (ohne HTML); jedes Optionsfeld steht jetzt in einem eigenen `<label>` (`<label><input type="radio" …> Wert</label>`). Eigene Styles für `.forms--inner-form input[type=radio]` prüfen.
- Such-Schaltfläche (`shop-navigation.tpl`), Merken-Schaltfläche im Listing (`product-actions.tpl`) und Warenkorb-Link (`widgets/checkout/info.tpl`) haben kein `aria-label` mehr; der Name ergibt sich aus dem sichtbaren Text bzw. dem `title`. `.cart--display` ist visuell verborgen (Klasse unverändert, nicht mehr `display: none`).
- Neue Textbausteine im Namespace `frontend/index/index`: `IndexSkipToContent`, `IndexLanguageSelectLabel`, `IndexCurrencySelectLabel`.
- Eingabezweck (WCAG 1.3.5, seit 21.12.2026): Registrierung, Adressformular und Profil haben vollständige `autocomplete`-Token. Neu: Land (`country-name`) und Bundesland (`address-level1`) je Rechnungs- bzw. Lieferadresse, Geburtstag (`bday` bzw. `bday-day`, `bday-month`, `bday-year`), Wiederholung der E-Mail-Adresse im Profil (`email`). Das Feld „Titel“ hatte das ungültige Token `title`, jetzt `honorific-prefix`. Gutschein- und Artikelnummernfeld im Warenkorb und auf der Bestätigungsseite: `autocomplete="off"` (keine fremden Vorschläge). Kein Token: Kundentyp, Anrede, USt-IdNr. (dafür gibt es keinen Standardwert).
- Felder nur mit Platzhalter (WCAG 1.3.1 und 3.3.2, seit 21.12.2026): Blog-Kommentar (Name, E-Mail, Zusammenfassung, Kommentar), „Artikel weiterempfehlen“ (vier Felder), Benachrichtigung bei Lieferbarkeit und Gutscheinfeld der Bestellbestätigung haben ein `aria-label` mit dem Text des Platzhalters (ohne Pflichtfeld-Stern); die Benachrichtigung zusätzlich `autocomplete="email"`, das Gutscheinfeld `autocomplete="off"`. Der automatische axe-Test findet diese Fälle nicht, weil axe einen Platzhalter als Namen gelten lässt; gefunden mit der Prüfung des Umstiegs-Checks („Eingabefelder ohne Label“). Für eigene Themes: Felder brauchen ein Label oder `aria-label`, der Platzhalter allein reicht nicht.
- `inputmode`: E-Mail- und Telefonfelder öffnen über `type="email"` bzw. `type="tel"` bereits die passende Bildschirmtastatur. Die Postleitzahl bekommt bewusst kein `inputmode="numeric"`, weil Postleitzahlen z. B. im Vereinigten Königreich, in den Niederlanden oder Kanada Buchstaben enthalten. Wer Templates überschreibt (`frontend/register/*_fieldset.tpl`, `frontend/address/form.tpl`, `frontend/account/profile.tpl`), sollte die Attribute übernehmen.
- Seit 25.12.2026: `$.a11y.setFieldError($field, message)` und `$.a11y.clearFieldError($field)` setzen und entfernen einen Fehlertext am Feld (`{id}--error`, `aria-invalid`, `aria-describedby`); Datei `jquery.accessibility-forms.js`. Eigene Prüfungen in Plugins können sie nutzen.
- `swDatePicker`: Das sichtbare Feld ist eine `combobox` mit Dialog; neue Option `ariaDateFormat` für den vorgelesenen Tag. Namen, Optionen und Ereignisse des Plugins sind unverändert.
- `swAutoSubmit`: Ändern Pfeiltasten ein geschlossenes Auswahlfeld, folgt das Absenden erst mit Enter oder beim Verlassen. Das Ereignis `change` kommt wie bisher.
- `.column--label` in Warenkorb und Bestellungen ist ab Tablet-Breite nicht mehr `display: none`, sondern nur optisch verborgen. Eigene Themes, die das Element einblenden, überschreiben auch `position`, `clip`, Breite und Höhe.
- Seit 25.12.2026 (R5, Inhalte): Blöcke, Klassen, Namen und Optionen der jQuery-Plugins und ihre Ereignisse sind unverändert. Neu sind Attribute und Hilfsfunktionen in `jquery.accessibility-content.js`:
  - `$.a11y.button($el, name)` macht ein Element zur Schaltfläche (Rolle, Tabulator, Eingabetaste, Leertaste), `$.a11y.removeButton($el)` nimmt es zurück.
  - `$.a11y.pauseControl($el, { start, stop })` ergänzt die Schaltfläche zum Anhalten, `$.a11y.prefersReducedMotion()` fragt die Einstellung ab.
  - `$.a11y.format(key, values, fallback)` setzt Werte in einen Text aus `window.a11ySnippets` ein.
- Eigene Vorlagen: Der Inhaltsbereich `div#content` in `frontend/index/index.tpl` hat jetzt `role="main"`; ein eigenes `<main>` darin entfernen. Navigationen haben ein `aria-label`. Überschriften aus `<div>` tragen `role="heading" aria-level="2"`.
- Vergleich in der Top-Bar: Text und Anzahl stehen in `button.entry--compare-toggle`. Eigene Styles für den Text darin prüfen.
- Sitemap: Einträge sind `li.sitemap--navigation-entry` statt einzelner `ul` mit dieser Klasse; Unterebenen stehen wie bisher in `ul.sitemap--navigation-entry-inner`.
- Trigger von `swCollapsePanel` mit einem Link `href="#"` darin: Der Link trägt `role="button"` und `aria-expanded`, sonst der Trigger selbst.
- Blog-Kommentar: sichtbare Beschriftungen statt Platzhaltern, Fehlertexte am Feld. Das Auswahlfeld der Bewertung steht in einem eigenen `div.select-field` innerhalb von `.blog--comments-voting`.
- `$.modal.open(…, { label: '…' })` gibt Fenstern ohne Titel einen Namen.
- Seit 26.12.2026 stehen die Standardtexte der Skripte in `src/js/jquery.accessibility-texts.js`. Im HTML gibt `frontend/index/index.tpl` nur Texte aus, die davon abweichen (Modifier `accessibility_texts`). `window.a11ySnippets` ist vollständig, sobald die Skripte des Themes geladen sind (`document.asyncReady`); `$.a11y.snippet()` und `$.a11y.format()` sind unverändert. Gibt ein Theme `a11ySnippets` selbst aus oder überschreibt es den Block `frontend_index_header_javascript_inline` ohne diese Texte, ergänzt das Skript nichts; es bleibt wie bisher.

### Risikoregeln für das neue Backend

- Eigene Risikoregeln laufen weiter über `Shopware_Modules_Admin_Execute_Risk_Rule_sRisk<NAME>`. Mit dem Service-Tag `nuevo5.admin_api.risk_rule_provider` (`Nuevo5\AdminApi\Payment\RiskRuleProvider`) sind sie im neuen Backend wählbar, siehe `docs/backend/payment-methods.md`.

### Plugins hochladen: was geprüft wird

- Die ZIP-Datei enthält genau einen Ordner mit dem technischen Namen des Plugins. Verknüpfungen und Pfade nach außen werden abgelehnt.
- Neues Format: Klasse `<Name>\<Name>` in `<Name>/<Name>.php`, dazu `plugin.xml` mit Version, Hersteller und Mindest-/Höchstversion. Altes Format: `Frontend|Backend|Core/<Name>/Bootstrap.php`.
- PHP-Dateien müssen mit der PHP-Version des Servers lesbar sein. Fehler in `vendor` und ähnlichen Ordnern sind nur ein Hinweis.
- Meldungen von `install()`, `update()` und den übrigen Methoden erscheinen als reiner Text; HTML wird entfernt. Fehler als Ausnahme mit verständlichem Text werfen, nicht mit `exit` enden.
- Erweiterungspunkte für Paketquellen und Lizenzzustand: `docs/backend/plugin-management.md`.

### Themes im neuen Backend

- `Theme.php` braucht für den Upload einen festen Text in `$extend` und die Klasse `Shopware\Themes\<Ordner>\Theme`. Die ZIP-Datei enthält genau einen Ordner mit diesem Namen.
- Alle Felder aus `createConfig()` erscheinen auch im neuen Backend. Erweiterungen des Ext-JS-Fensters gibt es nur im klassischen Modul.
- Die Ereignisse `Shopware_Theme_Listing_Loaded`, `Shopware_Theme_Detail_Loaded` und `Shopware_Theme_Preview_Starts` werden in beiden Modulen ausgelöst.

### Sortierungen nach Hersteller und Lieferzeit

- Klassen: `Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting` und `DeliveryTimeSorting`, Richtung wie bei den anderen Sortierungen.
- Reihenfolge der Lieferzeit im Einzelnen: `docs/backend/search-settings.md`, Abschnitt „Sortierung nach Lieferzeit“.
- Plugins, die `Shopware\Bundle\ESIndexingBundle\Product\ProductProvider` ersetzen: Das neue letzte Argument des Konstruktors ist optional. Ohne es fehlen die Felder `manufacturerSortName` und `deliveryTime` im Index, und die beiden Kriterien ordnen nichts.

### Suchserver

- Version abfragen: Dienst `Nuevo5\Components\SearchServer\SearchServer`, `elasticsearchVersion()` zum Vergleichen, `version()` für Name und Nummer, `hasPlugin()` für Plugins des Servers. `info()` des Clients nicht selbst auswerten: OpenSearch 3 meldet „3.10.1“ und gälte als älter als Elasticsearch 7.
- Aufrufe mit `type` oder `include_type_name` und Mappings mit einem Typnamen weist OpenSearch ab. Ohne sie funktionieren sie auch mit Elasticsearch 7.
- Der Client bleibt `Elasticsearch\Client` 7.17.

### Newsletter-Abmeldung in Themes und Plugins

- Beim Umstieg prüfen: Überschreibt ein Theme `newsletter/index/footer.tpl`, die Textfassung `newsletter/alt/index.tpl` oder `frontend/newsletter/index.tpl`, funktioniert der Abmeldelink weiter, aber ohne eingetragene Adresse. Die neuen Variablen und Blöcke stehen in `docs/backend/newsletters.md`, Abschnitt „Für eigene Themes“.
- `Shopware_Modules_Admin_Newsletter_Unsubscribe` meldet jede Abmeldung, auch die mit einem Klick im Mailprogramm. Dabei gibt es keine Sitzung. Hooks auf `sAdmin::sNewsletterSubscription()` laufen dort nicht.
- Code 5 von `sNewsletterSubscription()` bedeutet ohne `sErrorFlag` weiter „abgemeldet“.

### Befehle in E-Mail-Vorlagen

- Erlaubt: Variablen, Modifier, `{block}`, `{include}`, alles, was das Plugin mit `registerPlugin()` oder `registerClass()` anmeldet.
- Nicht erlaubt: PHP-Funktionen, die andere Funktionen aufrufen (z. B. `array_map`), nicht angemeldete statische Klassen, Konstanten außer Schaltern wie `ENT_QUOTES`, `{action}`, `{fetch}`. Der Versand endet mit `Nuevo5\Components\Mail\BlockedMailCommandException`.
- Lösung: den Wert in PHP berechnen und als Variable übergeben oder einen eigenen Modifier anmelden. Liste und Beispiel: [`docs/backend/mail-templates.md`](../backend/mail-templates.md#erlaubte-befehle).

### REST-API: Benutzer und Shops

- `GET /api/users` liefert `apiKey`, `sessionId`, `password` und `encoder` nicht, ebenso die Ressource `Shopware\Components\Api\Resource\User` in Arrays. PHP-Code bekommt sie als Objekt (`HYDRATE_OBJECT`), wenn der Aufrufer die Rechte hat.
- `DELETE /api/shops/{id}` und `Shopware\Components\Api\Resource\Shop::delete()` lehnen den Standardshop, aktive Shops und Shops in Verwendung ab: Status 409, `Nuevo5\Components\Api\RecordInUseException`. Aktive Shops vorher abschalten (`active: false`).

### Einkaufswelten: Schaltfläche in eigenen Vorlagen

- Eigene Vorlagen in `widgets/emotion/`, die `index.tpl` nicht erweitern, brauchen den Block `widgets/emotion/index/autofill_more` selbst.
- Automatische Kacheln sind Artikel-Elemente mit negativer ID; `sEmotions` enthält sie wie feste Elemente.
- Ereignisse: `plugin/swEmotionAutofill/onLoad`, `onLoaded`, `onFailed`, dazu `plugin/swEmotionLoader/onLoadEmotionFailed`.
- Einzelheiten: `docs/backend/emotion-autofill.md`.

### Storefront-Ereignisse ohne jQuery

- Was: Bitte nutze in neuen Plugins kein jQuery mehr, sondern reines JavaScript oder Vue. Das Theme Responsive meldet Änderungen der Seite als native Ereignisse `nuevo5:…` auf `document`; `$.publish` bleibt unverändert.
- Wo: Tabelle, Beispiele und Grenzen in [`storefront-ereignisse.md`](storefront-ereignisse.md).
- Fundstellen: `themes/Frontend/Responsive/frontend/_public/src/js/nuevo5.events.js`, `themes/Frontend/Responsive/tests/nuevo5.events-spec.js`.

### Elemente, Kacheln und Prüfungen

<a id="plugin-elemente"></a>
- Einkaufswelt-Elemente: Der `ComponentInstaller` bleibt. Ein Dienst mit dem Tag `nuevo5.admin_api.emotion_element` ergänzt Größe, Felder und Prüfung für das neue Backend. Anleitung: `docs/plugins/einkaufswelt-elemente.md`.
- Bausteine und ihre Felder behalten nach „Daten behalten“ und neuer Installation ihre Namen als Schlüssel: nicht umbenennen, nur über den `ComponentInstaller` anlegen.
- Systemprüfung: Dienst mit dem Tag `nuevo5.plugin_sdk.system_check`. Anleitung: `docs/plugins/systempruefung.md`.
- Kacheln: eigene Darstellung mit `sdk.tiles.component()`. Anleitung: `docs/plugins/kacheln.md`.
- Mit `extension.json` beginnen Namen von Kacheln, Aufgaben, Berichten und Prüfungen mit dem Präfix.

### Ereignisse nach dem Speichern

<a id="plugin-ereignisse"></a>
- Was: Ein Dienst mit dem Tag `nuevo5.plugin_sdk.change_listener` erfährt, welche Bestellungen, Kunden, Artikel, Varianten, Hersteller und Einstellungen angelegt, geändert oder gelöscht wurden, samt Feldnamen, Statuswechsel und Herkunft.
- Wann: nach dem Festschreiben und nach dem Senden der Antwort, bei Hintergrundläufen nach jedem Schritt, auf der Konsole am Ende des Befehls. Zuhörer kurz halten; Aufrufe anderer Server gehören in einen Hintergrundlauf.
- Achtung: Eine Meldung kann verloren gehen, wenn PHP hart abbricht. Wer jede Änderung braucht, gleicht zusätzlich ab. Wer Tabellen des Kerns mit eigenem SQL ändert, meldet das mit `ChangeRecorder`.
- Anleitung: `docs/plugins/ereignisse.md`.

### Spalten und Aktionen in Listen

<a id="plugin-listen"></a>
- Was: Ein Dienst mit dem Tag `nuevo5.plugin_sdk.list_column` fügt der Liste der Kunden, Bestellungen oder Artikel Spalten hinzu. `sdk.actions.add()` bietet Aktionen für eine Zeile, für ausgewählte Zeilen und über der Liste an.
- Regeln: alle Werte einer Seite mit einer Abfrage lesen, keine anderen Server aufrufen, höchstens 2 Sekunden je Dienst. In der Artikelliste keine personenbezogenen Daten.
- Achtung: Name der Spalte und Präfix des Plugins nie ändern, Benutzer haben sie in Ansichten gespeichert.
- Anleitung: `docs/plugins/listen.md`.

### Rechte im klassischen Backend

<a id="plugin-backend-rechte"></a>
- Der Shop prüft Rechte eines Backend-Controllers nur, wenn es eine Ressource mit seinem Namen gibt: klein geschrieben, ohne Unterstriche (`AcmeOrders` → `acmeorders`). Sonst darf jeder angemeldete Benutzer jede Aktion aufrufen, und Regeln aus `initAcl()` wirken nicht.
- Ressource anlegen: in `Resources/acl.xml` oder in `install()` und `update()` mit `createResource()`.
- Rechte zuordnen: in `initAcl()` je Aktion `addAclPermission('save', 'update')`. Aktionen ohne Regel brauchen `read`.
- `getWhitelistedCSRFActions()` ersetzt kein Recht. Dort nur Aktionen nennen, die nichts ändern.
- `nuevo5:extension:check` und das Migrationstool warnen (`nuevo5-backend-controller-rights`), sperren das Plugin aber nicht.
- Beispiel und Ausnahmen: [`docs/plugins/sicherheit.md`](../plugins/sicherheit.md#controller-im-klassischen-backend).

### Plugin-SDK: Server

<a id="plugin-sdk-server"></a>
- `Resources/admin/extension.json`: SDK-Version, Präfix, Dateien und Rechte der Erweiterung. Auch ohne Oberfläche empfohlen, sobald das Plugin einen Dienst mit SDK-Tag anmeldet.
- `Resources/acl.xml`: Rechte mit Bezeichnungen und Abhängigkeiten. Ist die Datei vorhanden, muss sie alle Rechte des Plugins nennen; nach einem Update entfernt der Shop die übrigen.
- Routen beginnen mit `/plugins/<präfix>/` und `plugin.<präfix_mit_unterstrichen>.`; andere lässt der Shop weg, sobald das Plugin eine `extension.json` hat.
- Löschprüfung: am Tag `nuevo5.admin_api.usage_provider` das Attribut `record-type` angeben, sonst sperrt ein Fehler im Plugin das Löschen aller Arten von Datensätzen.
- Dienste mit SDK-Tag einzeln eintragen, nicht über `<prototype>` oder `<instanceof>`.
- Prüfen, auch in der eigenen CI: `bin/console nuevo5:extension:check <Plugin>`.
- Regeln und Beispiele: [`docs/admin-api/plugins.md`](../admin-api/plugins.md), Aufbau: [`docs/backend/plugin-sdk-server.md`](../backend/plugin-sdk-server.md).

### Teile auf Detailseiten

<a id="plugin-detailseiten"></a>
- Was: `sdk.tabs.add()`, `sdk.cards.add()` und `sdk.actions.add({ place: 'record', … })` ergänzen die Seiten von Kunden, Bestellungen, Artikeln und Kategorien (Kategorien ohne Karten).
- Eigenschaften der Komponente: `recordId`, `changed` (Änderungszeit des Datensatzes) und `readonly`.
- Ereignisse: `dirty` mit `true` oder `false` für ungespeicherte Eingaben, `saved` nach dem Speichern, `reload` zum Neuladen des Datensatzes.
- Daten in `onMounted()` laden, nicht in `onActivated()`: Reiter bleiben im Speicher, sonst überschreibt die Rückkehr die Eingaben.
- Link auf einen Reiter: `?tab=<präfix>.<name>` an der Adresse des Datensatzes.
- Rechte an Reitern, Karten und Aktionen blenden nur aus. Prüfen muss die Route auf dem Server.

### Nachrichten anderer Dienste annehmen

- Was: Eine öffentliche Route mit dem Attribut `IncomingWebhook` bekommt nur geprüfte Nachrichten, jede nur einmal.
- Anleitung: `docs/plugins/webhooks.md`. Prüfhelfer für Empfänger ausgehender Webhooks: `plugin-sdk/webhook/`.

### Status und Bestand ändern

<a id="plugin-status-bestand"></a>
- Was: Der Dienst `OrderStatusWriter` ändert Bestell- und Zahlungsstatus mit Kommentar, Sendungsnummer und auf Wunsch Statusmail. `StockWriter` ändert den Bestand einer Variante um eine Menge, auf Wunsch mit Untergrenze. Andere Systeme nutzen `PUT /v1/orders/{id}/status` und `POST /v1/articles/stock`.
- Regeln: Derselbe Status noch einmal bewirkt nichts. Ein Status ändert den Bestand nicht, auch nicht „Storniert“.
- Doppelte Nachrichten: Mit einem eigenen Schlüssel (`bookingKey`) führt der Shop eine Bestandsbuchung nur einmal aus, auch bei gleichzeitigen Aufrufen. Er merkt sich die Schlüssel mindestens 90 Tage. Ohne Schlüssel zählt jede Buchung.
- Anleitung: `docs/plugins/bestellung-bestand.md`.

### Belegvorlagen und PDF für Screenreader

- Vorhandene Vorlagen, Smarty-Blöcke und Ereignisse funktionieren weiter; `HtmlToPdfRenderer::render()` hat dieselbe Signatur.
- Überschreibst du Kopfzellen in `documents/index.tpl`, übernimm `role="columnheader"`, in der Summentabelle `role="rowheader"`. Sonst fehlt dem Beleg nur die Kennzeichnung PDF/UA-1.
- Eigene PDF: `Nuevo5\Components\Pdf\DocumentLanguage::declare($html, 'de_DE')` ergänzt die Sprache.
- Anleitung: [`docs/plugins/pdf-belege.md`](../plugins/pdf-belege.md).

### Verschlüsselte Einstellungen von Plugins

- Plugins stimmen mit `"encryptSettings": true` in der `extension.json` zu. Voraussetzungen: [`../plugins/sicherheit.md`](../plugins/sicherheit.md#verschlüsselt-speichern).
- Eigenes Recht für Zugangsdaten: `credentialRights` und `credentialSettings` in der `extension.json`. Der Shop prüft es, auch bei ausgeschaltetem Plugin: [`../plugins/sicherheit.md`](../plugins/sicherheit.md#eigenes-recht-für-zugangsdaten).
- Verschlüsselte Werte in eigenen Tabellen: Dienst `SecretCipher`, Tag `nuevo5.plugin_sdk.secret_store` und `"storesSecrets": true`. Anleitung: [`../plugins/geheimnisse.md`](../plugins/geheimnisse.md).

### Knöpfe der config.xml durch eigene Seiten ersetzen

- Was: `replacedSettings` in der `extension.json` nennt je Knopf die Seite, die ihn ersetzt. Die Plugin-Konfiguration verlinkt sie dann.
- Anleitung: [`docs/plugins/oberflaeche.md`](../plugins/oberflaeche.md#knöpfe-der-configxml-ersetzen).

### Belege erstellen und schützen

- Neue Belege entstehen wie bisher mit `Shopware_Components_Document::initDocument()` und `render()`. Hat die Bestellung schon einen Beleg der Art, wirft `render()` `Nuevo5\Components\Document\DocumentLockedException` (eine `RuntimeException`), außer bei Lieferscheinen. Weitere Belege derselben Art gibt es wie bisher mit `_allowMultipleDocuments`.
- Doctrine: Das Löschen eines Buchungsbelegs, das Löschen einer Bestellung mit solchen Belegen und das Ändern von Nummer, Datum, Betrag, Art, Bestellung, Kunde oder Hash enden mit derselben Ausnahme. Freitextfelder bleiben frei.
- `render()` mit PDF läuft in einer Transaktion. Beginne in Ereignissen und Hooks dieser Schritte keine eigene Transaktion mit `Shopware()->Db()->beginTransaction()`; `Connection::beginTransaction()` und `transactional()` gehen.
- `render('html')` und `renderHtml()` ohne `_preview` speichern den Beleg weiterhin, aber ohne gemeinsame Transaktion, Protokolleintrag und Prüfsumme. Nimm für gespeicherte Belege `render()` mit `_renderer` = `pdf`, für reines HTML `_preview`.
- Ein neu erstellter Lieferschein behält Nummer und ID, bekommt aber einen neuen `hash` und eine neue Datei. Merke dir die ID, nicht den Hash.
- Mails: Hängst du einen Beleg unverändert an, erkennt ihn das Protokoll an der Prüfsumme. Sonst nenne ihn mit `DocumentLog::attach($mail, $documentId)`. Nach dem Versand meldet der Shop das Ereignis `Nuevo5_Components_Mail_Sent` mit `mail`.
- Ändere `s_order_documents` und die Dateien nicht direkt; der Shop kann das nicht verhindern, die Prüfsumme zeigt es aber an.

### Steuer der Versandkosten einer Bestellung

- Lesen: `Nuevo5\Components\Order\ShippingTaxStore::load($orderId)` liefert die Versandkosten je Steuersatz oder `null` bei älteren Bestellungen; im Belegmodell stehen sie unter `$Order._order.shippingTaxes`. Über die Admin-API und die REST-API: `shippingTaxes`.
- Anlegen und Ändern über die Doctrine-Modelle (`Order`, `Detail`): Die Aufteilung entsteht beim `flush()` von selbst. `setIsProportionalCalculation(true)` teilt nach den Artikeln auf, `setInvoiceShippingTaxRate()` legt einen Satz fest.
- Direkte SQL-Änderungen an `s_order` kennt die Aufteilung nicht. Passt sie nicht mehr zu den Versandkosten, rechnen die Belege aus den Positionen.
- `shopware.cart.proportional_tax_calculator`: `calculate()` teilt netto nach den Nettowerten auf. Der Betrag ist mit `$isNetPrice` netto, sonst brutto; die Anteile ergeben zusammen diesen Betrag.
- Liefert ein angebundenes System Versandkosten netto nach der Aufteilung von Shopware 5, erkennt der Shop das beim Anlegen am Nettobetrag und behält diese Aufteilung. Dafür müssen Bestellung und Positionen zusammen gespeichert werden.
- `Shopware_Modules_Order_SaveOrder_FilterParams` kann die Versandkosten weiter ändern; die Aufteilung folgt den geänderten Werten.

### Beträge in ganzen Cent

- `Nuevo5\Math\Cents`: `round()` rundet einen Betrag, `net()` berechnet netto aus brutto wie die Belege, `same()` vergleicht zwei Beträge auf den Cent.
- Legt ein Plugin eigene Positionen in `s_order_basket` an, sollten `price` und `netprice` höchstens zwei Nachkommastellen haben. Der Kern rundet nur seine eigenen Gutscheine, Rabatte und Zuschläge.
- `CalculationServiceInterface::recalculateOrderTotals()` rechnet weiter bei jedem Aufruf. Rufe es nur auf, wenn sich an der Bestellung wirklich etwas geändert hat.

---

## 3. Entwicklung und Betrieb

<a id="sbom-und-lizenzpruefung"></a>

### SBOM und Lizenzprüfung

- Was: Software-Stückliste und Lizenzübersicht der Composer-Laufzeitpakete, erzeugt aus `composer.lock`. Die Prüfung schlägt fehl, wenn eine Lizenz nicht in der Richtlinie erlaubt ist.
- Wo: Konsolenbefehle (Wurzel des Repositorys):
  - `php .github/scripts/sbom.php generate` schreibt `sbom/composer.cdx.json` (CycloneDX 1.5) und `sbom/composer-licenses.md`
  - `php .github/scripts/sbom.php check` prüft gegen `.github/license-policy.json` (läuft in der CI)
  - `php .github/scripts/sbom.php notices <Datei>` bündelt die Lizenztexte der Laufzeit-Pakete aus `vendor/` für Releases; benötigt installiertes `vendor/`; bricht ab, wenn ein Paket keine Lizenzdatei hat und das nicht in `packagesWithoutLicenseFile` dokumentiert ist
- Voraussetzungen: PHP; `composer.lock` aktuell halten, nach Änderungen an Abhängigkeiten `generate` ausführen und die Ergebnisse einchecken.
- Rechtlich: Nur AGPL-kompatible Lizenzen sind erlaubt (Richtlinie `.github/license-policy.json`, `CONTRIBUTING.md` Abschnitt 6).
- Fundstellen: `.github/scripts/sbom.php`, `.github/license-policy.json`, `sbom/`, `docs/RELEASE-CHECKLISTE.md`.

<a id="aufraeumliste-fuer-updates"></a>

### Aufräumliste für Updates

- Was: Beim Update entfernt der Updater (`recovery/update`) Dateien, die das neue Release nicht mehr enthält, nur über die Liste `update-assets/cleanup.txt` im Update-Paket. Fehlt sie, bleiben die Dateien liegen, ohne Fehlermeldung (`recovery/update/src/CleanupFilesFinder.php`).
- Erzeugung: `php .github/deleted_files.php --input="$PWD" > update-assets/cleanup.txt` aus der vollständigen Git-Historie (bricht bei einem flachen Klon ab), danach die Liste gelöschter Composer-Pakete (`.github/deleted_files_vendor.sh`). Schritte in `docs/RELEASE-CHECKLISTE.md`, Abschnitt 2a.
- Prüfung: `bash .github/scripts/check-cleanup-list.sh` (CI) stellt sicher, dass jede seit der Upstream-Basis gelöschte Datei oder ihr Verzeichnis in der Liste steht, z. B. `engine/Library/ExtJs/ext-all-dev.js`, `bootstrap.js`, `shopware.woff2`, die Verzeichnisse mit `scc.woff` und `customer_stream`.
- Ablauf im Updater: Browser-Updater zeigt die Liste unter „Aufräumen“ an und löscht nach Bestätigung; der Konsolen-Updater löscht ohne Rückfrage. Ganze Verzeichnisse werden samt Inhalt gelöscht.
- Zu verifizieren: echter Update-Lauf von Shopware 5.7.20 auf ein nuevo5-Release mit dieser Liste; übrige Inhalte des Update-Pakets (Version, Migrationen, Textbausteine) legt das erste Release fest.
- Fundstellen: `.github/deleted_files.php`, `.github/deleted_files_vendor.sh`, `.github/scripts/check-cleanup-list.sh`, `.github/workflows/ci.yml`, `docs/RELEASE-CHECKLISTE.md`, `recovery/update/src/CleanupFilesFinder.php`, `recovery/update/src/Controller/CleanupController.php`, `recovery/update/src/Command/UpdateCommand.php`.

### CI-Workflow

- Was: Ein Workflow `CI` prüft jede Änderung.
- Enthalten (aus `.github/workflows/ci.yml`):
  - PHP-Lint (`.github/scripts/php-lint.sh`, Ausnahmen in `.github/lint-known-failures.txt`, derzeit leer) für PHP 8.3 bis 8.5 (Job „PHP-Lint 8.x“) und experimentell 8.6 (eigener Job „PHP-Lint 8.6 (experimentell)“, nur Bericht). Lint 8.2 entfällt seit B2. Parse-Fehler brechen immer ab. Kompilier-Deprecations (`php -d error_reporting=-1 -l`) sind auf PHP 8.3, 8.4 und 8.5 ein Fehler (Liste `strict_versions` im Skript), auf 8.6 nur Bericht. Jede Meldung steht als Annotation im Job-Log, die Liste in der Zusammenfassung des Laufs. Stand 2026-12-12: 0 Deprecations auf 8.2 bis 8.5 (8.6: in der CI zu prüfen).
  - Größe des Start-Bundles des neuen Backends (Job „Neues Backend (Vue)“, `.github/scripts/check-admin-bundle.sh`, seit 21.12.2026): misst das JavaScript und CSS, das `web/admin/index.html` vor der ersten Seite lädt, schreibt die Werte in die Zusammenfassung des Laufs und schlägt fehl, wenn das JavaScript größer als 750 kB ist (`ADMIN_BUNDLE_BUDGET_JS_KB`). Stand 21.12.2026: 679 kB (gzip 223 kB), vorher 901 kB. Seiten werden im Router per `import()` geladen; Texte der Module Artikel, Enterprise Search und DATEV lädt `loadModuleMessages()` (`admin-app/src/i18n/index.ts`) mit der Seite (Gruppe in `meta.messages` der Route). Texte, die Menü und Startseite vorher brauchen, stehen zusätzlich in `admin-app/src/i18n/de.ts`, `admin-app/src/i18n/en.ts` (Test `i18nLazy.test.ts` hält sie gleich). Neue Module mit eigener Textdatei: Datei in eine Gruppe aufnehmen und die Routen kennzeichnen.
  - Lizenz-Dateiköpfe (`check-php-headers.sh`), Fremdlizenzen (`check-third-party-notices.sh`), SBOM (`sbom.php check`), Aufräumliste für Updates (`check-cleanup-list.sh`)
  - Job „DCO“ (nur bei Pull Requests, `check-dco.sh`): Jeder Commit des PRs außer Merge-Commits braucht `Signed-off-by: Name <E-Mail>` mit der E-Mail des Commit-Autors. Commits, die schon auf dem Zielbranch liegen (etwa nach einem Merge von `main`), zählen nicht. Bei Fehlern nennt der Job die Commits und die Befehle zum Nachtragen (`git commit --amend -s --no-edit`, `git rebase --signoff origin/main`), siehe `CONTRIBUTING.md` Abschnitt 8.
  - Workflow „Herkunft“ (`provenance.yml`, `check-provenance.sh`, seit 18.12.2026): bei jedem PR, bei Änderungen an Titel oder Beschreibung und bei neuen Kommentaren oder Reviews. Schlägt fehl, wenn PR, Kommentar oder Review über eine GitHub-App angelegt wurde (außer Dependabot und GitHub Actions) oder wenn Titel, Beschreibung, Branch-Name, Kommentare, Commits (Autor, Committer, Text) oder geänderte Dateien (Pfad, neue Zeilen) einen Code-Assistenten oder ein KI-Werkzeug nennen. PRs bis #97 sind nur von der App-Prüfung ausgenommen (Entscheidung vom 18.12.2026). Als Pflichtprüfung in den Branch-Regeln von `main` eintragen.
  - `composer audit` als Bericht (auch für `recovery/common`)
  - Shop-Installation mit Demodaten (`make init`), PHPStan (`.phpstan.neon`), PHP-CS-Fixer, PHPUnit (Unit, Functional ohne Elasticsearch, Recovery)
  - Job „Referenz-Testset“; `reference-smoke.sh` berichtet zusätzlich die Deprecations seiner eigenen PHP-Prozesse (eigenes Fehlerlog, nur Bericht) und sucht Fatal Errors im Server-Log und in diesem Fehlerlog
  - `reference-smoke.sh` startet PHP (Konsole und eingebauter Webserver) ohne JIT (`opcache.jit=off`): Auf PHP 8.3 stürzte der Webserver mit dem JIT sporadisch ab (SIGSEGV in `zend_check_user_type_slow`, curl-Fehler 52 „Empty reply from server“). Bei einem Abbruch gibt das Skript den Zustand des Webservers (auch abgestürzte Prozesse), server.log, PHP-Fehlerlog und Kernel-Meldungen aus. Ob der JIT in einem echten Shop auf 8.3 abstürzen kann, ist nicht geprüft.
  - Shop-Installation, PHPStan, PHP-CS-Fixer, PHPUnit und Referenz-Testset als Pflicht auf PHP 8.3 mit MySQL 8.0 (seit B2; vorher 8.2). `composer audit` läuft auf 8.3.
  - Jobs „Tests (PHP 8.4/8.5, MySQL 8.0)“ und „Referenz-Testset (PHP 8.4/8.5, MySQL 8.0)“ (`tests-newer`, `reference-newer`; seit B8 Pflicht, von B0 bis B7 Probe-Jobs mit `continue-on-error`): Shop-Installation, PHPUnit (Unit, Functional ohne Elasticsearch, Recovery) bzw. Referenz-Testset, dazu der Deprecation-Bericht. PHPStan und PHP-CS-Fixer laufen nur einmal, im Job auf 8.3. Fehler werden dort nicht angezeigt, sondern ins PHP-Fehlerlog geschrieben (`display_errors=Off`, wie im Produktivbetrieb).
  - Sammeljob „CI-Ergebnis“ (seit B2): hängt von PHP-Lint 8.3–8.5, Lizenz-Dateiköpfe, DCO, Tests und Referenz-Testset auf 8.3 sowie seit B8 von Tests und Referenz-Testset auf 8.4 und 8.5 ab (`needs`, `if: always()`) und schlägt fehl, wenn einer davon nicht erfolgreich war; DCO zählt bei Pushes (dort übersprungen) als erfolgreich. Nicht enthalten: Lint 8.6 (experimentell), Plugin-Schema, Composer-Audit. Gedacht als Pflicht-Check im Branch-Schutz, damit Matrix-Änderungen den Branch-Schutz nicht mehr berühren.
  - Deprecation-Bericht der Jobs für 8.4/8.5 in der Zusammenfassung des Laufs (`.github/scripts/deprecation-report.sh`): `lint` prüft `vendor/` und `recovery/common/vendor/` mit `php -l`, `log` wertet das PHP-Fehlerlog aus (`log_errors=On`, `display_errors=Off`, `error_log` in `$RUNNER_TEMP/php-errors.log`); gruppiert nach `engine/Library/<Bibliothek>`, `engine/…`, `recovery/…`, `vendor/<Paket>`, seit B5 mit einer Liste aller Funde im eigenen Code (Datei:Zeile, Anzahl), mit den häufigsten Dateien und Meldungen. Grundlage für das Beseitigen der Laufzeit-Deprecations (B5).
  - Job „Plugin-Schema (libxml2 aktuell)“: kompiliert alle XML-Schemata des Kerns mit `xmllint` eines aktuellen libxml2 (Homebrew auf einem Ubuntu-Runner; bis 14.12.2026 macOS, dort wurde der Job oft ohne zugeteilten Runner abgebrochen) und prüft die `plugin.xml`-Beispiele der Tests (`.github/scripts/check-xsd-schemas.sh`, lokal: `bash .github/scripts/check-xsd-schemas.sh [pfad/zu/xmllint]`). Grund: Ubuntu-Runner und die PHP-Builds der CI (auch auf macOS) haben libxml2 2.9. Die Version steht in der Zusammenfassung; unter 2.15 gibt es eine Warnung. Noch keine Pflichtprüfung.
  - Eigener Workflow „Abhängigkeiten prüfen“ (seit 15.12.2026, `.github/workflows/dependency-audit.yml`): prüft jeden Montag alle Sperrdateien mit `composer audit` und `npm audit`, damit neue Sicherheitshinweise auch ohne Änderung am Code auffallen. Fehlschlag bei jedem Hinweis von Composer und bei npm ab Schwere „hoch“ (die npm-Werkzeuge bauen nur die Themes und gehören nicht zum Shop). Von Hand: `php .github/scripts/dependency-audit.php`.
- Grenzen: Externe Actions sind auf Commit-SHAs festgelegt.
- Fundstellen: `.github/workflows/ci.yml`, `.github/scripts/`.
- Eingebauter Webserver der axe-Prüfungen (seit 22.12.2026): `accessibility-storefront.sh` und `accessibility-backend.sh` starten ihn ohne JIT. `php-server-diagnosis.sh` erkennt abgestürzte Prozesse; `tests/accessibility/router.php` schreibt dafür Beginn und Ende jeder Anfrage (nur Methode und Pfad) in die Datei aus `A11Y_REQUEST_LOG`. Die Frage, ob der JIT auch einen echten Shop trifft, ist geklärt: ja, mit dem Funktions-JIT (siehe „OPcache-JIT ausgeschaltet lassen“).
- Seit 23.12.2026: Der Job „Barrierefreiheit Storefront und Backend (axe-core)“ gehört zu „CI-Ergebnis“ und schlägt bei „critical“ und „serious“ fehl. Der Job „Webserver-Vorlagen (Apache, nginx)“ prüft auch die `.htaccess`-Dateien (`check-apache-config.sh`; gemeinsamer Dateibaum: `webserver-testtree.sh`; lokal ausführbar, braucht `apache2` und `php-cgi` oder PHP-FPM).
- Workflow „Mindestversion der Datenbank“ (`database-minimum.yml`): dienstags und von Hand, PHP 8.3 mit MariaDB 10.6; dazu bei Pull Requests, die den Workflow oder `System.xml` ändern. Keine Pflichtprüfung. Ändert sich eine getestete Datenbankversion, auch `TESTED_MYSQL`/`TESTED_MARIADB` im Umstiegs-Check anpassen (ein Unit-Test vergleicht sie).
- Neue Erweiterungen von PHP, die Composer verlangt, in `System.xml`, in `requiredExtensions()` des Umstiegs-Checks und in `docs/SYSTEMANFORDERUNGEN.md` eintragen; `RequirementsTest` und `UmstiegsCheckTest` prüfen das.
- Bekannte Schwachstellen in Abhängigkeiten (seit 01.01.2027, ersetzt `dependency-audit.sh`): `php .github/scripts/dependency-audit.php` prüft alle Sperrdateien. Der CI-Job „Abhängigkeiten (Bericht)“ berichtet nur, der wöchentliche Workflow „Abhängigkeiten prüfen“ und `build/update/package.sh` enden mit einem Fehler. Regeln, Ausnahmen und Nachweis: [`SECURITY.md`](../../SECURITY.md), Abschnitt 7.2.

### Referenz-Testset

- Was: Abnahmekriterium für Änderungen am Kern, geprüft an einem frisch installierten Shop mit Demodaten. Teil 1 ist umgesetzt: Installation und Aktivierung aller Default-Plugins, Kompilieren des Themes `Responsive` (Dateien nicht leer, JavaScript besteht `node --check`), Aufruf der Storefront (Startseite, Suche, Warenkorb), vollständige Bestellung des Demo-Kunden über HTTP, keine „Fatal error“-Meldungen im Server-Log. Teil 2 (Drittanbieter-Plugins und Kundenthemes) ist offen.
- Wo: `bash .github/scripts/reference-smoke.sh` nach `make init`; erwartet die Umgebungsvariablen `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME`, `SW_HOST`, `SW_BASE_PATH`. Nutzt nur den Demo-Kunden, sendet nichts nach außen, läuft gegen `php -S`.
- Diagnose bei Fehlschlag (seit 14.12.2026): Endet das Skript ab Abschnitt 3 mit einem Exit-Code ungleich 0 (auch beim Abbruch durch `set -e`, z. B. curl-Fehler 52 „Empty reply from server“), gibt es vor dem Aufräumen aus, ob der eingebaute Webserver (`php -S`) noch läuft bzw. mit welchem Exit-Code er beendet wurde (ab 128: durch ein Signal, z. B. 139 = Speicherzugriffsfehler), sowie die letzten 100 Zeilen von `server.log` und des eigenen PHP-Fehlerlogs. Anlass: seltene Abbrüche mit curl-Fehler 52 bei der ersten Storefront-Anfrage im Job „Referenz-Testset (PHP 8.3)“; Ursache noch offen (lokal nicht reproduziert, zu verifizieren beim nächsten Auftreten).
- Fundstellen: `docs/REFERENZ-TESTSET.md`, `.github/scripts/reference-smoke.sh`, `engine/Shopware/Commands/ThemeCacheGenerateCommand.php` (`sw:theme:cache:generate`).

### HTTP-Cache öffentlicher Seiten

- Messung (Referenz-Testset, Bericht „Caching-Header öffentlicher Seiten“, Lauf vom 21.12.2026, PHP 8.5, `php -S`, Demodaten): Startseite, Kategorie, Artikel und Suche je zweimal ohne Cookies.
- Ohne Plugin „HttpCache“ (Auslieferungszustand): jede Seite `Cache-Control: no-cache, private` und ein Sitzungscookie (`session-1`), auch beim zweiten Aufruf. Ein vorgeschalteter Cache (Varnish, CDN) darf solche Antworten nicht für andere Besucher speichern. Antwortzeiten 73–221 ms.
- Mit Plugin „HttpCache“ (im Backend-Modul „Caches / Performance“ eingeschaltet): Der erste Aufruf setzt `session-1`, `x-cache-context-hash` und `nocache`; ab dem zweiten Aufruf kommen Startseite, Kategorie und Artikel aus dem HTTP-Cache von Shopware (2–3 ms, ohne Cookies, 30 Einträge im Cache-Verzeichnis). Die Suche wird absichtlich nicht gecacht (204 ms, Cookies bei jedem Aufruf).
- `Cache-Control: no-cache, private` beim Browser auch mit Plugin: so gewollt. Der Reverse Proxy in PHP speichert intern mit eigener Lebensdauer und gibt dem Browser `private`, damit Änderungen (Preise, Bestand) nach dem Invalidieren sofort sichtbar sind. Seit 23.12.2026 trägt jede Seite ein `ETag` über den fertigen Inhalt samt Blöcken; ein wiederholter Besuch einer unveränderten Seite bekommt `304` ohne Inhalt. `X-Nuevo5-Cache` zeigt `hit`, `miss` oder `pass`. Erklärung und Prüfung für Betreiber: `docs/backend/http-cache.md`.
- Bestellungen erneuern Seiten nur bei sichtbarer Änderung (`engine/Nuevo5/Components/HttpCache/StockSubscriber.php`), nach dem Ende der Transaktion (`Connection::runAfterCommit()`).
- Folgerung: Öffentliche Seiten sind nur mit aktivem Plugin „HttpCache“ cachebar. Ein Umbau, der die Sitzung ohne Plugin erst bei Bedarf startet, ist nicht nötig. Für einen externen Varnish muss dessen Konfiguration die Cookies `x-cache-context-hash` und `nocache` so behandeln wie der Reverse Proxy in PHP; das leistet `varnish.vcl.dist` (seit 23.12.2026). Mit `php -S` nicht gemessen: CDN, HTTP/2.
- **Varnish** (23.12.2026): Anleitung, Messwerte und Tabelle aller Regeln in [`varnish.md`](./varnish.md). Der eingebaute Cache muss dahinter aus sein. Welche Antwort gespeichert werden darf, entscheidet für beide Caches allein der Kern (`CacheControl::useNoCacheControl`, `isForThisVisitorOnly`); Varnish richtet sich nach `Cache-Control`. Seiten, deren Inhalt sich während des Erzeugens geändert hat, speichern beide nicht (`PurgeTimes`). Varnish und Kern müssen `ignored_url_parameters` und `cache_cookies` gleich halten (Test `VarnishConfigurationTest`). Ein BAN mit totem Cache-Server kostet höchstens 3 Sekunden. HEAD braucht in der Storefront kein Formular-Token mehr, vorher antwortete der Shop ohne eingebauten Cache mit 400. Offen: Varnish 6.0 LTS.
- Fundstellen: `.github/scripts/reference-smoke.sh` (Abschnitt „Caching-Header“), `engine/Shopware/Plugins/Default/Core/HttpCache/`, `engine/Shopware/Components/HttpCache/AppCache.php`, `engine/Shopware/Configs/Default.php` (`httpcache`).
- Seit 26.12.2026 tragen die Blöcke `onerror="continue"`: Ein Block mit Fehler bleibt leer, der Fehler steht in `var/log/core_<Umgebung>-<Datum>.log`. Zum Entwickeln `front.throwExceptions` einschalten, dann bricht die Seite mit dem Fehler ab.

<a id="barrierefreiheitstest-der-storefront"></a>

### Barrierefreiheitstest der Storefront

- Was (seit 2026-12-18, Roadmap R5, Stufe 1): CI-Job „Barrierefreiheit Storefront und Backend (axe-core)“ prüft den Referenz-Testshop (frische Installation mit Demodaten, Theme nuevo5) mit axe-core nach den Regeln `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa` in einem Headless-Chrome.
- Seiten: Startseite, Kategorie (Blattkategorie mit den meisten Artikeln, Listing mit Filter), Produkt mit Varianten (erster aktiver Artikel mit Standard-Konfigurator und Bestand), Suche („Sommer“), Kontaktformular, Erklärung zur Barrierefreiheit, Anmeldung und Registrierung, Offcanvas-Warenkorb nach „In den Warenkorb“ (Artikel SW10239 wie im Referenz-Testset), Warenkorb, Checkout als Gast (Anmeldung/Registrierung, Bestellung prüfen nach Gastregistrierung, Zahlung und Versand), Konto des Demo-Kunden, Startseite in 375 px Breite mit geöffnetem Menü.
- Tastatur-, Formular- und Reflow-Prüfungen (seit 2026-12-19, R5 Teil 2; Playwright ohne axe-core): sichtbarer Fokus bei 20 Tab-Schritten auf der Startseite; Produktfilter der Kategorie mit Tab, Enter, Leertaste und Escape (Panel öffnet/schließt, Fokus zurück auf den Titel, aktiver Filter mit Namen); Preisregler mit den Pfeiltasten (übersprungen, wenn die Kategorie keinen hat); Off-Canvas-Warenkorb nach Enter auf „In den Warenkorb“ (Ansage in der Live-Region, `role="dialog"`, Fokus im Dialog, 40 Tab-Schritte bleiben darin, Escape schließt, Fokus zurück auf die Schaltfläche); mobiles Menü ebenso; sichtbare Beschriftungen in Anmeldung/Registrierung und Kontaktformular; leeres Absenden der Registrierung und des Kontaktformulars (Browserprüfung aus): Felder mit `aria-invalid` und vorhandenem Fehlertext, Zusammenfassung (Registrierung: mit Fokus); Reflow bei 320 px Breite (Startseite, Kategorie, Produkt, Konto, Kontaktformular) ohne waagerechtes Scrollen. Ergebnis als Tabelle „Tastatur, Formulare und Reflow“ in `report.md` und unter `checks` in `report.json`; jede fehlgeschlagene Prüfung lässt den Job scheitern.
- Formulare, Kasse und Konto (seit 2026-12-25): Fehlertext beim Verlassen eines Feldes, Kalender per Tastatur (an einem eingefügten Testfeld), Sortierung ohne Neuladen bei Pfeiltasten, Bewertungsfilter (übersprungen, wenn die Kategorie keinen hat), Namen im Warenkorb, Seitentitel und aktueller Schritt der Kasse, Gruppen der Zahlungs- und Versandarten, Adressfenster mit Fokus auf dem ersten Fehler.
- Schwelle: Der Job schlägt fehl bei Befunden der Schwere „critical“ (Variable `A11Y_FAIL_ON`, Standard `critical`) und wenn eine Seite nicht geprüft werden kann. Begründung: „critical“ bedeutet bei axe-core, dass eine Funktion für betroffene Nutzer ganz blockiert ist (z. B. Feld oder Schaltfläche ohne Namen); solche Barrieren sollen nicht neu hinzukommen. „serious“ (u. a. Kontraste) und darunter sind zunächst Bericht, bis der Bestand abgearbeitet ist; danach wird die Schwelle angehoben. Der Job gehört noch nicht zu „CI-Ergebnis“ (Stufe 2 nach Abschluss von R5, dann auch Punkt der Release-Checkliste).
- Webserver: `php -S` mit `tests/accessibility/router.php`, der vorhandene statische Dateien (kompiliertes Theme, Schriften, Bilder) direkt ausliefert und alles andere an `shopware.php` gibt; ohne ihn fehlen CSS und JavaScript, und das Ergebnis wäre wertlos. Der Test bricht deshalb ab, wenn auf der Startseite kein Theme-CSS geladen ist. Bei Fehlschlag einer Seite liegt ein Bildschirmfoto `failed-<seite>.png` im Artefakt.
- Bericht: Artefakt `accessibility-report` (30 Tage) mit `report.md` (Tabelle je Seite und Schwere, Befunde mit Regel, WCAG-Kriterium und den ersten fünf betroffenen Elementen) und `report.json` (vollständig); `report.md` auch in der Zusammenfassung des Laufs.
- Lokal (mit PHP, MySQL, Node.js 24 und Google Chrome): Shop mit `make init` installieren, `npm ci --prefix tests/accessibility`, dann mit den Datenbank-Variablen des Referenz-Testsets `bash .github/scripts/accessibility-storefront.sh`. Bericht in `var/accessibility-report/` (oder `A11Y_REPORT_DIR`). Anderer Browser-Kanal: `A11Y_CHROME_CHANNEL`.
- Werkzeuge (nur Entwicklung und CI, nicht im Release, `tests/` ist `export-ignore`): `playwright-core` (Apache-2.0; lädt keinen Browser herunter, `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1`, `npm ci --ignore-scripts`), `@axe-core/playwright` und `axe-core` (MPL-2.0). Versionen in `tests/accessibility/package-lock.json`; der Job prüft alle Lizenzen gegen `.github/license-policy.json` (`tests/accessibility/check-licenses.mjs`); `npm audit` läuft wöchentlich mit (`.github/scripts/dependency-audit.php`). Keine Verbindung nach außen zur Laufzeit des Shops; der Test ruft nur den lokalen Webserver auf.
- Grenzen: axe-core findet nur einen Teil der Barrieren; die Tastaturprüfungen decken nur die genannten Abläufe ab (keine vollständige Fokusreihenfolge, keine verständlichen Texte, kein Screenreader). Manuelle Prüfung vor jedem Release bleibt Pflicht (Roadmap R5). Testdaten: nur Demodaten und der Demo-Kunde; die Gastbestellung legt einen Gastkunden mit `example.org`-Adresse an, eine Bestellung wird nicht abgeschickt.
- Fundstellen: `.github/workflows/ci.yml` (Job `accessibility`), `.github/scripts/accessibility-storefront.sh`, `tests/accessibility/storefront-axe.mjs`, `tests/accessibility/router.php`, `tests/accessibility/check-licenses.mjs`, `tests/accessibility/package.json`, `docs/REFERENZ-TESTSET.md`.
- Seit 23.12.2026 Stufe 2: Teil von „CI-Ergebnis“, Schwelle „critical“ und „serious“ (Standard von `A11Y_FAIL_ON`). Die Angaben zur Schwelle oben sind damit überholt.
- Seit 25.12.2026 zusätzlich mit axe-core: Blogartikel, Sitemap, Produktseite (mobil), geöffnete Bildergalerie, Cookie-Einstellungen und Vergleich; per Tastatur Hauptbereich und Navigationen, Anhalten der Slider, weniger Bewegung, Bildergalerie, Cookie-Einstellungen, Vergleich, aufklappbarer Fußbereich. Neue Variablen `A11Y_GALLERY_ID` und `A11Y_BLOG_ID` (beide freiwillig).

<a id="lizenz-dateikoepfe-pruefen"></a>

### Lizenz-Dateiköpfe prüfen

- Was: Prüft, dass seit der Upstream-Basis hinzugefügte PHP-Dateien den Projektkopf mit der SPDX-Kennung `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` tragen und geänderte Upstream-Dateien den Änderungsvermerk (AGPLv3 § 5 a). Seit 2026-12-12 meldet es außerdem neu hinzugefügte Dateien aller Typen, deren Projektkopf noch die frühere Kennung `AGPL-3.0-only` trägt. Ersetzt die Regel `header_comment` des PHP-CS-Fixers.
- Wo: `bash .github/scripts/check-php-headers.sh`; Basis ist standardmäßig der erste Commit des Repositorys, überschreibbar mit der Umgebungsvariable `HEADER_CHECK_BASE`. Geprüfte Pfade: `_sql/migrations`, `engine/Nuevo5`, `engine/Shopware`, `tests`, `recovery`, `themes/Frontend`, `tools` (seit 13.12.2026).
- Zusätzlich: `bash .github/scripts/check-third-party-notices.sh` prüft, dass jedes eingebettete Fremdverzeichnis in `THIRD-PARTY-NOTICES.md` steht.
- Fundstellen: `.github/scripts/check-php-headers.sh`, `.github/scripts/check-third-party-notices.sh`, `CONTRIBUTING.md` (Abschnitte 5.2, 5.4).

<a id="namespace-nuevo5-fuer-neuen-code"></a>

### Namespace Nuevo5 für neuen Code

- Was: Neue Kernklassen dieses Projekts liegen im Namespace `Nuevo5\` unter `engine/Nuevo5/` (PSR-4-Eintrag in `composer.json`). Erste Klasse: `Nuevo5\Components\News\NewsProvider`; Hilfsklasse für Rundung von Geldbeträgen: `Nuevo5\Math\Rounding` (seit B5). Bestehende `Shopware\…`-Klassen bleiben, wo sie sind.
- Für Plugin-Anbieter: Keine Änderung nötig. Neue Dienste des Projekts holt man über den vollen Klassennamen aus dem Container, z. B. `$container->get(\Nuevo5\Components\News\NewsProvider::class)`.
- Plan: In D6 zieht der ganze Kern nach `Nuevo5\`; eine Brücke leitet die alten `Shopware\…`-Namen weiter, damit Plugins unverändert laufen (Vorbild: Wechsel von Zend Framework zu Laminas).
- Werkzeuge: PHPStan, PHP-CS-Fixer und die Kopfprüfung schließen `engine/Nuevo5` ein.
- Fundstellen: `composer.json` (`autoload.psr-4`), `.phpstan.neon`, `.php-cs-fixer.php`, `.github/scripts/check-php-headers.sh`, `.github/PROGRAMMIERANWEISUNGEN.md` Abschnitt 3.

### Werkzeugkonfiguration

- Was: `.php-cs-fixer.php`: Regel `header_comment` entfernt (sie würde Änderungsvermerk und Dateikopf entfernen), Regel `no_blank_lines_after_phpdoc` abgeschaltet. `.gitattributes`: `README.md`, `CHANGELOG.md` und `THIRD-PARTY-NOTICES.md` sind in Archiven enthalten, weil sie Pflichthinweise tragen; übrige `*.md` und `.github/` bleiben `export-ignore`.
- Werkzeugversionen (Phase B, B3, 2026-12-12): PHPStan 1.12 mit den Erweiterungen für Doctrine, PHPUnit und Symfony sowie `staabm/phpstan-dba` 0.2, PHPUnit 9.6, Prophecy 1.27, PHP-CS-Fixer 3.95 (in `vendor-bin/cs-fixer`). Alle laufen auf PHP 8.2 bis 8.5. Grundsatz: Werkzeuge nur innerhalb ihrer Hauptversion; PHPStan 2 und PHPUnit 10 ff. sind eigene Schritte.
- Werkzeugversionen seit Phase D, D1b (2026-12-13): PHPStan 2.4 mit den Erweiterungen für Doctrine (2.1), PHPUnit (2.1) und Symfony (2.1) sowie `staabm/phpstan-dba` 0.5, weil die bisherigen Reihen Doctrine DBAL 4 nicht unterstützen. Die Baseline (`.phpstan-baseline.neon`) hat seitdem das Format von PHPStan 2 (`rawMessage`, `identifier`).
- PHP-CS-Fixer: Regeln, deren Vorgaben sich nach 3.18 geändert haben, sind in beiden Konfigurationen auf das bisherige Verhalten festgelegt (Kommentar „pinned to the previous behaviour“); `sprintf` ist von `native_function_invocation` ausgenommen. So formatiert ein Werkzeug-Update den Upstream-Code nicht massenhaft um.
- Werkzeuge unter `tools/` (seit 13.12.2026, Umstiegs-Check): PHPStan (`.phpstan.neon`, `paths`), PHP-CS-Fixer (`.php-cs-fixer.php`, Finder) und die Kopfprüfung schließen `tools` ein. Der Umstiegs-Check muss trotz `phpVersion` 80300 in PHPStan auf PHP 7.4 lauffähig bleiben; das sichert `tests/Unit/Tools/UmstiegsCheckTest.php` ab (Tokens und Funktionen ab PHP 8.0).
- PHPStan-Baseline: neu erzeugen mit `make generate-phpstan-baseline` auf einem frisch installierten Shop (`make init`), weil PHPStan den Container (`var/cache/…/container.xml`) und die Doctrine-Proxys liest.
- Herkunft der Baseline (seit 21.12.2026): `php .github/scripts/baseline-origin.php` vergleicht `.phpstan-baseline.neon` mit der Baseline des unveränderten Imports von Shopware 5.7.20 (Commit `e33ead07`) nach Datei und Meldung und ordnet neue Einträge nach dem Dateikopf zu (nuevo5-Datei, Upstream mit Änderungsvermerk, Upstream unverändert); läuft auch im CI-Job „Tests, PHPStan, CS“ und steht in dessen Zusammenfassung. Stand 21.12.2026: 9547 Fehler in der Baseline, davon 8651 mit gleicher Datei und Meldung schon in Shopware 5.7.20; 896 neu, alle in Upstream-Code (671 in Dateien mit Änderungsvermerk, 225 in unveränderten; vor allem neue Regeln von PHPStan 2 und `phpstan-dba` sowie Typangaben von Doctrine DBAL 4, z. B. `argument.type`, `dba.keyValue`). In Dateien von nuevo5 keine Einträge mehr (vorher 13; am 21.12.2026 behoben oder an der Stelle mit Begründung ausgenommen). 546 Fehler aus Shopware 5.7.20 sind behoben oder mit dem Code entfallen. Der Hinweis „… ignored errors can be fixed automatically“ in der PHPStan-Ausgabe nennt nur die Einträge, für die PHPStan eine automatische Korrektur kennt (`--fix-ignored`), nicht die Größe der Baseline.
- Eigene Ausnahmen in nuevo5-Code stehen nicht in der Baseline, sondern an der Stelle mit Begründung (`// @phpstan-ignore <Kennung> (Grund)`), z. B. die Aufrufe interner DBAL-Konstruktoren in `engine/Nuevo5/Components/Dbal/`.
- PHPUnit zeigt seit 21.12.2026 zu Notices, Deprecations und Warnungen die auslösenden Tests und Meldungen (`displayDetailsOn…` in `tests/phpunit.xml.dist`, `tests/phpunit_unit.xml.dist`, `recovery/common/phpunit.xml.dist`). Stand 21.12.2026:
  - 24 PHPUnit-Notices (Funktionstests): Mock-Objekte ohne Erwartungen, die PHPUnit 12 meldet – 21 in `tests/Functional/Components/Api/UserTest.php` (Upstream-Test), 3 in `tests/Functional/Nuevo5/ProductExport/ProductExportLegalDataTest.php` (nuevo5). Beide nutzen seitdem Stubs; erwartet: 0.
  - 24 Deprecations (Tests des Installers, `recovery/common/phpunit.xml.dist`): alle aus der Bibliothek Slim 2.6.3 unter `recovery/common/vendor` (Rückgabetypen von `ArrayAccess`, `Countable`, `IteratorAggregate` ohne `#[\ReturnTypeWillChange]` in `Slim\Environment`, `Slim\Helper\Set`, `Slim\Middleware\Flash`, `Slim\Http\Response`). Upstream-Abhängigkeit des Installers, kein nuevo5-Code; Slim 2 wird nicht mehr gepflegt. Behebung nur durch Ablösen des Installer-Frameworks (Roadmap, Phase D: nach dem Release Candidate, bis dahin bekannte Ausnahme).
- Fundstellen: `.php-cs-fixer.php`, `engine/Library/Enlight/.php-cs-fixer.php`, `.phpstan.neon`, `.phpstan-baseline.neon`, `composer.json` (`require-dev`), `vendor-bin/cs-fixer/composer.json`, `.gitattributes`.

### Tests dieses Projekts

- Was: neue Tests für Lizenzvorspann, Branding, StoreClient (abgeschaltet), PDF-Renderer, JS-Komprimierung, SwagUpdate-Quelle, Installer-Benachrichtigung, Store-API des Update-Assistenten, News-Dienst (`NewsProviderTest`), sichtbare Texte ohne „Shopware“ in Storefront und Backend sowie Grafiken, Icon-Schriften, Ext-JS-Build und Installationsdaten ohne Logos und externe Bilder (`NeutralBrandingTest`) und Migrationen 3000 bis 3013; Texte zu Store, Konto und Lizenzen ohne „Shopware Account/ID/Store“ (`NeutralBrandingTest`); Store abgeschaltet (`AccountManagerServiceStoreAvailabilityTest`, `DownloadServiceChecksumTest`, `LicenseCheckStoreDisabledTest`, `StoreCommandDisabledTest`, Textbausteine zu Migration 3009 in `NeutralBrandingTest`); Filter- und Sortiernamen im Sprachshop (`CustomListingHydratorTest`); eigene Demodaten (`DemoDataCatalogTest` für Katalog und Bilder, `DemoDataInstallCommandTest` für Installation, zweiten Lauf und `--remove` gegen die Test-Datenbank).
- Wo: `php tests/phpunit.php --config tests/phpunit_unit.xml.dist` (Unit), `--config tests/phpunit.xml.dist` (Functional, braucht installierten Shop), `--config recovery/common/phpunit.xml.dist` (Recovery). Makefile und CI nutzen denselben Aufruf.
- Starter `tests/phpunit.php` (seit 13.12.2026, Phase B, B8): ruft PHPUnit wie `vendor/bin/phpunit` auf, aber mit `tests/phpunit-autoload.php` als Autoloader. Dieser schaltet für den Moment, in dem eine Datei unter `vendor/` oder `recovery/common/vendor/` geladen wird, eine Fehlerbehandlung vor: Deprecations (`E_DEPRECATED`), die PHP dabei in genau dieser Datei auslöst, werden nicht ausgegeben; ist ein PHP-Fehlerlog eingestellt (`log_errors=On`, `error_log`), stehen sie dort im üblichen Format und damit weiter im Deprecation-Bericht.
  - Grund: Tests mit `#[RunInSeparateProcess]` (bis D5e `@runInSeparateProcess`) laufen in einem eigenen PHP-Prozess, den PHPUnit mit `display_errors=stderr` startet; jede Ausgabe auf stderr zählt als Fehler des Tests. Auf PHP 8.4/8.5 lösen Symfony 4.4 und `react/promise` 2 beim Laden Deprecations aus (z. B. `Api\ArticleTest::testInvalidProductInBatch`), noch bevor der Bootstrap der Testkonfiguration läuft.
  - Eng begrenzt: kein `E_USER_DEPRECATED` (Pakete melden damit oft veraltete Aufrufe aus dem aufrufenden Code); alle anderen Meldungen und Deprecations im eigenen Code (`engine/`, `recovery/` ohne `vendor/`, `tests/`, erzeugte Dateien) gehen unverändert an die vorherige Fehlerbehandlung bzw. an PHP; die Fehlerbehandlung von PHPUnit (Warnungen und Notices als Fehler) bleibt aktiv, weil die eigene Behandlung nach jedem Ladevorgang wieder entfernt wird.
  - Wer `vendor/bin/phpunit` direkt aufruft, bekommt das bisherige Verhalten.
- Fundstellen: `tests/Unit/LegalNoticesTest.php`, `tests/phpunit.php`, `tests/phpunit-autoload.php`, `tests/Unit/NeutralBrandingTest.php`, `tests/Unit/Bundle/PluginInstallerBundle/StoreClientDisabledTest.php`, `tests/Unit/Components/Pdf/HtmlToPdfRendererTest.php`, `tests/Unit/Components/Theme/Compressor/JsTest.php`, `tests/Unit/Plugin/Backend/SwagUpdate/Components/UpdateSourceTest.php`, `recovery/tests/Unit/NotificationTest.php`, `recovery/tests/Unit/StoreApiTest.php`, `tests/Functional/_sql/migrations/`, `tests/Unit/DemoData/DemoDataCatalogTest.php`, `tests/Functional/Commands/DemoDataInstallCommandTest.php`.

### Entfernte Upstream-Infrastruktur

- Was: entfernt wurden die Upstream-Workflows (`cachix`, `check-code`, `codeql-analysis`, `create-release`, `create-update`, `danger`, `end-to-end`, `phpunit`), `.danger.php`, `.gitlab-ci.yml`, `.envrc`, `devenv.lock`, `devenv.nix`, `devenv.yaml`. Grund: Upstream-Infrastruktur, die dieses Projekt nicht nutzt.
- Hinweis: Eigene Workflows liegen unter `.github/workflows` (siehe „CI-Workflow“).

### Programmieranweisungen

- Was: Arbeitsanweisung für Entwicklerinnen, Entwickler und Code-Werkzeuge mit allen lizenzrechtlichen Vorgaben (Lizenz je Bereich, Änderungsvermerk, Dateiköpfe, Fremdcode, Marken, Quellcodeangebot, Pflichtschritte je PR) sowie der Pflicht zu Featureliste und Handbuch (Abschnitt 11).
- Wo: `.github/PROGRAMMIERANWEISUNGEN.md`; nicht Teil von Release-Archiven (`export-ignore`).

### Projektdokumentation

- Was: `README.md` (Deutsch/Englisch; Status, Herkunft, Lizenz, Unentgeltlichkeit, Marken-, Haftungs- und Gewährleistungshinweise), `CONTRIBUTING.md` (Regeln, Beitragserklärung mit nuevo5-Plugin-Erlaubnis und DCO statt CLA, Projektregel „kostenlos und ohne Bezahlfassung“), `SECURITY.md` (Schwachstellenprozess nach Art. 24 Abs. 1 der Verordnung (EU) 2024/2847, vertrauliche Meldewege, bekannte Schwachstellen der Abhängigkeiten), `CODE_OF_CONDUCT.md` (Verhaltensregeln, Meldung an `security@hqgmbh.de`), `THIRD-PARTY-NOTICES.md`, Lizenztexte (`LICENSES/Apache-2.0.txt`, `themes/Frontend/Responsive/frontend/_public/src/fonts/captcha-OFL.txt`, `engine/Library/Zend/LICENSE.txt`, `engine/Library/Enlight/LICENSE.txt`, `engine/Library/DejaVu/LICENSE.txt`), Issue- und PR-Vorlagen (`.github/ISSUE_TEMPLATE`, `.github/PULL_REQUEST_TEMPLATE.md` mit Checkbox für die Beitragserklärung), `docs/RELEASE-CHECKLISTE.md`. Die Upstream-README liegt unverändert unter `docs/UPSTREAM-README.md`. `CLA.md` ist entfernt.
- Projektleitung und Maintainer: Mathias Goldhan, HQ GmbH (laut `README.md`).
- Rechtlich: Hinweise zu Gewährleistung, Haftung und Marken stehen in `README.md`. Keine Rechtsberatung.

<a id="webserver-vorlage-und-selbsttest"></a>
### Webserver-Vorlage und Selbsttest
- Seit: 21.12.2026.
- nginx: Vorlage `nginx.conf.dist` (MIT-0) mit den Umschreibregeln und Sperren der `.htaccess`-Dateien; Stellen mit `ANPASSEN` vor dem Einsatz anpassen. CI-Job „Webserver-Vorlage (nginx)“ startet sie mit nginx und PHP (FastCGI) und prüft rund 80 Pfade (`.github/scripts/check-nginx-config.sh`; lokal ausführbar, braucht `nginx` und `php-cgi`).
- Apache: `var/.htaccess` sperrt das ganze Verzeichnis (bisher nur einzelne Unterverzeichnisse); die `.htaccess` liefert keine `.map`-Dateien aus (404). Die Regeln stehen zwischen den Markierungen `# BEGIN Shopware` und `# END Shopware` und kommen deshalb mit dem Updater in bestehende Installationen.
- Source-Maps: Keine `.map`-Dateien im Repository (zwei mitgelieferte jQuery-Maps entfernt, Verweis aus der minifizierten Datei des Installers entfernt; der Theme-Build kopiert keine Map mehr). Die CI prüft das (Job „Lizenz-Dateiköpfe“) und prüft, dass der Build des neuen Backends unter `web/admin/` keine Maps enthält.
- Selbsttest in *Einstellungen > Systeminfo*, Gruppe „Webserver“: Ruft `/admin-app/package.json`, eine kurzzeitig angelegte Prüfdatei unter `var/` und `files/documents/`, `.git/HEAD` und `.env` über die Adresse des Hauptshops ab. Status „gesperrt (HTTP …)“, „ERREICHBAR (HTTP …)“ (nur wenn der Inhalt wirklich ausgeliefert wird) oder „nicht geprüft“ (Shop nicht erreichbar, Prüfdatei nicht anlegbar, Passwortschutz vor dem Shop). Zusätzlich Warnung, wenn der Theme-Compiler Source-Maps erzeugt.
- Konsole: `bin/console nuevo5:webserver:check`; Rückgabewert 0 (alles gesperrt), 1 (mindestens ein Pfad erreichbar), 2 (mindestens eine Prüfung nicht möglich). Antwortet der Shop mit HTTP 401 (vorgeschalteter Passwortschutz), steht dort „nicht geprüft“ mit Hinweis; der Rückgabewert ändert sich dadurch nicht. Für Monitoring geeignet.
- Dateien: `engine/Nuevo5/Components/Webserver/WebserverProtectionCheck.php`, `engine/Nuevo5/Commands/WebserverCheckCommand.php`, `engine/Shopware/Controllers/Backend/Systeminfo.php`, `themes/Backend/ExtJs/backend/systeminfo/view/systeminfo/configlist.js`, `snippets/backend/systeminfo/view.ini`; Test `tests/Unit/Components/Webserver/WebserverProtectionCheckTest.php`.
- Stand 23.12.2026: Die `.htaccess` sperrt Quelltext, Werkzeuge, Bibliotheken, versteckte Dateien, Kopien, `files/update/` und Archive im Hauptverzeichnis; die Regeln betreffen nur vorhandene Dateien, eine Kategorie `/tools/` bleibt erreichbar. Kein PHP in `media/`, `files/` und `web/`. In nginx antwortet für `build/`, `docs/`, `snippets/`, `tests/` und `tools/` immer der Shop. Aus `engine/Library/` sind nur `ExtJs` und `TinyMce` abrufbar.
- Der Selbsttest ruft zusätzlich `vendor/composer/installed.json` ab.

### Theme-Compiler frische Installation

- Status: umgesetzt (PR #3). Prüfung per CI (Referenz-Testset) und auf einer frischen Installation steht aus.
- Was: Bei einer frischen Installation hinterließ `sw:theme:cache:generate` ein leeres `web/cache`, weil `Compiler::compile()` die gerade erzeugten Dateien als „alte“ löschte (gleicher Zeitstempel). Jetzt werden alte Dateien nur gelöscht, wenn sich der Zeitstempel geändert hat.
- Wo: Konsolenbefehl `bin/console sw:theme:cache:generate`; betrifft auch das Leeren des Theme-Caches im Backend (zu verifizieren).
- Fundstellen: `engine/Shopware/Components/Theme/Compiler.php` (`compile`, `clearThemeCache`, `clearDirectory`), `engine/Shopware/Components/Theme/DBALTimestampPersistor.php` (`getCurrentTimestamp`), Test `tests/Unit/Components/Theme/CompilerTest.php`.
- Nach erfolgreicher Prüfung den Status-Zusatz entfernen.

### Module der Admin-API und Fragmente

- Was: Jedes Modul des neuen Backends hat eigene Dateien für Dienste, Routentabelle, OpenAPI-Teil, Anleitung, Beschreibung und Einträge für Changelog, Featureliste und Handbuch. Gleichzeitige Pull Requests stören sich dadurch nicht.
- Wo: `engine/Shopware/Components/DependencyInjection/admin-api/<modul>.xml`, `tests/Unit/AdminApi/routes/<modul>.php`, `docs/admin-api/openapi/<modul>.yaml`, `docs/admin-api/<modul>.md`, `docs/backend/<modul>.md`, `changelog.d/<modul>.md`. Liste der Module und Regeln: `docs/backend/README.md`.
- Befehle (ohne installierten Shop, nicht in Release-Archiven):
  - `php tools/admin-api/openapi.php` schreibt `docs/admin-api/openapi.yaml` aus den Teilen und die Endpunktliste in `docs/admin-api/README.md` aus den Titeln der Seiten, `--check` vergleicht nur. Doppelte Schlagwörter, Pfade und Bausteine brechen ab.
  - `php tools/changelog/transfer.php` überträgt die Fragmente nach `CHANGELOG.md`, `FEATURELISTE.md` und in dieses Handbuch und löscht sie; `--check` prüft nur, `--none` meldet offene Fragmente vor einem Release. Ist ein Fragment ungültig, wird nichts geändert.
- Neues Modul ohne vorbereitete Datei: zusätzlich eine Importzeile in `admin-api.xml` (der Lader des Kerns kennt keine Platzhalter) und eine Zeile in der Modulliste in `docs/backend/README.md`. Fehlt eine davon, schlagen `RoutingTest` oder `OpenApiDocumentationTest` fehl.
- Release-Archive: enthalten die Dienstdateien, die Seiten `docs/admin-api/*.md` und noch nicht übertragene Fragmente (Änderungsvermerk nach AGPLv3 § 5 a), nicht `tools/admin-api/` und `tools/changelog/`. Geprüft mit `.github/scripts/check-export-archive.sh`.
- Fundstellen: `tests/Unit/AdminApi/AdminApiModules.php`, `RoutingTest.php`, `OpenApiDocumentationTest.php`, `tests/Unit/Tools/OpenApiMergerTest.php`, `EndpointListTest.php`, `ChangelogFragmentsTest.php`, `tools/admin-api/`, `tools/changelog/`, `.gitattributes`.

### Tests für Module des neuen Backends

- Was: Trait `AdminApiBehaviour` für Funktionstests der Admin-API (Anmeldung, Rolle mit einzelnen Rechten, Zurücksetzen), Prüfung jeder Antwort gegen `docs/admin-api/openapi.yaml`, Browsertest aller Modulseiten mit axe-core.
- Anleitung: `docs/backend/README.md`, Abschnitt „So testet ein Modul“. Vorbild: `tests/Functional/AdminApi/CustomerApiTest.php`.
- Browsertest: `.github/scripts/accessibility-backend.sh`, in der CI im Job „Barrierefreiheit Storefront und Backend (axe-core)“, Bericht im Artefakt `accessibility-report` unter `backend/`. Seiten kommen aus `admin-app/src/features/<modul>/module.ts`. Fehlschlag bei Fehlern der Seite und Befunden der Schwere „critical“.
- Grenzen: Dialoge, Reiter, Eingaben und Tastaturbedienung prüft der Browsertest nicht. Die übrigen Module nutzen den Trait noch nicht; ihre Antworten sind nicht gegen OpenAPI geprüft.
- Fundstellen: `tests/OpenApi/`, `tests/Unit/OpenApi/`, `tests/accessibility/backend-axe.mjs`, `tests/accessibility/backend-pages.mjs`.

### Listenexport für eigene Listen

- Attribut `#[ListExport('dateiname', personalData: …)]` an der Methode der Liste, Schaltfläche `ListExportButton.vue`: `docs/backend/list-exports.md`.
- Dateien liegen unter `var/nuevo5/list-exports`, Einträge in `s_nuevo5_list_exports` (Migration 3200).

### Gemeinsame Admin-API

- Was: Endpunkte und Dienste, die alle Module des neuen Backends nutzen: Datensätze suchen und auflösen, Übersetzungen je Shop, Medien, Kategoriebaum, Shops, Verwendung vor dem Löschen, Fortschritt von Läufen, gezieltes Auffrischen von HTTP-Cache und SEO-Adressen.
- Wo: Endpunkte in `docs/admin-api/shared-records.md`, `media.md`, `categories.md`, `shops.md` und `background-runs.md`; eigene Typen für Module und Plugins in `docs/backend/shared-records.md`.
- Rechte: Das Recht hängt vom Typ ab. Katalog- und Stammdaten (z. B. Artikel, Hersteller, Länder) kann jeder angemeldete Backend-Benutzer zur Auswahl suchen, Kunden, Bestellungen, Gutscheine, Medien und Benutzer nur mit dem passenden Recht.
- Update: Migration `3199-shared-records-privileges.php` legt `notification:delete` an und ergänzt, welche Rechte das Leserecht voraussetzen. Rollen ändern sich nicht; wer Benachrichtigungen löschen soll, braucht das neue Recht.

### Kategorien: Admin-API und Läufe

- Endpunkte unter `/v1/categories`, siehe `docs/admin-api/categories.md`; Aufbau und eigene Reiter auf der Kategorieseite: `docs/backend/categories.md`.
- Läufe der Art `category_tree` in `s_nuevo5_category_runs` (Migration 3202); abgeschlossene werden nach 30 Tagen beim nächsten Lauf gelöscht.

### Verwendungen von Medien für Plugins

- Der Aufräumlauf durchsucht alle Tabellen nach Dateinamen und alle Spalten, die nach einem Medium heißen. Speichert ein Plugin Nummern von Medien in einer anders benannten Spalte, meldet es sie über `Shopware_Collect_MediaPositions`.
- `sw:media:cleanup` nutzt dieselbe Suche, verschiebt aber ohne Rückfrage. Bei großen Datenbanken außerhalb der Hauptzeiten ausführen.

### Seiten in die Einstellungen einhängen

- Dienst mit dem Tag `nuevo5.admin_api.settings_page_provider`, dazu `settingsPages` in `module.ts`. Texte, Auswahllisten und Sonderlogik beim Speichern haben eigene Tags. Anleitung mit Beispiel: `docs/backend/settings.md`.
- Über die Admin-API: `GET`/`PUT /admin-api/v1/settings/forms/{name}`, auch mit Zugangsschlüssel. Einzelheiten: `docs/admin-api/settings.md`.

### Kategorien: Artikel und Duplizieren

- Endpunkte unter `/v1/categories/{id}/…`, siehe `docs/admin-api/category-articles.md`; Aufbau: `docs/backend/category-articles.md`.
- Läufe der Art `category_copy` in `s_nuevo5_category_copy_runs` und `s_nuevo5_category_copy_entries` (Migration 3203); abgeschlossene werden nach 30 Tagen beim nächsten Duplizieren gelöscht.

### Gutscheine: Admin-API und Läufe

- Endpunkte unter `/v1/vouchers`, siehe `docs/admin-api/vouchers.md`; Aufbau und Regeln der Codes: `docs/backend/vouchers.md`.
- Läufe der Art `voucher_codes` in `s_nuevo5_voucher_code_runs` (Migration 3206); abgeschlossene werden nach 30 Tagen beim nächsten Erzeugen gelöscht.
- Art in `s_emarketing_vouchers.voucher_type` (Migration 3400), Regeln in `docs/backend/vouchers.md#arten`. Der gekürzte Betrag und der Name stehen in der Position des Warenkorbs; Plugins lesen sie dort und rechnen nicht mit dem Wert des Eintrags. Eine solche Position erkennen sie an `modus` 2, nicht am Namen: Er ist je nach Art und Sprache verschieden. `sBasket::sAddVoucher()` nennt bei einer Rabattaktion, von der nichts übrig bleibt, zusätzlich `reason`.

### Zahlungsarten: Admin-API

- Endpunkte unter `/v1/payment-methods` und `/v1/risk-rules`, siehe `docs/admin-api/payment-methods.md`; Entscheidungen und Verhalten des Shops: `docs/backend/payment-methods.md`.

### Textbausteine: Admin-API und Import

- Endpunkte unter `/v1/snippets`, siehe `docs/admin-api/snippets.md`; Regeln beim Speichern: `docs/backend/snippets.md`.
- „Technische Namen“ in der Liste zeigt Namespace und Name und erlaubt Umbenennen und Löschen ganzer Bereiche, zum Beispiel nach dem Entfernen eines Plugins.
- Importe laufen als Art `snippet_import` der Hintergrundverarbeitung und nutzen deren vorhandene Tabellen, keine Migration nötig.

### Versandarten: Admin-API

- Endpunkte unter `/v1/shipping-methods` und `/v1/holidays`, siehe `docs/admin-api/shipping-methods.md`; Entscheidungen und Verhalten des Shops: `docs/backend/shipping-methods.md`.

### Änderungen der Admin-API protokollieren

- Jede erfolgreiche schreibende Anfrage steht automatisch im Backend-Protokoll. Plugins müssen nichts tun.
- Eine Route, die nichts ändert, endet auf `.preview`, `.check`, `.analyze` oder `.step`; dann entsteht kein Eintrag. Löschende Routen enden auf `.delete`, `.delete_…` oder `_delete`, `.remove`, `.trash`, `.clear` oder `.revoke`.
- Einzelheiten: `docs/backend/system-info.md`.

### Systemprüfung erweitern

- Prüfungen des Kerns liegen in `engine/Nuevo5/AdminApi/SystemCheck/Check/`. Aufbau, Regeln und Messwerte: `docs/backend/system-check.md`.
- Prüfungen von Plugins: `docs/plugins/systempruefung.md`.
- `bin/console nuevo5:cron:check` eignet sich für eigene Überwachung: Rückgabe 0, 1 oder 2.

### Blogartikel auf der Artikelseite: Themes

- Eigene Themes, die `frontend/detail/content.tpl` ganz ersetzen, übernehmen den Block `frontend_detail_index_blog_articles`. Aussehen: `frontend/detail/blog_articles.tpl` und `_modules/product-blog.less`.
- Nach dem Update die Themes neu kompilieren.

### Neues Backend

- Menü, Suche und Rahmen erweitern: `docs/backend/shell.md`. Module nennen ihren Platz im Hauptmenü in `module.ts` (`navPages`); Einträge in `s_core_menu` bleiben, wie sie sind.
- Persönliche Einstellungen eines Moduls: `docs/backend/user-settings.md`. Sie liegen in `s_core_auth_config` unter Namen mit `nuevo5.`.

### Newsletter-Versand

- Aufbau, Sperre, Zustelldaten und Hooks: `docs/backend/newsletters.md`; Endpunkte: `docs/admin-api/newsletters.md`.
- Läufe der Art `newsletters` verarbeitet der Cronjob „Nuevo5BackgroundRuns“ oder `nuevo5:runs:work`.

### Updates signieren

- Entfällt seit 02.01.2027: Updates brauchen keine Signaturschlüssel mehr, siehe [Pakete und Vorabversionen](#pakete-und-vorabversionen).

### Suchserver

- Das Feld `listing` eines Artikels im Index (`Shopware\Bundle\ESIndexingBundle\Struct\ProductListing`) sagt, für welche Listen die Variante steht. Abfragen dafür baut `Shopware\Bundle\SearchBundleES\VariantListing`.
- Eigene Bedingungen von Plugins gelten auch bei Varianten: Der Shop fragt dann zuerst, welche Variante je Eintrag die erste passende ist (`VariantSelector`).
- Braucht eine neue Version ein weiteres Feld im Index: `ProductMapping::VERSION` erhöhen, dann meldet die Systemprüfung alte Indizes.

### Einkaufswelten in der Admin-API

<a id="einkaufswelten-admin-api"></a>
- Lesen: `GET /v1/emotions/{id}` liefert Einstellungen, Elemente, Ansichten, Werte und Medien. Vorschaukopien des klassischen Moduls werden nicht gefunden.
- Speichern: `POST /v1/emotions` und `PUT /v1/emotions/{id}`. Nur Geändertes wird geprüft und geschrieben, `elements` ist die vollständige Liste. `warnings` nennt, was der Shop nicht wie erwartet zeigt.
- Bausteine: `GET /v1/emotions/components` beschreibt alle Elemente, auch die von Plugins. Felder mit eigenem Ext-JS-Code haben `form: null` und bleiben im klassischen Modul bearbeitbar.
- Templates: `/v1/emotion-templates` legt an, ändert, kopiert und löscht. Nur Dateinamen ohne Pfad; Template 1 und verwendete Templates bleiben. `missingIn` nennt Themes ohne die Datei.
- Rechte: Ressource `emotion` mit `read`, `create`, `update` und `delete`.
- Muster für eigene Clients: `tests/Unit/AdminApi/Emotion/fixtures/emotion.json`.
- Liste: `GET /v1/emotions`, Filter und Spalten nennt `GET /v1/emotions/schema`. Ohne Shop-Zuordnung gilt eine Einkaufswelt in jedem Shop, eine Landingpage in keinem.
- Umschalten: `PATCH /v1/emotions/{id}/status` mit `active`, `position` und dem Wert `statusChanged` aus der Liste.
- Löschen: `DELETE /v1/emotions/{id}` und `POST /v1/emotions/batch-delete`. Untergeordnete Landingpages und Einstellungen sperren immer, Links und Ersetzungen nur ohne `force`.
- Plugins: Ereignis `Nuevo5_AdminApi_Emotion_Deleted` mit `emotionId`.
- Kopieren: `POST /v1/emotions/{id}/duplicate`, wahlweise mit `name` und `devices`. Die Kopie ist immer inaktiv, die einer Landingpage wird ihr untergeordnet.
- Element übersetzen: `GET` und `PUT /v1/emotions/{id}/elements/{elementId}/translations/{shopId}`. `null` entfernt die Übersetzung eines Feldes.
- Freie Flächen füllen: Feld `autofill` der Einkaufswelt, `null` entfernt die Einstellungen.
- Löschen von Product Stream, Kategorie oder Sortierung meldet Einkaufswelten, die daraus Artikel holen. Dort zuerst eine andere Quelle wählen.
- Hinweis `stream_list_empty`: Niemand sieht die Einkaufswelt. `customerStreamIds: null` speichern, dann sehen sie alle.
- Vorschau freier Flächen: `POST /v1/emotions/autofill/preview` speichert nichts und rechnet wie der Shop, für Product Streams mit dem Recht `productstream:read`. Grenzen: 1000 Elemente, 1000 Artikelnummern, 100 Artikel je Antwort.

### Einkaufswelten: Vorschau

- Kopie in `s_emotion` mit `preview_id`, eine je Einkaufswelt, auch vom klassischen Modul benutzt. Eigene Abfragen auf `s_emotion` brauchen `preview_id IS NULL`.
- Cronjob `Nuevo5EmotionPreviewCleanup` täglich, legt Migration 3231 an. Er löscht Kopien nach 24 Stunden und solche ohne Original.

### Einkaufswelten: Import

- Entpackte Dateien liegen bis zum Ende des Imports unter `plugin_management.directory`; der Cronjob `Nuevo5EmotionImportCleanup` räumt stündlich auf.
- Dateiformat und Regeln: `docs/backend/emotion-transfer.md`.

### Webhooks einrichten

- `config.php`: `'nuevo5_webhooks' => ['enabled' => false]` verbietet Webhooks für die ganze Installation. Ziele im eigenen Netz gibt nur `allow_internal` frei, als Liste aus `host:port`.
- Mehr: `docs/backend/webhooks.md`.

### Tests in mehreren Teilen gleichzeitig

- Aufruf: `php tests/phpunit-parallel.php --parts=3 -- --exclude-group=elasticSearch` (alles nach `--` geht an PHPUnit; weitere Optionen im Kopf der Datei). Braucht einen installierten Shop, `tar`, `mysqldump`, `mysql` und einen Datenbankbenutzer, der `<Datenbank>_part<n>` anlegen darf. Einzelne Tests weiter mit `php tests/phpunit.php --filter …`.
- Jeder Teil hat eine eigene Kopie des Shops, eine eigene Datenbank und einen eigenen Ordner für temporäre Dateien. Danach wird alles wieder gelöscht (`--keep` behält es).
- Die Liste der Testdateien wird in ihrer Reihenfolge in gleich lange Abschnitte geteilt (Laufzeiten in `tests/phpunit-parallel.json`). Neue Dateien laufen automatisch mit. Weichen die Teile in der Dauer stark voneinander ab: `--write-times` schreibt die Zeiten neu.
- Rot wird der Lauf auch, wenn ein Test der Liste (`--list-tests-xml`) fehlt oder doppelt lief oder ein Teil ohne Ergebnis endete (Absturz, `exit`, zu wenig Speicher); genannt wird der Test, der zuletzt lief.
- Testdateien ohne gelistete Tests (ausgenommene Gruppen, aber auch falscher Klassenname oder Klasse ohne Tests) lädt der letzte Teil mit, damit PHPUnit solche Fehler wie im Gesamtlauf meldet.
- Tests dürfen sich nicht auf Reste anderer Testklassen verlassen. Geht es nicht anders, stehen die Dateien mit Grund unter `together` in `tests/phpunit-parallel.json` und laufen im selben Teil.
- CI: PHPStan, PHP-CS-Fixer und Unit-Tests laufen neben den Funktionstests (`.github/scripts/background.sh`); jede Prüfung hat einen eigenen Schritt mit Protokoll und Ergebnis.

### Eigene Plugins entwickeln

<a id="plugin-anleitung"></a>
- Was: Anleitung für Hersteller, vom kleinsten Plugin mit einer Seite im Backend bis zu jedem Erweiterungspunkt. Beispiele und Vorlagen darf jeder übernehmen (MIT-0).
- Wo: [`docs/plugins/README.md`](../plugins/README.md), Dateien in `plugin-sdk/examples/` und `plugin-sdk/templates/`.
- Neue Plugins nutzen im Shop kein jQuery mehr. Bestehende Plugins mit jQuery laufen weiter, ein Enddatum gibt es nicht.

### Bilder in Themes

<a id="bilder-in-themes"></a>
- Artikelboxen (`listing/product-box/*.tpl`) und `blog/box.tpl` nehmen die Variable `imageLoading` an: `{include file="frontend/listing/box_article.tpl" imageLoading="lazy"}`. Ohne die Variable lädt das Bild sofort wie bisher.
- `{imageSize image=$sArticle.media thumbnail=0}` schreibt `width` und `height` des Vorschaubilds. Fehlt die Größe in der Medienverwaltung oder ist es ein SVG, kommt nichts heraus.
- Nur dort verwenden, wo das CSS dem Bild keine Höhe vorgibt. Artikelboxen, Bildergalerie, Slider und Einkaufswelten halten den Platz schon frei; Attribute würden Bilder dort verzerren.
- Eigene Templates, die diese Dateien überschreiben, laufen unverändert weiter und laden ihre Bilder wie bisher.
- Slider: Der Artikel-Slider lädt seine Bilder, sobald der Mauszeiger darauf steht oder er sich bewegt; die Bildergalerie lädt immer das vorige und nächste Bild mit.
- `{imageSize}` steht jetzt auch am Kategoriebanner. Gibt ein Theme dem Banner nur eine feste Höhe oder `max-height`, bleibt das Bild wie bisher unverzerrt und links ausgerichtet (`object-fit: contain`); für eine andere Ausrichtung `object-position`, zum Füllen `object-fit: cover` setzen. Themes ohne die Stile von „Responsive“ brauchen eine dieser Angaben selbst.
- Einkaufswelten setzen je Element `$imageLoading` (`lazy`, wenn es auf allen Geräten mindestens 900 Pixel unter dem Anfang beginnt; im Modus `resize`, der das Raster auf dem Handy verkleinert, 3300) und `$imagePriority` (`high` für das erste Banner in der ersten Zeile).
- Slider mit eigener Kopie von `jquery.image-slider.js`: Die weiteren Bilder eines Banner-Sliders haben `loading="lazy"` und brauchen eine Höhe, sonst lädt der Browser sie nicht. Dafür stehen `width` und `height` am Bild; das Theme-CSS darf die Höhe nicht auf 0 setzen.
- Die Bildergalerie kopiert ihre Bilder in ein Dokument, das nicht angezeigt wird: Eine Kopie mit `.clone()` lädt der Browser auch mit `loading="lazy"` sofort.

### Datenbankabfragen und Messung

<a id="datenbankabfragen-und-messung"></a>
- Stammdaten, die eine Seite mehrfach braucht, mit `Nuevo5\Components\Dbal\ReferenceRows::fetch()` lesen. Das Ergebnis gilt höchstens 5 Sekunden und nur im selben Aufruf. Schreiben über DBAL, Doctrine ORM oder `Shopware()->Db()`, Transaktionen und Sperren beenden es.
- Ergebnisse mit mehr als 1.000 Zeilen werden nicht gemerkt.
- Nicht für Warenkorb, Bestellungen, Kunden, Bestand und Preise verwenden. Änderungen, die ein anderer Aufruf oder eine zweite eigene Datenbankverbindung schreibt, sieht der laufende Aufruf erst nach den 5 Sekunden.
- Eigene Listen der Admin-API: Spalten mit eindeutigem Index bekommen `unique: true`. Bei Listen mit vielen Verknüpfungen `apply($builder, $query, true)` aufrufen, wenn die ID der Haupttabelle der Schlüssel ist.
- Messen: `build/performance/README.md`. Grenzen für die Zahl der Abfragen: `tests/Functional/Performance/QueryCountTest.php`.

### Prüfung der PDF-Belege mit veraPDF

- `.github/scripts/check-pdfa.sh` prüft alle PDF aus den Funktionstests: jede auf PDF/UA-1, ZUGFeRD zusätzlich auf PDF/A-3b. Jeder Bericht zu jeder Datei zählt, und jeder angegebene Standard braucht einen.
- Mit `VERAPDF=<Pfad>` nimmt das Skript ein vorhandenes veraPDF, statt es herunterzuladen.
- Die Klassen in `engine/Nuevo5/Components/Pdf` erweitern geschützte Methoden von Dompdf 3.1. Deshalb nennt `composer.json` genau eine Version. Vor einem Update von Dompdf `AccessiblePdfTest` mit der neuen Version ausführen: Eine geänderte Signatur kann PHP nicht abfangen, dann entstünde kein Beleg.

### Zwischenspeicher und Kommandozeile (Marke im Cache-Verzeichnis)

- Was: APCu gehört zum jeweiligen PHP-Prozess, die Kommandozeile erreicht das von PHP-FPM nicht. Im Cache-Verzeichnis liegt deshalb die Datei `cache-mark` mit einem Zufallswert. Er ist Teil der Namen aller Einträge in APCu. Ändert er sich, gelten die alten Einträge nicht mehr und werden gelöscht.
- Wann sich der Wert ändert: beim Leeren der Einstellungen, der Metadaten oder des ganzen Caches (Backend, REST-API, Kommandozeile), bei `sw:config:set` und `sw:plugin:config:set`, bei geänderten Freitextfeldern auf der Kommandozeile und wenn das Cache-Verzeichnis gelöscht wird, also auch bei jedem Update.
- Kosten: je Aufruf wird eine kleine Datei gelesen. Nach einer Änderung liest der erste Aufruf Einstellungen und Metadaten neu.
- Grenzen: Redis nutzt die Marke nicht, weil sich mehrere Server eine Datenbank teilen können. Einstellungen, die ein Template mit `{config}` ausgibt, stehen im kompilierten Template und ändern sich erst nach `sw:cache:clear`.

### Service-Container: Prüfung auf Änderungen

- Der Container wird neu erzeugt, wenn sich eine Datei ändert, aus der er entstanden ist. PHP-Klassen prüft der Shop mit APCu höchstens alle zwei Sekunden, `services.xml`, `config.php` und alle anderen Dateien bei jedem Aufruf. Ohne APCu prüft er alle Dateien bei jedem Aufruf.

### Regeln des Plugin-Migrationstools, Stand 26.12.2026

<a id="plugin-migrationstool-regeln-2"></a>
- Was: ergänzt und ändert die Tabelle im Abschnitt „Plugin-Migrationstool“. Wo beide abweichen, gilt diese.
- Neue Regeln:

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-type-constants-removed` | D1 | blockiert | Typ-Konstanten ohne Nachfolger in DBAL 4 |
| `dbal-exception-new` | D1 | geht nach Anpassung (Umbau) | new DBALException() |
| `orm-entity-extends-entity` | D1 | blockiert | Entität erweitert eine andere Entität |
| `orm-schema-filter` | D1 | blockiert | Filter für Tabellennamen mit einem regulären Ausdruck |
| `symfony-exception-event-methods` | D2 | geht nach Anpassung (Umbau) | getException() am Ereignis für Ausnahmen |
| `symfony-form-extended-type-manual` | D2 | blockiert | Form-Erweiterung mit getExtendedType(), Rückgabewert unklar |
| `psr3-exception-context` | D5 | geht nach Anpassung (Umbau) | Ausnahme als Kontext einer Log-Meldung |
| `nuevo5-api-controller-rights` | nuevo5 | geht | Controller der REST-API ohne eigenes Recht |
| `nuevo5-csrf-whitelist` | nuevo5 | geht | Ändernde Aktion ohne Prüfung des CSRF-Tokens |
| `nuevo5-document-link` | nuevo5 | blockiert | Beleg über einen Link ohne CSRF-Token |
| `nuevo5-config-plain-secret` | nuevo5 | geht | Einstellung mit Zugangsdaten im Klartext |
| `nuevo5-config-unencrypted` | nuevo5 | geht | Geheime Einstellung wird unverschlüsselt gespeichert |
| `nuevo5-config-sql` | nuevo5 | geht | Einstellungen direkt aus der Datenbank |
| `php-functions-without-effect` | PHP | geht (Umbau) | Aufruf ohne Wirkung |
| `php-utf8-functions` | PHP | geht (Umbau) | utf8_encode() oder utf8_decode() |
| `php81-null-argument` | PHP | geht (Umbau) | null für einen Parameter, der es nicht annimmt |
| `php80-optional-before-required` | PHP | geht (Umbau) | Vorgabewert vor einem Pflichtparameter |
| `php82-dynamic-property` | PHP | geht (Umbau) | Nicht deklarierte Eigenschaft |
| `library-service-class-missing` | D5 | blockiert | Dienst mit einer Klasse, die nuevo5 nicht enthält |
| `psr7-return-types-manual` | D5 | blockiert | Eigene PSR-7-Klasse ohne Rückgabetypen, Umbau unklar |

- Geänderte Regeln:

| Regel | Stufe | Ergebnis | Was |
| --- | --- | --- | --- |
| `dbal-result-fetch-removed` | D1 | geht nach Anpassung (Umbau) | Entfernte Abrufmethoden am DBAL-Ergebnis |
| `dbal-result-fetch-manual` | D1 | blockiert | Entfernte Abrufmethoden am DBAL-Ergebnis mit anderem Abrufmodus |
| `dbal-type-constants` | D1 | geht nach Anpassung (Umbau) | Typ-Konstanten an Doctrine\DBAL\Types\Type |
| `dbal-removed-classes` | D1 | blockiert | Entfernte Klassen von Doctrine DBAL |
| `symfony-removed-event-classes` | D2 | geht nach Anpassung (Umbau) | Umbenannte Ereignisklassen von Symfony |
| `symfony-form-extended-type` | D2 | geht nach Anpassung (Umbau) | Form-Erweiterung mit getExtendedType() |
| `monolog-processor-array-call` | D5 | geht nach Anpassung (Umbau) | Prozessor von Monolog mit einem Array aufgerufen |
| `psr7-return-types` | D5 | geht nach Anpassung (Umbau) | Eigene PSR-7-Klasse ohne Rückgabetypen (psr/http-message 2) |
| `php-deprecated-functions` | PHP | geht | Veraltete PHP-Funktion |

- `PDO::FETCH_GROUP` wird zu `Nuevo5\Components\Dbal\GroupedResult`. Die Klasse liefert dasselbe wie PDO, auch bei doppelten Spaltennamen (`SELECT id, a.*`).
- Prozessoren von Monolog, die ein Plugin direkt mit einem Array aufruft: `$processor(LogRecordFactory::fromArray($record))->toArray()` (`Nuevo5\Components\Log\LogRecordFactory`).
- PSR-7-Klassen: Umgebaut wird nur, wenn jeder Rückgabewert sicher zum Typ passt. Das Tool liest dafür Typen von Eigenschaften und Parametern und die Werte privater Eigenschaften. Sonst meldet `psr7-return-types-manual` Methode und Typ.
- Anonyme Klassen werden bei überschriebenen Methoden mitgeprüft.
- Abgleich mit Shopware 5.7.20 am 26.12.2026 (Blöcke und Vorlagen von Bare und Responsive, Dienst-IDs, Ereignisse, jQuery-Plugins der Storefront): nichts davon fehlt in nuevo5, deshalb gibt es dafür keine Regel. Nicht verglichen: Parameter der Ereignisse und Inhalte der Blöcke.
- Entitäten des Kerns (`Resources/core-entities.php`) erzeugt `build/plugin-migration/generate-core-data.php`.

### psr/http-message 2: Änderungen für Plugins

- Seit 26.12.2026 ergänzt das Plugin-Migrationstool die Rückgabetypen eigener PSR-7-Klassen (`psr7-return-types`). Der Satz „Noch kein automatischer Umbau“ oben gilt nicht mehr.

### Umstiegs-Assistent und Paket

- Der Assistent läuft mit PHP 7.4 bis 8.5, ohne Code des Shops, in kurzen Stücken; der Stand steht in `stand.json` bei der Sicherung. Den liest auch der Prüfbericht (`Nuevo5\AdminApi\Migration`).
- Die Kennzahlen stehen im Assistenten (`Figures`) und in `KeyFigures`; `UmstiegsAssistentTest` vergleicht beide und die Regeln für den Inhalt des Pakets.
- `build/umstiegs-check/generate.php` schreibt Regeln, Dienste und Prüfsummen an das Ende des Umstiegs-Checks; `build/update/package.sh` baut das Paket ([Anleitung](../../build/update/README.md)).
- Rückmeldung: Klasse `Feedback` im Umstiegs-Check, Format in [`umstieg-rueckmeldung.md`](../umstieg-rueckmeldung.md). Neue Prüfungen mit Warnung oder Fehler brauchen dort eine Kennung in `CODES`, neue Gründe bei Plugins eine in `REASONS`; `UmstiegsRueckmeldungTest` prüft das. In `KNOWN_PLUGINS` nur Plugins mit öffentlicher Quelle aufnehmen.

### Fehler auf der Konsole

- Seit 26.12.2026 zeigt `bin/console` auch Fehler von PHP (`Error`, Syntaxfehler, Speicherende) und schreibt sie ins Log. Exitcode 1, bei nicht abfangbaren Fehlern 255.
- Stammt der Fehler aus einem Plugin, stehen dessen Name und der Befehl zum Ausschalten dabei. Vor dem Start des Befehls zählen auch die Aufrufer im Stacktrace, danach nur die Datei, in der der Fehler entstand.
- Fundstellen: `engine/Shopware/Components/Console/Application.php` (`reportErrors()`), `engine/Nuevo5/Components/Plugin/PluginOfError.php`, [`../backend/plugin-management.md`](../backend/plugin-management.md#notfall-zugang).

### Metadaten in Themes

- Neue Blöcke in `frontend/index/header.tpl`: `frontend_index_header_meta_title_og`, `frontend_index_header_meta_title_twitter`, `frontend_index_header_meta_url_og`. Vorhandene Blöcke behalten Namen und Platz; Themes, die `frontend_index_header_meta_tags_opengraph` ersetzen, geben weiter ihre eigenen Angaben aus.
- `$SeoPageNotFound` ist auf der Seite „nicht gefunden“ gesetzt. Dort bleiben Canonical und `og:url` leer.
- `$sCategoryContent.firstPageParams`: Parameter der ersten Seite einer Kategorie oder eines Herstellers für `{url params=…}`; `sPage` ist nur mit Einkaufswelt enthalten.
- Der Link zur ersten Seite trägt `data-first-page-link="true"` statt `data-action-link="true"`. Eine ältere Kopie von `jquery.listing-actions.js` in einem Theme folgt ihm als gewöhnlichem Link, gewählte Filter gehen dabei verloren.
- Überschrift: `{include file="frontend/_includes/page-headline.tpl" headline=$name}`. Blöcke `frontend_home_index_headline`, `frontend_listing_index_headline`, `frontend_blog_listing_headline`.

### Überschriften in der Plugin-Konfiguration

- Eine `config.xml` kennt keine Überschriften. Plugins behelfen sich mit einem Element vom Typ `button` ohne Funktion, dessen Beschriftung eine Linie enthält, z. B. `--- Zugangsdaten ---`. Das neue Backend macht daraus eine Gruppe mit allen Feldern bis zur nächsten Überschrift.
- Erkannt werden mindestens zwei Linienzeichen (`-`, `–`, `—`, `=`, `_`, `*`, `#`, `~`) vor und hinter dem Text. Eine Linie ohne Text wird weggelassen.
- Bis zu vier Gruppen sind alle offen. Bei mehr sind nur die erste, die letzte und die offen, die ein Pflichtfeld oder einen eigenen Wert des Shops enthalten. Die letzte Gruppe reicht bis zum Ende des Formulars; gliedere deshalb auch die Felder dahinter.
- Schaltflächen mit eigener Funktion gibt es weiter nur im klassischen Backend.

### Pakete und Vorabversionen

- Zwei Versionen: die von nuevo5 (`Nuevo5Version`, Anzeige und Updates) und die der Plugins (`shopware.release.version`, immer 5.7.20). Im Repository stehen Platzhalter, `build/update/package.sh` ersetzt sie.
- Vor dem Bau `build/update/release.json` anpassen: Version, älteste Version für ein direktes Update, Sicherheitsupdate ja oder nein, Hinweise auf Deutsch und Englisch. Daraus entsteht `update.json` neben dem Paket.
- Shops holen Updates aus den Releases auf GitHub. Tag ist die Version ohne „v“. Release als Entwurf anlegen, alle Dateien hochladen, Vorabversionen (`-alpha.N`, `-beta.N`, `-rc.N`) als „Pre-release“ kennzeichnen, dann veröffentlichen.
- Prüfsumme und Paket liegen am selben Ort, die Herkunft sichert das GitHub-Konto. Ab RC 1 ist Zwei-Faktor-Anmeldung für alle Personen mit Schreibzugriff Voraussetzung.
- Anleitung: [`build/update/README.md`](../../build/update/README.md), Technik: [`docs/backend/software-updates.md`](../backend/software-updates.md), Hinweise für Tester: [`docs/BETA.md`](../BETA.md).
- *Shops take updates from the releases on GitHub. The tag is the version without "v". Create the release as a draft, upload all files, mark pre-releases, then publish. `package.sh` writes `update.json` from `build/update/release.json`.*

### Testabdeckung

- Was: Der Workflow „Testabdeckung“ (`.github/workflows/coverage.yml`) misst sonntags und von Hand mit Xdebug, welche Anweisungen des PHP-Kerns (`engine/Nuevo5`, `engine/Shopware`, `engine/Library/Enlight`) die Unit- und Funktionstests ausführen. Er läuft getrennt von den Pull Requests.
- Ergebnis: Tabelle nach Bereichen in der Zusammenfassung des Laufs. Es gibt keinen Mindestwert. Der Lauf schlägt fehl, wenn ein Bericht fehlt; ob die Tests bestehen, prüft die CI.
- Grenzen: Gezählt sind Anweisungen, nicht jede Verzweigung. JavaScript, Vue, Installer, Updater und die Werkzeuge unter `tools/` sind nicht enthalten.
- Erste Messung am 31.12.2026: 77 % gesamt, `engine/Nuevo5` 93 %, `engine/Shopware` 64 %, `engine/Library/Enlight` 73 %.
- Von Hand: `bash .github/scripts/coverage.sh <neuer Ordner>` in einem installierten Shop (`make init`), PHP mit Xdebug.
- Fundstellen: `.github/scripts/coverage.sh`, `.github/scripts/coverage-report.php`.
- Verlauf und Ziel: `docs/TESTABDECKUNG.md`. Zu jedem Release und bei deutlichen Änderungen eine Zeile ergänzen, auch wenn der Wert sinkt.

### Schutz und Protokoll der Belege

- Aufbau, Tabellen und Regeln: `docs/backend/documents.md`. Neue Stellen, die Belege oder Bestellungen löschen, fragen `Nuevo5\Components\Document\DocumentLock`.

### Bestellen mit eigener Zahlungsseite

- Zahlungsarten mit `action` oder `embedIFrame`: Das Absenden der Bestellung führt immer zur Zahlungsseite, die Bestellung legt danach der Zahlungs-Controller des Plugins an.
- Ausnahme für Plugins: Filter-Ereignis `Nuevo5_Checkout_OrderWithoutPaymentPage`, Argumente `payment`, `request`, `subject`; Rückgabe `true` legt die Bestellung direkt an.
- Anleitung: `docs/plugins/bestellung-bestand.md`, Abschnitt 4.

### Automatische Prüfungen der Suche und der Storefront-Skripte

<a id="pruefung-suche-skripte"></a>
- Suche: Der Workflow „Suche mit OpenSearch“ läuft einmal in der Woche und auf Wunsch von Hand. Er vergleicht Suchserver und Datenbank. Er gehört nicht zur Pflichtprüfung; nach Änderungen an Suche oder Artikellisten von Hand starten.
- Storefront-Skripte: Der Job „Storefront-Skripte (jest)“ gehört zur Pflichtprüfung. Lokal: `make test-jest`. Neue Tests liegen in `themes/Frontend/Responsive/tests` und enden auf `spec.js`.

### Zeitzone der Datenbankverbindung

- Eine Stelle legt sie fest: `Nuevo5\Components\Dbal\SessionTimeZone`, verwendet von `Shopware\Components\DependencyInjection\Bridge\Db::createPDO()` (Shop, Backend, APIs, Konsole, Cronjobs, Sitzungen) und vom Updater mit denselben Einträgen der `config.php`. Es bleibt bei einer Anweisung je Verbindung, zusammen mit `sql_mode`.
- Reihenfolge: 1. `db.session['time_zone']`, 2. `db.timezone`, 3. Zone des Servers, wenn sie im Winter und im Sommer dieselbe Uhrzeit wie PHP hat, 4. Zone von PHP mit Namen (braucht die Zeitzonentabellen der Datenbank), 5. aktueller Abstand zur Weltzeit, z. B. `+01:00`.
- Der Abstand (5.) folgt der Zeitumstellung nicht. Der Worker `nuevo5:runs:work` endet deshalb, wenn sich der Abstand ändert, und der Dienst startet ihn neu. Andere lange Befehle rechnen bis zu ihrem Ende mit dem alten Abstand. Zeitzonentabellen laden vermeidet das.
- Bei anweisungsbasierter Replikation (`binlog_format` `STATEMENT` oder `MIXED`) kann der Name der Zone im Binärlog stehen: Auch das Replikat braucht dann die Zeitzonentabellen.
- Der Updater läuft bis zum Entpacken im alten Shop. Klassen aus `engine/`, die er vorher braucht (`Nuevo5\Components\Dbal`, `Shopware\Components\Migrations`), nimmt `recovery/update/index.php` deshalb zuerst aus dem entpackten Paket in `files/update/files`. Braucht er weitere, gehören sie dort in die Liste.
- Früheres Verhalten: `'db' => ['timezone' => 'SYSTEM']`.
- Nicht angeglichen: eine eigene `db.factory`, eigene Verbindungen von Plugins, der Installer und ein Plugin, das im Betrieb `date_default_timezone_set()` aufruft.
- Spalten: `DATETIME` und `DATE` speichern die Uhrzeit, wie sie ist; sie werden nie umgerechnet. Der Shop selbst hat keine Spalte vom Typ `TIMESTAMP`. Spalten dieses Typs aus Plugins rechnet die Datenbank je Verbindung um: Auch alte Werte erscheinen dann in der Zeit von PHP.
- Updater: `Shopware\Recovery\Update\Utils::getConnection()` gibt PHP die Zeitzone aus der `config.php` (`SessionTimeZone::useZoneOfShop()`), bevor die Verbindung entsteht. Auf der letzten Seite im Browser setzt sie der Kernel. Sonst setzt sie dort niemand, auch nicht mit `date_default_timezone_set()`: Diese Funktion hätte Vorrang vor dem Kernel, den der Updater am Ende startet. Seiten ohne Datenbank haben die Zeitzone der `php.ini`.

### Emojis in Abfragen

- Die Verbindung nutzt `utf8mb4`, die meisten Spalten haben `utf8mb3`. Vergleicht eine Abfrage eine solche Spalte mit einem Emoji, lehnt die Datenbank sie ab. `Nuevo5\Components\Dbal\WideText` wiederholt dann genau diese Abfrage mit `CONVERT(… USING utf8mb4) COLLATE utf8mb4_unicode_ci` um den Text. Das gilt für DBAL, Doctrine ORM und `Shopware()->Db()`; eigener Code braucht nichts dafür.
- Die Wiederholung nutzt für diesen Vergleich keinen Index. Abfragen ohne Emoji laufen wie bisher nur einmal.
- Der wiederholte Vergleich unterscheidet Groß- und Kleinschreibung nicht, auch nicht in Spalten mit `utf8mb4_bin`. Wer es genau braucht, vergleicht das Ergebnis in PHP oder fragt diese Spalte allein ab.
- Wiederholt wird nur `SELECT`. `INSERT`, `REPLACE`, `UPDATE` und `DELETE` mit einem solchen Vergleich scheitern weiter und ändern nichts, ob er in der Bedingung oder im `SET`-Teil steht, z. B. `SET a = IF(name = ?, 1, 0)`. Deshalb vorher die IDs mit `SELECT` ermitteln und damit schreiben. Zum Löschen übernimmt das `Nuevo5\Components\Dbal\MatchingRows::delete()` für Tabellen mit der Spalte `id`.
- Nicht erfasst: eigene PDO-Abfragen an der Verbindung vorbei und bei `Shopware()->Db()->prepare()` einzeln mit `bindValue()` gesetzte Werte.
- Speichern in `utf8mb3`: Ohne eigene Prüfung macht die Datenbank aus einem Emoji ohne Meldung ein `?`. Eingaben deshalb vorher mit `TranslationStore::isStorable()` prüfen und den Code `characters` melden.

### Serialisierte Werte

- Aus einem Emoji wird in `utf8mb3` ein `?`; die Längenangabe von `serialize()` stimmt dann nicht mehr, und `unserialize()` liefert nichts. `Nuevo5\Components\Dbal\SerializedText` ist die eine Stelle dagegen:
  - `encode()` lässt das Emoji weg, auch in Schlüsseln von Arrays. Gibt es den Schlüssel ohne Emoji schon, hängt es `_` an. In Text mit ungültigem UTF-8 werden die ungültigen Bytes zu `?`. Eigenschaften von Objekten bleiben unverändert; ein Emoji darin macht den Wert unlesbar. Für Werte, die andere mit `unserialize()` lesen.
  - `pack()` und `unpack()` erhalten alles: Text mit Emoji steht als `base64:…` in der Spalte, Text ohne Emoji wie bisher.
- Doctrine: Für Spalten mit `utf8mb3` gibt es die Typen `utf8_array` und `utf8_object`. `array` und `object` bleiben unverändert, auch für Modelle von Plugins.
- Formulare mit Bestätigung per Mail laufen über den Dienst `Nuevo5\Components\Form\ConfirmationLinks`: `create()` speichert und liefert den Hash, `find()` liest, `redeem()` speichert den Eintrag und verbraucht den Link in einer Transaktion.
- Plugins, die `s_core_optin.data` selbst lesen: `SerializedText::unpack()` statt `unserialize()` verwenden. Ohne Emoji klappt auch `unserialize()` weiter, mit Emoji liefert es wie bisher `false`. Blogkommentare legt der Shop nicht mehr über das Modell `CommentConfirm` an und entfernt sie auch nicht darüber; dessen Ereignisse entfallen dabei.
- Plugins, die auf das Speichern eines bestätigten Eintrags reagieren, laufen in dieser Transaktion. Eine Ausnahme macht das Speichern rückgängig, und der Link bleibt gültig.

### Konfigurationsdatei im Updater

- Der Shop liest genau eine Datei: `config_<umgebung>.php`, wenn es sie gibt, sonst `config.php` (`engine/Shopware/Configs/Default.php`). Die Umgebung kommt im Browser aus `SHOPWARE_ENV`, auf der Konsole aus `--env` oder `SHOPWARE_ENV`, sonst gilt `production`.
- Der Updater liest immer `config.php` (`Shopware\Recovery\Update\Utils::getConfig()`). Er kennt die Umgebung nicht sicher: Der Webserver kann `SHOPWARE_ENV` je Adresse oder nur für `shopware.php` setzen, auf der Konsole fehlt es meist. Mit einer falsch geratenen Datei liefen die Migrationen in einer anderen Datenbank, zum Beispiel aus einer Testkopie heraus in der des Shops.
- Je Prozess läuft die `config.php` nur einmal, denn sie kann Konstanten und Funktionen enthalten. Was der Updater gelesen hat, übernimmt der Kernel (`ConfigLoader::useExecuted()`).
- Im Browser wird sie erst nach der Prüfung des Zugangscodes gelesen. Meldungen aus ihr enthalten Pfade des Servers.
- Themes, Kennwörter und Attribut-Modelle bearbeitet er am Ende mit dem Kernel der Umgebung `production`. Dieser liest eine vorhandene `config_production.php`. Vor einem Update gehört deshalb alles in die `config.php`.
- `Nuevo5\Components\Update\ConfigFile::overriding()` nennt eine `config_<umgebung>.php`, die sicher statt der `config.php` gelesen wird: die der Umgebung (`SHOPWARE_ENV`, im Updater auch `--env`) und immer `config_production.php`, weil der Kernel am Ende mit `production` startet. Die Regel steht nur dort: `UpdateChecks` sperrt damit den Start im Backend, `Utils::getConnection()` hält damit den Updater an, auf der Konsole und im Browser. Die Datei wird dafür nicht ausgeführt.

### Nummern der Migrationen

- `Shopware\Components\Migrations\Manager::getMigrationsForVersion()` überspringt ohne Meldung jede Migration, deren Nummer nicht über der höchsten abgeschlossenen in `s_schema_version` liegt. Von zwei Migrationen mit derselben Nummer läuft nur eine, ebenfalls ohne Meldung.
- `.github/scripts/check-migrations.sh` vergleicht `_sql/migrations` mit dem jüngsten Versions-Tag, den der Stand enthält (`1.0.0-beta.1`, auch mit `v` oder `nuevo5-` davor). Es zählen nur Tags, deren Stand nuevo5 enthält, keine von Shopware 5. Ohne einen solchen Tag prüft das Skript nur auf doppelte Nummern.
- Ein Release aus einem Zweig, der nicht in `main` enthalten ist, sieht die Prüfung nicht.

### Kennungen in Cookies und Bewertungslinks

- Merkzettel: `sBasket::getNoteCookie()` ist die eine Stelle in `sBasket`, die den Cookie `sUniqueID` liest. Die Anmeldung (`sAdmin`) sucht mit dem Cookie, wie er ist, nach vorhandenen Einträgen und übernimmt sie in das Kundenkonto. Gültig sind 1 bis 70 Zeichen aus `A–Z a–z 0–9 + / = _ . , -`. Plugins, die den Cookie selbst setzen, halten sich daran; sonst vergibt der Shop beim nächsten Merken eine neue Kennung.
- Bewertungen: `s_nuevo5_review_token_used.expires_at` enthält Ortszeit und dient nur dem Aufräumen. Ob eine Kennung abgelaufen ist, entscheidet der Zeitstempel in der Kennung. Gelöscht wird erst zwei Tage nach dem Ablauf, damit weder die Umstellung auf Winterzeit noch eine geänderte Zeitzone eine benutzte Kennung freigibt.

### Art eines Gutscheins in der Bestellung

- Feld: `s_order_details.voucher_type`, für Belege `s_nuevo5_document_positions.voucher_type` (Migration 3401), am Modell `Shopware\Models\Order\Detail::getVoucherType()`. Werte wie `Nuevo5\Components\Voucher\VoucherType`, `NULL` ohne bekannte Art.
- Plugins: Positionen mit `modus` 2 bekommen die Art beim Anlegen über die Kasse oder die Doctrine-Modelle von selbst. Eigene `INSERT`-Anweisungen dürfen die Spalte weglassen; dann gilt die Position als ohne Art.
