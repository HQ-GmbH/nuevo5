<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What saving does to the table of the entries, before anything is changed: new, changed and dropped columns in plain words,
// the numbers of the server, and if values get lost the name of the type as confirmation. The technical part is folded in.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ContentTypeImpact } from '../../api/types/content-types';
import { returnFocus } from '../../focus';
import { formatNumber } from '../../format';

const props = defineProps<{
  mode: 'create' | 'change' | 'repair';
  label: string;
  impact: ContentTypeImpact;
  kindLabel: (type: string) => string;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [] }>();
const { t, locale } = useI18n();
returnFocus(open);
const id = useId();
const typed = ref('');
watch(open, () => {
  typed.value = '';
});

const count = (value: number): string => formatNumber(value, undefined, locale.value);
const ready = computed(() => !props.impact.losesData || typed.value.trim() === props.label.trim());

const removed = computed(() => props.impact.removed.map((field) => ({
  key: field.name,
  loss: field.values > 0,
  text: field.values > 0
    ? t('contentTypes.change.removedValues', { name: field.label, count: count(field.values) }, field.values)
    : t('contentTypes.change.removedEmpty', { name: field.label }),
})));
const changed = computed(() => props.impact.changed.map((field) => {
  const texts = [field.fromType !== field.type
    ? t('contentTypes.change.changed', { name: field.label, from: props.kindLabel(field.fromType), to: props.kindLabel(field.type) })
    : t('contentTypes.change.adapted', { name: field.label })];
  if (field.lost > 0) {
    texts.push(t('contentTypes.change.lost', { count: count(field.lost), values: count(field.values) }, field.lost));
  }
  if (field.shortened > 0) {
    texts.push(t('contentTypes.change.shortened', { count: count(field.shortened) }, field.shortened));
  }
  if (field.lost + field.shortened === 0 && field.values > 0) {
    texts.push(t('contentTypes.change.kept', { count: count(field.values) }, field.values));
  }
  if (field.toFill > 0) {
    texts.push(t('contentTypes.change.toFill', { count: count(field.toFill) }, field.toFill));
  }
  return { key: field.name, loss: field.lost + field.shortened > 0, text: texts.join(' ') };
}));
const added = computed(() => props.impact.added.map((field) => ({
  key: field.name,
  loss: false,
  text: [
    t('contentTypes.change.added', { name: field.label, type: props.kindLabel(field.type) }),
    ...(field.toFill > 0 ? [t('contentTypes.change.toFill', { count: count(field.toFill) }, field.toFill)] : []),
  ].join(' '),
})));
const choices = computed(() => props.impact.choices.map((field) => ({
  key: field.name,
  loss: false,
  text: t('contentTypes.change.choices', { name: field.label, values: field.values.map((entry) => `${entry.value} (${count(entry.count)})`).join(', ') }),
})));
const sections = computed(() => [
  { name: 'removed', items: removed.value },
  { name: 'changed', items: changed.value },
  { name: 'choices', items: choices.value },
  { name: 'added', items: added.value },
].filter((section) => section.items.length > 0));

const columns = computed(() => [
  ...props.impact.added.map((field) => ({ action: 'add', name: field.name, from: '–', to: field.column })),
  ...props.impact.changed.map((field) => ({ action: 'change', name: field.name, from: field.fromColumn, to: field.column })),
  ...props.impact.removed.map((field) => ({ action: 'drop', name: field.name, from: field.column, to: '–' })),
]);

function confirm(): void {
  if (ready.value) {
    open.value = false;
    emit('confirm');
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="680" scrollable role="alertdialog" :aria-labelledby="`${id}-title`">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t(impact.losesData ? 'contentTypes.change.titleLoss' : `contentTypes.change.title_${mode}`, { name: label }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="impact.losesData" type="error" variant="tonal" class="mb-3" role="alert">
          <p>{{ t('contentTypes.change.final') }}</p>
          <p class="mt-2">{{ t('contentTypes.change.backup') }}</p>
        </v-alert>
        <p v-if="mode === 'create'">{{ t('contentTypes.change.createText') }}</p>
        <p v-else>{{ t('contentTypes.change.entries', { count: count(impact.entries) }, impact.entries) }}</p>

        <section v-for="section in sections" :key="section.name" class="mt-3">
          <h3 class="text-subtitle-1">{{ t(`contentTypes.change.section_${section.name}`) }}</h3>
          <ul class="ps-5">
            <li v-for="item in section.items" :key="item.key" :class="{ 'text-error font-weight-medium': item.loss }">{{ item.text }}</li>
          </ul>
        </section>
        <p v-if="impact.translations > 0" class="mt-3 text-error">{{ t('contentTypes.change.translations', { count: count(impact.translations) }, impact.translations) }}</p>

        <details class="mt-4">
          <summary>{{ t('contentTypes.change.technical') }}</summary>
          <v-table density="compact">
            <thead>
              <tr>
                <th scope="col">{{ t('contentTypes.change.column') }}</th><th scope="col">{{ t('contentTypes.change.action') }}</th><th scope="col">{{ t('contentTypes.change.before') }}</th><th scope="col">{{ t('contentTypes.change.after') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="column in columns" :key="`${column.action}-${column.name}`">
                <td><code>{{ column.name }}</code></td><td>{{ t(`contentTypes.change.action_${column.action}`) }}</td><td>{{ column.from }}</td><td>{{ column.to }}</td>
              </tr>
            </tbody>
          </v-table>
        </details>

        <v-text-field v-if="impact.losesData" v-model="typed" :label="t('confirm.typeText', { text: label })" autocomplete="off" hide-details class="mt-4" @keydown.enter.prevent="confirm" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn autofocus @click="open = false">{{ t('confirm.cancel') }}</v-btn>
        <v-btn :color="impact.losesData ? 'error' : 'primary'" variant="flat" :disabled="!ready" @click="confirm">{{ t(impact.losesData ? 'contentTypes.change.confirmLoss' : `contentTypes.change.confirm_${mode}`) }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
