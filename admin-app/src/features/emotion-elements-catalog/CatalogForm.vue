<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Form of the elements that show articles, categories, manufacturers, blog articles or entries of a content type. Labels
// and hints come from the server, the order and the lists from catalogForm.ts.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EntityItem, FieldValue } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import { useConfirm } from '../../composables/confirm';
import { initialMedia } from '../emotion-designer/media';
import type { EmotionFormProps } from '../emotion-designer/registry';
import type { ElementValue } from '../emotion-designer/types';
import { formRows, losesEntries, manufacturerIds, manufacturerNamesById, manufacturerRows, MANUFACTURERS } from './catalogForm';

const props = defineProps<EmotionFormProps>();
const emit = defineEmits<{ 'update:modelValue': [values: Record<string, ElementValue>] }>();
const { t } = useI18n();
const ask = useConfirm();

const NOTHING = new Set<string>();
const rows = computed(() => formRows(props.fields, props.modelValue));
const shown = computed(() => ({
  ...props.modelValue,
  ...(MANUFACTURERS in props.modelValue ? { [MANUFACTURERS]: manufacturerIds(props.modelValue[MANUFACTURERS]) } : {}),
}) as Record<string, FieldValue>);

/** A deleted manufacturer still has the name it was stored with */
const names = computed(() => ({ [MANUFACTURERS]: manufacturerNamesById(props.modelValue[MANUFACTURERS]) }));

function set(name: string, value: ElementValue): void {
  emit('update:modelValue', { ...props.modelValue, [name]: value });
}

/** IDs of the manufacturers after a change; their names follow with "picked" */
let chosen: number[] | null = null;

async function update(next: Record<string, FieldValue>): Promise<void> {
  const name = Object.keys(next).find((key) => next[key] !== shown.value[key]);
  if (name === undefined) {
    return;
  }
  const value = next[name] ?? null;
  if (name === MANUFACTURERS) {
    chosen = Array.isArray(value) ? value.map(Number) : [];
    return;
  }
  // The designer empties the entries together with the change of the type (entityTypeFrom)
  if (name === 'content_type' && losesEntries(props.fields, props.modelValue)
    && !await ask({ title: t('designer.form.contentType.title'), text: t('designer.form.contentType.text'), confirmLabel: t('designer.form.contentType.confirm') })) {
    return;
  }
  set(name, value);
}

function picked(name: string, items: EntityItem[]): void {
  if (name === MANUFACTURERS && chosen !== null) {
    set(name, manufacturerRows(props.modelValue[name], chosen, items));
    chosen = null;
  }
}
</script>

<template>
  <div>
    <div v-for="row in rows" :key="row[0]?.name" class="catalog-form__row">
      <ConfigForm :model-value="shown" :fields="row" :errors="errors" :reset="NOTHING" :resettable="false" hide-inherited :initial-media="initialMedia(row, modelValue, media)" :entity-names="names" @update:model-value="update" @picked="picked" />
    </div>
  </div>
</template>

<style scoped>
.catalog-form__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 130px), 1fr));
  column-gap: 16px;
}
</style>
