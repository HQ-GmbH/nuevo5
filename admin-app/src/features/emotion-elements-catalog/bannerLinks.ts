// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Links of banners: of the whole banner, of an area and of a picture in a slider. The shop reads each of them in another
// way, see docs/backend/emotion-elements-catalog.md. The server has the same rules (EmotionLists.php), both are tested with
// tests/fixtures/shared/emotion-links.json. A stored link is never rewritten, only what the user types or chooses.
import { linkKind, linkProblem } from './bannerAreas';

export type LinkUse = 'banner' | 'area' | 'slide';

/** other: a stored link of an old shopping world that cannot be chosen */
export type LinkTarget = 'none' | 'category' | 'article' | 'page' | 'external' | 'other';

/** What can be chosen. Records only where the shop turns them into their own address. */
export const LINK_TARGETS: Readonly<Record<LinkUse, readonly LinkTarget[]>> = {
  banner: ['none', 'category', 'article', 'page', 'external'],
  area: ['category', 'article', 'page', 'external'],
  slide: ['none', 'page', 'external'],
};

const CATEGORY = 'shopware.php?sViewport=cat&sCategory=';
const ARTICLE = 'shopware.php?sViewport=detail&sArticle=';
const ID = /^[1-9]\d{0,9}$/;

/** Mistake in a link, null: fine. Only an area needs a link. */
export function linkError(link: string, use: LinkUse): 'required' | 'format' | null {
  if (link === '' && use !== 'area') {
    return null;
  }
  const kind = linkKind({ link });
  if (kind === 'empty') {
    return use === 'area' ? 'required' : 'format';
  }
  if (kind === 'other' || linkProblem(link, kind) !== null || (kind === 'article' && use !== 'area')) {
    return 'format';
  }
  // the shop puts its address in front of everything but http(s), in small letters
  return use === 'slide' && !/^(\/|https?:\/\/)/.test(link) ? 'format' : null;
}

export interface LinkChoice {
  target: LinkTarget;
  /** ID of a category or an article, order number, address */
  value: number | string | null;
}

/** What a stored link means for the form. */
export function readLink(link: string, use: LinkUse): LinkChoice {
  if (link === '') {
    return { target: use === 'area' ? 'category' : 'none', value: null };
  }
  const targets = LINK_TARGETS[use];
  for (const [target, start] of [['category', CATEGORY], ['article', ARTICLE]] as const) {
    if (use !== 'slide' && link.startsWith(start) && ID.test(link.slice(start.length)) && !(use === 'area' && target === 'article')) {
      return { target, value: Number(link.slice(start.length)) };
    }
  }
  const kind = linkKind({ link });

  return { target: kind !== 'empty' && targets.includes(kind) && linkError(link, use) === null ? kind : 'other', value: link };
}

/** Link to store for a choice; the user may leave out what belongs in front of an address. */
export function writeLink({ target, value }: LinkChoice, use: LinkUse): string {
  const text = String(value ?? '').trim();
  if (text === '' || target === 'none') {
    return '';
  }
  switch (target) {
    case 'category':
      return `${CATEGORY}${text}`;
    case 'article':
      return use === 'area' ? text : `${ARTICLE}${text}`;
    case 'page':
      return completePage(text, use);
    case 'external':
      return completeAddress(text, use);
    default:
      return text;
  }
}

const hasScheme = (text: string): boolean => /^[a-z][a-z0-9+.-]*:/i.test(text);

function completePage(text: string, use: LinkUse): string {
  if (/^www\./i.test(text)) {
    return `https://${text}`;
  }
  return text.startsWith('/') || hasScheme(text) || (use !== 'slide' && /^shopware\.php/i.test(text)) ? text : `/${text}`;
}

function completeAddress(text: string, use: LinkUse): string {
  if (/^https?:\/\//i.test(text)) {
    return text.replace(/^https?/i, (scheme) => scheme.toLowerCase());
  }
  if (hasScheme(text) || text.startsWith('/')) {
    return text;
  }
  return use !== 'slide' && /^[^\s@/]+@[^\s@/]+$/.test(text) ? `mailto:${text}` : `https://${text}`;
}
