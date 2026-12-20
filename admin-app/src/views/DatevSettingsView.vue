<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Settings of the DATEV export (docs/handbuch/datev-export.md): sections, defaults by chart of accounts (switching asks
// whether own entries stay), checks at the field, an explanation at every field (InfoHint) and the OSS threshold.
import { mdiDelete, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import DatevOssPanel from '../components/DatevOssPanel.vue';
import InfoHint from '../components/InfoHint.vue';
import {
  type AccountEntry,
  type Chart,
  checkField,
  type DatevOss,
  type DatevSettings,
  type DatevSettingsPayload,
  type DefaultAccount,
  errorsByField,
  lines,
  ownAccounts,
  parseSlot,
  PURPOSES,
  SINGLE_SLOTS,
  slotsFor,
  switchChart,
} from '../datev';
import ShellLayout from '../layouts/ShellLayout.vue';
import { useSessionStore } from '../stores/session';

const { t } = useI18n();
const session = useSessionStore();

const payload = ref<DatevSettingsPayload | null>(null);
const form = ref<DatevSettings | null>(null);
const saved = ref('');
const oss = ref<DatevOss | null>(null);
const loadError = ref<string | null>(null);
const serverErrors = ref<Record<string, string>>({});
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const saving = ref(false);
const multiText = ref('');
const singleText = ref('');
const countryRows = ref<{ key: string; account: string }[]>([]);
const groupRows = ref<{ key: string; account: string }[]>([]);
const newRate = ref<Record<string, string>>({});
const newCountry = ref<Record<string, string>>({});
const chartDialog = ref<{ chart: Chart; own: number } | null>(null);
const previousChart = ref<Chart>('');

const charts = [
  { value: 'SKR03', title: 'SKR 03' },
  { value: 'SKR04', title: 'SKR 04' },
];

function hintId(name: string): string {
  return `datev-hint-${name.replace(/[^A-Za-z0-9]/g, '-')}`;
}

function fieldId(name: string): string {
  return `datev-field-${name.replace(/[^A-Za-z0-9]/g, '-')}`;
}

/** Explanation and messages of the field (Vuetify gives the messages the id "<field id>-messages"). */
function describedBy(hint: string, field: string): string {
  return `${hintId(hint)} ${fieldId(field)}-messages`;
}

const defaults = computed<Record<string, DefaultAccount>>(() => {
  const chart = form.value?.chart;
  return payload.value && (chart === 'SKR03' || chart === 'SKR04') ? payload.value.defaults[chart] : {};
});

const own = computed(() => (form.value ? new Set(ownAccounts(form.value, defaults.value)) : new Set<string>()));

const dirty = computed(() => form.value !== null && serialize() !== saved.value);

function serialize(): string {
  return form.value ? JSON.stringify(body()) : '';
}

function body(): DatevSettings {
  const settings = form.value!;
  return {
    ...settings,
    multiPurposeVouchers: lines(multiText.value),
    singlePurposeVouchers: lines(singleText.value),
    debtorsByCountry: Object.fromEntries(countryRows.value.filter((row) => row.key.trim() !== '').map((row) => [row.key.trim().toUpperCase(), row.account.trim()])),
    debtorsByCustomerGroup: Object.fromEntries(groupRows.value.filter((row) => row.key.trim() !== '').map((row) => [row.key.trim(), row.account.trim()])),
  };
}

function take(data: DatevSettingsPayload): void {
  payload.value = data;
  form.value = JSON.parse(JSON.stringify(data.settings)) as DatevSettings;
  previousChart.value = data.settings.chart;
  multiText.value = data.settings.multiPurposeVouchers.join('\n');
  singleText.value = data.settings.singlePurposeVouchers.join('\n');
  countryRows.value = Object.entries(data.settings.debtorsByCountry).map(([key, account]) => ({ key, account }));
  groupRows.value = Object.entries(data.settings.debtorsByCustomerGroup).map(([key, account]) => ({ key, account }));
  ensureSlots();
  saved.value = serialize();
}

/** Error of a field: check at the field first, then the answer of the server. */
function fieldError(field: string, value: string | number | undefined, check?: string): string[] {
  if (form.value && check !== undefined && value !== undefined) {
    const key = checkField(check, String(value), form.value);
    if (key) {
      return [t(key)];
    }
  }
  const server = serverErrors.value[field];
  return server ? [t(server)] : [];
}

function account(slot: string): AccountEntry {
  return form.value?.accounts[slot] ?? { account: '', taxKey: '' };
}

/** Entries for every slot shown, so that the fields can bind to them (before rendering, not during it). */
function ensureSlots(): void {
  const settings = form.value;
  if (!settings) {
    return;
  }
  const slots = [...PURPOSES.flatMap((purpose) => slotsFor(purpose, settings, defaults.value)), ...SINGLE_SLOTS];
  for (const slot of slots) {
    settings.accounts[slot] ??= { account: '', taxKey: '' };
  }
}

function slotLabel(slot: string): string {
  const info = parseSlot(slot);
  if (!info) {
    return slot;
  }
  if (info.case === 'domestic') {
    return t('datev.case.domestic', { rate: info.rate });
  }
  if (info.case === 'oss' && info.country) {
    return t('datev.case.ossCountry', { country: info.country });
  }
  return t(`datev.case.${info.case}`);
}

function slotHelp(slot: string): string {
  const info = parseSlot(slot);
  const parts: string[] = [];
  if (info) {
    if (info.purpose === 'shipping' || info.purpose === 'discount' || info.purpose === 'credit') {
      parts.push(t(`datev.purposeHelp.${info.purpose}`) + t(`datev.sectionHelp.${info.purpose}`));
    }
    parts.push(t(`datev.caseHelp.${info.case}`, { rate: info.rate ?? '' }));
  }
  const fallback = defaults.value[slot];
  if (fallback && fallback.account !== '') {
    parts.push(t('datev.defaultAccount', { chart: form.value!.chart, account: fallback.account, label: fallback.label }));
    parts.push(t('datev.source', { source: fallback.source }));
  } else {
    parts.push(t('datev.noDefault'));
  }
  if (fallback?.verify) {
    parts.push(t('datev.verifyHelp'));
  }
  if (fallback?.note) {
    parts.push(fallback.note);
  }
  parts.push(t('datev.help.account'), t('datev.help.taxKey'));
  return parts.join(' ');
}

function addRate(purpose: string): void {
  const rate = (newRate.value[purpose] ?? '').trim().replace(',', '.');
  if (/^\d{1,2}(\.\d{1,2})?$/.test(rate)) {
    form.value!.accounts[`${purpose}.domestic.${Number(rate)}`] ??= { account: '', taxKey: '' };
    newRate.value[purpose] = '';
  }
}

function addCountry(purpose: string): void {
  const country = (newCountry.value[purpose] ?? '').trim().toUpperCase();
  if (/^[A-Z]{2}$/.test(country)) {
    form.value!.accounts[`${purpose}.oss.${country}`] ??= { account: '', taxKey: '' };
    newCountry.value[purpose] = '';
  }
}

function chooseChart(chart: Chart): void {
  const settings = form.value!;
  if (previousChart.value === '' || previousChart.value === chart) {
    settings.chart = chart;
    settings.accounts = switchChart(settings, {}, payload.value!.defaults[chart as 'SKR03' | 'SKR04'], true);
    previousChart.value = chart;
    ensureSlots();
    return;
  }
  const oldDefaults = payload.value!.defaults[previousChart.value as 'SKR03' | 'SKR04'];
  chartDialog.value = { chart, own: ownAccounts({ ...settings, chart: previousChart.value }, oldDefaults).length };
}

function confirmChart(keepOwn: boolean | null): void {
  const dialog = chartDialog.value;
  chartDialog.value = null;
  const settings = form.value!;
  if (!dialog || keepOwn === null) {
    settings.chart = previousChart.value;
    return;
  }
  const oldDefaults = payload.value!.defaults[previousChart.value as 'SKR03' | 'SKR04'];
  settings.accounts = switchChart(settings, oldDefaults, payload.value!.defaults[dialog.chart as 'SKR03' | 'SKR04'], keepOwn);
  settings.chart = dialog.chart;
  previousChart.value = dialog.chart;
  ensureSlots();
}

async function loadOss(): Promise<void> {
  try {
    oss.value = await session.api().get<DatevOss>('/datev/oss');
  } catch {
    oss.value = null;
  }
}

async function save(): Promise<void> {
  if (!form.value) {
    return;
  }
  saving.value = true;
  message.value = null;
  serverErrors.value = {};
  try {
    take(await session.api().put<DatevSettingsPayload>('/datev/settings', body()));
    message.value = { type: 'success', text: t('datev.saved') };
    await loadOss();
  } catch (error) {
    if (error instanceof ApiError && error.problem.status === 422 && Array.isArray(error.problem.errors)) {
      serverErrors.value = errorsByField(error.problem.errors as { field: string; code: string }[]);
      message.value = { type: 'error', text: t('datev.invalid') };
    } else if (error instanceof ApiError && error.problem.status === 403) {
      message.value = { type: 'error', text: t('datev.export.error.forbidden') };
    } else {
      message.value = { type: 'error', text: t('datev.saveFailed') };
    }
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  try {
    take(await session.api().get<DatevSettingsPayload>('/datev/settings'));
    await loadOss();
  } catch (error) {
    loadError.value = error instanceof ApiError && error.problem.status === 403 ? t('datev.forbidden') : t('datev.loadFailed');
  }
});
</script>

<template>
  <ShellLayout>
    <h1 class="text-h4 mb-2">{{ t('datev.settingsTitle') }}</h1>
    <p class="mb-2">{{ t('datev.settingsIntro') }}</p>
    <p class="text-body-2 mb-4">{{ t('datev.taxAdvice') }} <router-link :to="{ name: 'datev-export' }">{{ t('datev.toExport') }}</router-link></p>
    <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
    <v-form v-else-if="form && payload" @submit.prevent="save">
      <v-alert v-if="payload.missingSettings.length" type="info" variant="tonal" class="mb-2">
        {{ t('datev.missingSettings', { fields: payload.missingSettings.map((field) => t(`datev.field.${field}`)).join(', ') }) }}
      </v-alert>
      <v-alert v-if="payload.missingAccounts.length" type="warning" variant="tonal" class="mb-2">
        {{ t('datev.missingAccounts', { slots: payload.missingAccounts.join(', ') }) }}
      </v-alert>

      <!-- General -->
      <v-card class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t('datev.section.general') }}</h2></v-card-title>
        <v-card-text>
          <div class="d-flex align-start ga-1">
            <v-switch v-model="form.active" color="primary" :label="t('datev.field.active')" :aria-describedby="hintId('active')" hide-details class="flex-grow-1" />
            <InfoHint :id="hintId('active')" :label="t('datev.field.active')" :text="t('datev.help.active')" />
          </div>
          <v-row dense class="mt-2">
            <v-col cols="12" md="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.consultantNumber" :label="t('datev.field.consultantNumber')" inputmode="numeric" :id="fieldId('consultantNumber')" :aria-describedby="describedBy('consultantNumber', 'consultantNumber')" :error-messages="fieldError('consultantNumber', form.consultantNumber, 'consultantNumber')" />
              <InfoHint :id="hintId('consultantNumber')" :label="t('datev.field.consultantNumber')" :text="t('datev.help.consultantNumber')" />
            </v-col>
            <v-col cols="12" md="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.clientNumber" :label="t('datev.field.clientNumber')" inputmode="numeric" :id="fieldId('clientNumber')" :aria-describedby="describedBy('clientNumber', 'clientNumber')" :error-messages="fieldError('clientNumber', form.clientNumber, 'clientNumber')" />
              <InfoHint :id="hintId('clientNumber')" :label="t('datev.field.clientNumber')" :text="t('datev.help.clientNumber')" />
            </v-col>
            <v-col cols="12" md="6" class="d-flex align-start ga-1">
              <v-select :model-value="form.chart || null" :items="charts" :label="t('datev.field.chart')" :id="fieldId('chart')" :aria-describedby="describedBy('chart', 'chart')" :error-messages="fieldError('chart', undefined)" @update:model-value="(value: Chart) => chooseChart(value)" />
              <InfoHint :id="hintId('chart')" :label="t('datev.field.chart')" :text="t('datev.help.chart')" />
            </v-col>
            <v-col cols="12" md="6" class="d-flex align-start ga-1">
              <v-text-field v-model.number="form.accountLength" type="number" min="4" max="8" :label="t('datev.field.accountLength')" :id="fieldId('accountLength')" :aria-describedby="describedBy('accountLength', 'accountLength')" :error-messages="fieldError('accountLength', undefined)" />
              <InfoHint :id="hintId('accountLength')" :label="t('datev.field.accountLength')" :text="t('datev.help.accountLength')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.fiscalYearStart" :label="t('datev.field.fiscalYearStart')" placeholder="01-01" :id="fieldId('fiscalYearStart')" :aria-describedby="describedBy('fiscalYearStart', 'fiscalYearStart')" :error-messages="fieldError('fiscalYearStart', form.fiscalYearStart, 'fiscalYearStart')" />
              <InfoHint :id="hintId('fiscalYearStart')" :label="t('datev.field.fiscalYearStart')" :text="t('datev.help.fiscalYearStart')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.dictationCode" :label="t('datev.field.dictationCode')" maxlength="2" :id="fieldId('dictationCode')" :aria-describedby="describedBy('dictationCode', 'dictationCode')" :error-messages="fieldError('dictationCode', form.dictationCode, 'dictationCode')" />
              <InfoHint :id="hintId('dictationCode')" :label="t('datev.field.dictationCode')" :text="t('datev.help.dictationCode')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.batchLabel" :label="t('datev.field.batchLabel')" maxlength="30" :id="fieldId('batchLabel')" :aria-describedby="describedBy('batchLabel', 'batchLabel')" :error-messages="fieldError('batchLabel', form.batchLabel, 'batchLabel')" />
              <InfoHint :id="hintId('batchLabel')" :label="t('datev.field.batchLabel')" :text="t('datev.help.batchLabel')" />
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <!-- Debtors -->
      <v-card class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t('datev.section.debtors') }}</h2></v-card-title>
        <v-card-text>
          <div class="d-flex align-start ga-1">
            <v-radio-group v-model="form.debtorMode" inline :label="t('datev.field.debtorMode')" :aria-describedby="hintId('debtorMode')" hide-details>
              <v-radio value="collective" :label="t('datev.debtorModes.collective')" />
              <v-radio value="perCustomer" :label="t('datev.debtorModes.perCustomer')" />
            </v-radio-group>
            <InfoHint :id="hintId('debtorMode')" :label="t('datev.field.debtorMode')" :text="t('datev.help.debtorMode')" />
          </div>
          <v-row dense class="mt-2">
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.debtorFrom" :label="t('datev.field.debtorFrom')" inputmode="numeric" :id="fieldId('debtorFrom')" :aria-describedby="describedBy('debtorFrom', 'debtorFrom')" :error-messages="fieldError('debtorFrom', form.debtorFrom, 'debtorBound')" />
              <InfoHint :id="hintId('debtorFrom')" :label="t('datev.field.debtorFrom')" :text="t('datev.help.debtorFrom')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.debtorTo" :label="t('datev.field.debtorTo')" inputmode="numeric" :id="fieldId('debtorTo')" :aria-describedby="describedBy('debtorTo', 'debtorTo')" :error-messages="fieldError('debtorTo', form.debtorTo, 'debtorBound')" />
              <InfoHint :id="hintId('debtorTo')" :label="t('datev.field.debtorTo')" :text="t('datev.help.debtorTo')" />
            </v-col>
            <v-col v-if="form.debtorMode === 'collective'" cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model="form.collectiveDebtor" :label="t('datev.field.collectiveDebtor')" inputmode="numeric" :id="fieldId('collectiveDebtor')" :aria-describedby="describedBy('collectiveDebtor', 'collectiveDebtor')" :error-messages="fieldError('collectiveDebtor', form.collectiveDebtor, 'debtor')" />
              <InfoHint :id="hintId('collectiveDebtor')" :label="t('datev.field.collectiveDebtor')" :text="t('datev.help.collectiveDebtor')" />
            </v-col>
            <v-col v-else cols="12" md="4" class="d-flex align-start ga-1">
              <v-select v-model="form.debtorSource" :items="[{ value: 'customerNumber', title: t('datev.debtorSources.customerNumber') }, { value: 'offset', title: t('datev.debtorSources.offset') }]" :label="t('datev.field.debtorSource')" :id="fieldId('debtorSource')" :aria-describedby="describedBy('debtorSource', 'debtorSource')" />
              <InfoHint :id="hintId('debtorSource')" :label="t('datev.field.debtorSource')" :text="t('datev.help.debtorSource')" />
            </v-col>
          </v-row>
          <template v-if="form.debtorMode === 'collective'">
            <template v-for="map in [{ name: 'debtorsByCountry', rows: countryRows, keyLabel: 'country' }, { name: 'debtorsByCustomerGroup', rows: groupRows, keyLabel: 'group' }]" :key="map.name">
              <div class="d-flex align-center ga-1 mt-2">
                <h3 class="text-subtitle-1">{{ t(`datev.field.${map.name}`) }}</h3>
                <InfoHint :id="hintId(map.name)" :label="t(`datev.field.${map.name}`)" :text="t(`datev.help.${map.name}`)" />
              </div>
              <v-row v-for="(row, index) in map.rows" :key="index" dense>
                <v-col cols="5" md="3">
                  <v-text-field v-model="row.key" :label="t(`datev.field.${map.keyLabel}`)" density="compact" :id="fieldId(`${map.name}-${index}-key`)" :aria-describedby="describedBy(map.name, `${map.name}-${index}-key`)" />
                </v-col>
                <v-col cols="5" md="3">
                  <v-text-field v-model="row.account" :label="t('datev.field.account')" density="compact" inputmode="numeric" :id="fieldId(`${map.name}-${index}-account`)" :aria-describedby="describedBy(map.name, `${map.name}-${index}-account`)" :error-messages="fieldError(`${map.name}.${row.key}`, row.account, 'debtor')" />
                </v-col>
                <v-col cols="2">
                  <v-btn :icon="mdiDelete" variant="text" :aria-label="t('datev.removeRow')" @click="map.rows.splice(index, 1)" />
                </v-col>
              </v-row>
              <v-btn :prepend-icon="mdiPlus" variant="text" size="small" @click="map.rows.push({ key: '', account: '' })">{{ t('datev.addRow') }}</v-btn>
            </template>
          </template>
        </v-card-text>
      </v-card>

      <!-- Accounts per purpose -->
      <v-card v-for="purpose in PURPOSES" :key="purpose" class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t(`datev.section.${purpose}`) }}</h2></v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-2">{{ t(`datev.sectionHelp.${purpose}`) }}</p>
          <div v-if="purpose === 'credit'" class="d-flex align-start ga-1 mb-2">
            <v-radio-group v-model="form.creditNotes" inline :label="t('datev.field.creditNotes')" :aria-describedby="hintId('creditNotes')" hide-details>
              <v-radio value="reduction" :label="t('datev.creditNoteModes.reduction')" />
              <v-radio value="revenue" :label="t('datev.creditNoteModes.revenue')" />
            </v-radio-group>
            <InfoHint :id="hintId('creditNotes')" :label="t('datev.field.creditNotes')" :text="t('datev.help.creditNotes')" />
          </div>
          <v-row v-for="slot in slotsFor(purpose, form, defaults)" :key="slot" dense class="align-start">
            <v-col cols="12" md="5" class="pt-4">
              <span :id="`${hintId(slot)}-label`">{{ slotLabel(slot) }}</span>
              <v-chip v-if="defaults[slot]?.verify" size="x-small" color="warning" variant="tonal" class="ml-2">{{ t('datev.verify') }}</v-chip>
              <v-chip v-if="own.has(slot)" size="x-small" color="info" variant="tonal" class="ml-2">{{ t('datev.own') }}</v-chip>
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field
                v-model="form.accounts[slot]!.account"
                :label="t('datev.field.account')"
                density="compact"
                inputmode="numeric"
                :placeholder="defaults[slot]?.account ?? ''"
                :aria-label="`${slotLabel(slot)}: ${t('datev.field.account')}`"
                :id="fieldId(slot)" :aria-describedby="describedBy(slot, slot)"
                :error-messages="fieldError(`accounts.${slot}`, account(slot).account, 'ledger')"
              />
            </v-col>
            <v-col cols="4" md="2">
              <v-text-field v-model="form.accounts[slot]!.taxKey" :label="t('datev.field.taxKey')" :aria-label="`${slotLabel(slot)}: ${t('datev.field.taxKey')}`" density="compact" inputmode="numeric" :id="fieldId(`${slot}-taxKey`)" :aria-describedby="describedBy(slot, `${slot}-taxKey`)" :error-messages="fieldError(`accounts.${slot}.taxKey`, account(slot).taxKey, 'taxKey')" />
            </v-col>
            <v-col cols="2" md="2">
              <InfoHint :id="hintId(slot)" :label="slotLabel(slot)" :text="slotHelp(slot)" />
            </v-col>
          </v-row>
          <div class="d-flex flex-wrap ga-4 mt-2">
            <div class="d-flex align-start ga-1">
              <v-text-field v-model="newRate[purpose]" :label="t('datev.field.rate')" density="compact" style="max-width: 140px" :id="fieldId(`${purpose}-rate`)" :aria-describedby="describedBy(`${purpose}-rate`, `${purpose}-rate`)" @keydown.enter.prevent="addRate(purpose)" />
              <v-btn :prepend-icon="mdiPlus" variant="text" size="small" @click="addRate(purpose)">{{ t('datev.addRate') }}</v-btn>
              <InfoHint :id="hintId(`${purpose}-rate`)" :label="t('datev.field.rate')" :text="t('datev.help.rate')" />
            </div>
            <div class="d-flex align-start ga-1">
              <v-text-field v-model="newCountry[purpose]" :label="t('datev.field.country')" density="compact" maxlength="2" style="max-width: 180px" :id="fieldId(`${purpose}-country`)" :aria-describedby="describedBy(`${purpose}-country`, `${purpose}-country`)" @keydown.enter.prevent="addCountry(purpose)" />
              <v-btn :prepend-icon="mdiPlus" variant="text" size="small" @click="addCountry(purpose)">{{ t('datev.addCountry') }}</v-btn>
              <InfoHint :id="hintId(`${purpose}-country`)" :label="t('datev.field.country')" :text="t('datev.help.country')" />
            </div>
          </div>
        </v-card-text>
      </v-card>

      <!-- Vouchers and rounding -->
      <v-card v-for="group in [{ name: 'vouchers', slots: SINGLE_SLOTS.slice(0, 2) }, { name: 'rounding', slots: SINGLE_SLOTS.slice(2) }]" :key="group.name" class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t(`datev.section.${group.name}`) }}</h2></v-card-title>
        <v-card-text>
          <p class="text-body-2 mb-2">{{ t(`datev.sectionHelp.${group.name}`) }}</p>
          <v-row v-for="slot in group.slots" :key="slot" dense class="align-start">
            <v-col cols="12" md="5" class="pt-4">
              <span :id="`${hintId(slot)}-label`">{{ slotLabel(slot) }}</span>
              <v-chip v-if="defaults[slot]?.verify" size="x-small" color="warning" variant="tonal" class="ml-2">{{ t('datev.verify') }}</v-chip>
              <v-chip v-if="own.has(slot)" size="x-small" color="info" variant="tonal" class="ml-2">{{ t('datev.own') }}</v-chip>
            </v-col>
            <v-col cols="6" md="3">
              <v-text-field v-model="form.accounts[slot]!.account" :label="t('datev.field.account')" density="compact" inputmode="numeric" :placeholder="defaults[slot]?.account ?? ''" :aria-label="`${slotLabel(slot)}: ${t('datev.field.account')}`" :id="fieldId(slot)" :aria-describedby="describedBy(slot, slot)" :error-messages="fieldError(`accounts.${slot}`, account(slot).account, 'ledger')" />
            </v-col>
            <v-col cols="4" md="2">
              <v-text-field v-model="form.accounts[slot]!.taxKey" :label="t('datev.field.taxKey')" :aria-label="`${slotLabel(slot)}: ${t('datev.field.taxKey')}`" density="compact" inputmode="numeric" :id="fieldId(`${slot}-taxKey`)" :aria-describedby="describedBy(slot, `${slot}-taxKey`)" :error-messages="fieldError(`accounts.${slot}.taxKey`, account(slot).taxKey, 'taxKey')" />
            </v-col>
            <v-col cols="2" md="2">
              <InfoHint :id="hintId(slot)" :label="slotLabel(slot)" :text="slotHelp(slot)" />
            </v-col>
          </v-row>
          <template v-if="group.name === 'vouchers'">
            <v-row dense class="mt-2">
              <v-col cols="12" md="6" class="d-flex align-start ga-1">
                <v-textarea v-model="multiText" :label="t('datev.field.multiPurposeVouchers')" rows="3" auto-grow :id="fieldId('multiPurposeVouchers')" :aria-describedby="describedBy('multiPurposeVouchers', 'multiPurposeVouchers')" :error-messages="fieldError('multiPurposeVouchers', undefined)" />
                <InfoHint :id="hintId('multiPurposeVouchers')" :label="t('datev.field.multiPurposeVouchers')" :text="t('datev.help.multiPurposeVouchers')" />
              </v-col>
              <v-col cols="12" md="6" class="d-flex align-start ga-1">
                <v-textarea v-model="singleText" :label="t('datev.field.singlePurposeVouchers')" rows="3" auto-grow :id="fieldId('singlePurposeVouchers')" :aria-describedby="describedBy('singlePurposeVouchers', 'singlePurposeVouchers')" :error-messages="fieldError('singlePurposeVouchers', undefined)" />
                <InfoHint :id="hintId('singlePurposeVouchers')" :label="t('datev.field.singlePurposeVouchers')" :text="t('datev.help.singlePurposeVouchers')" />
              </v-col>
            </v-row>
            <div class="d-flex align-start ga-1">
              <v-checkbox v-model="form.taxFreeVouchersMultiPurpose" :label="t('datev.field.taxFreeVouchersMultiPurpose')" :aria-describedby="hintId('taxFreeVouchersMultiPurpose')" hide-details />
              <InfoHint :id="hintId('taxFreeVouchersMultiPurpose')" :label="t('datev.field.taxFreeVouchersMultiPurpose')" :text="t('datev.help.taxFreeVouchersMultiPurpose')" />
            </div>
          </template>
        </v-card-text>
      </v-card>

      <!-- Options -->
      <v-card class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t('datev.section.options') }}</h2></v-card-title>
        <v-card-text>
          <div v-for="field in ['includePdfs', 'includeDebtors', 'serviceDate'] as const" :key="field" class="d-flex align-start ga-1">
            <v-checkbox v-model="form[field]" :label="t(`datev.field.${field}`)" :aria-describedby="hintId(field)" hide-details />
            <InfoHint :id="hintId(field)" :label="t(`datev.field.${field}`)" :text="t(`datev.help.${field}`)" />
          </div>
          <div class="d-flex align-start ga-1 mt-2" style="max-width: 360px">
            <v-text-field v-model.number="form.retentionDays" type="number" min="0" max="3650" :label="t('datev.field.retentionDays')" :id="fieldId('retentionDays')" :aria-describedby="describedBy('retentionDays', 'retentionDays')" :error-messages="fieldError('retentionDays', undefined)" />
            <InfoHint :id="hintId('retentionDays')" :label="t('datev.field.retentionDays')" :text="t('datev.help.retentionDays')" />
          </div>
        </v-card-text>
      </v-card>

      <!-- OSS -->
      <v-card class="mb-4" variant="outlined">
        <v-card-title><h2 class="text-h6">{{ t('datev.section.oss') }}</h2></v-card-title>
        <v-card-text>
          <v-row dense>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model.number="form.ossThreshold" type="number" min="0" :label="t('datev.field.ossThreshold')" :id="fieldId('ossThreshold')" :aria-describedby="describedBy('ossThreshold', 'ossThreshold')" :error-messages="fieldError('ossThreshold', undefined)" />
              <InfoHint :id="hintId('ossThreshold')" :label="t('datev.field.ossThreshold')" :text="t('datev.help.ossThreshold')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-text-field v-model.number="form.ossWarnPercent" type="number" min="1" max="100" :label="t('datev.field.ossWarnPercent')" :id="fieldId('ossWarnPercent')" :aria-describedby="describedBy('ossWarnPercent', 'ossWarnPercent')" :error-messages="fieldError('ossWarnPercent', undefined)" />
              <InfoHint :id="hintId('ossWarnPercent')" :label="t('datev.field.ossWarnPercent')" :text="t('datev.help.ossWarnPercent')" />
            </v-col>
            <v-col cols="12" md="4" class="d-flex align-start ga-1">
              <v-checkbox v-model="form.ossVoluntary" :label="t('datev.field.ossVoluntary')" :aria-describedby="hintId('ossVoluntary')" hide-details />
              <InfoHint :id="hintId('ossVoluntary')" :label="t('datev.field.ossVoluntary')" :text="t('datev.help.ossVoluntary')" />
            </v-col>
          </v-row>
          <DatevOssPanel v-if="oss" :oss="oss" />
        </v-card-text>
      </v-card>

      <div class="d-flex align-center ga-4 mb-8" aria-live="polite">
        <v-btn type="submit" color="primary" :loading="saving">{{ t('datev.save') }}</v-btn>
        <span v-if="dirty" class="text-body-2">{{ t('datev.unsaved') }}</span>
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
      </div>
    </v-form>

    <v-dialog :model-value="chartDialog !== null" max-width="520" @update:model-value="(open: boolean) => { if (!open) confirmChart(null); }">
      <v-card v-if="chartDialog">
        <v-card-title>{{ t('datev.chartSwitch.title') }}</v-card-title>
        <v-card-text>{{ t('datev.chartSwitch.text', { chart: chartDialog.chart, count: chartDialog.own }) }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="confirmChart(null)">{{ t('datev.chartSwitch.cancel') }}</v-btn>
          <v-btn variant="text" color="warning" @click="confirmChart(false)">{{ t('datev.chartSwitch.replace') }}</v-btn>
          <v-btn variant="tonal" color="primary" @click="confirmChart(true)">{{ t('datev.chartSwitch.keep') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </ShellLayout>
</template>
