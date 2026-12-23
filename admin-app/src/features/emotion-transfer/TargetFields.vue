<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Where a new shopping world belongs: name, categories or a landing page of its own with its shops.
import { useI18n } from 'vue-i18n';
import EntityField from '../../components/EntityField.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import type { Target } from './transfer';

defineProps<{
  /** Error texts by field */
  errors: Partial<Record<keyof Target, string>>;
  disabled?: boolean;
  /** Hint below the categories */
  categoryHint?: string;
}>();
const target = defineModel<Target>({ required: true });
const { t } = useI18n();

function set(change: Partial<Target>): void {
  target.value = { ...target.value, ...change };
}
</script>

<template>
  <v-text-field
    :model-value="target.name"
    :label="t('emotionTransfer.target.name')"
    maxlength="255"
    required
    :disabled="disabled"
    :error-messages="errors.name ? [errors.name] : []"
    class="mb-2"
    @update:model-value="(value: string) => set({ name: value })"
  />
  <v-radio-group :model-value="target.landingPage" :label="t('emotionTransfer.target.place')" :disabled="disabled" hide-details class="mb-3" @update:model-value="(value: boolean | null) => set({ landingPage: value === true })">
    <v-radio :value="false" :label="t('emotionTransfer.target.inCategories')" />
    <v-radio :value="true" :label="t('emotionTransfer.target.landingPage')" />
  </v-radio-group>
  <ShopSelect
    v-if="target.landingPage"
    :model-value="target.shopIds"
    multiple
    :label="t('emotionTransfer.target.shops')"
    :hint="t('emotionTransfer.target.shopsHint')"
    :disabled="disabled"
    :error-messages="errors.shopIds ? [errors.shopIds] : []"
    @update:model-value="(value) => set({ shopIds: Array.isArray(value) ? value : [] })"
  />
  <EntityField
    v-else
    :model-value="target.categoryIds"
    type="category"
    multiple
    :label="t('emotionTransfer.target.categories')"
    :hint="categoryHint"
    :disabled="disabled"
    :error-messages="errors.categoryIds ? [errors.categoryIds] : []"
    @update:model-value="(value) => set({ categoryIds: Array.isArray(value) ? value.map(Number) : [] })"
  />
</template>
