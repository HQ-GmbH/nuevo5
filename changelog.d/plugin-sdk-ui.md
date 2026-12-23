# Plugin-SDK: Oberfläche

## CHANGELOG: Hinzugefügt
- **Seiten von Plugins im neuen Backend** (2026-12-23; neu `admin-app/src/extensions/`, `admin-app/build/sdk-shims.ts`, `plugin-sdk/admin/shims/`, `docs/backend/plugin-sdk-ui.md`; geändert `plugin-sdk/admin/index.d.ts`, `admin-app/src/router.ts`, `navigation.ts`, `pageAccess.ts`, `layouts/ShellLayout.vue`, `features/plugins/`): Plugins können eigene Vue-Seiten mit Menüeintrag mitbringen, die das Backend nach der Anmeldung lädt, ohne neuen Build. Ein Plugin, das fehlerhaft ist oder zu lange braucht, hält das Backend nicht auf: Es fehlt, und ein Hinweis nennt es. `/admin/?extensions=off` startet ohne Plugins. Werden Plugins geändert, während jemand arbeitet, erscheint ein Hinweis statt eines Neuladens. Teil des Plugin-SDK 1.0, das noch in Arbeit ist.
  *Plugins can bring their own Vue pages for the new backend, loaded after the sign-in without a new build. A broken or slow plugin is left out and named instead of stopping the backend. Part of the plugin SDK 1.0, still in progress.*

## CHANGELOG: Geändert
- **Plugins mit eigenem Hauptpunkt im Menü** (2026-12-23; `admin-app/src/navigation.ts`): Ab drei Plugins stehen sie gemeinsam unter „Weitere“. Gezählt werden Plugins, nicht mehr Einträge: Mehrere Einträge eines Plugins belegen nur einen Platz.
  *Plugins with their own main menu entry are counted by plugin, not by entry.*
