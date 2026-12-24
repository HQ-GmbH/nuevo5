<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One premium article: article, number in the order, shop and minimum order value, with a sentence that says what the
// customer gets (docs/backend/manufacturers.md).
import { mdiDeleteOutline } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { EntityItem } from '../../api/types/common';
import type { Premium, PremiumFormOptions } from '../../api/types/manufacturers';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatMoney } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { parsePrice, premiumBody, type PremiumBody, type PremiumEdit, premiumState } from './manufacturers';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();

const data = ref<Premium | null>(null);
const edit = ref<PremiumEdit>(premiumState(null, locale.value));
const stored = ref<PremiumEdit>(premiumState(null, locale.value));
const article = ref<EntityItem | null>(null);
const shops = ref<PremiumFormOptions['shops']>([]);
const loading = ref(false);
const loadError = ref<string | null>(null);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('premium', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<PremiumBody>(() => premiumBody(isNew.value ? null : stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Premium'));

const known = computed<EntityItem[]>(() => (data.value && data.value.articleId !== null && data.value.name !== null
  ? [{ id: data.value.articleId, value: data.value.number, label: data.value.name, description: data.value.number, active: data.value.active, image: null }]
  : []));
/** The chosen article, null if it is missing */
const current = computed(() => (edit.value.number === null ? null : [...(article.value ? [article.value] : []), ...known.value].find((item) => item.value === edit.value.number) ?? null));
const orphaned = computed(() => data.value?.orphaned === true && edit.value.number === data.value.number);

const shopItems = computed(() => {
  const items = shops.value.map((shop) => ({ value: shop.id, title: shop.name ?? t('premiums.all') }));
  // the shop of the entry may be gone
  return edit.value.shopId === 0 || items.some((item) => item.value === edit.value.shopId) ? items : [...items, { value: edit.value.shopId, title: t('premiums.unknownShop') }];
});
const currency = computed(() => shops.value.find((shop) => shop.id === edit.value.shopId)?.currency ?? data.value?.currency ?? null);
const summary = computed(() => {
  const price = parsePrice(edit.value.startPrice);
  if (current.value === null || price === null) {
    return t('premiums.summaryIncomplete');
  }
  const shop = shopItems.value.find((item) => item.value === edit.value.shopId)?.title ?? '';
  return price === 0
    ? t('premiums.summaryAlways', { article: current.value.label, shop })
    : t('premiums.summary', { article: current.value.label, shop, price: formatMoney(price, currency.value, locale.value) });
});

function apply(answer: Premium): void {
  data.value = answer;
  edit.value = premiumState(answer, locale.value);
  stored.value = premiumState(answer, locale.value);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<PremiumBody, Premium>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/premiums' : `/premiums/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'premium', params: { id: String(answer.id) } });
    }
  },
});
const removed = ref(false);
useUnsavedChanges(() => dirty.value && !removed.value);

function has(field: string, code: string): boolean {
  return errors.value.some((error) => error.field === field && error.code === code);
}
const numberErrors = computed(() => (has('number', 'taken') ? [t('premiums.field.taken')] : fieldErrors('number')));
const priceErrors = computed(() => (has('startPrice', 'type') ? [t('premiums.field.priceInvalid')] : fieldErrors('startPrice')));

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  article.value = null;
  edit.value = premiumState(null, locale.value);
  stored.value = premiumState(null, locale.value);
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<Premium>(`/premiums/${id}`);
    if (id === props.id) {
      apply(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
// After creating, the address changes to the new record, which is there already
watch(() => props.id, (id) => {
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });
onMounted(async () => {
  try {
    shops.value = (await session.api().get<PremiumFormOptions>('/premiums/form-options')).shops;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
});

const { remove, busy, error: deleteError } = useDelete({
  type: 'premium',
  path: (id) => `/premiums/${id}`,
  done: () => {
    removed.value = true;
    void router.push({ name: 'premiums' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('premiums.new') : (data?.name ?? data?.number ?? t('premiums.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'premiums' }">{{ t('premiums.backToList') }}</v-btn>
      <v-btn v-if="data && session.can('premium', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy" @click="remove(data.id, data.name ?? data.number)">{{ t('premiums.delete') }}</v-btn>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="save(body)">{{ t('premiums.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('premiums.title')" />

  <v-form v-if="isNew || data" :readonly="readonly" @submit.prevent>
    <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('premiums.readOnly') }}</v-alert>
    <v-alert v-if="orphaned" type="warning" variant="tonal" density="compact" class="mb-4">{{ t('premiums.orphanedInfo', { number: data?.number }) }}</v-alert>
    <v-alert v-if="data?.duplicate" type="warning" variant="tonal" density="compact" class="mb-4">{{ t('premiums.duplicateInfo') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('premiums.group.article') }}</v-card-title>
      <v-card-text>
        <EntityField
          v-model="edit.number"
          type="article"
          value-key="number"
          :initial="known"
          :label="t('premiums.field.article')"
          :hint="t('premiums.field.articleHint')"
          :readonly="readonly"
          :error-messages="numberErrors"
          class="mb-3"
          @picked="(items) => (article = items[0] ?? null)"
        />
        <p v-if="current && current.active !== null" class="text-body-2 mb-4">
          {{ current.active ? t('premiums.activeInfo') : t('premiums.inactiveInfo') }}
          <router-link v-if="session.can('article', 'read')" :to="{ name: 'article', params: { id: String(current.id) } }">{{ t('premiums.openArticle') }}</router-link>
        </p>
        <v-text-field v-model="edit.exportNumber" :label="t('premiums.field.exportNumber')" :hint="t('premiums.field.exportNumberHint')" persistent-hint maxlength="255" :error-messages="fieldErrors('exportNumber')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2" class="text-wrap">{{ t('premiums.group.condition') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="edit.startPrice" inputmode="decimal" required aria-required="true" :label="t('premiums.field.startPrice')" :suffix="currency ?? undefined" :hint="t('premiums.field.startPriceHint')" persistent-hint maxlength="15" class="price mb-3" :error-messages="priceErrors" />
        <v-select v-model="edit.shopId" :items="shopItems" :label="t('premiums.field.shop')" :hint="t('premiums.field.shopHint')" persistent-hint :error-messages="fieldErrors('shopId')" />
      </v-card-text>
    </v-card>

    <v-card tag="section" variant="tonal" class="mb-4">
      <v-card-title tag="h2">{{ t('premiums.summaryTitle') }}</v-card-title>
      <v-card-text aria-live="polite">
        <p>{{ summary }}</p>
        <p class="text-body-2 mt-2">{{ t('premiums.currencyInfo') }}</p>
      </v-card-text>
    </v-card>
  </v-form>
</template>

<style scoped>
.price {
  max-width: 320px;
}
</style>
