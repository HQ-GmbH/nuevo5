<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of one or several shops (GET /v1/shops); language shops stand below their main shop. Texts: i18n/shared.ts.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { filterShops, shopTitle, useShops } from '../composables/useShops';

const props = defineProps<{
  label?: string;
  hint?: string;
  errorMessages?: string[];
  disabled?: boolean;
  readonly?: boolean;
  /** Offers "all shops" (value null), not with multiple */
  allowAll?: boolean;
  /** Name of the value null if it does not mean all shops, e.g. "Standardshop" */
  allLabel?: string;
  mainOnly?: boolean;
  excludeDefault?: boolean;
  multiple?: boolean;
  /** Lower field, for toolbars */
  compact?: boolean;
  /** Asked before the shop changes, e.g. confirmLeave of useUnsavedChanges; false keeps the shop */
  confirmChange?: () => Promise<boolean>;
}>();
const value = defineModel<number | number[] | null>({ required: true });
const { t } = useI18n();
const { shops, failed, loaded, reload } = useShops();

const items = computed(() => {
  const list: Array<{ value: number | null; title: string }> = filterShops(shops.value, props).map((shop) => ({
    value: shop.id,
    title: shop.active ? shopTitle(shop) : `${shopTitle(shop)} – ${t('shops.inactive')}`,
  }));
  // a stored shop that is not offered (any more) stays visible instead of a bare number
  const known = new Set(list.map((item) => item.value));
  for (const id of loaded.value ? [value.value].flat() : []) {
    if (id !== null && !known.has(id)) {
      const shop = shops.value.find((item) => item.id === id);
      list.push({ value: id, title: shop ? shopTitle(shop) : t('shops.missing', { id }) });
    }
  }

  return props.allowAll && !props.multiple ? [{ value: null, title: props.allLabel ?? t('shops.all') }, ...list] : list;
});
const errors = computed(() => [...(props.errorMessages ?? []), ...(failed.value ? [t('shops.loadFailed')] : [])]);

async function change(next: number | number[] | null): Promise<void> {
  if (props.confirmChange && !(await props.confirmChange())) {
    return;
  }
  value.value = next;
}
</script>

<template>
  <v-select
    :model-value="loaded || value === null ? value : multiple ? [] : null"
    :items="items"
    :label="label ?? t(multiple ? 'shops.labelMultiple' : 'shops.label')"
    :hint="hint"
    :error-messages="errors"
    :disabled="disabled"
    :readonly="readonly"
    :multiple="multiple"
    :chips="multiple"
    :loading="!loaded && !failed"
    :persistent-placeholder="allowAll"
    :density="compact ? 'compact' : 'default'"
    :hide-details="compact ? 'auto' : false"
    persistent-hint
    @update:model-value="change"
  >
    <template v-if="failed" #append>
      <v-btn size="small" variant="text" @click="reload">{{ t('shops.retry') }}</v-btn>
    </template>
  </v-select>
</template>
