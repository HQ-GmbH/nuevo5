<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A tax: name and rate, its rules for customer groups and places, and the check which rate applies. The rules are saved
// one by one, so they keep their IDs (the suggestions for OSS refer to them).
import { mdiDelete, mdiPencil } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Tax, TaxRule } from '../../api/types/taxes-customer-groups';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatNumber, formatPercent } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { ruleScope, sortRules, toNumber, useFieldErrors } from './groups';
import TaxResolveCard from './TaxResolveCard.vue';
import TaxRuleDialog from './TaxRuleDialog.vue';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const tax = ref<Tax | null>(null);
const name = ref('');
const rate = ref<number | string | null>(null);
const loadError = ref<string | null>(null);
const canUpdate = computed(() => session.can('config', props.id ? 'update' : 'create'));

const dirty = computed(() => (tax.value ? name.value !== tax.value.name || toNumber(rate.value) !== tax.value.rate : name.value !== '' || toNumber(rate.value) !== null));
let leaving = false;
useUnsavedChanges(() => dirty.value && !leaving);

function show(next: Tax): void {
  tax.value = next;
  name.value = next.name;
  rate.value = next.rate;
}

async function load(): Promise<void> {
  leaving = false;
  loadError.value = null;
  tax.value = null;
  name.value = '';
  rate.value = null;
  if (!props.id) {
    return;
  }
  try {
    show(await session.api().get<Tax>(`/taxes/${props.id}`));
  } catch (error) {
    noteMissing(error);
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'taxes.notFound' : 'groupForm.loadFailed');
  }
}
watch(() => props.id, () => void load(), { immediate: true });

/** Only the rules, unsaved input of the tax stays. */
async function reloadRules(): Promise<void> {
  if (tax.value) {
    const next = await session.api().get<Tax>(`/taxes/${tax.value.id}`);
    tax.value = { ...tax.value, rules: next.rules };
  }
  version.value++;
}

const saver = useSave<{ name: string; rate: number | null }, Tax>({
  // read with every saving: after creating, the same component goes on as the page of the new record
  get method() { return props.id ? 'put' : 'post'; },
  path: () => (props.id ? `/taxes/${props.id}` : '/taxes'),
  changed: () => tax.value?.changed ?? null,
  done: (answer) => {
    show(answer);
    version.value++;
    if (!props.id) {
      leaving = true;
      void router.replace({ name: 'tax', params: { id: answer.id } });
    }
  },
});
const errors = useFieldErrors(saver.errors);

async function save(force = false): Promise<void> {
  const next = toNumber(rate.value);
  if (tax.value && next !== null && next !== tax.value.rate && tax.value.articleCount > 0 && !(await ask({
    title: t('taxes.rateChangeTitle'),
    text: t('taxes.rateChangeText', { from: formatPercent(tax.value.rate), to: formatPercent(next), count: formatNumber(tax.value.articleCount, 0) }),
    confirmLabel: t('taxes.rateChangeConfirm'),
  }))) {
    return;
  }
  await saver.save({ name: name.value, rate: next }, force);
}

const remover = useDelete({
  type: 'tax',
  path: (id) => `/taxes/${id}`,
  done: () => {
    leaving = true;
    void router.push({ name: 'taxes' });
  },
});

// Rules

/** Counts up after every change, so the check below asks again */
const version = ref(0);
const customerGroupId = ref<number | null>(null);
const onlyActive = ref(false);
const dialog = ref(false);
const edited = ref<TaxRule | null>(null);
const ruleMessage = ref('');

const rules = computed(() => sortRules(tax.value?.rules ?? []));
const customerGroups = computed(() => [...new Map(rules.value.map((rule) => [rule.customerGroupId, rule.customerGroup ?? t('taxes.missingGroup')]))].map(([value, title]) => ({ value, title })));
const shown = computed(() => rules.value.filter((rule) => (customerGroupId.value === null || rule.customerGroupId === customerGroupId.value) && (!onlyActive.value || rule.active)));
const issues = computed(() => rules.value.filter((rule) => rule.issue !== null).length);

function place(rule: TaxRule): string {
  return { state: `${rule.state ?? '?'} (${rule.country ?? '?'})`, country: rule.country ?? '?', area: t('taxes.wholeArea', { area: rule.area ?? '?' }), everywhere: t('taxes.scope.everywhere') }[ruleScope(rule)];
}

function edit(rule: TaxRule | null): void {
  edited.value = rule;
  ruleMessage.value = '';
  dialog.value = true;
}

async function ruleSaved(): Promise<void> {
  dialog.value = false;
  await reloadRules();
  ruleMessage.value = t('taxes.ruleSaved');
}

const ruleRemover = useDelete({
  type: 'tax-rule',
  path: (id) => `/taxes/${tax.value?.id ?? 0}/rules/${id}`,
  done: () => {
    void reloadRules();
    ruleMessage.value = t('taxes.ruleDeleted');
  },
});
</script>

