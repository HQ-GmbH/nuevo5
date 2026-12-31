<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// What a screen reader reads for the logo, for all document types of a shop.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { DocumentLogoText } from '../../api/types/document-settings';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { problemKey, useSave } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { LIMITS } from './documentTypes';

const { t } = useI18n();
const session = useSessionStore();
const { shops } = useShops();
const shopId = ref<number | null>(null);
const data = ref<DocumentLogoText | null>(null);
const text = ref('');
const loadError = ref<string | null>(null);
const readonly = computed(() => !session.can('config', 'update'));
const dirty = computed(() => data.value !== null && text.value.trim() !== data.value.text);
const { confirmLeave } = useUnsavedChanges(() => dirty.value);

function apply(answer: DocumentLogoText): void {
  data.value = answer;
  text.value = answer.text;
}

const { saving, conflict, message, save, fieldErrors, clear } = useSave<{ text: string }, DocumentLogoText>({
  path: () => `/document-types/logo-text/${shopId.value}`,
  changed: () => data.value?.changed ?? null,
  done: apply,
});

let request = 0;
async function load(): Promise<void> {
  const current = ++request;
  clear();
  loadError.value = null;
  try {
    const answer = await session.api().get<DocumentLogoText>(`/document-types/logo-text/${shopId.value}`);
    if (current === request) {
      apply(answer);
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current === request) {
      data.value = null;
      loadError.value = t(problemKey(error.problem));
    }
  }
}

watch(shops, (list) => {
  shopId.value ??= list.find((shop) => shop.default)?.id ?? null;
}, { immediate: true });
watch(shopId, (id) => {
  if (id !== null) {
    void load();
  }
}, { immediate: true });
</script>

<template>
  <v-card tag="section" aria-labelledby="logo-text-title" class="mt-6">
    <v-card-title id="logo-text-title" tag="h2">{{ t('documentTypes.logoText.title') }}</v-card-title>
    <v-card-text>
      <p class="intro mb-4">{{ t('documentTypes.logoText.text') }}</p>
      <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save({ text: text.trim() }, true)" />
      <v-alert v-if="loadError" type="error" variant="tonal" density="compact" role="alert">{{ loadError }}</v-alert>
      <ShopSelect v-if="shops.length > 1" v-model="shopId" :label="t('documentTypes.shop.label')" :confirm-change="confirmLeave" class="field mb-3" />
      <v-form v-if="data" :readonly="readonly" @submit.prevent="save({ text: text.trim() })">
        <v-text-field v-model="text" class="field" :label="t('documentTypes.logoText.label')" :placeholder="data.shopName" persistent-placeholder :hint="t('documentTypes.logoText.hint', { shop: data.shopName })" persistent-hint :maxlength="LIMITS.name" :error-messages="fieldErrors('text')" />
        <v-btn v-if="!readonly" type="submit" color="primary" variant="flat" class="mt-4" :loading="saving" :disabled="!dirty">{{ t('documentTypes.save') }}</v-btn>
      </v-form>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.intro {
  max-width: 80ch;
}
.field {
  max-width: 480px;
}
</style>
