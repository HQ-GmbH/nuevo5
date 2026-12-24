// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Every dialog has a name for screen readers: its first title or an own label.
import { h, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { NamedCardTitle, NamedDialog } from '../src/components/namedDialog';
import { createApp, TreeNode } from './support/nodeTree';

vi.mock('vuetify/components', async () => {
  const { defineComponent, h: create } = await import('vue');
  const plain = (tag: string) => defineComponent({ inheritAttrs: false, setup: (_props, { attrs, slots }) => () => create(tag, attrs, slots.default?.()) });
  return { VDialog: plain('dialog'), VCardTitle: plain('h2') };
});

const templates = import.meta.glob<string>('../src/**/*.vue', { query: '?raw', import: 'default', eager: true });

describe('name of a dialog', () => {
  it('is the first title in it, also after the content was replaced', async () => {
    const root = new TreeNode('root');
    const step = ref(0);
    const app = createApp({ render: () => [
      h(NamedCardTitle, () => 'Page'),
      h(NamedDialog, null, () => (step.value === 0 ? [] : [h(NamedCardTitle, { key: step.value }, () => `Step ${step.value}`), h(NamedCardTitle, () => 'Card inside')])),
    ] });
    app.mount(root);
    const name = (): unknown => root.all('dialog')[0]?.props['aria-labelledby'] ?? undefined;
    const titles = (): TreeNode[] => root.all('dialog')[0]?.all('h2') ?? [];
    expect([name(), root.all('h2')[0]?.props.id]).toEqual([undefined, undefined]);
    for (const next of [1, 2]) {
      step.value = next;
      await nextTick();
      await nextTick();
      expect(name()).toBeTruthy();
      expect(titles().filter((title) => title.props.id === name()).map((title) => title.text)).toEqual([`Step ${next}`]);
    }
    step.value = 0;
    await nextTick();
    await nextTick();
    expect(name()).toBeUndefined();
    app.unmount();
  });

  it('is the title of the step before after going back', async () => {
    const root = new TreeNode('root');
    const step = ref(1);
    // as v-if beside each other: the title of the first step is drawn while the second one still exists
    createApp({ render: () => h(NamedDialog, null, () => [1, 2].map((number) => (step.value === number ? h(NamedCardTitle, { key: number }, () => `Step ${number}`) : null))) }).mount(root);
    for (const next of [2, 1]) {
      step.value = next;
      await nextTick();
      await nextTick();
      const dialog = root.all('dialog')[0];
      expect(dialog?.props['aria-labelledby']).toBeTruthy();
      expect(dialog?.all('h2').map((title) => [title.text, title.props.id])).toEqual([[`Step ${next}`, dialog?.props['aria-labelledby']]]);
    }
  });

  it('may be set by the page', () => {
    const root = new TreeNode('root');
    createApp({ render: () => [
      h(NamedDialog, { 'aria-label': 'Own' }, () => h(NamedCardTitle, () => 'Title')),
      h(NamedDialog, { 'aria-labelledby': 'own-title' }, () => h(NamedCardTitle, { id: 'own-title' }, () => 'Title')),
    ] }).mount(root);
    const [labelled, by] = root.all('dialog');
    expect([labelled?.props['aria-label'], labelled?.props['aria-labelledby']]).toEqual(['Own', undefined]);
    expect([by?.props['aria-labelledby'], by?.all('h2')[0]?.props.id]).toEqual(['own-title', 'own-title']);
  });

  it('exists in every dialog of the pages', () => {
    const nameless: string[] = [];
    for (const [file, source] of Object.entries(templates)) {
      for (const [dialog] of source.matchAll(/<v-dialog\b[\s\S]*?<\/v-dialog>/g)) {
        if (!/^<v-dialog\b(?:"[^"]*"|[^">])*aria-label/.test(dialog) && !dialog.includes('<v-card-title')) {
          nameless.push(`${file}: ${dialog.slice(0, 80)}`);
        }
      }
    }
    expect(nameless).toEqual([]);
  });
});
