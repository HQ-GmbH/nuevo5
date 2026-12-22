// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Form of a blog article, tree of the blog categories and rating of the comments.
import type { BlogArticle, BlogArticleListItem, BlogCategory } from '../../api/types/blog';
import type { FieldValue } from '../../api/types/common';
import { isoDate } from '../../format';
import type { CategoryNode, TreeLoader } from '../../trees';

const TEXTS = ['title', 'shortDescription', 'description', 'template', 'metaTitle', 'metaKeywords', 'metaDescription'] as const;
type BlogText = (typeof TEXTS)[number];

/** Longest texts, as the Admin API checks them */
export const LIMITS = { title: 255, shortDescription: 20000, metaTitle: 255, metaKeywords: 5000, metaDescription: 150, tag: 255 };

export type BlogEdit = Record<BlogText, string> & {
  active: boolean;
  /** "YYYY-MM-DD" and "HH:MM" */
  date: string;
  time: string;
  categoryId: number | null;
  authorId: number | null;
  shopIds: number[];
  tags: string[];
  mediaIds: number[];
  previewMediaId: number | null;
  articleIds: number[];
  attributes: Record<string, FieldValue>;
};

export type BlogBody = Partial<Record<BlogText, string>> & {
  active?: boolean;
  displayDate?: string;
  categoryId?: number | null;
  authorId?: number | null;
  shopIds?: number[];
  tags?: string[];
  mediaIds?: number[];
  previewMediaId?: number | null;
  articleIds?: number[];
  attributes?: Record<string, FieldValue>;
};

/** State of the form; a new article starts inactive with the current time. */
export function blogState(data: BlogArticle | null, now: Date = new Date()): BlogEdit {
  const texts = Object.fromEntries(TEXTS.map((name) => [name, data?.[name] ?? ''])) as Record<BlogText, string>;
  const time = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;

  return {
    ...texts,
    active: data?.active ?? false,
    date: data ? data.displayDate?.slice(0, 10) ?? '' : isoDate(now),
    time: data ? data.displayDate?.slice(11, 16) ?? '' : time,
    categoryId: data?.categoryId ?? null,
    authorId: data?.authorId ?? null,
    shopIds: [...(data?.shopIds ?? [])],
    tags: [...(data?.tags ?? [])],
    mediaIds: [...(data?.mediaIds ?? [])],
    previewMediaId: data?.previewMediaId ?? null,
    articleIds: [...(data?.articleIds ?? [])],
    attributes: { ...data?.attributes },
  };
}

function sameList<T>(a: readonly T[], b: readonly T[]): boolean {
  return a.length === b.length && a.every((item, index) => item === b[index]);
}

/** Empty text, empty list, "off" and no value are the same. */
function sameValue(a: FieldValue | undefined, b: FieldValue | undefined): boolean {
  const normal = (value: FieldValue | undefined): FieldValue => (value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0) ? null : value);

  return JSON.stringify(normal(a)) === JSON.stringify(normal(b));
}

/** Only the changed fields: a text nobody touched is never sent, and an old value does not block the others. */
export function blogBody(stored: BlogEdit, edit: BlogEdit): BlogBody {
  const body: BlogBody = {};
  for (const name of TEXTS) {
    // a cleared input can be null
    const value = (edit[name] as string | null) ?? '';
    if (value !== stored[name]) {
      body[name] = value;
    }
  }
  if (edit.active !== stored.active) {
    body.active = edit.active;
  }
  if (edit.date !== stored.date || edit.time !== stored.time) {
    body.displayDate = edit.date && edit.time ? `${edit.date} ${edit.time.slice(0, 5)}` : '';
  }
  if (edit.categoryId !== stored.categoryId) {
    body.categoryId = edit.categoryId;
  }
  if (edit.authorId !== stored.authorId) {
    body.authorId = edit.authorId;
  }
  if (!sameList([...edit.shopIds].sort((a, b) => a - b), [...stored.shopIds].sort((a, b) => a - b))) {
    body.shopIds = [...edit.shopIds];
  }
  if (!sameList(edit.tags, stored.tags)) {
    body.tags = [...edit.tags];
  }
  if (!sameList(edit.mediaIds, stored.mediaIds)) {
    body.mediaIds = [...edit.mediaIds];
  }
  if (edit.previewMediaId !== stored.previewMediaId) {
    body.previewMediaId = edit.previewMediaId;
  }
  if (!sameList(edit.articleIds, stored.articleIds)) {
    body.articleIds = [...edit.articleIds];
  }
  const attributes = Object.fromEntries(Object.entries(edit.attributes).filter(([name, value]) => !sameValue(value, stored.attributes[name])));
  if (Object.keys(attributes).length > 0) {
    body.attributes = attributes;
  }

  return body;
}

/** Exactly one picture is the preview: the chosen one as long as it is there, else the first. */
export function previewOf(mediaIds: readonly number[], chosen: number | null): number | null {
  return chosen !== null && mediaIds.includes(chosen) ? chosen : mediaIds[0] ?? null;
}

/** Tags without spaces around them, empty ones and repetitions; pasted text is split at commas. */
export function cleanTags(tags: readonly string[]): string[] {
  const seen = new Map<string, string>();
  for (const tag of tags.flatMap((entry) => String(entry).split(','))) {
    const text = tag.replace(/\s+/gu, ' ').trim();
    if (text !== '' && !seen.has(text.toLowerCase())) {
      seen.set(text.toLowerCase(), text);
    }
  }

  return [...seen.values()];
}

export type BlogStatus = 'active' | 'planned' | 'inactive';

export function blogStatus(article: Pick<BlogArticleListItem, 'active' | 'planned'>): BlogStatus {
  return article.planned ? 'planned' : article.active ? 'active' : 'inactive';
}

/** Levels of the tree from the categories of the form options; the first level are the children of the root. */
export function categoryLoader(categories: () => Promise<readonly BlogCategory[]>): TreeLoader<CategoryNode> {
  return async (parent) => {
    const all = await categories();
    const known = new Set(all.map((category) => category.id));
    const childrenOf = (id: number): BlogCategory[] => all.filter((category) => category.parentId === id);
    // a category whose parent is missing stands on the first level instead of nowhere
    const level = parent === null ? all.filter((category) => !known.has(category.parentId)) : childrenOf(parent);

    return { items: level.map((category) => ({ id: category.id, name: category.name, childCount: childrenOf(category.id).length, active: category.active, blog: category.blog })), total: level.length };
  };
}

/** Five stars for 0 to 10 points. */
export function stars(points: number): Array<'full' | 'half' | 'empty'> {
  const halves = Math.min(10, Math.max(0, Math.round(points)));

  return [1, 2, 3, 4, 5].map((star) => (halves >= star * 2 ? 'full' : halves === star * 2 - 1 ? 'half' : 'empty'));
}

/** Title of a copy that fits the column. */
export function copyTitle(title: string): string {
  return [...title].slice(0, LIMITS.title).join('').trim();
}

export function escapeHtml(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}
