<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One form of the settings, per shop. Areas without a page yet show the way in the classic backend. A module shows its form
// on its own page with "embedded": without title, way back and forwarding to that page.
import { mdiArrowLeft } from '@mdi/js';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, type FieldError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { SettingsField, SettingsForm } from '../../api/types/settings';
import ConfigForm from '../../components/ConfigForm.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { formatStored } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import FieldPreview from './components/FieldPreview.vue';
import { confirmations, entryTarget, fallbackText, groupsWithOpenField, hiddenField, needsSeoRefresh, settingsRoute } from './settings';

const DEFAULT_SHOP = 1;

const props = defineProps<{ name: string; embedded?: boolean }>();
const { t, te } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();
const { shops } = useShops();

const form = ref<SettingsForm | null>(null);
const shopId = ref<number>(DEFAULT_SHOP);
const values = ref<Record<string, FieldValue>>({});
const reset = ref(new Set<string>());
const refreshPages = ref(true);
const seoHint = ref(false);
const loading = ref(false);
const loadError = ref<string | null>(null);
let latest = 0;
/** The field of the search takes the focus once, not again after each change of the shop */
let targetShown = false;

const changes = computed(() => (form.value ? changedValues(form.value.fields, values.value, reset.value) : {}));
const dirty = computed(() => Object.keys(changes.value).length > 0);
const canSave = computed(() => session.can('config', 'update'));
const fields = computed(() => (form.value?.fields ?? []).map((field) => (canSave.value ? field : { ...field, readOnly: true, scope: field.readOnly ? field.scope : 'shop' as const })));
const { confirmLeave } = useUnsavedChanges(() => dirty.value);

const target = computed(() => (typeof route.query.field === 'string' ? route.query.field : null));
const groups = computed(() => (form.value ? groupsWithOpenField(form.value, target.value) : []));
const hiddenTarget = computed(() => (form.value ? hiddenField(form.value.fields, values.value, target.value) : null));
const path = computed(() => (form.value ? `${form.value.group.label} > ${form.value.label}` : ''));

const classicTo = computed(() => {
  const entry = findMenuItemByController(session.menu, 'Config');
  return entry ? { name: 'legacy', params: { id: String(entry.id) } } : null;
});
const canOpenRuns = computed(() => session.can('performance', 'read'));

function endpoint(): string {
  return `/settings/forms/${encodeURIComponent(props.name)}?shopId=${shopId.value}`;
}

function apply(data: SettingsForm): void {
  form.value = data;
  values.value = initialValues(data.fields);
  reset.value = new Set();
}

const { saving, conflict, errors, message, save: send, clear } = useSave<{ values: Record<string, FieldValue>; refreshPages: boolean }, SettingsForm>({
  path: endpoint,
  changed: () => form.value?.changed ?? null,
  done: apply,
});
const fieldErrors = computed(() => errorsByField(errors.value?.map((error) => ({ ...error, code: sqlErrorText(error) }))));

/** The form shows a finished text as it is; the codes of the SQL trial have their texts here */
function sqlErrorText({ code, term }: FieldError): string {
  const key = `settings.sqlError.${code.replace(/^sql_/, '')}`;

  return !code.startsWith('sql_') ? code : t(te(key) ? key : 'settings.sqlError.other', { term: term ?? '?' });
}

async function load(): Promise<void> {
  const current = ++latest;
  clear();
  seoHint.value = false;
  loadError.value = null;
  loading.value = true;
  try {
    const data = await session.api().get<SettingsForm>(endpoint());
    if (current === latest) {
      apply(data);
      await showTarget();
    }
  } catch (error) {
    noteMissing(error);
    if (current !== latest) {
      return;
    }
    form.value = null;
    const problem = error instanceof ApiError ? error.problem : null;
    if (problem?.code === 'plugin_form' && problem.plugin) {
      await router.replace(entryTarget({ name: props.name, kind: 'plugin', plugin: problem.plugin }));
      return;
    }
    loadError.value = problem?.status === 404 ? t('settings.notFound') : problem?.status === 403 ? t('settings.forbidden') : t('settings.loadFailed');
  } finally {
    if (current === latest) {
      loading.value = false;
    }
  }
}

/** Field from the search: visible and focused. */
async function showTarget(): Promise<void> {
  if (target.value === null || targetShown) {
    return;
  }
  targetShown = true;
  await nextTick();
  const field = document.getElementById(`setting-${target.value}`)?.closest('.config-field');
  field?.scrollIntoView({ block: 'center' });
  field?.querySelector<HTMLElement>('input, textarea, [contenteditable="true"]')?.focus({ preventScroll: true });
}

async function save(force = false): Promise<void> {
  if (!form.value || !dirty.value) {
    return;
  }
  const body = { values: changes.value, refreshPages: refreshPages.value };
  const questions = force ? [] : confirmations(form.value.fields, body.values);
  if (questions.length > 0 && !(await ask({ title: t('settings.confirmTitle'), text: questions.join(' '), confirmLabel: t('settings.confirm') }))) {
    return;
  }
  const seo = needsSeoRefresh(form.value.fields, body.values);
  if (await send(body, force)) {
    seoHint.value = seo;
  }
}

/** For another shop, or once the own value is going to be removed. */
function fallback(field: SettingsField): string | null {
  return field.inherited || field.readOnly || (shopId.value === DEFAULT_SHOP && !reset.value.has(field.name))
    ? null
    : fallbackText(field, { yes: t('settings.yes'), no: t('settings.no'), empty: t('settings.lockedEmpty') });
}

