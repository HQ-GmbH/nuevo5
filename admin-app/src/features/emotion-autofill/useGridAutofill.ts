// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// The articles that would fill the free areas, for the settings and for the designer: what is asked, for which shop, and
// their places in the grid.
import { computed, type ComputedRef, ref, watch, type WritableComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Emotion } from '../../api/types/emotions';
import { useShops } from '../../composables/useShops';
import type { Components } from '../emotion-designer/document';
import type { DesignerState } from '../emotion-designer/history';
import { type AutofillEdit, autofillOverlays, type AutofillTile, type Blocked, blockedBy, previewRequest } from './autofill';
import { type AutofillPreviewLoader, useAutofillPreview } from './useAutofillPreview';

export interface GridAutofill extends AutofillPreviewLoader {
  /** Why nothing is asked */
  blocked: ComputedRef<Blocked | null>;
  overlays: ComputedRef<AutofillTile[]>;
  shopId: WritableComputedRef<number | null>;
  /** With only one shop there is nothing to choose; the field also says if the shops could not be loaded */
  severalShops: ComputedRef<boolean>;
}

/** To be called in setup(). $emotion: as stored; null: nothing is loaded. */
export function useGridAutofill(source: { emotion: () => Emotion | null; state: () => DesignerState; components: () => Components; autofill: () => AutofillEdit | null }): GridAutofill {
  const { t } = useI18n();
  const { shops, loaded, failed } = useShops();
  const chosen = ref<number | null>(null);
  watch(() => source.emotion()?.id, () => { chosen.value = null; });

  const own = computed(() => source.emotion()?.settings.shopIds ?? []);
  /** The chosen shop, else one of those that show the shopping world; null: the server takes the shop of the categories */
  const asked = computed(() => chosen.value ?? shops.value.find(({ id, active }) => active && own.value.includes(id))?.id ?? null);
  /** Not before it is known which of the own shops are active */
  const ready = computed(() => own.value.length === 0 || loaded.value || failed.value);
  const shopId = computed({ get: () => asked.value ?? loader.preview.value?.shopId ?? null, set: (id) => { chosen.value = id; } });
  const blocked = computed(() => blockedBy(source.autofill(), source.state().layout.mode, source.emotion()?.settings.categoryIds ?? []));

  const loader = useAutofillPreview(() => {
    const emotion = source.emotion();
    const settings = source.autofill();

    return emotion === null || settings === null || blocked.value !== null || !ready.value ? null : previewRequest(source.state(), source.components(), emotion.settings, settings, asked.value);
  });
  const overlays = computed(() => autofillOverlays(loader.preview.value, source.state().layout, (name) => t('autofill.tile', { name })));

  return { ...loader, blocked, overlays, shopId, severalShops: computed(() => shops.value.length > 1 || failed.value) };
}
