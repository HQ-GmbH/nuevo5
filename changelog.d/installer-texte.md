# Texte des Installers

## CHANGELOG: Geändert
- **Installer mit neuen Texten** (2026-12-23; `recovery/install/data/lang/`, `recovery/install/templates/`, `recovery/install/assets/javascript/jquery.installer.js`, `recovery/install/src/app.php`, `recovery/install/index.php`, `shopware.php`): Anrede „du“ und aktuelle Namen auf Deutsch und Englisch, Fehlermeldungen in der gewählten Sprache, „Lizenz“ statt „AGB“ in allen Sprachen. jQuery kommt vom eigenen Server statt von einem fremden.
  *Installer with new German and English texts, error messages in the selected language, and jQuery from the shop's own server.*

## CHANGELOG: Entfernt
- **Ungenutzte Seite des Updaters** (2026-12-23; `recovery/update/src/app.php`, `recovery/update/src/PluginCheck.php`, `recovery/update/templates/plugins.php`): `plugin-checks` war nirgends verlinkt und zeigte nur Platzhalter. Die Prüfung der Plugins im Backend bleibt.
  *Unused updater page `plugin-checks` removed; the plugin check in the backend stays.*
