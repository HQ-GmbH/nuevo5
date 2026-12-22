<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of the performance per shop (GET/PUT /v1/performance/settings): the groups of one page and, for the page
// "performance", the rules of the HTTP cache. The page has to warn about unsaved input (v-model:dirty).
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CacheRules, PerformanceSettings } from '../../api/types/caches';
import type { FieldValue } from '../../api/types/common';
import type { SettingsField } from '../../api/types/settings';
import ConfigForm from '../../components/ConfigForm.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { leaveGuard } from '../../composables/useUnsavedChanges';
import { changedValues, errorsByField, initialValues } from '../../forms';
import { useSessionStore } from '../../stores/session';
import { confirmations, fallbackText } from '../settings/settings';
import CacheRulesEditor from './CacheRulesEditor.vue';
import { changedRules, type ExceptionInput, exceptionInput, type Keyed, keyed, liveFields, pageFields, pageGroups, rowErrors, type TimeInput, timeInput } from './caches';

const DEFAULT_SHOP = 1;

const props = defineProps<{ area: 'performance' | 'sitemap' }>();
const dirty = defineModel<boolean>('dirty', { required: true });
const emit = defineEmits<{ loaded: [data: PerformanceSettings] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const { shops } = useShops();

const data = ref<PerformanceSettings | null>(null);
const shopId = ref<number>(DEFAULT_SHOP);
const values = ref<Record<string, FieldValue>>({});
const reset = ref(new Set<string>());
const times = ref<Array<Keyed<TimeInput>>>([]);
const exceptions = ref<Array<Keyed<ExceptionInput>>>([]);
const refreshPages = ref(true);
const loading = ref(false);
const loadError = ref<string | null>(null);
let latest = 0;

const canSave = computed(() => session.can('performance', 'update'));
const ownFields = computed(() => pageFields(data.value?.fields ?? [], props.area));
const groups = computed(() => pageGroups(data.value?.groups ?? [], props.area));
const fields = computed(() => ownFields.value.map((field) => (canSave.value ? field : { ...field, readOnly: true, scope: field.readOnly ? field.scope : 'shop' as const })));
const changes = computed(() => changedValues(ownFields.value, values.value, reset.value));
const rulesReadOnly = computed(() => !canSave.value || (data.value?.httpCache?.readOnly ?? true));
const rules = computed<Partial<CacheRules>>(() => (props.area === 'performance' && data.value?.httpCache && !rulesReadOnly.value ? changedRules(data.value.httpCache, times.value, exceptions.value) : {}));
watch(() => Object.keys(changes.value).length + Object.keys(rules.value).length > 0, (value) => {
  dirty.value = value;
}, { immediate: true });
const slow = computed(() => liveFields(ownFields.value, values.value));
const confirmShop = leaveGuard(() => dirty.value, () => ask({ title: t('unsaved.title'), text: t('unsaved.text'), confirmLabel: t('unsaved.discard') }));

function apply(answer: PerformanceSettings): void {
  data.value = answer;
  values.value = initialValues(pageFields(answer.fields, props.area));
  reset.value = new Set();
  showRules(answer.httpCache);
  emit('loaded', answer);
}

function showRules(next: CacheRules | null): void {
  times.value = (next?.cacheTimes ?? []).map((rule) => keyed(timeInput(rule)));
  exceptions.value = (next?.cacheExceptions ?? []).map((rule) => keyed(exceptionInput(rule)));
}

function endpoint(): string {
  return `/performance/settings?shopId=${shopId.value}`;
}

const { saving, conflict, errors, message, save: send, clear } = useSave<Partial<CacheRules> & { values: Record<string, FieldValue>; refreshPages: boolean }, PerformanceSettings>({
  path: endpoint,
  changed: () => data.value?.changed ?? null,
  done: apply,
});
const fieldErrors = computed(() => errorsByField(errors.value));

async function load(): Promise<void> {
  const current = ++latest;
  clear();
  loadError.value = null;
  loading.value = true;
  try {
    const answer = await session.api().get<PerformanceSettings>(endpoint());
    if (current === latest) {
      apply(answer);
    }
  } catch (error) {
    if (current === latest) {
      data.value = null;
      loadError.value = t(error instanceof ApiError && error.status === 403 ? 'caches.forbidden' : 'settings.loadFailed');
    }
  } finally {
    if (current === latest) {
      loading.value = false;
    }
  }
}

async function save(force = false): Promise<void> {
  if (!dirty.value) {
    return;
  }
  const questions = force ? [] : confirmations(ownFields.value, changes.value);
  if (questions.length > 0 && !(await ask({ title: t('settings.confirmTitle'), text: questions.join(' '), confirmLabel: t('settings.confirm') }))) {
    return;
  }
  await send({ values: changes.value, ...rules.value, refreshPages: props.area === 'performance' && refreshPages.value }, force);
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

watch(shopId, () => void load());
onMounted(load);
</script>

<template>
  <v-progress-linear v-if="loading" indeterminate class="mb-2" :aria-label="t('caches.loading')" />
  <v-alert v-if="loadError" type="warning" variant="tonal" role="alert" class="mb-4">
    {{ loadError }}
    <v-btn size="small" variant="text" @click="load">{{ t('settings.retry') }}</v-btn>
  </v-alert>
  <template v-if="data">
    <ShopSelect v-if="shops.length > 1" v-model="shopId" :hint="shopId !== DEFAULT_SHOP ? t('settings.shopHint') : undefined" :confirm-change="confirmShop" class="shop mb-4" />
    <v-alert v-if="!canSave" type="info" color="primary" variant="tonal" class="form mb-4">{{ t('settings.readOnly') }}</v-alert>
    <v-form class="form" @submit.prevent="save()">
      <ConfigForm v-model="values" :fields="fields" :groups="groups" :errors="fieldErrors" :reset="reset" :hide-inherited="shopId === DEFAULT_SHOP" @toggle-reset="toggleReset">
        <template #field-extra="{ field }">
          <p v-if="fallback(field as SettingsField) !== null" class="fallback text-body-2 text-medium-emphasis mb-2">{{ t('settings.fallback', { value: fallback(field as SettingsField) }) }}</p>
        </template>
      </ConfigForm>
      <div role="status">
        <v-alert v-if="slow.length > 0" type="warning" variant="tonal" class="mb-4" :title="t('caches.slowTitle')">{{ t('caches.slowText', { fields: slow.join(', ') }) }}</v-alert>
      </div>
      <template v-if="area === 'performance'">
        <CacheRulesEditor
          v-if="data.httpCache"
          v-model:times="times"
          v-model:exceptions="exceptions"
          :readonly="rulesReadOnly"
          :main-shop-only="data.httpCache.readOnly && shopId !== DEFAULT_SHOP"
          :time-errors="rowErrors(errors, 'cacheTimes')"
          :exception-errors="rowErrors(errors, 'cacheExceptions')"
          @defaults="showRules(data.httpCache.defaults)"
        />
        <v-alert v-else type="info" color="primary" variant="tonal" class="mb-4">{{ t('caches.noHttpCache') }}</v-alert>
      </template>
      <v-checkbox v-if="canSave && area === 'performance'" v-model="refreshPages" :label="t('settings.refresh')" :hint="t('settings.refreshHint')" persistent-hint class="mb-4" />
      <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(true)" />
      <div v-if="canSave" class="save-row">
        <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ dirty ? t('settings.save') : t('settings.unchanged') }}</v-btn>
      </div>
    </v-form>
  </template>
</template>

<style scoped>
.shop {
  max-width: 480px;
}
.form {
  max-width: 800px;
}
.fallback {
  overflow-wrap: anywhere;
}
</style>
