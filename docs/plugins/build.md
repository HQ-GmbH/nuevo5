# Oberfläche mit Build

Für mehr als ein, zwei Seiten lohnen sich `.vue`-Dateien und TypeScript. Node.js 24 braucht nur Dein Rechner, nicht der Shop: Ausgeliefert werden fertige Dateien.

Stand: 24.12.2026, SDK-Version 1.0. Vorlage: [`plugin-sdk/templates/admin-extension`](../../plugin-sdk/templates/admin-extension/README.md).

## 1. Einrichten

1. Den Inhalt der Vorlage in den Ordner Deines Plugins kopieren.
2. `plugin-sdk/admin/` aus dem nuevo5-Repository als `admin-sdk/` daneben kopieren. Darin liegen die Typen und die Ersatzmodule für Vue.
3. In `admin-src/public/extension.json` und `admin-src/main.ts` Präfix, Rechte und Texte anpassen.

```bash
npm install
npm run dev     # baut bei jeder Änderung neu, danach die Seite im Browser neu laden
npm run build   # prüft die Typen und baut
```

`admin-src/`, `admin-sdk/`, die Quellen für Vue im Shop und `node_modules/` gehören nicht in das Paket Deines Plugins, `Resources/admin/` schon.

## 2. Einstieg

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/templates/admin-extension/admin-src/main.ts -->
```ts
// SPDX-License-Identifier: MIT-0
import type { AdminSdk } from '@nuevo5/admin-sdk';
import { provideSdk } from './sdk';
import './style.css';

export default function register(sdk: AdminSdk): void {
  provideSdk(sdk);
  sdk.texts({
    de: { title: 'Beispiel', hello: 'Antwort des Servers: {text}' },
    en: { title: 'Example', hello: 'Answer of the server: {text}' },
  });

  sdk.pages.add({
    name: 'example',
    path: '',
    title: 'title',
    rights: [['acme_example', 'read']],
    menu: { area: 'content', label: 'title' },
    component: () => import('./ExamplePage.vue'),
  });
}
```

In den Komponenten liefert `useSdk()` dasselbe Objekt. Importiere aus `vue`, `vue-router` und `vue-i18n` wie gewohnt:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/templates/admin-extension/admin-src/ExamplePage.vue -->
```vue
<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useSdk } from './sdk';

const sdk = useSdk();
const { PageHeader, ErrorMessage } = sdk.ui;
const text = ref('');
const error = ref<unknown>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    text.value = (await sdk.api.get<{ text: string }>(`${sdk.apiBase}/hello`)).text;
  } catch (problem) {
    error.value = problem;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader :title="sdk.t('title')" />
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <p v-else class="acme-example-text">{{ sdk.t('hello', { text }) }}</p>
  </div>
</template>
```

## 3. Was der Build beachtet

`vite.config.ts` der Vorlage kannst Du unverändert lassen. Wer einen eigenen Build hat, braucht diese Punkte:

| Punkt | Grund |
|---|---|
| `vue`, `vue-router`, `vue-i18n` durch `admin-sdk/shims/` ersetzen | Ein zweites Vue arbeitet nicht mit dem des Backends zusammen |
| Dateien mit Prüfsumme im Namen, nur Kleinbuchstaben | Browser behalten Dateien wochenlang |
| `index.js` verweist nur auf `main-<prüfsumme>.js`, kein Teil importiert `index.js` | Der Einstieg liefe sonst zweimal |
| eine CSS-Datei, in `extension.json` genannt | Die Sicherheitsregeln des Browsers sperren eingefügte Stile |
| keine Source-Maps | Sie verraten den Quelltext und machen das Paket groß |

`MISSING_EXPORT` beim Bauen heißt: Diesen Namen aus Vue teilt das Backend nicht (z. B. `Suspense`). Die Liste steht am Anfang von [`index.d.ts`](../../plugin-sdk/admin/index.d.ts). Andere npm-Pakete darfst Du einbauen; achte auf Lizenz und Größe, Richtwert 250 kB für alles.
