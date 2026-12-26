// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shared components rendered on the server side: structure and labels. Vuetify is replaced by simple elements that show
// what they were given; behaviour in the browser is not covered here.
import { createPinia, type Pinia } from 'pinia';
import { type Component, createSSRApp, defineComponent, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { beforeAll, describe, expect, it, vi } from 'vitest';
import type { ConfigField, FieldGroup, Usage } from '../src/api/types/common';
import ConfigForm from '../src/components/ConfigForm.vue';
import ConfirmDialog from '../src/components/ConfirmDialog.vue';
import SaveMessages from '../src/components/SaveMessages.vue';
import MediaPicker from '../src/components/MediaPicker.vue';
import SortableList from '../src/components/SortableList.vue';
import type { AdminApiClient } from '../src/api/client';
import { parseConfig } from '../src/config';
import { useSessionStore } from '../src/stores/session';
import { i18n, loadSharedMessages } from '../src/i18n';
import example from './fixtures/shared/fields.json';
import inUse from './fixtures/shared/problem-in-use.json';

const DEFAULT_CONFIG = parseConfig(null);
const TAGS = ['VAlert', 'VBtn', 'VCard', 'VCardActions', 'VCardText', 'VBtnToggle', 'VCardTitle', 'VCheckbox', 'VCheckboxBtn', 'VCombobox', 'VDialog', 'VDivider', 'VFileInput', 'VIcon', 'VPagination', 'VProgressLinear', 'VSelect', 'VSpacer', 'VTable', 'VTextField', 'VTextarea'];
function render(component: Component, props: Record<string, unknown>, pinia: Pinia = createPinia()): Promise<string> {
  const app = createSSRApp(component, props).use(i18n).use(pinia).provide('config', DEFAULT_CONFIG);
  for (const name of TAGS) {
    app.component(name, defineComponent({
      inheritAttrs: false,
      setup: (_props, { attrs, slots }) => () => h(name.toLowerCase(), Object.fromEntries(Object.entries(attrs).filter(([, value]) => typeof value !== 'object' && typeof value !== 'function')), slots.default?.()),
    }));
  }
  return renderToString(app);
}
beforeAll(async () => {
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
});

describe('ConfigForm', () => {
  const fields = (example.fields as unknown as ConfigField[]).slice(2);
  const base = { fields, errors: {}, reset: new Set<string>() };

  it('hides fields and marks dependent ones as required', async () => {
    expect(await render(ConfigForm, { ...base, modelValue: { mailer: 'mail' } })).not.toContain('SMTP-Server');
    expect(await render(ConfigForm, { ...base, modelValue: { mailer: 'smtp' } })).toContain('label="SMTP-Server *"');
  });

  it('opens a closed group with an error', async () => {
    const groups = [{ ...(example.groups[0] as FieldGroup), collapsed: true }];
    expect(await render(ConfigForm, { ...base, groups, modelValue: {} })).toContain('aria-expanded="false"');
    expect(await render(ConfigForm, { ...base, groups, errors: { mailer: 'option' }, modelValue: {} })).toContain('aria-expanded="true"');
  });

  it('says why credentials cannot be changed', async () => {
    const field = { ...fields[0]!, visibleWhen: undefined, readOnly: true, scope: 'global' } as ConfigField;
    const reason = 'Deiner Rolle fehlt das Recht';
    expect(await render(ConfigForm, { ...base, fields: [field], modelValue: {} })).not.toContain(reason);
    expect(await render(ConfigForm, { ...base, fields: [{ ...field, forbidden: true }], modelValue: {} })).toContain(reason);
  });

  it('has no groups without a description of them', async () => {
    expect(await render(ConfigForm, { ...base, modelValue: {} })).not.toContain('aria-expanded');
  });
});

describe('ConfirmDialog', () => {
  const base = { open: true, title: 'Löschen?', confirmLabel: 'Löschen' };

  it('names usages and offers no deletion if blocked', async () => {
    const html = await render(ConfirmDialog, { ...base, usages: inUse.usages as Usage[], suggestion: 'deactivate', blocked: true });
    expect(html).toContain('Artikel: 128 – verhindert das Löschen');
    expect(html).toContain('Strandtuch Ibiza (SW10178)');
    expect(html).toContain('und 126 weitere');
    expect(html).toContain('deaktivieren');
    expect(html).not.toContain('variant="flat"');
  });

  it('says that a plugin cannot answer instead of naming a use', async () => {
    const check: Usage = { type: 'plugin-check', count: 1, effect: 'blocks', label: 'Der Shop kann nicht prüfen, ob „Größenberater“ …', examples: [] } as never;
    const alone = await render(ConfirmDialog, { ...base, text: 'Ändere es erst dort', usages: [check], suggestion: 'deactivate', blocked: true });
    expect(alone).toContain('Löschen ist zurzeit nicht möglich');
    expect(alone).toContain('Größenberater');
    for (const wrong of ['Löschen?', 'Ändere es erst dort', 'verhindert das Löschen', 'Wird verwendet von', 'deaktivieren']) {
      expect(alone).not.toContain(wrong);
    }
    const both = await render(ConfirmDialog, { ...base, usages: [...inUse.usages as Usage[], check], blocked: true });
    expect(both).toContain('Artikel: 128');
    expect(both).toContain('Größenberater');
  });

  it('shows a risk below the text', async () => {
    expect(await render(ConfirmDialog, { ...base, warning: 'Lege eine Datensicherung an.' })).toContain('Lege eine Datensicherung an.');
    expect(await render(ConfirmDialog, base)).not.toContain('role="note"');
  });

  it('waits for the required text', async () => {
    expect(await render(ConfirmDialog, { ...base, requireText: 'LÖSCHEN' })).toMatch(/variant="flat"[^>]* disabled/);
  });
});

describe('MediaPicker', () => {
  it('loads the files if it is open from the start', async () => {
    const get = vi.fn().mockResolvedValue({ data: [], meta: { total: 0, page: 1, limit: 24 } });
    const pinia = createPinia();
    useSessionStore(pinia).use({ get } as unknown as AdminApiClient);
    await render(MediaPicker, { open: true, accept: 'image' }, pinia);
    expect(get).toHaveBeenCalledWith('/media?limit=24&page=1&filter%5Btype%5D%5Beq%5D=IMAGE');
  });
});

describe('SaveMessages', () => {
  it('shows the conflict before other messages', async () => {
    const html = await render(SaveMessages, { conflict: true, message: { type: 'error', text: 'Zweite Meldung' } });
    expect(html).toContain('Trotzdem speichern');
    expect(html).not.toContain('Zweite Meldung');
  });
});

describe('SortableList', () => {
  const props = { items: [{ id: 1, name: 'A' }, { id: 2, name: 'B' }], itemKey: 'id', itemLabel: (item: { name: string }) => item.name };

  it('names every button and marks those without effect', async () => {
    const html = await render(SortableList as Component, props);
    expect(html).toContain('aria-label="A nach unten"');
    expect(html.match(/aria-disabled="true"/g)).toHaveLength(4);
    expect(html).toContain('aria-live="polite"');
  });

  it('has no buttons when disabled', async () => {
    expect(await render(SortableList as Component, { ...props, disabled: true })).not.toContain('nach unten');
  });
});
