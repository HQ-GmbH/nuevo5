<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Takes areas of a saved document type over into others, e.g. the same logo and footer everywhere.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { DocumentElement, DocumentTypeListItem } from '../../api/types/document-settings';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { type Area, areaOf, AREAS } from './documentTypes';

const props = defineProps<{ typeId: number; elements: DocumentElement[]; area: Area }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ copied: [count: number] }>();
const { t } = useI18n();
const session = useSessionStore();
returnFocus(open);

const types = ref<DocumentTypeListItem[]>([]);
const areas = ref<Area[]>([]);
const targets = ref<number[]>([]);
const translations = ref(true);
const busy = ref(false);
const error = ref<string | null>(null);

/** Elements by area, only areas that have some */
const choices = computed(() => (Object.keys(AREAS) as Area[])
  .map((area) => ({ area, elements: props.elements.filter(({ name }) => areaOf(name) === area).map(({ name }) => name) }))
  .filter(({ elements }) => elements.length > 0));

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await action();
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(problemKey(e.problem));
  } finally {
    busy.value = false;
  }
}

watch(open, (now) => {
  if (!now) {
    return;
  }
  areas.value = choices.value.some(({ area }) => area === props.area) ? [props.area] : [];
  targets.value = [];
  translations.value = true;
  void run(async () => {
    types.value = (await session.api().get<{ data: DocumentTypeListItem[] }>('/document-types')).data.filter(({ id }) => id !== props.typeId);
  });
});

function submit(): void {
  void run(async () => {
    const { updatedIds } = await session.api().post<{ updatedIds: number[] }>(`/document-types/${props.typeId}/copy-elements`, {
      targetIds: targets.value,
      elements: choices.value.filter(({ area }) => areas.value.includes(area)).flatMap(({ elements }) => elements),
      translations: translations.value,
    });
    open.value = false;
    emit('copied', updatedIds.length);
  });
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable persistent aria-labelledby="copy-elements" @keydown.esc="busy || (open = false)">
    <v-card>
      <v-card-title id="copy-elements" tag="h2" class="text-wrap">{{ t('documentTypes.copy.title') }}</v-card-title>
      <v-card-text>
        <p>{{ t('documentTypes.copy.text') }}</p>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
        <fieldset class="mb-4">
          <legend class="font-weight-medium">{{ t('documentTypes.copy.areas') }}</legend>
          <v-checkbox v-for="choice in choices" :key="choice.area" v-model="areas" :value="choice.area" density="compact" hide-details :label="t(`documentTypes.area.${choice.area}.title`)" />
        </fieldset>
        <fieldset class="mb-4">
          <legend class="font-weight-medium">{{ t('documentTypes.copy.targets') }}</legend>
          <v-checkbox v-for="type in types" :key="type.id" v-model="targets" :value="type.id" density="compact" hide-details :label="type.label" />
        </fieldset>
        <v-switch v-model="translations" color="primary" :label="t('documentTypes.copy.translations')" :hint="t('documentTypes.copy.translationsHint')" persistent-hint />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="open = false">{{ t('documentTypes.copy.cancel') }}</v-btn>
        <v-btn color="error" variant="flat" :loading="busy" :disabled="areas.length === 0 || targets.length === 0" @click="submit">{{ t('documentTypes.copy.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
fieldset {
  border: 0;
  padding: 0;
}
</style>
