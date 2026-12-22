<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of the favourites shown below "today".
import { mdiMagnify } from '@mdi/js';
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { returnFocus } from '../../focus';
import type { NavArea } from '../../navigation';
import { MAX_FAVORITES, useShellSettings } from '../../shellSettings';
import { normalize } from '../../shellSearch';
import type { PanelLink } from './shellNavigation';

const props = defineProps<{ areas: readonly NavArea[]; views: readonly PanelLink[] }>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const settings = useShellSettings();
const id = useId();
const search = ref('');
const chosen = computed(() => settings.value.value.favorites);
const full = computed(() => chosen.value.length >= MAX_FAVORITES);

const groups = computed(() => {
  const text = normalize(search.value.trim());
  const all = [
    { key: 'views', label: t('favorites.views'), entries: props.views },
    ...props.areas.map((area) => ({ key: String(area.id), label: area.title, entries: area.sections.flatMap((section) => section.entries) })),
  ];

  return all.map((group) => ({ ...group, entries: group.entries.filter((entry) => normalize(`${group.label} ${entry.label} ${entry.aliases.join(' ')}`).includes(text)) }))
    .filter((group) => group.entries.length > 0);
});

function toggle(key: string, on: boolean): void {
  settings.update(({ favorites }) => ({ favorites: on ? [...favorites.filter((item) => item !== key), key].slice(0, MAX_FAVORITES) : favorites.filter((item) => item !== key) }));
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :aria-labelledby="`${id}-title`">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2">{{ t('favorites.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('favorites.intro') }}</p>
        <v-text-field v-model="search" type="search" :label="t('favorites.search')" :prepend-inner-icon="mdiMagnify" density="compact" hide-details clearable maxlength="100" @click:clear="search = ''" />
        <p class="my-2" role="status">{{ t('favorites.chosen', { n: chosen.length }) }}<template v-if="full"> {{ t('favorites.limit', { n: MAX_FAVORITES }) }}</template></p>
        <fieldset v-for="group in groups" :key="group.key" class="favorites__group">
          <legend>{{ group.label }}</legend>
          <v-checkbox
            v-for="entry in group.entries"
            :key="entry.key"
            :model-value="chosen.includes(entry.key)"
            :label="entry.label"
            :disabled="full && !chosen.includes(entry.key)"
            density="compact"
            color="primary"
            hide-details
            @update:model-value="toggle(entry.key, $event === true)"
          />
        </fieldset>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="open = false">{{ t('favorites.done') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.favorites__group {
  margin: 0 0 12px;
  padding: 0;
  border: 0;
}
.favorites__group legend {
  font-weight: 600;
}
</style>
