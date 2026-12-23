<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What the automatic filling finds: number of articles, fields that stay free, sources without articles. Used by the
// settings and by the designer. Texts: i18n.ts.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Emotion } from '../../api/types/emotions';
import ShopSelect from '../../components/ShopSelect.vue';
import { DEVICES, VIEWS } from '../emotion-designer/types';
import { type AutofillSource, errorKey } from './autofill';
import type { GridAutofill } from './useGridAutofill';
import type { SourceNames } from './useSourceNames';

const props = defineProps<{ filling: GridAutofill; settings: Pick<Emotion['settings'], 'devices' | 'showListing' | 'landingPage'>; sources: readonly AutofillSource[]; names: SourceNames; /** Shown on the page where the layout is changed */ inDesigner?: boolean }>();
const { t, te } = useI18n();
const { preview, state, errors, loading, blocked, shopId, severalShops, reload } = props.filling;

const isKnown = (key: string): boolean => te(key) || te(key, 'de');
const refused = computed(() => [...new Set(errors.value.map((error) => t(errorKey(error, isKnown))))]);
const result = computed(() => {
  if (preview.value === null) {
    return '';
  }
  const { slots, placed } = preview.value;

  return slots === 0 ? t('autofill.result.full') : `${t('autofill.result.slots', slots)} ${t('autofill.result.placed', placed)}`;
});
const hints = computed(() => {
  if (preview.value === null) {
    return [];
  }
  const { free, slots, placed, sources } = preview.value;

  return [
    // a change of the sources is shown before its answer: then the states belong to other ones
    ...(sources.length === props.sources.length ? props.sources : []).flatMap((source, index) => {
      const found = sources[index]?.state;
      return found === 'missing' || (found === 'empty' && slots > 0) ? [t(`autofill.result.${found}`, { name: props.names.name(source) })] : [];
    }),
    ...(placed < slots ? [t('autofill.result.tooFew', slots - placed)] : []),
    ...[...VIEWS].reverse().filter((view) => props.settings.devices.includes(DEVICES[view]) && free[view] > 0).map((view) => t('autofill.result.free', { view: t(`designer.view.${view}`) }, free[view])),
    ...(props.settings.showListing && !props.settings.landingPage ? [t('autofill.result.listing')] : []),
  ];
});
</script>

<template>
  <div>
    <div class="autofill-progress"><v-progress-linear v-if="loading" indeterminate height="3" :aria-label="t('autofill.result.loading')" /></div>
    <div role="status">
      <p v-if="blocked" class="mb-2">{{ t(blocked === 'masonry' && inDesigner ? 'autofill.blocked.masonryHere' : `autofill.blocked.${blocked}`) }}</p>
      <v-alert v-else-if="state === 'refused'" type="warning" variant="tonal" density="compact" class="mb-2">
        <p v-for="text in refused" :key="text" class="mb-0">{{ text }}</p>
      </v-alert>
      <v-alert v-else-if="state !== 'idle'" type="warning" variant="tonal" density="compact" class="mb-2">
        {{ t(`autofill.state.${state}`) }}
        <v-btn v-if="state === 'failed'" size="small" variant="text" @click="reload">{{ t('autofill.state.retry') }}</v-btn>
      </v-alert>
      <template v-else-if="preview">
        <p class="font-weight-medium mb-1">{{ result }}</p>
        <ul v-if="hints.length > 0" class="ps-5 mb-2">
          <li v-for="(hint, index) in hints" :key="index">{{ hint }}</li>
        </ul>
      </template>
    </div>
    <template v-if="!blocked">
      <p v-if="preview" class="text-body-2 text-medium-emphasis mb-2">{{ t('autofill.result.differs') }}</p>
      <ShopSelect v-if="severalShops" v-model="shopId" :label="t('autofill.result.shop')" class="autofill-shop mt-4" />
    </template>
  </div>
</template>

<style scoped>
/* keeps its height, so nothing jumps while loading */
.autofill-progress {
  height: 3px;
  margin-bottom: 8px;
}
.autofill-shop {
  max-width: 420px;
}
</style>
