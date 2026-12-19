// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Images of the article page (C3c5): types of the Admin API and helpers without Vue, so they can be tested.

/** Option of a rule: a variant gets the image if it has all options of one rule. */
export interface ImageRuleOption {
  optionId: number;
  optionName: string;
  groupId: number;
  groupName: string;
}

/** Image of an article (schema ArticleImages.images). */
export interface ArticleImage {
  id: number;
  mediaId: number | null;
  main: boolean;
  position: number;
  /** Alternative text in the shop. */
  description: string;
  name: string;
  extension: string;
  width: number | null;
  height: number | null;
  url: string | null;
  previewPath: string | null;
  path: string | null;
  mappings: ImageRuleOption[][];
  variantImages: number;
}

export interface ConfiguratorGroup {
  id: number;
  name: string;
  options: Array<{ id: number; name: string }>;
}

/** Answer of GET/PUT /v1/articles/{id}/images. */
export interface ArticleImages {
  articleId: number;
  changed: string | null;
  images: ArticleImage[];
  imageWarnings: Array<{ imageId: number; code: 'missing_alt' }>;
  configurator: boolean;
  configuratorGroups: ConfiguratorGroup[];
  canSave: boolean;
  canSelectMedia: boolean;
  canUpload: boolean;
}

/** Medium of GET/POST /v1/articles/media (schema ArticleMedia). */
export interface ArticleMedia {
  mediaId: number;
  name: string;
  extension: string;
  width: number | null;
  height: number | null;
  albumId: number | null;
  album: string | null;
  created: string | null;
  url: string | null;
  path: string | null;
  previewPath: string | null;
  /** Type of the media manager, e.g. IMAGE, PDF. */
  type: string;
  /** Stored path, e.g. media/pdf/manual.pdf; downloads and the guarantee label refer to it (C3c8, C3c9). */
  file: string | null;
}

/** An image while editing; new images have no id yet. */
export interface ImageEdit {
  /** Stable key for lists and drag and drop. */
  key: string;
  id: number | null;
  mediaId: number | null;
  main: boolean;
  description: string;
  name: string;
  extension: string;
  width: number | null;
  height: number | null;
  path: string | null;
  previewPath: string | null;
  /** Rules as option ids; sent only if changed. */
  mappings: number[][];
  mappingsChanged: boolean;
  variantImages: number;
}

export function imageState(images: ArticleImage[]): ImageEdit[] {
  return images.map((image) => ({
    key: `image-${image.id}`,
    id: image.id,
    mediaId: image.mediaId,
    main: image.main,
    description: image.description,
    name: image.name,
    extension: image.extension,
    width: image.width,
    height: image.height,
    path: image.path,
    previewPath: image.previewPath,
    mappings: image.mappings.map((rule) => rule.map((option) => option.optionId)),
    mappingsChanged: false,
    variantImages: image.variantImages,
  }));
}

/** A medium added to the article (uploaded or chosen); the first image of an article becomes the preview image. */
export function addMedia(images: ImageEdit[], media: ArticleMedia): ImageEdit[] {
  if (images.some((image) => image.mediaId === media.mediaId)) {
    return images;
  }
  return [...images, {
    key: `media-${media.mediaId}`,
    id: null,
    mediaId: media.mediaId,
    main: images.length === 0,
    description: '',
    name: media.name,
    extension: media.extension,
    width: media.width,
    height: media.height,
    path: media.path,
    previewPath: media.previewPath,
    mappings: [],
    mappingsChanged: false,
    variantImages: 0,
  }];
}

/** Moves an image to another position (drag and drop, buttons up and down). */
export function moveImage(images: ImageEdit[], from: number, to: number): ImageEdit[] {
  if (from === to || from < 0 || to < 0 || from >= images.length || to >= images.length) {
    return images;
  }
  const next = [...images];
  const [moved] = next.splice(from, 1);
  next.splice(to, 0, moved!);
  return next;
}

export function setMain(images: ImageEdit[], index: number): ImageEdit[] {
  return images.map((image, position) => ({ ...image, main: position === index }));
}

/** Removes an image from the article (the medium stays); without a preview image the first one becomes it. */
export function removeImage(images: ImageEdit[], index: number): ImageEdit[] {
  const next = images.filter((_, position) => position !== index);
  if (next.length > 0 && !next.some((image) => image.main)) {
    next[0] = { ...next[0]!, main: true };
  }
  return next;
}

export function missingAlt(image: Pick<ImageEdit, 'description'>): boolean {
  return image.description.trim() === '';
}

export function missingAltCount(images: Array<Pick<ImageEdit, 'description'>>): number {
  return images.filter(missingAlt).length;
}

/** Body of PUT /v1/articles/{id}/images without "changed". */
export function imagesBody(images: ImageEdit[]): { images: Array<Record<string, unknown>> } {
  return {
    images: images.map((image) => ({
      ...(image.id !== null ? { id: image.id } : { mediaId: image.mediaId }),
      main: image.main,
      description: image.description.trim(),
      ...(image.mappingsChanged ? { mappings: image.mappings } : {}),
    })),
  };
}

/** Comparable state for "unsaved changes". */
export function imagesSignature(images: ImageEdit[]): string {
  return JSON.stringify(imagesBody(images));
}

/**
 * Address of a stored file for an <img> of the new backend: below the installation (same origin, as the
 * Content-Security-Policy allows only img-src 'self'). Null for anything but a plain relative path.
 */
export function mediaSrc(baseUrl: string, path: string | null): string | null {
  if (path === null || !path.startsWith('media/')) {
    return null;
  }
  const segments = path.split('/');
  if (segments.some((segment) => segment === '' || segment === '.' || segment === '..' || segment.includes('\\'))) {
    return null;
  }
  return `${baseUrl}/${segments.map(encodeURIComponent).join('/')}`;
}

/** "Farbe: Rot und Größe: L" for a rule; option ids not in the configurator are shown as numbers. */
export function ruleLabel(rule: number[], groups: ConfiguratorGroup[], and: string): string {
  return rule
    .map((optionId) => {
      for (const group of groups) {
        const option = group.options.find((item) => item.id === optionId);
        if (option) {
          return `${group.name}: ${option.name}`;
        }
      }
      return `#${optionId}`;
    })
    .join(` ${and} `);
}

/** Adds a rule (sorted option ids) once; a rule with two options of one group could never apply. */
export function addRule(rules: number[][], options: number[], groups: ConfiguratorGroup[]): number[][] | 'same_group' | 'empty' | 'duplicate' {
  const sorted = [...new Set(options)].sort((a, b) => a - b);
  if (sorted.length === 0) {
    return 'empty';
  }
  const groupOf = (optionId: number): number | undefined => groups.find((group) => group.options.some((option) => option.id === optionId))?.id;
  const used = sorted.map(groupOf);
  if (new Set(used).size !== used.length) {
    return 'same_group';
  }
  if (rules.some((rule) => rule.length === sorted.length && rule.every((id, index) => id === sorted[index]))) {
    return 'duplicate';
  }
  return [...rules, sorted];
}
