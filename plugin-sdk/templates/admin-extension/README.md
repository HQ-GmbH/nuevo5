<!-- SPDX-License-Identifier: MIT-0 -->
# Vorlage: Oberfläche mit Build

1. Inhalt in den Ordner Deines Plugins kopieren.
2. `plugin-sdk/admin/` als `admin-sdk/` daneben kopieren.
3. `npm install`, dann `npm run dev` beim Entwickeln und `npm run build` vor dem Packen.

Der Build schreibt nach `Resources/admin/` und leert den Ordner vorher. Alles Weitere: [`docs/plugins/build.md`](../../../docs/plugins/build.md).
