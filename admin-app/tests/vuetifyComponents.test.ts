// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';

const templates = import.meta.glob<string>('../src/**/*.vue', { query: '?raw', import: 'default', eager: true });
const plugin = Object.values(
  import.meta.glob<string>('../src/plugins/vuetify.ts', { query: '?raw', import: 'default', eager: true }),
)[0] ?? '';

/** Names imported from vuetify/components, in source text. */
function importedComponents(source: string): Set<string> {
  const names = new Set<string>();
  for (const match of source.matchAll(/import\s*\{([^}]*)\}\s*from\s*'vuetify\/components[^']*'/g)) {
    for (const name of (match[1] ?? '').split(',')) names.add(name.trim());
  }
  return names;
}

function registeredComponents(): Set<string> {
  const block = /components:\s*\{([^}]*)\}/.exec(plugin)?.[1] ?? '';
  return new Set(block.split(',').map((name) => name.trim()).filter(Boolean));
}

function pascalCase(tag: string): string {
  return tag.includes('-') ? tag.split('-').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join('') : tag;
}

describe('Vuetify components', () => {
  it('reads the registered components', () => {
    expect(registeredComponents()).toContain('VBtn');
    expect(Object.keys(templates).length).toBeGreaterThan(20);
  });

  // The browser renders an unregistered component as an empty unknown element: the field is missing without an error in the build.
  it('registers every component the pages use, or the page imports it', () => {
    const registered = registeredComponents();
    const missing: string[] = [];
    for (const [file, source] of Object.entries(templates)) {
      const imported = importedComponents(source);
      for (const match of source.matchAll(/<(V[A-Z]\w*|v-[a-z][a-z-]*)/g)) {
        const name = pascalCase(match[1] ?? '');
        if (!registered.has(name) && !imported.has(name)) missing.push(`${file}: ${name}`);
      }
    }
    expect([...new Set(missing)]).toEqual([]);
  });
});
