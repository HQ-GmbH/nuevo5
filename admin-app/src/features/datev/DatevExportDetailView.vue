<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Proof of a final DATEV export (docs/handbuch/datev-export.md, "Nachweis der Übergabe"): what was handed over and
// when, the files, the comparison with the shop, hints, repeated and reversed exports, the confirmation of the import
// and the protocol; as PDF and CSV. "Check now" compares it with the files and documents of today.
import { mdiArrowLeft, mdiDownload } from '@mdi/js';
import { computed, inject, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import InfoHint from '../../components/InfoHint.vue';
import { apiUrl, type AdminConfig } from '../../config';
import { useMissingRecord } from '../../missingRecord';
import { formatDate, formatDateRange, formatDateTime, formatFileSize, formatMoney, isoDate } from '../../format';
import { useSessionStore } from '../../stores/session';
import { centsOf, type CountAndSum, type CountKind, type DatevExportDetails, errorsByField, euro, type ExportCheck, exportFiles, messageText, missingNumbers, type RunItem, type SumKind, uncheckedNumbers, userLabel } from './datev';
import DatevLogTable from './DatevLogTable.vue';

const props = defineProps<{ id: string }>();

const ITEMS = 100;
const { t, te, locale } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const config = inject<AdminConfig>('config')!;

const details = ref<DatevExportDetails | null>(null);
const loadError = ref<string | null>(null);
const hints = ref<{ data: RunItem[]; total: number }>({ data: [], total: 0 });
const left = ref<{ data: RunItem[]; total: number }>({ data: [], total: 0 });
const check = ref<ExportCheck | null>(null);
const checking = ref(false);
const checkError = ref<string | null>(null);
const form = ref(emptyForm());
const fieldErrors = ref<Record<string, string>>({});
const saving = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

const numberLocale = computed(() => (locale.value === 'en' ? 'en-GB' : 'de-DE'));
const mayExport = computed(() => session.can('datev', 'export'));
const files = computed(() => (details.value ? exportFiles(details.value) : []));
const numbers = computed(() => missingNumbers(details.value?.evidence?.numberRanges ?? [], (type) => typeLabel(type, null)));
const unchecked = computed(() => uncheckedNumbers(details.value?.evidence?.numberRanges ?? []));
const sums = computed(() => {
  const totals = details.value?.totals;
  return !totals || totals.debitCents === null || totals.creditCents === null
    ? null
    : [totals.debitCents, totals.creditCents, totals.debitCents - totals.creditCents].map((cents) => euro(cents, numberLocale.value)).join(' / ');
});
/** Without sign, per currency; empty if the export is older or has none */
const notBookedSum = computed(() => (details.value?.evidence?.notBooked?.amounts ?? []).map((item) => formatMoney(item.cents / 100, item.currency, numberLocale.value)).join(', '));
const countKinds = computed(() => (['documents', 'bookings'] as const).map((value) => ({ value, title: t(`datev.proof.kind.${value}`) })));
const sumKinds = computed(() => (['balance', 'debit', 'credit'] as const).map((value) => ({ value, title: t(`datev.proof.kind.${value}`) })));

function emptyForm(): { confirmedOn: string; confirmedBy: string; countKind: CountKind; count: string; sumKind: SumKind; sum: string; note: string } {
  return { confirmedOn: isoDate(new Date()), confirmedBy: '', countKind: 'bookings', count: '', sumKind: 'balance', sum: '', note: '' };
}

function hintId(name: string): string {
  return `datev-proof-hint-${name}`;
}

function typeLabel(type: string | null, name: string | null | undefined): string {
  return type !== null && te(`datev.export.type.${type}`) ? t(`datev.export.type.${type}`) : (name ?? type ?? '');
}

function amount(value: CountAndSum, currency: string): string {
  return `${value.count} · ${formatMoney(value.cents / 100, currency, numberLocale.value)}`;
}

function signed(value: number, text: string): string {
  return value > 0 ? `+${text}` : text;
}

function fieldError(name: string): string[] {
  return fieldErrors.value[name] ? [t(fieldErrors.value[name]!)] : [];
}

function protocolUrl(format: 'pdf' | 'csv'): string {
  return apiUrl(config, `/datev/exports/${props.id}/protocol?format=${format}&lang=${locale.value === 'en' ? 'en' : 'de'}`);
}

async function load(): Promise<void> {
  const id = props.id;
  details.value = null;
  check.value = null;
  checkError.value = null;
  message.value = null;
  loadError.value = null;
  hints.value = { data: [], total: 0 };
  left.value = { data: [], total: 0 };
  form.value = emptyForm();
  fieldErrors.value = {};
  try {
    const api = session.api();
    const result = await api.get<DatevExportDetails>(`/datev/exports/${id}`);
    const empty = { data: [] as RunItem[], total: 0 };
    const [hintList, leftList] = result.missing.includes('documents') || result.export.runId === null
      ? [empty, empty]
      : await Promise.all(['warning', 'left'].map((state) => api.get<{ data: RunItem[]; total: number }>(`/datev/runs/${result.export.runId}/items?state=${state}&limit=${ITEMS}`)));
    // another export was opened meanwhile
    if (id === props.id) {
      hints.value = hintList ?? empty;
      left.value = leftList ?? empty;
      details.value = result;
    }
  } catch (problem) {
    noteMissing(problem);
    if (id === props.id) {
      loadError.value = problem instanceof ApiError && problem.problem.status === 403 ? t('datev.forbidden') : t('datev.proof.loadFailed');
    }
  }
}

async function runCheck(): Promise<void> {
  const id = props.id;
  checking.value = true;
  checkError.value = null;
  try {
    const result = await session.api().get<ExportCheck>(`/datev/exports/${id}/check`);
    if (id === props.id) {
      check.value = result;
    }
  } catch {
    checkError.value = t('datev.proof.loadFailed');
  } finally {
    checking.value = false;
  }
}

async function confirm(): Promise<void> {
  const value = form.value;
  const errors: Record<string, string> = {};
  const count = value.count.trim() === '' ? null : /^\d+$/.test(value.count.trim()) ? Number(value.count.trim()) : undefined;
  const sumCents = value.sum.trim() === '' ? null : (centsOf(value.sum) ?? undefined);
  if (value.confirmedOn === '') {
    errors.confirmedOn = 'datev.error.required';
  }
  if (value.confirmedBy.trim() === '') {
    errors.confirmedBy = 'datev.error.required';
  }
  if (count === undefined) {
    errors.count = 'datev.error.format';
  } else if (count === null && sumCents === null) {
    errors.count = 'datev.proof.valueNeeded';
  }
  if (sumCents === undefined) {
    errors.sumCents = 'datev.error.format';
  }
  fieldErrors.value = errors;
  message.value = null;
  if (Object.keys(errors).length > 0) {
    return;
  }
  saving.value = true;
  try {
    details.value = await session.api().post<DatevExportDetails>(`/datev/exports/${props.id}/confirmations`, {
      confirmedOn: value.confirmedOn, confirmedBy: value.confirmedBy.trim(), countKind: value.countKind, count, sumKind: value.sumKind, sumCents, note: value.note.trim(),
    });
    form.value = emptyForm();
    message.value = { type: 'success', text: t('datev.proof.saved') };
  } catch (problem) {
    const list = problem instanceof ApiError ? (problem.problem.errors as { field: string; code: string }[] | undefined) : undefined;
    fieldErrors.value = errorsByField(list ?? []);
    message.value = { type: 'error', text: t('datev.proof.saveFailed') };
  } finally {
    saving.value = false;
  }
}

watch(() => props.id, load, { immediate: true });
</script>

<template>
  <h1 class="mb-2">{{ t('datev.proof.title', { id: props.id }) }}</h1>
  <p class="mb-2">{{ t('datev.proof.intro') }}</p>
  <v-btn class="mb-4" variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'datev-export' }">{{ t('datev.proof.back') }}</v-btn>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-else-if="!details" indeterminate color="primary" :aria-label="t('datev.proof.title', { id: props.id })" />
  <template v-else>
    <v-alert v-if="details.export.unlockedAt" type="warning" variant="tonal" class="mb-2">
      {{ t('datev.proof.reversed', { date: formatDateTime(details.export.unlockedAt, locale), user: userLabel(details.export.unlockedBy ?? '', t), reason: details.export.unlockReason ?? '' }) }}
    </v-alert>
    <v-alert v-if="details.evidenceIntact === false" type="error" variant="tonal" class="mb-2">{{ t('datev.proof.broken') }}</v-alert>
    <v-alert v-if="details.missing.length" type="info" variant="tonal" class="mb-2">
      {{ details.evidence ? t('datev.proof.finding.run_missing') + '.' : t('datev.proof.old', { list: details.missing.map((part) => t(`datev.proof.missing.${part}`)).join(', ') }) }}
      <template v-if="details.loggedDocuments !== null">{{ t('datev.proof.logged', { count: details.loggedDocuments }) }}</template>
    </v-alert>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.summary') }}</v-card-title>
      <v-card-text>
        <v-table density="compact" class="mb-2">
          <tbody>
            <tr><th scope="row">{{ t('datev.export.period') }}</th><td>{{ formatDateRange(details.export.from, details.export.to, locale) }}</td></tr>
            <tr><th scope="row">{{ t('datev.proof.created') }}</th><td>{{ t('datev.proof.createdBy', { date: formatDateTime(details.export.createdAt, locale), user: userLabel(details.export.userName, t) }) }}</td></tr>
            <tr v-if="details.evidence"><th scope="row">{{ t('datev.proof.client') }}</th><td>{{ details.evidence.settings.consultantNumber }} / {{ details.evidence.settings.clientNumber }}</td></tr>
            <tr><th scope="row">{{ t('datev.export.documents') }}</th><td>{{ details.totals.documents }}</td></tr>
            <tr><th scope="row">{{ t('datev.export.count') }}</th><td>{{ details.totals.bookings }}</td></tr>
            <tr v-if="sums"><th scope="row">{{ t('datev.proof.sums') }}</th><td>{{ sums }}</td></tr>
          </tbody>
        </v-table>
        <div v-if="mayExport" class="d-flex flex-wrap ga-2">
          <v-btn color="primary" variant="tonal" :prepend-icon="mdiDownload" :href="protocolUrl('pdf')">{{ t('datev.proof.pdf') }}</v-btn>
          <v-btn v-if="!details.missing.includes('documents')" variant="tonal" :prepend-icon="mdiDownload" :href="protocolUrl('csv')">{{ t('datev.proof.csv') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.files') }}</v-card-title>
      <v-card-text>
        <p v-if="files.length === 0">{{ t('datev.proof.noFiles') }}</p>
        <v-table v-else density="compact">
          <thead>
            <tr>
              <th scope="col">{{ t('datev.proof.file') }}</th>
              <th scope="col" class="text-right">{{ t('datev.proof.size') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="file in files" :key="file.key">
              <td class="break">
                <a v-if="mayExport && details.files.length" :href="apiUrl(config, `/datev/runs/${details.export.runId}/download/${file.key}`)" :aria-label="t('datev.export.download', { name: file.name })">{{ file.name }}</a>
                <template v-else>{{ file.name }}</template>
                <br /><span class="text-caption">SHA-256 {{ file.sha256 }}</span>
              </td>
              <td class="text-right">{{ file.size === null ? t('datev.proof.unknown') : formatFileSize(file.size, numberLocale) }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <v-card v-if="details.evidence" class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.comparison') }}</v-card-title>
      <v-card-text>
        <p class="text-body-2">{{ t('datev.proof.comparisonHelp') }}</p>
        <v-table density="compact" class="mb-2">
          <thead>
            <tr>
              <th scope="col">{{ t('datev.proof.type') }}</th>
              <th scope="col" class="text-right">{{ t('datev.proof.inShop') }}</th>
              <th scope="col" class="text-right">{{ t('datev.proof.thisExport') }}</th>
              <th scope="col" class="text-right">{{ t('datev.proof.earlier') }}</th>
              <th scope="col" class="text-right">{{ t('datev.proof.rest') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in details.evidence.comparison" :key="`${row.type}|${row.name}|${row.currency}`">
              <td>{{ typeLabel(row.type, row.name) }}</td>
              <td class="text-right text-no-wrap">{{ amount(row.shop, row.currency) }}</td>
              <td class="text-right text-no-wrap">{{ amount(row.exported, row.currency) }}</td>
              <td class="text-right text-no-wrap">{{ amount(row.earlier, row.currency) }}</td>
              <td class="text-right text-no-wrap">{{ amount(row.rest, row.currency) }}</td>
            </tr>
          </tbody>
        </v-table>
        <v-alert :type="details.evidence.comparison.every((row) => row.balanced) ? 'success' : 'error'" variant="tonal" class="mb-2">
          {{ t(details.evidence.comparison.every((row) => row.balanced) ? 'datev.proof.balanced' : 'datev.proof.notBalanced') }}
        </v-alert>
        <v-alert v-if="numbers.missing > 0" type="warning" variant="tonal" class="mb-2">
          {{ t('datev.proof.gaps', { list: numbers.complete ? numbers.list : t('datev.proof.gapsMore', { list: numbers.list, count: numbers.missing }) }) }}
        </v-alert>
        <p v-else class="mb-1">{{ t('datev.proof.noGaps') }}</p>
        <p v-if="unchecked > 0" class="text-body-2">{{ t('datev.proof.unchecked', { count: unchecked }) }}</p>
        <template v-if="left.total > 0">
          <h3 class="mt-2">{{ t('datev.proof.left') }} ({{ left.total }})</h3>
          <v-table density="compact">
            <tbody>
              <tr v-for="item in left.data" :key="item.documentId">
                <td>{{ typeLabel(item.type, item.typeName) }} {{ item.number }}</td>
                <td>{{ formatDate(item.date, locale) }}</td>
                <td class="text-right text-no-wrap">{{ formatMoney((item.amountCents ?? 0) / 100, item.currency ?? '', numberLocale) }}</td>
                <td>{{ item.leftReason ? t(`datev.proof.leftReason.${item.leftReason}`) : '' }}</td>
              </tr>
            </tbody>
          </v-table>
          <p v-if="left.total > left.data.length" class="text-body-2">{{ t('datev.proof.cut', { count: left.data.length }) }}</p>
        </template>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.hints') }}</v-card-title>
      <v-card-text>
        <p>
          {{ t('datev.proof.hintCount', { count: details.evidence?.withMessages ?? details.withMessages ?? t('datev.proof.unknown') }) }}
          <template v-if="details.evidence?.notBooked?.positions">{{ t('datev.proof.notBooked', { positions: details.evidence.notBooked.positions, documents: details.evidence.notBooked.documents }) }}<template v-if="notBookedSum">{{ ` ${t('datev.proof.notBookedSum', { sum: notBookedSum })}` }}</template>{{ ' ' }}</template>
          <template v-if="details.evidence && details.evidence.missingPdfs !== null">{{ t('datev.proof.missingFiles', { pdfs: details.evidence.missingPdfs, xmls: details.evidence.missingEInvoices ?? 0 }) }}</template>
        </p>
        <v-table v-if="hints.data.length" density="compact">
          <tbody>
            <tr v-for="item in hints.data" :key="item.documentId">
              <td>{{ typeLabel(item.type, item.typeName) }} {{ item.number }}</td>
              <td><div v-for="(text, index) in item.warnings" :key="index">{{ messageText(item.warningCodes?.[index], text, locale, t, te) }}</div></td>
            </tr>
          </tbody>
        </v-table>
        <p v-if="hints.total > hints.data.length" class="text-body-2">{{ t('datev.proof.cut', { count: hints.data.length }) }}</p>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.history') }}</v-card-title>
      <v-card-text>
        <p v-if="details.export.unlockedAt" class="mb-1">{{ t('datev.proof.reversed', { date: formatDateTime(details.export.unlockedAt, locale), user: userLabel(details.export.unlockedBy ?? '', t), reason: details.export.unlockReason ?? '' }) }}</p>
        <p v-else-if="details.previousExports.length + details.laterExports.length + details.uncertainExports.length === 0" class="mb-1">{{ t('datev.proof.noHistory') }}</p>
        <p v-for="other in details.previousExports" :key="other.id" class="mb-1">
          <router-link :to="{ name: 'datev-export-detail', params: { id: other.id } }">{{ t('datev.proof.previous', { id: other.id }) }}</router-link>
          ({{ t('datev.proof.related', { count: other.documents, state: t(other.reversed ? 'datev.proof.isReversed' : 'datev.proof.valid') }) }})
        </p>
        <p v-for="other in details.laterExports" :key="other.id" class="mb-1">
          <router-link :to="{ name: 'datev-export-detail', params: { id: other.id } }">{{ t('datev.proof.later', { id: other.id }) }}</router-link>
          ({{ t('datev.proof.related', { count: other.documents, state: t(other.reversed ? 'datev.proof.isReversed' : 'datev.proof.valid') }) }})
        </p>
        <v-alert v-for="other in details.uncertainExports" :key="other.id" type="warning" variant="tonal" class="mb-2">
          {{ t('datev.proof.uncertain', { id: other.id, state: t(other.reversed ? 'datev.proof.isReversed' : 'datev.proof.valid') }) }}
          <router-link :to="{ name: 'datev-export-detail', params: { id: other.id } }">{{ t('datev.proof.title', { id: other.id }) }}</router-link>
        </v-alert>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.checkTitle') }}</v-card-title>
      <v-card-text>
        <p>{{ t('datev.proof.checkHelp') }}</p>
        <v-btn variant="tonal" :loading="checking" @click="runCheck">{{ t('datev.proof.check') }}</v-btn>
        <div aria-live="polite" class="mt-2">
          <v-alert v-if="checkError" type="error" variant="tonal">{{ checkError }}</v-alert>
          <v-alert v-else-if="check?.ok" type="success" variant="tonal">{{ t('datev.proof.checkOk', { documents: check.documents, files: check.files }) }}</v-alert>
          <v-alert v-else-if="check" type="warning" variant="tonal">
            <div v-for="(finding, index) in check.findings" :key="index">{{ t(`datev.proof.finding.${finding.code}`) }}<template v-if="finding.name">: {{ finding.name }}</template></div>
            <div v-if="check.more > 0">{{ t('datev.proof.checkMore', { count: check.more }) }}</div>
          </v-alert>
        </div>
      </v-card-text>
    </v-card>

    <v-card class="mb-4" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.confirmations') }}</v-card-title>
      <v-card-text>
        <p v-if="details.confirmations.length === 0">{{ t('datev.proof.noConfirmation') }}</p>
        <v-table v-else density="compact" class="mb-4">
          <thead>
            <tr>
              <th scope="col">{{ t('datev.proof.field.confirmedBy') }}</th>
              <th scope="col">{{ t('datev.proof.reported') }}</th>
              <th scope="col">{{ t('datev.proof.difference') }}</th>
              <th scope="col">{{ t('datev.proof.field.note') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in details.confirmations" :key="item.id">
              <td>{{ t('datev.proof.confirmedBy', { date: formatDate(item.confirmedOn, locale), by: item.confirmedBy }) }}<br /><span class="text-caption">{{ t('datev.proof.enteredBy', { user: userLabel(item.userName, t) }) }}</span></td>
              <td>
                <div v-if="item.countKind">{{ t(`datev.proof.kind.${item.countKind}`) }}: {{ item.count }}</div>
                <div v-if="item.sumKind && item.sumCents !== null">{{ t(`datev.proof.kind.${item.sumKind}`) }}: {{ euro(item.sumCents, numberLocale) }}</div>
              </td>
              <td>
                <div v-if="item.countKind" :class="{ 'text-error': item.countDifference }">{{ item.countDifference === null ? t('datev.proof.unknown') : item.countDifference === 0 ? t('datev.proof.noDifference') : signed(item.countDifference, String(item.countDifference)) }}</div>
                <div v-if="item.sumKind" :class="{ 'text-error': item.sumDifferenceCents }">{{ item.sumDifferenceCents === null ? t('datev.proof.unknown') : item.sumDifferenceCents === 0 ? t('datev.proof.noDifference') : signed(item.sumDifferenceCents, euro(item.sumDifferenceCents, numberLocale)) }}</div>
              </td>
              <td class="note">{{ item.note }}</td>
            </tr>
          </tbody>
        </v-table>
        <v-alert v-if="message" :type="message.type" variant="tonal" class="mb-2" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
        <form v-if="mayExport" novalidate @submit.prevent="confirm">
          <h3 class="mb-2">{{ t(details.confirmations.length ? 'datev.proof.correct' : 'datev.proof.add') }}</h3>
          <v-row dense>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.confirmedOn" type="date" :max="isoDate(new Date())" :label="t('datev.proof.field.confirmedOn')" :error-messages="fieldError('confirmedOn')" :aria-describedby="hintId('confirmedOn')" />
              <InfoHint :id="hintId('confirmedOn')" :label="t('datev.proof.field.confirmedOn')" :text="t('datev.proof.help.confirmedOn')" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.confirmedBy" maxlength="255" :label="t('datev.proof.field.confirmedBy')" :error-messages="fieldError('confirmedBy')" :aria-describedby="hintId('confirmedBy')" />
              <InfoHint :id="hintId('confirmedBy')" :label="t('datev.proof.field.confirmedBy')" :text="t('datev.proof.help.confirmedBy')" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-select v-model="form.countKind" :items="countKinds" :label="t('datev.proof.field.countKind')" :aria-describedby="hintId('countKind')" />
              <InfoHint :id="hintId('countKind')" :label="t('datev.proof.field.countKind')" :text="t('datev.proof.help.countKind')" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.count" inputmode="numeric" :label="t('datev.proof.field.count')" :error-messages="fieldError('count')" :aria-describedby="hintId('count')" />
              <InfoHint :id="hintId('count')" :label="t('datev.proof.field.count')" :text="t('datev.proof.help.count')" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-select v-model="form.sumKind" :items="sumKinds" :label="t('datev.proof.field.sumKind')" :aria-describedby="hintId('sumKind')" />
              <InfoHint :id="hintId('sumKind')" :label="t('datev.proof.field.sumKind')" :text="t('datev.proof.help.sumKind')" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-start ga-1">
              <v-text-field v-model="form.sum" :label="t('datev.proof.field.sumCents')" :error-messages="fieldError('sumCents')" :aria-describedby="hintId('sumCents')" />
              <InfoHint :id="hintId('sumCents')" :label="t('datev.proof.field.sumCents')" :text="t('datev.proof.help.sumCents')" />
            </v-col>
            <v-col cols="12" class="d-flex align-start ga-1">
              <v-textarea v-model="form.note" rows="2" maxlength="2000" :label="t('datev.proof.field.note')" :aria-describedby="hintId('note')" />
              <InfoHint :id="hintId('note')" :label="t('datev.proof.field.note')" :text="t('datev.proof.help.note')" />
            </v-col>
          </v-row>
          <v-btn type="submit" color="primary" variant="tonal" :loading="saving">{{ t('datev.proof.add') }}</v-btn>
        </form>
      </v-card-text>
    </v-card>

    <v-card class="mb-8" variant="outlined">
      <v-card-title tag="h2">{{ t('datev.proof.log') }}</v-card-title>
      <v-card-text>
        <DatevLogTable :entries="details.log" />
        <p v-if="details.logTotal > details.log.length" class="text-body-2">{{ t('datev.proof.logCut', { count: details.logTotal - details.log.length }) }}</p>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.break,
.note {
  overflow-wrap: anywhere;
}
.note {
  white-space: pre-line;
}
</style>
