// @vitest-environment client-templates
// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Boundary around a part of a page: what replaces it, a loader that never answers, table cells and the focus.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { type Component, h, nextTick, onBeforeUnmount, ref, type SetupContext } from 'vue';
import ExtensionBoundary from '../src/extensions/ExtensionBoundary.vue';
import texts from '../src/extensions/i18n';
import { i18n } from '../src/i18n';
import { createApp, page, TreeNode } from './support/nodeTree';

const good: Component = { render: () => h('good') };
const bad: Component = { setup() { throw new Error('setup'); }, render: () => null };
const wait = (time: number): Promise<unknown> => vi.advanceTimersByTimeAsync(time).then(() => vi.advanceTimersByTimeAsync(0));
const errors: unknown[] = [];
let close = (): void => undefined;

function show(props: Record<string, unknown>, slot?: () => unknown): { root: TreeNode; stages: string[]; retry: () => Promise<void> } {
  const stages: string[] = [];
  const app = createApp({ render: () => h('app-page', [h(ExtensionBoundary, { ...props, onStage: (stage: string) => { stages.push(stage); } }, slot === undefined ? undefined : { default: slot })]) });
  app.config.warnHandler = () => undefined;
  app.config.errorHandler = (error) => { errors.push(error); };
  app.component('v-btn', { emits: ['click'], setup: (_props: object, { emit, slots }: SetupContext<['click']>) => () => h('button', { onClick: () => emit('click') }, slots.default?.()) });
  const root = new TreeNode('root');
  app.use(i18n).mount(root);
  close = () => app.unmount();

  return { root, stages, retry: async () => { root.all('button')[0]!.click(); await wait(0); } };
}

