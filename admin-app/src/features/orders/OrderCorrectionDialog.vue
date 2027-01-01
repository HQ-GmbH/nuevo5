<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Cancellation or credit note over the whole invoice or parts of it, as often as something is left: returns that arrive
// one after another. The API calculates all amounts and checks the limits again when the document is created.
import { mdiClose, mdiFileEyeOutline } from '@mdi/js';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDisplay } from 'vuetify';
import { ApiError } from '../../api/client';
import type { CorrectionInvoice, CorrectionOverview, CorrectionPosition, CorrectionProposal, OrderDocument } from '../../api/types/orders';
import InfoHint from '../../components/InfoHint.vue';
import { useDialogClose } from '../../composables/useDialogClose';
import { formatDate, formatMoney } from '../../format';
import { useSessionStore } from '../../stores/session';
import { blockedProblem, correctionPositions, correctionProblem, entryError, everythingOpen, hasEntries, isProduct, withdrawalEntries, type CorrectionEntries } from './corrections';
import { localDate } from './orders';

const PAUSE_MS = 300;

const props = defineProps<{ orderId: number; currency: string }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ created: [document: OrderDocument | null, items: OrderDocument[]] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const { smAndDown } = useDisplay();

const overview = ref<CorrectionOverview | null>(null);
const invoiceId = ref<number | null>(null);
const typeId = ref<number | null>(null);
const entries = ref<CorrectionEntries>({});
const displayDate = ref('');
const comment = ref('');
const proposal = ref<CorrectionProposal | null>(null);
const loading = ref(false);
const calculating = ref(false);
const previewing = ref(false);
const creating = ref(false);
const message = ref<string | null>(null);
const prefilled = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
let request = 0;

const invoice = computed<CorrectionInvoice | null>(() => overview.value?.invoices.find((item) => item.id === invoiceId.value) ?? null);
const type = computed(() => overview.value?.types.find((item) => item.id === typeId.value) ?? null);
const currency = computed(() => invoice.value?.currency || props.currency);
/** The positions do not add up to the amount: only the whole invoice, without a choice. */
const wholeOnly = computed(() => invoice.value?.problem === 'whole_only');
/** Without reliable positions nothing is possible until the cause is fixed. */
const blocked = computed(() => invoice.value !== null && invoice.value.positions.length === 0 && !wholeOnly.value);
const invoiceItems = computed(() => (overview.value?.invoices ?? []).map((item) => ({
  value: item.id,
  title: t('orderCorrection.invoiceItem', { number: item.number, date: formatDate(item.date, locale.value), amount: formatMoney(item.amount, item.currency ?? props.currency, locale.value) }),
})));
const scopes = computed(() => (overview.value?.withdrawals ?? []).filter((item) => item.scope.trim() !== ''));
const invalid = computed(() => invoice.value?.positions.some((position) => entryError(position, entries.value[position.position]) !== null) ?? false);
/** The choice is exactly what is left: then the API takes it as such, to the cent. */
const everything = computed(() => {
  const all = invoice.value === null ? {} : everythingOpen(invoice.value);
  return Object.entries(all).every(([position, value]) => Number(value) === Number((entries.value[Number(position)] ?? '').replace(',', '.') || (proposed(Number(position))?.toFixed(2) ?? '0')));
});
const ready = computed(() => invoice.value !== null && invoice.value.open && !blocked.value && typeId.value !== null && (wholeOnly.value || (proposal.value !== null && !invalid.value && !calculating.value)));

const { changed, close, onEscape, keep } = useDialogClose(open, () => [invoiceId.value, typeId.value, entries.value, displayDate.value, comment.value], () => creating.value);

function proposed(position: number): number | null {
  return proposal.value?.positions.find((item) => item.position === position)?.amount ?? null;
}

function errorText(position: CorrectionPosition): string[] {
  const error = entryError(position, entries.value[position.position]);
  return error === null ? [] : [t(`orderCorrection.error.${error}`)];
}

function money(amount: number): string {
  return formatMoney(amount, currency.value, locale.value);
}

/** As the browser shows the number of the field: with the decimal separator of the language. */
function decimals(amount: number): string {
  return amount.toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false });
}

