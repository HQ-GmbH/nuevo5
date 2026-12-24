// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Texts of the shell and of all modules: same keys in German and English, no contradicting definitions, and every page
// finds the texts it uses. New modules are checked here without changing this file.
import { posix } from 'node:path';
import { describe, expect, it } from 'vitest';
import de from '../src/i18n/de';
import en from '../src/i18n/en';
import { type Messages, type ModuleMessages, MODULES } from '../src/modules';

const SHELL: ModuleMessages = { de, en };

/** "section.key" => text */
function flatten(value: unknown, prefix = ''): Map<string, unknown> {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return new Map([[prefix, value]]);
  }
  return new Map(Object.entries(value).flatMap(([key, child]) => [...flatten(child, prefix === '' ? key : `${prefix}.${key}`)]));
}

async function moduleTexts(name: string): Promise<ModuleMessages[]> {
  const module = MODULES.find((entry) => entry.name === name);
  const files = await Promise.all((module?.messages ?? []).map((load) => load()));
  return files.map((file) => file.default);
}

const sources = import.meta.glob<string>('../src/**/*.{ts,vue}', { eager: true, query: '?raw', import: 'default' });

/**
 * Plugins only take part in lists with the property "extensions"; the module of such a page loads extensions/i18nLists.ts.
 * Without the property the list never uses these texts.
 */
const TAKES_PLUGINS = /<ResourceList\b[^>]*?\sextensions="/;
function sourceOf(file: string, plugins: boolean): string {
  const source = sources[file] ?? '';
  return plugins || !file.endsWith('/components/ResourceList.vue') ? source : source.split('\n').filter((line) => !/extensions[./]/.test(line)).join('\n');
}

/** Source files reachable from the given ones, without text files */
function reachable(start: readonly string[], plugins: boolean): string[] {
  const found = new Set<string>();
  const open = [...start];
  while (open.length > 0) {
    const file = open.pop() ?? '';
    if (found.has(file) || sources[file] === undefined || /\/i18n(\/|\.ts$)/.test(file)) {
      continue;
    }
    found.add(file);
    // sharedComponent() and exportComponent() load the texts of the component itself; tests/sharedTexts.test.ts checks them
    for (const [, target] of sourceOf(file, plugins).replace(/(?:shared|export)Component\(\(\) => import\('[^']+'\)\)/g, '').matchAll(/(?:from |import\()'(\.[^']+)'/g)) {
      const path = posix.join(posix.dirname(file), target ?? '');
      open.push(/\.(ts|vue)$/.test(path) ? path : `${path}.ts`);
    }
  }
  return [...found];
}

/** Keys used in the files: whole keys of t('...'), and sections of every text that looks like a key (also "`a.${b}`") */
function usedKeys(files: readonly string[], sections: ReadonlySet<string>, plugins: boolean): { keys: Set<string>; sections: Map<string, string> } {
  const keys = new Set<string>();
  const used = new Map<string, string>();
  for (const file of files) {
    // fieldError(`attributes.${name}`) and errorFor(`categories.${index}`) name a field of an answer (422), not a text
    const source = sourceOf(file, plugins).replace(/\b(?:fieldErrors?|errorFor)\((?:'[^']*'|`[^`]*`)/g, '');
    for (const [, key] of source.matchAll(/\bt\('([a-zA-Z]+\.[a-zA-Z0-9_.]+)'/g)) {
      keys.add(key ?? '');
    }
    // fieldError('attributes.x') names a field of the API, not a text
    for (const [, section] of source.matchAll(/(?<!fieldErrors?\()['`]([a-zA-Z]+)\.(?:[a-zA-Z]|\$\{)/g)) {
      if (section !== undefined && sections.has(section)) {
        used.set(section, file);
      }
    }
  }
  return { keys, sections: used };
}

describe('texts of the shell and the modules', () => {
  it('has the same keys in German and English', async () => {
    const files: Array<[string, ModuleMessages]> = [['shell', SHELL]];
    for (const module of MODULES) {
      files.push([`${module.name} (navTexts)`, module.navTexts ?? { de: {}, en: {} }]);
      files.push(...(await moduleTexts(module.name)).map((texts, index): [string, ModuleMessages] => [`${module.name} (messages ${index})`, texts]));
    }
    for (const [name, texts] of files) {
      expect([...flatten(texts.en).keys()].sort(), name).toEqual([...flatten(texts.de).keys()].sort());
    }
  });

  it('defines no key twice with different texts', async () => {
    for (const locale of ['de', 'en'] as const) {
      const all = flatten(SHELL[locale]);
      for (const module of MODULES) {
        for (const texts of [module.navTexts, ...await moduleTexts(module.name)]) {
          for (const [key, text] of flatten(texts?.[locale] ?? {})) {
            expect(all.get(key) ?? text, `${module.name}: ${key}`).toBe(text);
            all.set(key, text);
          }
        }
      }
    }
  });

  it.each(MODULES.map((module) => module.name))('gives the pages of "%s" all texts they use', async (name) => {
    const sectionsOf = (texts: Messages): string[] => Object.keys(texts);
    const allSections = new Set(sectionsOf(de));
    for (const module of MODULES) {
      (await moduleTexts(module.name)).forEach((texts) => sectionsOf(texts.de).forEach((section) => allSections.add(section)));
    }

    const declaration = `../src/features/${name}/module.ts`;
    // a module may also add tabs to the category page, with or without pages of its own
    const declarations = `${sources[declaration] ?? ''}${sources[`../src/features/${name}/categoryTabs.ts`] ?? ''}`;
    const pages = [...declarations.matchAll(/component: \(\) => import\('(\.[^']+)'\)/g)].map(([, page]) => posix.join(posix.dirname(declaration), page ?? ''));
    expect(pages.length).toBeGreaterThan(0);
    const plugins = reachable(pages, false).some((file) => TAKES_PLUGINS.test(sources[file] ?? ''));
    expect(plugins, 'lists that take additions of plugins').toBe(['customers', 'orders', 'articles'].includes(name));
    const files = reachable(pages, plugins);
    expect(files.length).toBeGreaterThan(pages.length - 1);
    const used = usedKeys(files, allSections, plugins);
    // loadModuleMessages('x') loads the texts of another module when a component needs them
    const onDemand = files.flatMap((file) => [...(sources[file] ?? '').matchAll(/\bloadModuleMessages\('([a-z0-9-]+)'\)/g)].map(([, module]) => module ?? ''));
    const loaded = (await Promise.all([name, ...onDemand].map(moduleTexts))).flat().map((texts) => texts.de);
    const own = [SHELL.de, ...MODULES.map((module) => module.navTexts?.de ?? {}), ...loaded];
    // navTexts alone do not make a section available: they hold only the menu labels
    const available = new Set([SHELL.de, ...loaded].flatMap(sectionsOf));
    const known = new Set(own.flatMap((texts) => [...flatten(texts).keys()]));
    expect([...used.keys].filter((key) => !known.has(key))).toEqual([]);
    const navLabels = new Set(MODULES.flatMap((module) => [...flatten(module.navTexts?.de ?? {}).keys()]));
    const missing = [...used.sections].filter(([section]) => !available.has(section));
    // A section is fine without its module if only a menu label of it is used
    expect(missing.filter(([section]) => ![...used.keys].some((key) => key.startsWith(`${section}.`) && navLabels.has(key)))).toEqual([]);
  });
});
