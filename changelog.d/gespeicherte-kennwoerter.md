# Gespeicherte Kennwörter

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: eigenes Recht für Zugangsdaten** (2026-12-26; neu `engine/Nuevo5/Components/Config/CredentialRights.php`, `engine/Nuevo5/Components/Config/Secret/PluginManifests.php`, Tests; geändert `engine/Nuevo5/PluginSdk/Extension/ExtensionManifest.php`, `ExtensionProblem.php`, `engine/Nuevo5/PluginSdk/Command/ExtensionCheckCommand.php`, `engine/Nuevo5/AdminApi/Controller/PluginConfigController.php`, `SettingsController.php`, `engine/Shopware/Controllers/Backend/Config.php`, `admin-app/src/components/ConfigForm.vue`, `themes/Backend/ExtJs/backend/base/component/Shopware.form.PluginPanel.js`, `docs/plugins/sicherheit.md`): Ein Plugin nennt in `extension.json` mit `credentialRights` das Recht, das zum Ändern seiner geheimen Einstellungen nötig ist, und mit `credentialSettings` weitere Einstellungen dafür. Beide Backends und die Admin-API prüfen es, auch wenn das Plugin ausgeschaltet ist. Das geht auch für Plugins mit `Bootstrap.php`. Ohne die Angabe ändert sich nichts.
  *Plugin SDK: plugins can require a right of their own for changing their credentials. Both backends and the Admin API check it, also while the plugin is switched off. Nothing changes without the statement.*
- **Plugin-SDK: verschlüsselte Werte in eigenen Tabellen** (2026-12-26; neu `engine/Nuevo5/PluginSdk/Secret/`, `engine/Nuevo5/Components/Config/Secret/PluginSecrets.php`, `PluginSecretResult.php`, `SecretSearch.php`, `engine/Nuevo5/Commands/PluginSecretOutput.php`, `docs/plugins/geheimnisse.md`, Tests; geändert `engine/Nuevo5/Commands/Secrets*Command.php`, `engine/Nuevo5/Components/Config/Secret/SecretConversion.php`, `SecretKeys.php`, `SettingSecrets.php`, `engine/Nuevo5/PluginSdk/Tags.php`, `engine/Nuevo5/PluginSdk/Internal/ExtensionCheck.php`, `ServiceFiles.php`, `plugin-sdk/api/php.json`, `docs/handbuch/gespeicherte-kennwoerter.md`): Plugins verschlüsseln mit dem Dienst `SecretCipher` und melden ihre Werte mit dem Tag `nuevo5.plugin_sdk.secret_store` an. Die Befehle `nuevo5:secrets:*` wandeln sie mit um. Bestehende Plugins müssen nichts tun.
  *Plugin SDK: plugins can encrypt values in their own tables with the key of the shop; the commands nuevo5:secrets:\* convert them as well. Existing plugins do not have to do anything.*

## CHANGELOG: Geändert
- **Klassische Grundeinstellungen: ganz oder gar nicht speichern** (2026-12-26; `engine/Shopware/Controllers/Backend/Config.php`, `snippets/backend/config/controller/main.ini`): Ist ein Wert ungültig oder lehnt ein Plugin ihn ab, speichert der Shop nichts vom Formular, wie im neuen Backend. Bisher blieben die übrigen Werte gespeichert. Ein unveränderter Wert von früher, der heute außerhalb der Grenzen liegt, hält das Speichern nicht auf.
  *Classic basic settings: if one value is refused, nothing of the form is saved, as in the new backend.*

## CHANGELOG: Sicherheit und Datenschutz
- **Alte Schlüssel bleiben, solange etwas sie braucht** (2026-12-26; `engine/Nuevo5/Components/Config/Secret/SecretConversion.php`, `engine/Nuevo5/Commands/SecretsDecryptCommand.php`): `nuevo5:secrets:change-key --forget-old` sucht vorher in allen Tabellen nach Werten mit alten Schlüsseln, auch von ausgeschalteten und deinstallierten Plugins, und hört sonst auf. `nuevo5:secrets:decrypt` hört auf, bevor es etwas ändert, wenn ein betroffenes Plugin ausgeschaltet ist oder scheitert (`--skip-plugins` macht weiter), und nennt übrige verschlüsselte Werte. Braucht ein eingeschaltetes Plugin einen fehlenden Schlüssel, legt der Updater keinen neuen an.
  *Old keys stay as long as any table needs them, also those of plugins that are switched off or uninstalled. "decrypt" stops first if such a plugin cannot take part.*

## FEATURELISTE: Sicherheit
| Eigenes Recht für Zugangsdaten von Plugins, in beiden Backends und der Admin-API, auch bei ausgeschaltetem Plugin | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-26 | [Sicherheit in Plugins](docs/plugins/sicherheit.md#eigenes-recht-für-zugangsdaten) |
| Verschlüsselte Werte in eigenen Tabellen von Plugins: Schlüsselwechsel und Rückweg ohne Datenverlust | umgesetzt | Betreiber, Plugin-Anbieter | 2026-12-26 | [Geheimnisse](docs/plugins/geheimnisse.md) |

## HANDBUCH: Plugin-Anbieter
### Verschlüsselte Einstellungen von Plugins
- Eigenes Recht für Zugangsdaten: `credentialRights` und `credentialSettings` in der `extension.json`. Der Shop prüft es, auch bei ausgeschaltetem Plugin: [`../plugins/sicherheit.md`](../plugins/sicherheit.md#eigenes-recht-für-zugangsdaten).
- Verschlüsselte Werte in eigenen Tabellen: Dienst `SecretCipher`, Tag `nuevo5.plugin_sdk.secret_store` und `"storesSecrets": true`. Anleitung: [`../plugins/geheimnisse.md`](../plugins/geheimnisse.md).
