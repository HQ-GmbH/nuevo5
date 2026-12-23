// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Element types with a form of this module: text, code, iFrame, YouTube and video
import { type EmotionElementType } from '../emotion-designer/registry';
import { plainText } from '../emotion-designer/document';

const text = (value: unknown): string | undefined => (typeof value === 'string' && plainText(value) !== '' ? plainText(value).slice(0, 80) : undefined);
const path = (value: unknown): string | undefined => (typeof value === 'string' && value !== '' ? value : undefined);

export const CONTENT_ELEMENTS: readonly EmotionElementType[] = [
  { xType: 'emotion-components-html-element', form: () => import('./TextForm.vue') },
  { xType: 'emotion-components-html-code', form: () => import('./CodeForm.vue'), summary: ({ smarty }) => ({ text: text(smarty) }) },
  { xType: 'emotion-components-iframe', form: () => import('./IframeForm.vue') },
  { xType: 'emotion-components-youtube', form: () => import('./YoutubeForm.vue') },
  // The picture says more than a file name; without one the general summary shows the video. No text is better than its
  // first text, the colour above the video.
  { xType: 'emotion-components-html-video', form: () => import('./VideoForm.vue'), summary: ({ fallback_picture: picture, html_text: html }) => ({ text: text(html) ?? '', mediaPath: path(picture) }) },
];