function positionName(position: CorrectionPosition): string {
  return position.name || t(`orderCorrection.kind.${position.kind}`);
}

function selection(): Record<string, unknown> {
  return { invoiceId: invoice.value!.id, state: invoice.value!.state, positions: correctionPositions(invoice.value!, entries.value) };
}

function explain(error: unknown): string {
  return t(correctionProblem(error instanceof ApiError ? error.problem : null));
}

async function load(keepMessage = false): Promise<void> {
  loading.value = true;
  overview.value = null;
  proposal.value = null;
  if (!keepMessage) {
    message.value = null;
  }
  try {
    const answer = await session.api().get<CorrectionOverview>(`/orders/${props.orderId}/corrections`);
    overview.value = answer;
    invoiceId.value = (answer.invoices.find((item) => item.id === invoiceId.value && item.open) ?? answer.invoices.find((item) => item.open) ?? answer.invoices[0])?.id ?? null;
    typeId.value ??= answer.types[0]?.id ?? null;
    start();
  } catch (error) {
    message.value = error instanceof ApiError && error.status === 403 ? t('order.forbidden') : t('orderCorrection.problem.load');
  } finally {
    loading.value = false;
    keep();
  }
}

/** Entries for the invoice: the articles of an open withdrawal, otherwise nothing. */
function start(): void {
  const withdrawal = overview.value !== null && invoiceId.value !== null ? withdrawalEntries(overview.value, invoiceId.value) : null;
  entries.value = withdrawal?.entries ?? {};
  prefilled.value = withdrawal?.receivedAt ?? null;
  proposal.value = null;
}

function chooseInvoice(id: number): void {
  invoiceId.value = id;
  message.value = null;
  start();
}

function takeAll(): void {
  if (invoice.value !== null) {
    entries.value = everythingOpen(invoice.value);
  }
}

function takeOpen(position: CorrectionPosition): void {
  entries.value = { ...entries.value, [position.position]: isProduct(position) ? String(position.openQuantity) : position.openAmount.toFixed(2) };
}

async function calculate(): Promise<void> {
  request += 1;
  const current = request;
  if (invoice.value === null || wholeOnly.value || blocked.value || !invoice.value.open || invalid.value || !hasEntries(invoice.value, entries.value)) {
    proposal.value = null;
    calculating.value = false;
    return;
  }
  calculating.value = true;
  try {
    const answer = await session.api().post<CorrectionProposal>(`/orders/${props.orderId}/corrections/proposal`, selection());
    if (current === request) {
      proposal.value = answer;
      message.value = null;
    }
  } catch (error) {
    if (current === request) {
      proposal.value = null;
      message.value = explain(error);
      if (error instanceof ApiError && error.problem.code === 'correction_changed') {
        await load(true);
      }
    }
  } finally {
    if (current === request) {
      calculating.value = false;
    }
  }
}

watch(entries, () => {
  clearTimeout(timer);
  calculating.value = true;
  timer = setTimeout(() => void calculate(), PAUSE_MS);
}, { deep: true });
watch(open, (value) => {
  if (value) {
    invoiceId.value = null;
    typeId.value = null;
    comment.value = '';
    displayDate.value = localDate();
    void load();
  }
}, { immediate: true });
onBeforeUnmount(() => clearTimeout(timer));

function body(): Record<string, unknown> {
  return {
    typeId: typeId.value,
    ...(displayDate.value === '' ? {} : { displayDate: displayDate.value }),
    ...(comment.value.trim() === '' ? {} : { comment: comment.value }),
    ...(wholeOnly.value ? { taxFree: false, invoiceNumber: invoice.value!.number } : { ...selection(), ...(everything.value ? { everything: true, positions: [] } : {}) }),
  };
}

