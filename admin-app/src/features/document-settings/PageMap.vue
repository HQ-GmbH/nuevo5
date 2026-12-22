<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The areas of a document, arranged as on the page: choosing one shows its settings. Buttons in reading order, so it works
// with the keyboard and with screen readers like a list.
import { mdiAlertCircle, mdiCircleMedium } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { type Area, AREAS } from './documentTypes';

const props = defineProps<{
  /** Elements of plugins exist */
  hasOther: boolean;
  /** Areas with changes that are not saved */
  changed: readonly Area[];
  /** Areas with input the server did not accept */
  invalid: readonly Area[];
  /** Id of the element with the settings */
  controls: string;
}>();
const area = defineModel<Area>({ required: true });
const { t } = useI18n();

const FRAME: readonly Area[] = ['general', 'page', 'other'];
const settings = computed(() => FRAME.filter((name) => name !== 'other' || props.hasOther));
const paper = (Object.keys(AREAS) as Area[]).filter((name) => !FRAME.includes(name));
const mark = (name: Area) => (props.invalid.includes(name) ? mdiAlertCircle : props.changed.includes(name) ? mdiCircleMedium : undefined);
/** The mark in words, for screen readers */
const note = (name: Area): string => (props.invalid.includes(name) ? t('documentTypes.map.invalid') : props.changed.includes(name) ? t('documentTypes.map.changed') : '');
</script>

<template>
  <nav :aria-label="t('documentTypes.map.label')">
    <p class="text-body-2 mb-2">{{ t('documentTypes.map.hint') }}</p>
    <div class="d-flex flex-wrap ga-2 mb-2">
      <v-btn v-for="name in settings" :key="name" size="small" :variant="area === name ? 'flat' : 'tonal'" :color="area === name ? 'primary' : undefined" :aria-pressed="area === name" :aria-controls="controls" :append-icon="mark(name)" @click="area = name">{{ t(`documentTypes.area.${name}.title`) }}<span v-if="note(name)" class="d-sr-only">, {{ note(name) }}</span></v-btn>
    </div>
    <div class="paper">
      <v-btn v-for="name in paper" :key="name" size="small" :variant="area === name ? 'flat' : 'outlined'" :color="area === name ? 'primary' : undefined" :aria-pressed="area === name" :aria-controls="controls" :append-icon="mark(name)" :class="`paper__${name}`" @click="area = name">{{ t(`documentTypes.area.${name}.title`) }}<span v-if="note(name)" class="d-sr-only">, {{ note(name) }}</span></v-btn>
    </div>
  </nav>
</template>

<style scoped>
.paper {
  display: grid;
  grid-template-columns: 3fr 2fr;
  grid-template-areas:
    'logo logo'
    'sender company'
    'recipient company'
    'title title'
    'positions positions'
    'total total'
    'info info'
    'footer footer';
  gap: 6px;
  max-width: 460px;
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), 0.38);
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
}
.paper :deep(.v-btn) {
  height: auto;
  min-height: 32px;
  padding-block: 4px;
}
.paper :deep(.v-btn__content) {
  white-space: normal;
}
.paper__logo {
  grid-area: logo;
  justify-self: start;
  min-width: 50%;
}
.paper__sender {
  grid-area: sender;
}
.paper__recipient {
  grid-area: recipient;
}
.paper__company {
  grid-area: company;
  align-self: stretch;
}
.paper__title {
  grid-area: title;
}
.paper .paper__positions {
  grid-area: positions;
  min-height: 64px;
}
.paper__total {
  grid-area: total;
  justify-self: end;
  min-width: 50%;
}
.paper__info {
  grid-area: info;
}
.paper__footer {
  grid-area: footer;
}
</style>