<template>
  <PageHeader :title="id ? (tax?.name ?? t('taxes.one')) : t('taxes.create')" preview>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'taxes' }">{{ t('taxes.back') }}</v-btn>
      <v-btn v-if="tax && session.can('config', 'delete')" variant="text" color="error" :loading="remover.busy.value" @click="remover.remove(tax.id, tax.name)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="remover.error.value" type="error" variant="tonal" role="alert" class="mb-3">{{ remover.error.value }}</v-alert>
  <v-progress-linear v-if="id && !tax && !loadError" indeterminate :aria-label="t('groupForm.loading')" />

  <template v-if="!id || tax">
    <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="() => { saver.clear(); void load(); }" @force="save(true)" />
    <form class="mb-6" @submit.prevent="save()">
      <v-card variant="outlined">
        <v-card-title tag="h2">{{ t('taxes.baseTitle') }}</v-card-title>
        <v-card-text>
          <div class="d-flex flex-wrap ga-4">
            <v-text-field v-model="name" class="group-field" :label="`${t('taxes.name')} *`" :hint="t('taxes.nameHint')" persistent-hint maxlength="30" :readonly="!canUpdate" :error-messages="errors('name')" />
            <v-text-field v-model="rate" class="group-field" type="number" min="0" max="100" step="0.01" suffix="%" :label="`${t('taxes.rate')} *`" :hint="t('taxes.rateHint')" persistent-hint :readonly="!canUpdate" :error-messages="errors('rate')" />
          </div>
          <p v-if="tax" class="mt-3 mb-0">{{ t('taxes.articleCount', { count: formatNumber(tax.articleCount, 0) }, tax.articleCount) }}</p>
          <v-alert v-if="tax && tax.sameRate.length > 0" type="info" variant="tonal" density="compact" class="mt-3">{{ t('taxes.sameRate', { names: tax.sameRate.map((other) => other.name).join(', ') }) }}</v-alert>
        </v-card-text>
        <v-card-actions v-if="canUpdate" class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!dirty">{{ t('groupForm.save') }}</v-btn>
        </v-card-actions>
      </v-card>
    </form>
  </template>

  <p v-if="!id">{{ t('taxes.rulesLater') }}</p>
  <template v-if="tax">
    <section aria-labelledby="tax-rules-title" class="mb-6">
      <div class="d-flex flex-wrap align-center ga-2">
        <h2 id="tax-rules-title">{{ t('taxes.rulesTitle') }}</h2>
        <v-spacer />
        <v-btn v-if="session.can('config', 'update')" variant="tonal" color="primary" @click="edit(null)">{{ t('taxes.addRule') }}</v-btn>
      </div>
      <p class="group-text">{{ t('taxes.rulesText', { rate: formatPercent(tax.rate) }) }}</p>
      <ol class="group-text ms-6 mb-3">
        <li v-for="scope in ['state', 'country', 'area', 'everywhere']" :key="scope">{{ t(`taxes.order.${scope}`) }}</li>
      </ol>
      <v-alert v-if="issues > 0" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('taxes.issues', { count: issues }, issues) }}</v-alert>
      <v-alert v-if="ruleMessage" type="success" variant="tonal" density="compact" class="mb-3" role="status">{{ ruleMessage }}</v-alert>
      <v-alert v-if="ruleRemover.error.value" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ ruleRemover.error.value }}</v-alert>

      <template v-if="rules.length > 0">
        <div class="d-flex flex-wrap align-center ga-4 mb-2">
          <v-select v-model="customerGroupId" class="group-field" :items="[{ value: null, title: t('taxes.allGroups') }, ...customerGroups]" :label="t('taxes.customerGroup')" density="compact" hide-details />
          <v-checkbox v-model="onlyActive" :label="t('taxes.onlyActive')" density="compact" hide-details />
        </div>
        <v-table density="compact">
          <caption class="d-sr-only">{{ t('taxes.rulesTitle') }}</caption>
          <thead>
            <tr>
              <th scope="col">{{ t('taxes.customerGroup') }}</th>
              <th scope="col">{{ t('taxes.place') }}</th>
              <th scope="col" class="text-end">{{ t('taxes.rate') }}</th>
              <th scope="col">{{ t('taxes.ruleName') }}</th>
              <th scope="col">{{ t('taxes.state') }}</th>
              <th scope="col" class="position-relative"><span class="d-sr-only">{{ t('taxes.actions') }}</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="rule in shown" :key="rule.id">
              <td>{{ rule.customerGroup ?? t('taxes.missingGroup') }}</td>
              <td>{{ place(rule) }}</td>
              <td class="text-end">{{ formatPercent(rule.rate) }}</td>
              <td>
                {{ rule.name }}
                <span v-if="rule.issue" class="d-block text-error">{{ t(`taxes.issue.${rule.issue}`) }}</span>
              </td>
              <td class="text-no-wrap">
                <v-chip size="small" :color="rule.active ? 'success' : undefined" variant="tonal">{{ t(rule.active ? 'taxes.active' : 'taxes.inactive') }}</v-chip>
                <v-chip v-if="rule.ossSuggestion" size="small" variant="tonal" color="primary" class="ms-1">{{ t('taxes.oss') }}</v-chip>
              </td>
              <td class="text-end text-no-wrap">
                <template v-if="session.can('config', 'update')">
                  <v-btn :icon="mdiPencil" size="small" variant="text" :aria-label="t('taxes.editRule', { name: rule.name })" @click="edit(rule)" />
                  <v-btn :icon="mdiDelete" size="small" variant="text" :aria-label="t('taxes.deleteRule', { name: rule.name })" @click="ruleRemover.remove(rule.id, rule.name)" />
                </template>
              </td>
            </tr>
            <tr v-if="shown.length === 0"><td colspan="6">{{ t('taxes.noneShown') }}</td></tr>
          </tbody>
        </v-table>
        <p v-if="rules.some((rule) => rule.ossSuggestion)" class="mt-2 d-flex align-center">
          {{ t('taxes.ossNote') }}
          <InfoHint id="tax-oss-hint" :label="t('taxes.oss')" :text="t('taxes.ossHint')" />
        </p>
      </template>
      <p v-else>{{ t('taxes.noRulesYet') }}</p>
    </section>

    <TaxResolveCard :tax="tax" :version="version" />
    <TaxRuleDialog v-model="dialog" :tax-id="tax.id" :rule="edited" @saved="ruleSaved" />
  </template>
</template>

<style scoped>
.group-field {
  flex: 1 1 240px;
  max-width: 360px;
}
.group-text {
  max-width: 80ch;
}
</style>