beforeEach(() => {
  vi.useFakeTimers();
  vi.stubGlobal('document', page);
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  page.activeElement = page.body;
  errors.length = 0;
  i18n.global.locale.value = 'de';
  i18n.global.mergeLocaleMessage('de', texts.de as never);
});
afterEach(() => {
  close();
  // nothing gets past the boundary
  expect(errors).toEqual([]);
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

describe('boundary around a part of a page', () => {
  it('passes attributes on to the component and shows no message', async () => {
    const { root, stages } = show({ component: () => Promise.resolve({ default: { props: ['size'], render(this: { size: number }) { return h('good', { size: this.size }); } } }), size: 5 });
    await wait(0);
    expect([root.all('good')[0]?.props.size, root.all('v-alert').length, stages]).toEqual([5, 0, ['loading', 'component']]);
  });

  it('takes the slot if the component does not arrive in time, and keeps it if it arrives later', async () => {
    let answer = (_module: { default: Component }): void => undefined;
    const { root, stages } = show({ component: () => new Promise((resolve) => { answer = resolve; }), plugin: 'Größenberater', note: 'Hinweis.' }, () => h('general'));
    await wait(14_900);
    expect([root.all('v-progress-linear').length, root.all('general').length]).toEqual([1, 0]);
    await wait(200);
    expect([root.all('general').length, root.all('v-alert')[0]?.text]).toEqual([1, '„Größenberater“ konnte diesen Bereich nicht anzeigen. Hinweis. Erneut versuchen']);
    answer({ default: good });
    await wait(0);
    expect([root.all('good').length, stages]).toEqual([0, ['loading', 'slot']]);
  });

  it.each([['throws', () => { throw new Error('x'); }], ['no component', () => Promise.resolve({})], ['no function', 'text']])('shows the message without a slot (%s)', async (_what, component) => {
    const { root, stages } = show({ component });
    await wait(0);
    expect([root.all('v-alert').length, stages.at(-1)]).toEqual([1, 'none']);
  });

  it('keeps the slot if several parts of the component fail, also while it is taken away', async () => {
    const leaving: Component = { setup() { onBeforeUnmount(() => { throw new Error('leaving'); }); return () => h('leaving'); } };
    const { root, stages } = show({ component: () => Promise.resolve({ default: { render: () => [h(leaving), h(bad), h(bad)] } }) }, () => h('general'));
    await wait(0);
    expect([root.all('general').length, root.all('leaving').length, stages.at(-1)]).toEqual([1, 0, 'slot']);
    expect(root.all('v-alert')[0]?.text).toContain('Dieser Bereich lässt sich gerade nicht anzeigen.');
  });

  it('shows only the message if the slot fails as well, and starts anew', async () => {
    let broken = true;
    const part: Component = { setup() { if (broken) { throw new Error('x'); } return () => h('part'); } };
    const { root, stages, retry } = show({ component: () => Promise.resolve({ default: part }) }, () => h(part));
    await wait(0);
    expect(stages).toEqual(['loading', 'component', 'slot', 'none']);
    await retry();
    expect(stages.slice(4)).toEqual(['loading', 'component', 'slot', 'none']);
    broken = false;
    await retry();
    expect([root.all('part').length, root.all('v-alert').length]).toEqual([1, 0]);
  });

  it('keeps the focus in the area', async () => {
    const broken = ref(false);
    const part: Component = { render: () => { if (broken.value) { throw new Error('x'); } return h('input'); } };
    const { root, retry } = show({ component: () => Promise.resolve({ default: part }) }, () => h('general'));
    await wait(0);
    root.all('input')[0]!.focus();
    broken.value = true;
    await wait(0);
    expect(page.activeElement?.props.class).toBe('extension-boundary');
    broken.value = false;
    page.activeElement = root.all('button')[0]!;
    await retry();
    expect(page.activeElement?.props.class).toBe('extension-boundary');
  });

  it.each([['at once', true], ['later', false]])('survives an error that stops drawing halfway (%s)', async (_when, first) => {
    const broken = ref(first);
    // Vue does not catch errors of data()
    const part: Component = { data() { if (broken.value) { throw new Error('data'); } return {}; }, render: () => h('part') };
    const list: Component = { render: () => h('list', [h('before'), h(part, { key: String(broken.value) }), h(part), h('after')]) };
    const { root, stages, retry } = show({ component: () => Promise.resolve({ default: list }) }, () => h('general'));
    await wait(0);
    broken.value = true;
    await wait(0);
    expect([root.all('general').length, root.all('list').length, root.all('v-alert').length, stages.at(-1)]).toEqual([1, 0, 1, 'slot']);
    broken.value = false;
    await retry();
    expect([root.all('general').length, root.all('part').length, root.all('v-alert').length]).toEqual([0, 2, 0]);
  });

  it('draws the content again with new attributes', async () => {
    const size = ref(1);
    const Sized: Component = { props: ['size'], render(this: { size: number }) { return h('good', { size: this.size }); } };
    const load = vi.fn(() => Promise.resolve({ default: Sized }));
    const { root } = show({ component: load, get size() { return size.value; } });
    await wait(0);
    size.value = 2;
    await wait(0);
    expect([root.all('good')[0]?.props.size, load.mock.calls.length]).toEqual([2, 1]);
  });

  it('keeps the focus in the area when the message is closed', async () => {
    const part: Component = { render: () => h('part', { onClick: () => { throw new Error('click'); } }) };
    const { root } = show({ component: () => Promise.resolve({ default: part }) });
    await wait(0);
    root.all('part')[0]!.click();
    await wait(0);
    page.activeElement = root.all('button')[0]!;
    (root.all('v-alert')[0]!.props['onClick:close'] as () => void)();
    await wait(0);
    expect([root.all('v-alert').length, root.all('part').length, page.activeElement?.props.class]).toEqual([0, 1, 'extension-boundary']);
  });

  it('is only a dash with a text for screen readers in a table', async () => {
    const { root } = show({ mode: 'cell' }, () => h(bad));
    await nextTick();
    expect(root.text).toBe('– Dieser Bereich lässt sich gerade nicht anzeigen.');
    expect(root.all('span').map((node) => node.props['aria-hidden'] ?? node.props.class)).toEqual(['true', 'd-sr-only']);
    expect(root.all('div')).toEqual([]);
  });
});
