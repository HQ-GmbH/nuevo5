// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Forms of banner and banner slider rendered on the server side: which parts and labels are there, and that showing them
// changes nothing. Behaviour in the browser is not covered here.
import { createPinia } from 'pinia';
import { beforeAll, describe, expect, it, vi } from 'vitest';
import { type Component, createSSRApp, defineComponent, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import type { AdminApiClient } from '../src/api/client';
import { parseConfig } from '../src/config';
import BannerForm from '../src/features/emotion-elements-catalog/BannerForm.vue';
import BannerSliderForm from '../src/features/emotion-elements-catalog/BannerSliderForm.vue';
import texts from '../src/features/emotion-elements-catalog/i18n/banner';
import { i18n, loadSharedMessages } from '../src/i18n';
import { useSessionStore } from '../src/stores/session';
import components from './fixtures/shared/emotion-components.json';

const TAGS = ['VAlert', 'VBtn', 'VCard', 'VCardActions', 'VCardText', 'VCardTitle', 'VCheckbox', 'VDialog', 'VIcon', 'VInput', 'VProgressLinear', 'VRadio', 'VRadioGroup', 'VSelect', 'VSpacer', 'VTextField'];
const fieldsOf = (xType: string) => components.find((component) => component.xType === xType)!.fields.map(({ form }) => form).filter((form) => form !== null);

async function render(component: Component, xType: string, modelValue: object, more: object = {}) {
  const change = vi.fn();
  const pinia = createPinia();
  const app = createSSRApp(component, { fields: fieldsOf(xType), modelValue, errors: {}, elementId: 1, readonly: false, media: {}, 'onUpdate:modelValue': change, ...more }).use(i18n).use(pinia).provide('config', parseConfig(null));
  useSessionStore(pinia).use({ get: vi.fn().mockResolvedValue({ data: [] }) } as unknown as AdminApiClient);
  for (const name of TAGS) {
    app.component(name, defineComponent({
      inheritAttrs: false,
      setup: (_props, { attrs, slots }) => () => h(name.toLowerCase(), Object.fromEntries(Object.entries(attrs).filter(([, value]) => typeof value !== 'object' && typeof value !== 'function')), slots.default?.()),
    }));
  }
  const html = await renderToString(app);
  expect(change).not.toHaveBeenCalled();
  return html;
}

beforeAll(async () => {
  i18n.global.locale.value = 'de';
  await loadSharedMessages();
  i18n.global.mergeLocaleMessage('de', texts.de);
});

describe('banner', () => {
  const X = 'emotion-components-banner';
  const area = { x: 0, y: 0, width: 10, height: 10, resizerIndex: 0, link: 'SW1', title: 'A' };
  const values = { file: 'media/image/a.jpg', link: '/angebote', bannerMapping: [area, area], title: 'T', banner_link_target: null, bannerPosition: 'center' };

  it('shows its parts and that areas replace the link', async () => {
    const html = await render(BannerForm, X, values);
    for (const part of ['data-field="file"', 'data-field="link"', 'data-field="bannerMapping"', 'Klickbare Flächen bearbeiten (2)', texts.de.emotionBanner.areas.insteadOfLink]) {
      expect(html).toContain(part);
    }
    expect(await render(BannerForm, X, { ...values, bannerMapping: null })).not.toContain(texts.de.emotionBanner.areas.insteadOfLink);
  });

  it('asks for a title, because it is the alternative text and the name of the link', async () => {
    const { noText, noTextLink } = texts.de.emotionBanner;
    const picture = { ...values, file: 'media/image/a.jpg', bannerMapping: null };
    expect(await render(BannerForm, X, { ...picture, title: ' ', link: '' })).toContain(noText);
    expect(await render(BannerForm, X, { ...picture, title: '', link: '/angebote' })).toContain(noTextLink);
    const complete = await render(BannerForm, X, { ...picture, title: 'Sommerangebote', link: '/angebote' });
    expect(complete).not.toContain(noText);
    expect(complete).not.toContain(noTextLink);
    expect(await render(BannerForm, X, { ...picture, file: null, title: '', link: '' })).not.toContain(noText);
  });

  it('explains why there can be no areas', async () => {
    expect(await render(BannerForm, X, { ...values, file: null })).toContain(texts.de.emotionBanner.areas.needsPicture);
    const vector = await render(BannerForm, X, { ...values, file: 'media/vector/a.svg' });
    expect(vector).toContain(texts.de.emotionBanner.areas.noVector);
    expect(vector).toContain(texts.de.emotionBanner.areas.removeAll);
  });

  it('leaves out fields that cannot be read, and shows old links', async () => {
    const { bannerMapping: _left, ...others } = values;
    expect(await render(BannerForm, X, others)).not.toContain('data-field="bannerMapping"');
    expect(await render(BannerForm, X, { ...values, link: 'SW1' })).toContain('<vselect model-value="other"');
  });

  it('also shows fields a plugin added, as long as their condition is met', async () => {
    const added = (name: string, more: object = {}) => ({ name, type: 'text', label: `Feld ${name}`, help: null, required: false, scope: 'record', default: null, readOnly: false, translatable: false, ...more });
    const on = (value: string) => ({ visibleWhen: [{ field: 'title', op: 'eq', value }] });
    for (const [form, xType, own] of [[BannerForm, X, values], [BannerSliderForm, 'emotion-components-banner-slider', { banner_slider: [] }]] as const) {
      const fields = [...fieldsOf(xType), added('plugin'), added('met', on('T')), added('unmet', on('other')), added('unreadable')];
      const html = await render(form, xType, { title: 'T', ...own, plugin: 'x', met: '', unmet: '' }, { fields: xType === X ? fields : [...fields, added('title')] });
      expect(['plugin', 'met', 'unmet', 'unreadable'].map((name) => html.split(`data-field="${name}"`).length - 1)).toEqual([1, 1, 0, 0]);
    }
  });

  it('only shows without the right to change', async () => {
    const html = await render(BannerForm, X, values, { readonly: true });
    expect(html).toContain('Klickbare Flächen ansehen (2)');
    expect(html).not.toContain('bearbeiten');
  });
});

describe('banner slider', () => {
  const X = 'emotion-components-banner-slider';
  const slide = { position: 0, path: 'media/image/a.jpg', mediaId: 1, link: '/angebote', altText: 'Ein Hut', title: '' };

  it('lists the pictures with their texts and links', async () => {
    const html = await render(BannerSliderForm, X, { banner_slider: [slide, { ...slide, altText: '' }], banner_slider_title: 'T' });
    for (const part of ['Bilder (2)', 'Ein Hut', 'ohne Alternativtext', '/angebote', texts.de.emotionBanner.slider.repeated, 'a.jpg entfernen']) {
      expect(html).toContain(part);
    }
  });

  it('shows an empty list and mistakes', async () => {
    const html = await render(BannerSliderForm, X, { banner_slider: null }, { errors: { banner_slider: 'format' } });
    expect(html).toContain(texts.de.emotionBanner.slider.none);
    expect(html).toContain(texts.de.emotionBanner.slider.wrongLink);
    expect(await render(BannerSliderForm, X, { banner_slider_title: '' })).not.toContain('data-field="banner_slider"');
  });
});
