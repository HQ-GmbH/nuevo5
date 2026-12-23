// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Files of banners by stored path: those of the shopping world, those the user picked and the rest from the media manager.
import { inject, shallowRef, watch } from 'vue';
import type { Medium } from '../../api/types/common';
import type { EmotionMedium } from '../../api/types/emotions';
import type { AdminConfig } from '../../config';
import { isExternalAddress, mediaSrc, resolveMedia } from '../../media';
import { useSessionStore } from '../../stores/session';
import { storedMedium } from '../emotion-designer/media';
import type { ImageSize } from './bannerAreas';

export interface BannerMedia {
  /** null: not in the media manager; undefined: not known (yet) */
  mediumOf: (path: string) => Medium | null | undefined;
  learn: (media: readonly Medium[]) => void;
  srcOf: (medium: Medium | null | undefined) => string | null;
  /** Size of the original; null: not known, e.g. of vector graphics and missing files */
  sizeOf: (medium: Medium | null | undefined) => Promise<ImageSize | null>;
}

export function useBannerMedia(paths: () => readonly string[], stored: () => Readonly<Record<string, EmotionMedium>>): BannerMedia {
  const session = useSessionStore();
  const config = inject<AdminConfig>('config');
  const known = shallowRef<ReadonlyMap<string, Medium | null>>(new Map());

  function mediumOf(path: string): Medium | null | undefined {
    const file = stored()[path];
    return known.value.get(path) ?? (file === undefined ? known.value.get(path) : storedMedium(path, file));
  }

  watch(paths, async (wanted) => {
    const unknown = [...new Set(wanted)].filter((path) => path !== '' && mediumOf(path) === undefined && !isExternalAddress(path));
    if (unknown.length === 0 || !session.can('mediamanager', 'read')) {
      return;
    }
    const found = await resolveMedia(session.api(), unknown, 'path').catch(() => null);
    if (found !== null) {
      known.value = new Map([...unknown.map((path): [string, Medium | null] => {
        const medium = found.get(path);
        // the field looks for the stored spelling
        return [path, medium === undefined ? null : { ...medium, file: path }];
      }), ...known.value]);
    }
  }, { immediate: true });

  const srcOf = (medium: Medium | null | undefined): string | null => (medium ? mediaSrc(config?.baseUrl ?? '', medium.path) : null);

  return {
    mediumOf,
    learn: (media) => { known.value = new Map([...known.value, ...media.flatMap((medium): Array<[string, Medium]> => (medium.file === null ? [] : [[medium.file, medium]]))]); },
    srcOf,
    async sizeOf(medium) {
      if (medium?.width && medium.height) {
        return { width: medium.width, height: medium.height };
      }
      const src = srcOf(medium);
      return src === null ? null : loadSize(src);
    },
  };
}

function loadSize(src: string): Promise<ImageSize | null> {
  return new Promise((resolve) => {
    const image = new Image();
    image.onload = () => resolve(image.naturalWidth > 0 && image.naturalHeight > 0 ? { width: image.naturalWidth, height: image.naturalHeight } : null);
    image.onerror = () => resolve(null);
    image.src = src;
  });
}