function toggleReset(name: string): void {
  const next = new Set(reset.value);
  if (!next.delete(name)) {
    next.add(name);
  }
  reset.value = next;
}

function open(): void {
  const own = props.embedded ? null : settingsRoute(props.name);
  if (own !== null) {
    void router.replace({ name: own });
    return;
  }
  void load();
}

watch(() => props.name, () => {
  shopId.value = DEFAULT_SHOP;
  targetShown = false;
  form.value = null;
  open();
});
watch(shopId, (_, before) => {
  // a new name resets the shop and loads by itself
  if (before !== undefined && form.value) {
    void load();
  }
});
onMounted(open);
</script>

<template>
  <router-link v-if="!embedded" :to="{ name: 'settings' }" class="back text-body-2">
    <v-icon :icon="mdiArrowLeft" size="16" aria-hidden="true" />{{ t('settings.back') }}
  </router-link>
  <PageHeader v-if="!embedded" :title="form?.label ?? t('settings.title')" :subtitle="form?.intro ?? undefined" :classic-to="classicTo" />

  <v-progress-linear v-if="loading" indeterminate class="mb-2" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
  </v-alert>

  <template v-if="form">
    <v-alert v-if="form.kind === 'area'" type="info" color="primary" variant="tonal" class="mb-4" :title="form.fields.length === 0 ? t('settings.areaTitle') : undefined">
      <p>{{ t(form.fields.length === 0 ? 'settings.areaText' : 'settings.areaMore', { path }) }}</p>
      <v-btn v-if="classicTo" :to="classicTo" variant="tonal" size="small" class="mt-2">{{ t('settings.openClassic') }}</v-btn>
      <p v-else class="mt-2">{{ t('settings.noClassic') }}</p>
    </v-alert>

    <v-alert v-if="form.unsupported.length > 0" type="info" color="primary" variant="tonal" class="mb-4">
      <p>{{ t('settings.unsupported', { fields: form.unsupported.map((field) => field.label).join(', ') }) }}</p>
      <v-btn v-if="classicTo" :to="classicTo" variant="tonal" size="small" class="mt-2">{{ t('settings.openClassic') }}</v-btn>
    </v-alert>

    <template v-if="form.fields.length > 0">
      <ShopSelect v-if="shops.length > 1" v-model="shopId" :hint="shopId !== DEFAULT_SHOP ? t('settings.shopHint') : undefined" :confirm-change="confirmLeave" class="shop mb-4" />

      <v-alert v-if="!canSave" type="info" color="primary" variant="tonal" class="mb-4">{{ t('settings.readOnly') }}</v-alert>
      <v-alert v-if="hiddenTarget" type="info" color="primary" variant="tonal" class="form mb-4" role="status">{{ t('settings.fieldHidden', { field: hiddenTarget.label, sources: hiddenTarget.sources }) }}</v-alert>
      <v-form class="form" @submit.prevent="save()">
        <ConfigForm v-model="values" :fields="fields" :groups="groups" :errors="fieldErrors" :reset="reset" :hide-inherited="shopId === DEFAULT_SHOP" @toggle-reset="toggleReset">
          <template #field-extra="{ field, value }">
            <span v-if="field.name === target" :id="`setting-${field.name}`" />
            <p v-if="fallback(field as SettingsField) !== null" class="fallback text-body-2 text-medium-emphasis mb-2">{{ t('settings.fallback', { value: fallback(field as SettingsField) }) }}</p>
            <FieldPreview :field="field as SettingsField" :value="value" />
          </template>
        </ConfigForm>
        <p class="text-body-2 mb-2">{{ t('form.requiredNote') }}</p>
        <v-checkbox v-if="canSave" v-model="refreshPages" :label="t('settings.refresh')" :hint="t('settings.refreshHint')" persistent-hint class="mb-4" />
        <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(true)" />
        <v-alert v-if="seoHint" type="info" color="primary" variant="tonal" class="mb-3" role="status" :title="t('settings.seoTitle')">
          <p>{{ t('settings.seoText') }}</p>
          <v-btn v-if="canOpenRuns" :to="{ name: 'maintenance-runs' }" variant="tonal" size="small" class="mt-2">{{ t('settings.seoOpen') }}</v-btn>
        </v-alert>
        <div v-if="canSave" class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ dirty ? t('settings.save') : t('settings.unchanged') }}</v-btn>
        </div>
      </v-form>
    </template>

    <section v-if="form.locked.length > 0" class="form mt-6" aria-labelledby="settings-locked">
      <h2 id="settings-locked" class="mb-2">{{ t('settings.lockedTitle') }}</h2>
      <dl>
        <template v-for="field in form.locked" :key="field.name">
          <dt class="font-weight-medium">{{ field.label }}</dt>
          <dd class="mb-4">
            <span class="locked">{{ field.value === null || field.value === '' ? t('settings.lockedEmpty') : formatStored(field.value) }}</span>
            <span v-if="field.help" class="d-block text-body-2 text-medium-emphasis">{{ field.help }}</span>
          </dd>
        </template>
      </dl>
    </section>
  </template>
</template>

<style scoped>
.back {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 8px;
  color: rgb(var(--v-theme-primary));
}
.shop {
  max-width: 480px;
}
.form {
  max-width: 800px;
}
.locked,
.fallback {
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}
dd {
  margin-inline-start: 0;
}
</style>
