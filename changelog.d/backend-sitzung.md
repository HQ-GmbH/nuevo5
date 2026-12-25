# Backend-Sitzung und Rechte klassischer Controller

## CHANGELOG: Sicherheit und Datenschutz
- **Backend-Sitzung speichert nur noch benötigte Felder des Benutzers** (2026-12-25; neu `engine/Nuevo5/Components/Auth/BackendIdentity.php`, `BackendIdentityStorage.php`; geändert `engine/Shopware/Components/Auth/Adapter/Default.php`, `engine/Shopware/Plugins/Default/Backend/Auth/Bootstrap.php`): Bestehende Sitzungen laufen weiter und werden mit der nächsten Anfrage angepasst. Plugins lesen die übrigen Felder wie bisher über `getIdentity()`, der Wert kommt dann aus der Datenbank. Nach einem Rückgang auf eine ältere Version `s_core_sessions_backend` leeren.
  *The backend session keeps only the needed fields of the user. Existing sessions continue and are adjusted with their next request. Plugins still read the other fields with `getIdentity()`; the value then comes from the database. After going back to an older version, empty `s_core_sessions_backend`.*

## CHANGELOG: Hinzugefügt
- **Hinweis auf Backend-Controller ohne eigenes Recht** (2026-12-25; neu `engine/Nuevo5/PluginMigration/Scanner/BackendControllers.php`; geändert `PluginScanner.php`, `RuleSet.php`, `rules.php`, `engine/Nuevo5/PluginSdk/Internal/ExtensionCheck.php`): `nuevo5:extension:check` und das Migrationstool nennen klassische Backend-Controller eines Plugins, die jeder angemeldete Benutzer aufrufen darf, und erklären, wie Ressource und Rechte entstehen. Nur eine Warnung, das Plugin läuft weiter. Anleitung in `docs/plugins/sicherheit.md`.
  *`nuevo5:extension:check` and the migration tool name classic backend controllers of a plugin that every signed-in user may call and explain how to add a resource and privileges. A warning only, the plugin keeps working. Guide in `docs/plugins/sicherheit.md`.*

## CHANGELOG: Geändert
- **HQ Erweiterte Suche: Rechte im klassischen Modul** (2026-12-25; `custom/project/HQGmbHEnterpriseSearch/Controllers/Backend/*`, `AdminApi/AclResource.php`): Es gelten dieselben Rechte wie im neuen Backend (`hq_enterprise_search`). Rollen ohne vollen Zugriff brauchen dafür mindestens `read`; vergib die Rechte nach dem Update in der Benutzerverwaltung.
  *Enterprise Search: the classic module needs the same rights as the new backend (`hq_enterprise_search`). Roles without full access need at least `read`; assign the rights in the user manager after the update.*
