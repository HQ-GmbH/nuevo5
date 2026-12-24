<!-- SPDX-License-Identifier: MIT-0 -->
# Vorlagen

Anleitung: [`docs/plugins/README.md`](../../docs/plugins/README.md). Lizenz MIT-0: übernehmen erlaubt, auch ohne Nennung.

| Ordner | Inhalt | Build |
|---|---|---|
| `server/` | Plugin mit Rechten und einer Route der Admin-API | nein |
| `admin-extension/` | Seite im neuen Backend mit Vue-Dateien und TypeScript, liest die Route aus `server/` | ja |
| `storefront/` | Template, JavaScript ohne jQuery, Stile und Textbausteine für den Shop | nein |
| `storefront-vue/` | Vue-Komponente für den Shop, eine Datei mit eigenem Vue | ja |

Kopiere den **Inhalt** der Ordner, die Du brauchst, zusammen nach `custom/plugins/AcmeExample/`, `server/` immer. Ersetze dann überall `AcmeExample`, `acme-example` und `acme_example` durch Deinen Namen, auch in Dateinamen. Danach, wenn dabei, die Teile mit Build bauen ([`build.md`](../../docs/plugins/build.md)) und einschalten:

```bash
bin/console sw:plugin:refresh
bin/console sw:plugin:install --activate --clear-cache AcmeExample
bin/console nuevo5:extension:check AcmeExample
bin/console sw:theme:cache:generate   # nur mit storefront/ oder storefront-vue/
```

`admin-extension/` und `storefront-vue/` haben je eine `package.json` und eine `vite.config.ts`. Wer beide im selben Plugin braucht, lässt `storefront-vue/` in einem eigenen Unterordner und setzt dort `outDir: '../Resources/frontend'`.
