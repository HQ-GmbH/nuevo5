<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of the search per shop, in the generic form (C2a). Labels come from the texts of the new backend; the
// server sends the field names. Only changed fields are sent.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import ConfigForm from '../../components/ConfigForm.vue';
import { fieldsByGroup, problemKey, SEARCH_API, type SearchOptions, type SearchSettings, type SettingsField } from './enterpriseSearch';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ options: SearchOptions }>();
const { t, te } = useI18n();
const session = useSessionStore();

const shopId = ref<number | null>(props.options.shops[0]?.id ?? null);
const settings = ref<SearchSettings | null>(null);
const values = ref<Record<string, FieldValue>>({});
const errors = ref<Record<string, string>>({});
const noReset = new Set<string>();
const loading = ref(false);
const saving = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

const canSave = computed(() => props.options.privileges.update);
const shopItems = computed(() => props.options.shops.map((shop) => ({ title: shop.name, value: shop.id })));

/** Field descriptions with translated labels, help texts and options; read-only without the privilege. */
const fields = computed<SettingsField[]>(() => (settings.value?.fields ?? []).map((field) => ({
  ...field,
  label: te(`hqSearch.settings.field.${field.name}`) ? t(`hqSearch.settings.field.${field.name}`) : field.label,
  help: te(`hqSearch.settings.help.${field.name}`) ? t(`hqSearch.settings.help.${field.name}`) : field.help,
  readOnly: field.readOnly || !canSave.value,
  options: field.options?.map((option) => ({
    ...option,
    label: te(`hqSearch.settings.option.${String(option.value)}`) ? t(`hqSearch.settings.option.${String(option.value)}`) : option.label,
  })),
})));
const groups = computed(() => fieldsByGroup(fields.value));
const changes = computed(() => (settings.value ? changedValues(settings.value.fields, values.value) : {}));
const dirty = computed(() => Object.keys(changes.value).length > 0);

function apply(data: SearchSettings): void {
  settings.value = data;
  values.value = initialValues(data.fields);
  errors.value = {};
}

async function load(): Promise<void> {
  if (shopId.value === null) {
    return;
  }
  loading.value = true;
  message.value = null;
  try {
    apply(await session.api().get<SearchSettings>(`${SEARCH_API}/settings?shopId=${shopId.value}`));
  } catch (e) {
    message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  if (!settings.value || !dirty.value) {
    message.value = { type: 'warning', text: t('hqSearch.settings.noChanges') };
    return;
  }
  saving.value = true;
  message.value = null;
  try {
    apply(await session.api().put<SearchSettings>(`${SEARCH_API}/settings?shopId=${settings.value.shopId}`, { values: changes.value }));
    message.value = { type: 'success', text: t('hqSearch.saved') };
  } catch (e) {
    if (e instanceof ApiError && e.problem.status === 422) {
      errors.value = errorsByField(e.problem.errors);
      message.value = { type: 'error', text: t('hqSearch.error.invalid') };
    } else {
      message.value = { type: 'error', text: t(`hqSearch.error.${problemKey(e)}`) };
    }
  } finally {
    saving.value = false;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <div class="d-flex flex-wrap align-center ga-4 mb-2">
      <v-select v-model="shopId" :items="shopItems" :label="t('hqSearch.shop')" hide-details class="shop" @update:model-value="load" />
      <v-spacer />
      <v-btn v-if="canSave" color="primary" :loading="saving" :disabled="!dirty || loading" @click="save">{{ t('hqSearch.save') }}</v-btn>
    </div>
    <p class="text-body-2 mb-1">{{ t('hqSearch.settings.intro') }} {{ t('hqSearch.settings.runtimeNote') }}</p>
    <v-alert v-if="settings && !settings.stored" type="info" variant="tonal" density="compact" class="mb-2">{{ t('hqSearch.settings.notStored') }}</v-alert>
    <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" role="status" closable @click:close="message = null">{{ message.text }}</v-alert>
    <v-progress-linear v-if="loading" indeterminate class="mb-2" />
    <v-card v-for="group in groups" :key="group.group" class="mb-4">
      <v-card-title tag="h2">{{ t(`hqSearch.settings.groups.${group.group}`) }}</v-card-title>
      <v-card-text>
        <ConfigForm v-model="values" :fields="group.fields" :errors="errors" :reset="noReset" :resettable="false" />
      </v-card-text>
    </v-card>
  </div>
</template>

<style scoped>
.shop {
  min-width: 220px;
  max-width: 360px;
}
</style>
