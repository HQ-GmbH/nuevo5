// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Banner and banner slider in the designer: their forms and what is checked before saving. The page of the designer
// registers them, so nothing of it is in the initial bundle.
import type { ElementValues, EmotionElementType } from '../emotion-designer/registry';
import { checkAreas, readAreas } from './bannerAreas';
import { linkError } from './bannerLinks';
import { readSlides, wrongSlideLinks } from './bannerSlides';

/** Old links stay valid until they are changed, as on the server. */
export function validateBanner(values: ElementValues, saved: ElementValues | null): Record<string, string> {
  const link = typeof values.link === 'string' ? values.link : '';
  const linkCode = link === (saved?.link ?? '') ? null : linkError(link, 'banner');
  const areas = checkAreas(readAreas(values.bannerMapping) ?? [], readAreas(saved?.bannerMapping) ?? [], null);

  return {
    ...(linkCode === null ? {} : { link: linkCode }),
    // the names of new areas are asked for in the editor, the server takes areas without one
    ...(areas.some(({ code, level }) => code === 'link' && level === 'error') ? { bannerMapping: 'format' } : {}),
  };
}

export function validateBannerSlider(values: ElementValues, saved: ElementValues | null): Record<string, string> {
  return wrongSlideLinks(readSlides(values.banner_slider) ?? [], readSlides(saved?.banner_slider) ?? []).length === 0 ? {} : { banner_slider: 'format' };
}

export const BANNER_TYPES: readonly EmotionElementType[] = [
  { xType: 'emotion-components-banner', form: () => import('./BannerForm.vue'), validate: validateBanner },
  { xType: 'emotion-components-banner-slider', form: () => import('./BannerSliderForm.vue'), validate: validateBannerSlider },
];
