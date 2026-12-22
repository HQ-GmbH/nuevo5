<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What the shop makes of a set: the filters of a listing and the table on the article page, with the first values of
// each property in the chosen order. Follows the input before it is saved.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertySetGroup, PropertySortMode } from '../../api/types/properties';
import { sortValues } from './properties';

const props = defineProps<{ groups: readonly PropertySetGroup[]; sortMode: PropertySortMode }>();
const { t } = useI18n();

const shown = computed(() => props.groups.filter((group) => group.examples.length > 0).map((group) => ({
  ...group,
  values: sortValues(group.examples, props.sortMode).map((example) => example.value),
})));
const filters = computed(() => shown.value.filter((group) => group.filterable));
const empty = computed(() => props.groups.filter((group) => group.valueCount === 0).map((group) => group.name));
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('properties.preview.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('properties.preview.text') }}</p>
      <p v-if="shown.length === 0" class="text-body-2">{{ t('properties.preview.empty') }}</p>
      <div v-else class="preview">
        <section class="preview__box">
          <h3 class="mb-2">{{ t('properties.preview.listing') }}</h3>
          <p v-if="filters.length === 0" class="text-body-2 mb-0">{{ t('properties.preview.noFilter') }}</p>
          <div v-for="group in filters" :key="group.id" class="mb-3">
            <strong class="text-body-2">{{ group.name }}</strong>
            <p v-if="group.slider" class="text-body-2 mb-0">{{ t('properties.slider.preview') }} {{ group.sliderUnit }}</p>
            <ul v-else class="preview__filter">
              <li v-for="value in group.values" :key="value">{{ value }}</li>
              <li v-if="group.valueCount > group.values.length" class="text-medium-emphasis">{{ t('properties.preview.more', group.valueCount - group.values.length) }}</li>
            </ul>
          </div>
        </section>
        <section class="preview__box">
          <h3 class="mb-2">{{ t('properties.preview.article') }}</h3>
          <dl class="preview__table">
            <template v-for="group in shown" :key="group.id">
              <dt>{{ group.name }}</dt>
              <dd>{{ group.values.slice(0, 2).join(', ') }}</dd>
            </template>
          </dl>
        </section>
      </div>
      <p v-if="empty.length > 0" class="text-body-2 mt-3 mb-0">{{ t('properties.preview.withoutValues', { names: empty.join(', ') }) }}</p>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.preview {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}
.preview__box {
  flex: 1 1 220px;
  min-width: 0;
  padding: 12px;
  border: 1px dashed rgba(var(--v-border-color), 0.4);
  border-radius: 4px;
}
.preview__filter {
  margin: 4px 0 0;
  padding: 0;
  list-style: none;
}
.preview__filter li {
  overflow-wrap: anywhere;
}
.preview__table {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 4px 12px;
  margin: 0;
}
.preview__table dt {
  font-weight: 500;
  overflow-wrap: anywhere;
}
.preview__table dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
