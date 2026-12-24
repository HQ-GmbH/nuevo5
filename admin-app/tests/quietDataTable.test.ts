// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Header cells of tables have a text (axe "empty-table-header"), also while a list is loading.
import { h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { QuietDataTable, QuietDataTableServer } from '../src/components/quietDataTable';
import { i18n } from '../src/i18n';
import setup from '../src/plugins/vuetify.ts?raw';
import { createApp, TreeNode } from './support/nodeTree';

// The part of Vuetify that matters: VDataTableHeaders and VDataTable draw their row by the side of "loading"
vi.mock('vuetify/components', async () => {
  const { defineComponent, h: create } = await import('vue');
  const table = defineComponent({
    inheritAttrs: false,
    setup: (_props, { attrs, slots }) => () => {
      const loading = attrs.loading as { side?: string } | string | boolean | undefined;
      const active = loading !== undefined && loading !== false;
      const side = typeof loading === 'object' ? loading.side ?? 'start' : 'start';

      return create('table', { active }, [slots.top?.({}), create('th', 'Name'), active && ['start', 'end', 'both'].includes(side) ? create('th') : null, slots.default?.()]);
    },
  });

  return { VDataTable: table, VDataTableServer: table, VProgressLinear: defineComponent({ inheritAttrs: false, setup: (_props, { attrs }) => () => create('progress', attrs) }) };
});

const templates = import.meta.glob<string>('../src/**/*.vue', { query: '?raw', import: 'default', eager: true });

describe('head of a table', () => {
  it.each([QuietDataTable, QuietDataTableServer])('has no cell without text while loading', async (table) => {
    i18n.global.locale.value = 'de';
    const loading = ref<boolean | string>(false);
    const root = new TreeNode('root');
    const app = createApp({ render: () => h(table, { loading: loading.value }, { top: () => h('i'), default: () => h('b') }) });
    app.use(i18n).mount(root);
    const drawn = () => [root.all('table')[0]?.props.active, root.all('th').map((cell) => cell.text), root.all('progress').map((bar) => bar.props['aria-label']), root.all('i').length, root.all('b').length];
    expect(drawn()).toEqual([false, ['Name'], [], 1, 1]);
    for (const value of [true, '']) {
      loading.value = value;
      await nextTick();
      expect(drawn()).toEqual([true, ['Name'], ['Wird geladen …'], 1, 1]);
    }
    app.unmount();
  });

  it('is used by all pages', () => {
    expect(setup).toContain('QuietDataTable as VDataTable, QuietDataTableServer as VDataTableServer');
  });

  it('has a text in every column of the pages', () => {
    const empty = Object.entries(templates).flatMap(([file, source]) => [
      ...[...source.matchAll(/<th\b(?:"[^"]*"|[^">])*(?:\/>|>\s*<\/th>)/g)].map(([cell]) => `${file}: ${cell}`),
      ...[...source.matchAll(/\{[^{}]*\btitle: ''[^{}]*\}/g)].map(([column]) => column).filter((column) => /\bkey: '/.test(column)).map((column) => `${file}: ${column}`),
    ]);
    expect(empty).toEqual([]);
  });
});