/** As a file: the page may not show PDFs in a frame (Content-Security-Policy). */
async function preview(): Promise<void> {
  previewing.value = true;
  message.value = null;
  try {
    const query = new URLSearchParams(Object.entries(body()).map(([name, value]) => [name, name === 'taxFree' ? '0' : String(value)]));
    const pdf = wholeOnly.value
      ? await session.api().download('GET', `/orders/${props.orderId}/documents/preview?${query.toString()}`)
      : await session.api().download('POST', `/orders/${props.orderId}/corrections/preview`, body());
    const url = URL.createObjectURL(pdf);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${t('orderCorrection.previewFile')}.pdf`;
    link.click();
    // not at once: the browser still reads the file
    setTimeout(() => URL.revokeObjectURL(url), 60_000);
  } catch (error) {
    message.value = explain(error);
  } finally {
    previewing.value = false;
  }
}

async function create(): Promise<void> {
  if (!ready.value || creating.value) {
    return;
  }
  creating.value = true;
  message.value = null;
  try {
    const result = await session.api().post<{ document: OrderDocument | null; items: OrderDocument[] }>(`/orders/${props.orderId}/${wholeOnly.value ? 'documents' : 'corrections'}`, body());
    open.value = false;
    emit('created', result.document, result.items);
  } catch (error) {
    message.value = explain(error);
    if (error instanceof ApiError && error.status === 409) {
      await load(true);
    }
  } finally {
    creating.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="1040" :fullscreen="smAndDown" scrollable :persistent="changed" :aria-label="t('orderCorrection.title')" @update:model-value="close()" @keydown.esc.stop="onEscape">
    <v-card>
      <div class="correction-head">
        <div class="d-flex align-center ga-2">
          <h2 class="flex-grow-1">{{ t('orderCorrection.title') }}</h2>
          <v-btn :icon="mdiClose" variant="text" size="small" :aria-label="t('orderCorrection.close')" :disabled="creating" @click="close()" />
        </div>
        <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mt-2" role="alert">{{ message }}</v-alert>
      </div>
      <v-divider />
      <v-card-text class="pt-4">
        <v-progress-linear v-if="loading" indeterminate class="mb-4" />
        <v-alert v-if="overview && !invoice" type="info" variant="tonal">{{ t('orderDocument.noInvoice') }}</v-alert>
        <template v-if="overview && invoice">
          <div class="correction-fields">
            <div class="correction-field">
              <v-select
                :model-value="typeId"
                :items="overview.types"
                item-title="name"
                item-value="id"
                :label="t('orderCorrection.type')"
                :hint="type?.nextNumber ? t('orderCorrection.nextNumber', { number: type.nextNumber }) : t('orderDocument.noNumber')"
                persistent-hint
                aria-describedby="correction-hint-type"
                :disabled="creating"
                @update:model-value="typeId = $event"
              />
              <InfoHint id="correction-hint-type" :label="t('orderCorrection.type')" :text="t('orderCorrection.help.type')" />
            </div>
            <div class="correction-field">
              <v-select
                :model-value="invoiceId"
                :items="invoiceItems"
                :label="t('orderCorrection.invoice')"
                :readonly="invoiceItems.length < 2"
                :hint="invoice.openAmount === null ? undefined : t('orderCorrection.openOf', { amount: money(invoice.openAmount) })"
                persistent-hint
                aria-describedby="correction-hint-invoice"
                :disabled="creating"
                @update:model-value="chooseInvoice"
              />
              <InfoHint id="correction-hint-invoice" :label="t('orderCorrection.invoice')" :text="t('orderCorrection.help.invoice')" />
            </div>
          </div>

          <p v-if="invoice.corrections.length > 0" class="mt-3 mb-0 text-body-2">
            {{ t('orderCorrection.existing', { numbers: invoice.corrections.map((item) => `${item.number} (${formatDate(item.date, locale)})`).join(', ') }) }}
          </p>
          <v-alert v-if="!invoice.open && !blocked" type="info" variant="tonal" density="compact" class="mt-3">{{ t('orderCorrection.problem.nothingLeft') }}</v-alert>
          <v-alert v-else-if="blocked" type="warning" variant="tonal" density="compact" class="mt-3">
            {{ t(blockedProblem(invoice.problem)) }}
          </v-alert>
          <v-alert v-else-if="wholeOnly" type="info" variant="tonal" density="compact" class="mt-3">{{ t('orderCorrection.wholeOnly') }}</v-alert>
          <template v-else>
            <v-alert v-if="prefilled" type="info" variant="tonal" density="compact" class="mt-3" role="status">{{ t('orderCorrection.prefilled', { date: formatDate(prefilled, locale) }) }}</v-alert>
            <v-alert v-for="item in scopes" :key="item.id" type="info" variant="tonal" density="compact" class="mt-3 correction-scope">{{ t('orderCorrection.withdrawalText', { date: formatDate(item.receivedAt, locale), text: item.scope }) }}</v-alert>
            <v-alert v-if="invoice.derived" type="info" variant="tonal" density="compact" class="mt-3">{{ t('orderCorrection.derived') }}</v-alert>

            <div class="d-flex flex-wrap align-center ga-2 mt-4 mb-2">
              <h3 class="flex-grow-1 ma-0">{{ t('orderCorrection.positions') }}</h3>
              <v-btn variant="tonal" size="small" :disabled="creating" @click="takeAll()">{{ t('orderCorrection.takeAll') }}</v-btn>
            </div>
            <p class="text-caption text-medium-emphasis mb-2">{{ t(invoice.net ? 'orderCorrection.netNote' : 'orderCorrection.grossNote') }}</p>
            <div role="table" :aria-label="t('orderCorrection.positions')" class="lines">
              <div role="row" class="line line--head">
                <span role="columnheader">{{ t('orderCorrection.position') }}</span>
                <span role="columnheader">{{ t('orderCorrection.invoiced') }}</span>
                <span role="columnheader">{{ t('orderCorrection.corrected') }}</span>
                <span role="columnheader">{{ t('orderCorrection.open') }}</span>
                <span role="columnheader">{{ t('orderCorrection.now') }}</span>
                <span role="columnheader">{{ t('orderCorrection.amount') }}</span>
              </div>
              <div v-for="position in invoice.positions" :key="position.position" role="row" class="line">
                <span role="cell" class="line__name">
                  {{ positionName(position) }}
                  <small class="text-medium-emphasis d-block">{{ [position.number, t('orderCorrection.tax', { rate: position.taxRate.toLocaleString(locale) })].filter(Boolean).join(' · ') }}</small>
                </span>
                <span role="cell" class="line__fact" :data-label="t('orderCorrection.invoiced')">{{ isProduct(position) ? position.quantity : money(position.amount) }}</span>
                <span role="cell" class="line__fact" :data-label="t('orderCorrection.corrected')">{{ isProduct(position) ? position.quantity - position.openQuantity : money(position.amount - position.openAmount) }}</span>
                <span role="cell" class="line__fact" :data-label="t('orderCorrection.open')">{{ isProduct(position) ? position.openQuantity : money(position.openAmount) }}</span>
                <span role="cell" class="line__now" :data-label="t('orderCorrection.now')">
                  <v-text-field
                    v-model="entries[position.position]"
                    type="number"
                    :inputmode="isProduct(position) ? 'numeric' : 'decimal'"
                    :step="isProduct(position) ? 1 : 0.01"
                    :min="isProduct(position) ? 0 : Math.min(0, position.openAmount)"
                    :max="isProduct(position) ? position.openQuantity : Math.max(0, position.openAmount)"
                    :placeholder="isProduct(position) ? '0' : decimals(proposed(position.position) ?? 0)"
                    persistent-placeholder
                    density="compact"
                    hide-details="auto"
                    :error-messages="errorText(position)"
                    :disabled="creating || (isProduct(position) ? position.openQuantity === 0 : position.openAmount === 0)"
                    :aria-label="t(isProduct(position) ? 'orderCorrection.quantityOf' : 'orderCorrection.amountOf', { name: positionName(position) })"
                  />
                  <v-btn
                    size="small"
                    variant="text"
                    :disabled="creating || (isProduct(position) ? position.openQuantity === 0 : position.openAmount === 0)"
                    :aria-label="t('orderCorrection.allOf', { name: positionName(position) })"
                    @click="takeOpen(position)"
                  >
                    {{ t('orderCorrection.all') }}
                  </v-btn>
                </span>
                <span role="cell" class="line__amount" :data-label="t('orderCorrection.amount')">{{ money(proposed(position.position) ?? 0) }}</span>
              </div>
            </div>
            <p class="text-caption text-medium-emphasis mt-2">{{ t('orderCorrection.proposalNote') }}</p>

            <dl class="sums" aria-live="polite" :aria-busy="calculating">
              <dt>{{ t('orderCorrection.net') }}</dt>
              <dd>{{ money(proposal?.net ?? 0) }}</dd>
              <template v-for="tax in proposal?.taxes ?? []" :key="tax.rate">
                <dt v-if="tax.rate > 0">{{ t('orderCorrection.tax', { rate: tax.rate.toLocaleString(locale) }) }}</dt>
                <dd v-if="tax.rate > 0">{{ money(tax.tax) }}</dd>
              </template>
              <dt class="sums__total">{{ t('orderCorrection.total') }}</dt>
              <dd class="sums__total">{{ money(proposal?.gross ?? 0) }}</dd>
              <dt>{{ t('orderCorrection.left') }}</dt>
              <dd>{{ money(proposal?.left ?? invoice.openAmount ?? 0) }}</dd>
            </dl>
          </template>

          <template v-if="invoice.open && !blocked">
            <div class="correction-fields mt-4">
              <div class="correction-field">
                <v-text-field v-model="displayDate" type="date" :label="t('orderDocument.displayDate')" hide-details="auto" aria-describedby="correction-hint-date" :disabled="creating" />
                <InfoHint id="correction-hint-date" :label="t('orderDocument.displayDate')" :text="t('orderCorrection.help.date')" />
              </div>
              <div class="correction-field">
                <v-textarea v-model="comment" :label="t('orderDocument.comment')" rows="1" auto-grow maxlength="5000" hide-details="auto" aria-describedby="correction-hint-comment" :disabled="creating" />
                <InfoHint id="correction-hint-comment" :label="t('orderDocument.comment')" :text="t('orderCorrection.help.comment')" />
              </div>
            </div>
            <v-alert type="info" variant="tonal" density="compact" class="mt-4">{{ t('orderCorrection.notAutomatic') }}</v-alert>
          </template>
        </template>
      </v-card-text>
      <v-divider />
      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn variant="text" :disabled="creating" @click="close()">{{ t('customers.cancel') }}</v-btn>
        <v-btn variant="tonal" :prepend-icon="mdiFileEyeOutline" :loading="previewing" :disabled="!ready || creating" @click="preview()">{{ t('orderCorrection.preview') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="creating" :disabled="!ready" @click="create()">{{ t('orderCorrection.create') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.correction-head {
  padding: 12px 12px 12px 24px;
}
.correction-head h2 {
  margin: 0;
}
.correction-scope {
  white-space: pre-line;
}
.correction-fields {
  display: grid;
  gap: 12px 16px;
  grid-template-columns: repeat(auto-fit, minmax(min(300px, 100%), 1fr));
  align-items: start;
}
.correction-field {
  display: flex;
  gap: 4px;
  align-items: flex-start;
}
.correction-field > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}
.line {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 90px 90px 90px 190px 100px;
  gap: 8px;
  align-items: center;
  padding: 6px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.line > :not(:first-child) {
  text-align: end;
}
.line--head {
  font-size: 0.75rem;
  font-weight: 600;
}
.line--head > :nth-child(5) {
  text-align: start;
}
.line__name {
  overflow-wrap: anywhere;
}
.line__now {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.line__now :deep(input) {
  text-align: end;
}
.sums {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 4px 24px;
  margin: 12px 0 0 auto;
  max-width: 420px;
}
.sums dd {
  margin: 0;
  text-align: end;
}
.sums__total {
  font-weight: 600;
}
@media (max-width: 959px) {
  .line--head {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
  }
  .line {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    padding: 12px 0;
  }
  .line__name {
    grid-column: 1 / -1;
  }
  .line > .line__fact {
    text-align: start;
  }
  .line__now {
    grid-column: 1 / 3;
    flex-wrap: wrap;
  }
  .line__now > :first-child {
    flex: 1 1 0;
  }
  .line__now::before {
    flex: 0 0 100%;
    text-align: start;
  }
  .line__now::before,
  .line__fact::before,
  .line__amount::before {
    content: attr(data-label);
    display: block;
    font-size: 0.75rem;
    opacity: var(--v-medium-emphasis-opacity);
  }
}
</style>
