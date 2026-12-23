// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import type { Medium } from '../../api/types/common';
import type { EmotionMedium } from '../../api/types/emotions';
import type { ElementField, ElementValue } from './types';

/** File of a shopping world as MediaField knows it; $path: as it is stored. */
export function storedMedium(path: string, file: EmotionMedium, type: 'IMAGE' | 'VIDEO' = 'IMAGE'): Medium {
  return {
    mediaId: file.id, name: file.name, description: '', extension: '', type, fileSize: null, width: file.width, height: file.height,
    albumId: null, album: null, created: null, url: file.url, path: file.path, previewPath: file.thumbnail, file: path,
  };
}

/** Known files of the media fields by field name, for ConfigForm: so it does not ask for them again. */
export function initialMedia(fields: ReadonlyArray<Pick<ElementField, 'name' | 'type' | 'media'>>, values: Readonly<Record<string, ElementValue>>, media: Readonly<Record<string, EmotionMedium>>): Record<string, Medium[]> {
  return Object.fromEntries(fields.filter(({ type }) => type === 'media').map((field) => [field.name, [values[field.name]].flat().flatMap((path) => {
    const file = typeof path === 'string' ? media[path] : undefined;
    return file === undefined || typeof path !== 'string' ? [] : [storedMedium(path, file, field.media?.accept === 'video' ? 'VIDEO' : 'IMAGE')];
  })]));
}
