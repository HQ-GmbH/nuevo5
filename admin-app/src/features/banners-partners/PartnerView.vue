<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One partner: master data with the link for the partner, and the turnover on a tab of its own ("?tab=statistic",
// docs/backend/banners-partners.md).
import { mdiContentCopy, mdiDeleteOutline, mdiDotsVertical, mdiOpenInNew } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Partner } from '../../api/types/banners-partners';
import type { AttributeField } from '../../api/types/common';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDate, formatNumber } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import type { RecordBody } from './bodies';
import HintField from './HintField.vue';
import { cookieChoices, isReserved, LIMITS, partnerBody, type PartnerEdit, partnerState } from './partners';
import PartnerStatistic from './PartnerStatistic.vue';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<Partner | null>(null);
const edit = ref<PartnerEdit>(partnerState(null, locale.value));
const stored = ref<PartnerEdit>(partnerState(null, locale.value));
const loading = ref(false);
const loadError = ref<string | null>(null);
const removed = ref(false);

const isNew = computed(() => props.id === undefined);
const readonly = computed(() => !session.can('partner', isNew.value ? 'create' : 'update'));
const dirty = computed(() => JSON.stringify(edit.value) !== JSON.stringify(stored.value));
const body = computed<RecordBody>(() => partnerBody(isNew.value ? null : stored.value, edit.value));
const classicModule = computed(() => findMenuItemByController(session.menu, 'Partner'));
const name = computed(() => data.value?.company || data.value?.trackingCode || String(data.value?.id ?? ''));

