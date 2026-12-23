# Plugin-SDK

## CHANGELOG: Hinzugefügt
- **Grundgerüst des Plugin-SDK** (2026-12-23; neu `engine/Nuevo5/PluginSdk/`, `plugin-sdk/`, `LICENSES/MIT.txt`; geändert `engine/Shopware/Kernel.php`, `engine/Shopware/Configs/Default.php`, `engine/Shopware/Components/DependencyInjection/admin-api.xml` und `admin-api/`, `admin-app/tsconfig.json`): SDK-Version 1.0, Liste der Dienst-Tags, Ordner für Typen, Vorlagen und Beispiele mit eigenen Lizenzen (MIT und MIT-0). Braucht ein Plugin laut `Resources/admin/extension.json` eine andere SDK-Version, lässt der Shop seine Dienste mit SDK-Tags weg, statt mit einem fatalen Fehler auszufallen. Neue Schlüssel `plugin_extensions` und `nuevo5_webhooks` in der Konfiguration, noch ohne Wirkung.
  *Plugin SDK skeleton: version 1.0, service tags, folders with their own licenses. Services of plugins made for another SDK version are left out instead of stopping the shop.*

## CHANGELOG: Sicherheit und Datenschutz
- **`Resources/acl.xml` von Plugins ist nicht mehr abrufbar** (2026-12-23; `.htaccess.dist`, `nginx.conf.dist`): Die Regeln der Webserver sperren die Datei wie `config.xml` und `services.xml`, ebenso den Ordner `plugin-sdk/`. Eigene Kopien der Regeln bitte anpassen.
  *The web server rules block acl.xml of plugins and the folder plugin-sdk/.*
