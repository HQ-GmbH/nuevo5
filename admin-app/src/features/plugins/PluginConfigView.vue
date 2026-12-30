<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Plugin configuration (C2a): form from config.xml, per shop, through the Admin API.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { ConfigurablePlugin, PluginConfig } from '../../api/types/plugins';
import ConfigForm from '../../components/ConfigForm.vue';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ name?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();

const plugins = ref<ConfigurablePlugin[]>([]);
const config = ref<PluginConfig | null>(null);
const shopId = ref<number | null>(null);
const values = ref<Record<string, FieldValue>>({});
const reset = ref(new Set<string>());
const errors = ref<Record<string, string>>({});
const loading = ref(false);
const saving = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

const pluginItems = computed(() => plugins.value.map((plugin) => ({
  title: plugin.active ? plugin.label : `${plugin.label} (${t('pluginConfig.inactive')})`,
  value: plugin.name,
})));
const shopItems = computed(() => (config.value?.shops ?? []).map((shop) => ({
  title: shop.mainId !== null ? `– ${shop.name}` : shop.name,
  value: shop.id,
})));
const pluginManagerEntry = computed(() => findMenuItemByController(session.menu, 'PluginManager'));
const changes = computed(() => (config.value ? changedValues(config.value.fields, values.value, reset.value) : {}));
const dirty = computed(() => Object.keys(changes.value).length > 0);

function problemText(error: unknown): string {
  if (error instanceof ApiError && error.problem.status === 403) {
    return t('pluginConfig.forbidden');
  }
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

function apply(data: PluginConfig): void {
  config.value = data;
  shopId.value = data.shopId;
  values.value = initialValues(data.fields);
  reset.value = new Set();
  errors.value = {};
}

async function loadPlugins(): Promise<void> {
  try {
    plugins.value = (await session.api().get<{ items: ConfigurablePlugin[] }>('/plugins/configurable')).items;
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  }
}

async function loadConfig(): Promise<void> {
  config.value = null;
  message.value = null;
  if (!props.name) {
    return;
  }
  loading.value = true;
  try {
    const query = shopId.value !== null ? `?shopId=${shopId.value}` : '';
    apply(await session.api().get<PluginConfig>(`/plugins/${encodeURIComponent(props.name)}/config${query}`));
  } catch (error) {
    message.value = { type: 'warning', text: problemText(error) };
  } finally {
    loading.value = false;
  }
}

async function save(): Promise<void> {
  if (!config.value || !dirty.value) {
    return;
  }
  saving.value = true;
  message.value = null;
  try {
    // a group that was open stays open, also without the value that opened it
    const open = new Set(config.value.groups.filter((group) => !group.collapsed).map((group) => group.name));
    const data = await session.api().put<PluginConfig>(
      `/plugins/${encodeURIComponent(config.value.plugin.name)}/config?shopId=${config.value.shopId}`,
      { values: changes.value },
    );
    apply({ ...data, groups: data.groups.map((group) => ({ ...group, collapsed: group.collapsed && !open.has(group.name) })) });
    message.value = { type: 'success', text: t('pluginConfig.saved') };
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422) {
      errors.value = errorsByField(error.problem.errors);
      message.value = { type: 'error', text: t('pluginConfig.invalid') };
    } else {
      message.value = { type: 'error', text: problemText(error) };
    }
  } finally {
    saving.value = false;
  }
}

function toggleReset(name: string): void {
  const next = new Set(reset.value);
  if (next.has(name)) {
    next.delete(name);
  } else {
    next.add(name);
  }
  reset.value = next;
}

function choosePlugin(name: string | null): void {
  shopId.value = null;
  void router.push(name ? { name: 'plugin-config', params: { name } } : { name: 'plugin-config' });
}

function chooseShop(id: number): void {
  if (dirty.value && !window.confirm(t('pluginConfig.discard'))) {
    return;
  }
  shopId.value = id;
  void loadConfig();
}

watch(() => props.name, loadConfig);
onMounted(async () => {
  await Promise.all([loadPlugins(), loadConfig()]);
});
</script>

<template>
  <h1 class="mb-2">{{ t('pluginConfig.title') }}</h1>
  <p class="mb-4">{{ t('pluginConfig.intro') }}</p>

  <div class="d-flex flex-wrap ga-4 mb-2">
    <v-select
      :model-value="props.name ?? null"
      :items="pluginItems"
      :label="t('pluginConfig.plugin')"
      :no-data-text="t('pluginConfig.none')"
      class="selector"
      @update:model-value="choosePlugin"
    />
    <v-select
      v-if="config && config.shops.length > 1"
      :model-value="shopId"
      :items="shopItems"
      :label="t('pluginConfig.shop')"
      class="selector"
      @update:model-value="chooseShop"
    />
  </div>

  <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-4" role="status">{{ message.text }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate class="mb-2" />

  <template v-if="config">
    <p v-if="config.plugin.description" class="mb-4 text-body-2 description">{{ config.plugin.description }}</p>

    <v-alert v-if="config.unsupported.length > 0" type="info" variant="tonal" class="mb-4">
      <p>{{ t('pluginConfig.unsupported') }} {{ config.unsupported.map((element) => element.label).join(', ') }}</p>
      <v-btn
        v-if="pluginManagerEntry"
        variant="tonal"
        size="small"
        class="mt-2"
        :to="{ name: 'legacy', params: { id: String(pluginManagerEntry.id) } }"
      >
        {{ t('pluginConfig.openClassic') }}
      </v-btn>
    </v-alert>

    <v-form v-if="config.fields.length > 0" @submit.prevent="save">
      <ConfigForm v-model="values" :fields="config.fields" :groups="config.groups" :errors="errors" :reset="reset" @toggle-reset="toggleReset" />
      <p class="text-body-2 mb-4">{{ t('form.requiredNote') }}</p>
      <div class="save-row">
        <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('pluginConfig.save') }}</v-btn>
      </div>
    </v-form>
  </template>
</template>

<style scoped>
.selector {
  min-width: 280px;
  max-width: 480px;
}
.description {
  white-space: pre-line;
}
</style>
