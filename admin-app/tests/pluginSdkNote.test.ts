// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// List of plugins: an operator must see that the shop leaves out services of an outdated plugin, and why.
import { renderToString } from 'vue/server-renderer';
import { beforeAll, describe, expect, it } from 'vitest';
import { createSSRApp } from 'vue';
import type { PluginExtensionNote } from '../src/api/types/plugins';
import texts from '../src/features/plugins/managementTexts';
import PluginSdkNote from '../src/features/plugins/PluginSdkNote.vue';
import { i18n } from '../src/i18n';

const note = (change: Partial<PluginExtensionNote> = {}): PluginExtensionNote => ({ status: 'ok', sdk: ['1.0'], servicesLeftOut: 0, message: null, ...change });
const render = async (value: PluginExtensionNote | null): Promise<string> => (await renderToString(createSSRApp(PluginSdkNote, { note: value }).use(i18n))).replace(/<[^>]*>/g, '').trim();

beforeAll(() => {
  i18n.global.locale.value = 'de';
  i18n.global.mergeLocaleMessage('de', texts.de);
});

describe('note on the extension of a plugin', () => {
  it('names the reason and the number of services', async () => {
    const text = await render(note({ status: 'sdk_too_new', message: 'Die Erweiterung ist aus.', servicesLeftOut: 3 }));
    expect(text).toContain('Die Erweiterung ist aus.');
    expect(text).toContain('Deshalb abgeschaltete Dienste: 3.');
  });

  it('does not count services if none is left out', async () => {
    expect(await render(note({ status: 'invalid_files', message: 'Die Datei fehlt.' }))).toBe('Die Datei fehlt.');
  });

  it('says nothing about working plugins and plugins without an extension', async () => {
    expect(await render(note())).toBe('');
    expect(await render(null)).toBe('');
  });
});
