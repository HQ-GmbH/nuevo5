<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Which views a change applies to, besides the shown one. Connecting a view that looks different asks first.
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';
import { type Alias, VIEWS } from './types';
import type { Designer } from './useDesigner';

const props = defineProps<{ designer: Designer }>();
const { t } = useI18n();
const { view, views, canArrange } = props.designer;
const id = useId();
const others = computed(() => [...VIEWS].reverse().filter((entry) => entry !== view.value));
const help = ref(false);
returnFocus(help);
/** Drawn anew after a refused question: the box would stay checked */
const round = ref(0);
const group = ref<HTMLElement | null>(null);

async function toggle(entry: Alias, on: boolean): Promise<void> {
  await props.designer.connect(entry, on);
  round.value += 1;
  await nextTick();
  group.value?.querySelector<HTMLElement>(`[data-view="${entry}"] input`)?.focus();
}
</script>

<template>
  <div ref="group" role="group" :aria-labelledby="`${id}-label`" class="connections">
    <strong :id="`${id}-label`" class="text-body-2 font-weight-medium">{{ t('designer.connect.label') }}</strong>
    <v-checkbox
      v-for="entry in others"
      :key="`${entry}:${views.includes(entry)}:${view}:${views.includes(entry) ? 0 : round}`"
      :model-value="views.includes(entry)"
      :data-view="entry"
      :label="t(`designer.view.${entry}`)"
      :disabled="!canArrange"
      density="comfortable"
      hide-details
      @update:model-value="(value: unknown) => toggle(entry, value === true)"
    />
    <v-btn variant="text" size="small" @click="help = true">{{ t('designer.connect.help') }}</v-btn>
    <v-btn v-if="views.length > 1 && canArrange" variant="text" size="small" @click="designer.separateAll()">{{ t('designer.separate.title') }}</v-btn>
    <v-dialog content-class="designer-dialog" v-model="help" max-width="560" :aria-labelledby="`${id}-help`">
      <v-card>
        <v-card-title :id="`${id}-help`" tag="h2" class="text-wrap">{{ t('designer.connect.help') }}</v-card-title>
        <v-card-text>
          <p>{{ t('designer.connect.help1') }}</p>
          <p class="mt-3">{{ t('designer.connect.help2') }}</p>
          <p class="mt-3">{{ t('designer.connect.help3') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn autofocus @click="help = false">{{ t('confirm.close') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<style scoped>
.connections {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 16px;
  min-height: 44px;
}
.connections :deep(.v-checkbox) {
  flex: none;
}
</style>
