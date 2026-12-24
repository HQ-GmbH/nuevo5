# Plugin-SDK: Abbild der Schnittstelle

## CHANGELOG: Hinzugefügt
- **Plugin-SDK: Abbild der öffentlichen Schnittstelle mit Prüfung in der CI** (2026-12-24; neu `tools/plugin-api/`, `plugin-sdk/api/`, `admin-app/build/plugin-api.ts`, `.github/scripts/check-plugin-api-note.sh`; Attribut `#[PluginApi]` an 38 vorhandenen Klassen in `engine/Nuevo5/`; `.github/workflows/ci.yml`): Die CI meldet jede Änderung an Klassen, Typen, Webhooks, Storefront-Ereignissen, Dienst-Tags und XML-Schemas, auf die sich Plugins verlassen, und nennt die nötigen Schritte. Bis SDK 1.0 genügt ein Hinweis im Changelog, danach braucht ein Bruch eine Begründung. Wir versuchen, höchstens eine solche Änderung im Jahr zu gewährleisten.
  *Plugin SDK: snapshot of the public interface, checked by the CI.*
