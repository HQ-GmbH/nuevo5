<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Which row to insert before or to remove. Removing a row with elements asks once more and names them.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';
import type { Designer } from './useDesigner';

const props = defineProps<{ designer: Designer; action: 'insert' | 'remove'; /** Row of the chosen element */ start: number }>();
const open = defineModel<boolean>('open', { required: true });
const { t } = useI18n();
const { layout, views } = props.designer;
returnFocus(open);
const id = useId();

const row = ref<string | number>(1);
const tried = ref(false);
const valid = computed(() => Number.isInteger(Number(row.value)) && Number(row.value) >= 1 && Number(row.value) <= layout.value.rows);
watch(open, (value) => {
  if (value) {
    row.value = props.start;
    tried.value = false;
  }
}, { immediate: true });

const focusFirst = (): void => document.getElementById(`${id}-row`)?.focus();

async function submit(): Promise<void> {
  tried.value = true;
  if (!valid.value) {
    return;
  }
  open.value = false;
  if (props.action === 'insert') {
    props.designer.addRow(Number(row.value));
  } else {
    await props.designer.removeRowAt(Number(row.value));
  }
}
</script>

<template>
  <v-dialog content-class="designer-dialog" v-model="open" max-width="440" :aria-labelledby="`${id}-title`" @after-enter="focusFirst">
    <v-card tag="form" novalidate @submit.prevent="submit">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t(`designer.row.${action}`) }}</v-card-title>
      <v-card-text>
        <v-text-field
          v-model="row"
          type="number"
          min="1"
          :max="layout.rows"
          step="1"
          :id="`${id}-row`"
          :label="t(`designer.row.${action}Label`)"
          :hint="t('designer.row.hint', { max: layout.rows })"
          persistent-hint
          :error-messages="tried && !valid ? [t('designer.row.invalid', { max: layout.rows })] : []"
        />
        <p class="mt-4">{{ t('designer.row.views', { views: designer.viewNames(views) }) }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat">{{ t(`designer.row.${action}`) }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
