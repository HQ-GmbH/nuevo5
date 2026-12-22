<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Ready-made sets of settings, e.g. colour schemes. Taking one over only fills the form, saving is up to the user.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ThemeConfigSet, ThemeField } from '../../api/types/shop-themes';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { setChanges } from './themes';

const props = defineProps<{ themeId: number; fields: ThemeField[]; values: Record<string, unknown> }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ chosen: [set: ThemeConfigSet, count: number] }>();
const { t } = useI18n();
const session = useSessionStore();
returnFocus(open);

const sets = ref<ThemeConfigSet[] | null>(null);
const message = ref<string | null>(null);

watch(open, async (value) => {
  if (!value) {
    return;
  }
  sets.value = null;
  message.value = null;
  try {
    sets.value = (await session.api().get<{ data: ThemeConfigSet[] }>(`/shop-themes/${props.themeId}/config-sets`)).data;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = t(problemKey(error.problem));
  }
});

function count(set: ThemeConfigSet): number {
  return setChanges(set, props.fields, props.values).length;
}

function choose(set: ThemeConfigSet): void {
  const changes = count(set);
  open.value = false;
  emit('chosen', set, changes);
}
</script>

<template>
  <v-dialog v-model="open" max-width="760" scrollable aria-labelledby="theme-sets-title">
    <v-card>
      <v-card-title id="theme-sets-title" tag="h2" class="text-wrap">{{ t('themes.sets.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('themes.sets.intro') }}</p>
        <v-alert v-if="message" type="warning" variant="tonal" density="compact" role="alert">{{ message }}</v-alert>
        <v-progress-linear v-else-if="sets === null" indeterminate :aria-label="t('themes.sets.title')" />
        <p v-else-if="sets.length === 0">{{ t('themes.sets.empty') }}</p>
        <v-card v-for="set in sets ?? []" :key="`${set.theme}/${set.name}`" variant="outlined" class="mb-3">
          <v-card-title tag="h3" class="text-wrap">{{ set.name }}</v-card-title>
          <v-card-text>
            <p v-if="set.description" class="mb-2">{{ set.description }}</p>
            <div v-if="set.colors.length > 0" class="swatches mb-3" role="img" :aria-label="t('themes.sets.colors', { colors: set.colors.join(', ') })">
              <span v-for="color in set.colors" :key="color" class="swatch" :style="{ backgroundColor: color }" :title="color" />
            </div>
            <div class="d-flex flex-wrap align-center ga-3">
              <v-btn size="small" variant="tonal" :disabled="count(set) === 0" :aria-label="t('themes.sets.applyFor', { name: set.name })" @click="choose(set)">{{ t('themes.sets.apply') }}</v-btn>
              <span class="text-body-2">{{ t('themes.sets.count', count(set)) }}</span>
            </div>
          </v-card-text>
        </v-card>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('themes.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.swatches {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
.swatch {
  width: 32px;
  height: 32px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.4);
  border-radius: 4px;
}
</style>