function apply(answer: Partner): void {
  data.value = answer;
  edit.value = partnerState(answer, locale.value);
  stored.value = partnerState(answer, locale.value);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<RecordBody, Partner>({
  get method() {
    return isNew.value ? 'post' as const : 'put' as const;
  },
  path: () => (isNew.value ? '/partners' : `/partners/${props.id}`),
  changed: () => data.value?.changed ?? null,
  done: (answer) => {
    apply(answer);
    if (isNew.value) {
      void router.replace({ name: 'partner', params: { id: String(answer.id) } });
    }
  },
  problemKey: (problem) => (problem.code === 'busy' ? 'partners.busy' : null),
});
useUnsavedChanges(() => dirty.value && !removed.value);

/** Orders are found by the code: with another one they no longer count for the partner. */
async function submit(force = false): Promise<void> {
  const orders = data.value?.orderCount ?? 0;
  if (orders > 0 && body.value.trackingCode !== undefined && !(await ask({
    title: t('partners.codeChange.title'),
    text: t('partners.codeChange.text', { n: formatNumber(orders, 0, locale.value) }, orders),
    confirmLabel: t('partners.codeChange.confirm'),
    danger: true,
    suggestCancel: true,
  }))) {
    return;
  }
  await save(body.value, force);
}

const attributeErrors = computed(() => Object.fromEntries(errors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));
const codeErrors = computed(() => (edit.value.trackingCode !== stored.value.trackingCode && isReserved(edit.value.trackingCode) ? [t('form.error.newsletter_prefix')] : fieldErrors('trackingCode')));
const cookieItems = computed(() => cookieChoices(stored.value.cookieLifeTime).map(({ value, days }) => ({
  value,
  title: days === 0 ? t('partners.cookie.session') : Number.isInteger(days) ? t('partners.cookie.days', { n: formatNumber(days, 0, locale.value) }, days) : t('partners.cookie.seconds', { n: formatNumber(value, 0, locale.value) }),
})));

/** Defaults of the free text fields for a new partner */
function fieldsLoaded(fields: AttributeField[]): void {
  if (isNew.value && data.value === null) {
    const defaults = initialValues(attributeFields(fields, {}));
    edit.value.attributes = { ...defaults, ...edit.value.attributes };
    // Not an input of the user: nothing to save and no question when leaving the page
    stored.value.attributes = defaults;
  }
}

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  clear();
  data.value = null;
  edit.value = partnerState(null, locale.value);
  stored.value = partnerState(null, locale.value);
  if (id === undefined) {
    return;
  }
  loading.value = true;
  try {
    const answer = await session.api().get<Partner>(`/partners/${id}`);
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

const hasStatistic = computed(() => !isNew.value && session.can('partner', 'statistic'));
const tab = ref(route.query.tab === 'statistic' ? 'statistic' : 'partner');
// The fields with the errors are on the first tab
watch(errors, (list) => {
  if (list.length > 0) {
    tab.value = 'partner';
  }
});
// After creating, the address changes to the new record, which is there already
watch(() => props.id, (id, before) => {
  if (before !== undefined) {
    tab.value = 'partner';
  }
  if (id === undefined || data.value?.id !== Number(id)) {
    void load();
  }
}, { immediate: true });

const copied = ref<number | null>(null);
async function copyLink(shopId: number, url: string): Promise<void> {
  await navigator.clipboard.writeText(url).then(() => { copied.value = shopId; }, () => undefined);
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'partner',
  path: (id) => `/partners/${id}`,
  text: () => t('partners.deleteText'),
  done: () => {
    removed.value = true;
    void router.push({ name: 'partners' });
  },
});
</script>

<template>
  <PageHeader
    :title="isNew ? t('partners.new') : (data ? name : t('partners.title'))"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'partners' }">{{ t('partners.backToList') }}</v-btn>
      <v-menu v-if="data && session.can('partner', 'delete')">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('partners.more') }}</v-btn>
        </template>
        <v-list>
          <v-list-item :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('partners.delete')" @click="remove(data.id, name)" />
        </v-list>
      </v-menu>
      <v-btn v-if="!readonly" color="primary" variant="flat" :loading="saving" :disabled="!dirty || loading || loadError !== null" @click="submit()">{{ t('partners.save') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('partners.title')" />

  <v-tabs v-if="data && hasStatistic" v-model="tab" color="primary" class="mb-4" :aria-label="t('partners.title')">
    <v-tab id="partner-tab-partner" value="partner" aria-controls="partner-form">{{ t('partners.tab.partner') }}</v-tab>
    <v-tab id="partner-tab-statistic" value="statistic" aria-controls="partner-statistic">{{ t('partners.tab.statistic') }}</v-tab>
  </v-tabs>

  <!-- stays in the page beside the statistic: its input is not saved yet -->
  <div v-show="!hasStatistic || tab === 'partner'" id="partner-form" :role="data && hasStatistic ? 'tabpanel' : undefined" :aria-labelledby="data && hasStatistic ? 'partner-tab-partner' : undefined">
    <v-form v-if="(isNew && !loading) || data" :readonly="readonly" @submit.prevent>
      <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-4">{{ t('partners.readOnly') }}</v-alert>

      <v-card v-if="data && data.trackingCode" tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('partners.link.title') }}</v-card-title>
        <v-card-text>
          <p>{{ t('partners.link.text') }}</p>
          <v-alert v-if="!data.active" type="warning" variant="tonal" density="compact" class="my-3">{{ t('partners.link.inactive') }}</v-alert>
          <p v-if="data.links.length === 0" class="mb-0">{{ t('partners.link.none') }}</p>
          <ul class="links">
            <li v-for="link in data.links" :key="link.shopId" class="mt-3">
              <span class="d-block text-body-2 text-medium-emphasis">{{ link.shop }}</span>
              <code class="url">{{ link.url }}</code>
              <v-btn size="small" variant="text" :prepend-icon="mdiContentCopy" :aria-label="t('partners.link.copyFor', { shop: link.shop })" @click="copyLink(link.shopId, link.url)">{{ t(copied === link.shopId ? 'partners.link.copied' : 'partners.link.copy') }}</v-btn>
              <v-btn size="small" variant="text" :prepend-icon="mdiOpenInNew" :href="link.url" target="_blank" rel="noopener noreferrer" :aria-label="t('partners.link.openFor', { shop: link.shop })">{{ t('partners.link.open') }}</v-btn>
            </li>
          </ul>
          <p class="d-sr-only" role="status">{{ copied !== null ? t('partners.link.copied') : '' }}</p>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('partners.group.base') }}</v-card-title>
        <v-card-text>
          <p v-if="data?.date">{{ t('partners.since', { date: formatDate(data.date, locale) }) }}</p>
          <v-text-field v-model="edit.company" required aria-required="true" :maxlength="LIMITS.company" :label="`${t('partners.field.company')} *`" :error-messages="fieldErrors('company')" />
          <HintField v-slot="{ describedBy }" :label="t('partners.field.trackingCode')" :text="t('partners.field.trackingCodeHint')">
            <v-text-field v-model="edit.trackingCode" required aria-required="true" autocomplete="off" spellcheck="false" :aria-describedby="describedBy" :maxlength="LIMITS.trackingCode" :label="`${t('partners.field.trackingCode')} *`" :error-messages="codeErrors" />
          </HintField>
          <v-alert v-if="data && data.orderCount > 0 && edit.trackingCode !== stored.trackingCode" type="warning" variant="tonal" density="compact" class="mb-4" role="status">{{ t('partners.codeChange.text', { n: formatNumber(data.orderCount, 0, locale) }, data.orderCount) }}</v-alert>
          <HintField v-slot="{ describedBy }" :label="t('partners.active')" :text="t('partners.field.activeHint')">
            <v-switch v-model="edit.active" color="primary" :aria-describedby="describedBy" :label="t('partners.active')" :error-messages="fieldErrors('active')" />
          </HintField>
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('partners.group.commission') }}</v-card-title>
        <v-card-text>
          <HintField v-slot="{ describedBy }" class="short" :label="t('partners.field.percent')" :text="t('partners.field.percentHint')">
            <v-text-field v-model="edit.percent" inputmode="decimal" maxlength="6" suffix="%" :aria-describedby="describedBy" :label="t('partners.field.percent')" :error-messages="fieldErrors('percent')" />
          </HintField>
          <v-alert v-if="data && data.orderCount > 0 && edit.percent !== stored.percent" type="info" variant="tonal" density="compact" class="mb-4" role="status">{{ t('partners.statistic.rate') }}</v-alert>
          <HintField v-slot="{ describedBy }" class="short" :label="t('partners.field.cookieLifeTime')" :text="t('partners.field.cookieLifeTimeHint')">
            <v-select v-model="edit.cookieLifeTime" :items="cookieItems" :aria-describedby="describedBy" :label="t('partners.field.cookieLifeTime')" :error-messages="fieldErrors('cookieLifeTime')" />
          </HintField>
          <EntityField v-model="edit.customerId" type="customer" :label="t('partners.field.customer')" :hint="t('partners.field.customerHint')" :readonly="readonly" :error-messages="fieldErrors('customerId')" />
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('partners.group.contact') }}</v-card-title>
        <v-card-text>
          <p>{{ t('partners.field.contactIntro') }}</p>
          <v-row>
            <v-col v-for="field in (['contact', 'street', 'zipCode', 'city', 'country', 'phone', 'fax', 'email', 'web'] as const)" :key="field" cols="12" md="6">
              <v-text-field v-model="edit[field]" :type="field === 'email' ? 'email' : 'text'" autocomplete="off" :maxlength="LIMITS[field]" :label="t(`partners.field.${field}`)" :error-messages="fieldErrors(field)" />
            </v-col>
          </v-row>
          <v-textarea v-model="edit.profile" rows="3" auto-grow :maxlength="LIMITS.profile" :label="t('partners.field.profile')" :hint="t('partners.field.profileHint')" persistent-hint :error-messages="fieldErrors('profile')" />
        </v-card-text>
      </v-card>

      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('partners.group.attributes') }}</v-card-title>
        <v-card-text>
          <AttributeForm v-model="edit.attributes" table="s_emarketing_partner_attributes" :errors="attributeErrors" :readonly="readonly" @loaded="fieldsLoaded" />
        </v-card-text>
      </v-card>
    </v-form>
  </div>
  <div v-if="data && hasStatistic" v-show="tab === 'statistic'" id="partner-statistic" role="tabpanel" aria-labelledby="partner-tab-statistic">
    <!-- code and rate change the numbers: ask for them again after saving -->
    <PartnerStatistic v-if="tab === 'statistic'" :key="`${data.trackingCode}|${data.percent}`" :partner-id="data.id" />
  </div>
</template>

<style scoped>
.short {
  max-width: 400px;
}
.links {
  list-style: none;
  padding: 0;
  margin: 0;
}
.url {
  overflow-wrap: anywhere;
}
</style>
