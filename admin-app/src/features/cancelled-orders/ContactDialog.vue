<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shows the mail to the customer of a cancelled order before it is sent. Sending needs the confirmation that the customer
// has agreed to such mails; the shop cannot know it (docs/backend/cancelled-orders.md).
import { mdiSend } from '@mdi/js';
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CancelledOrderDetail, ContactPreview, ContactType, ContactVoucher } from '../../api/types/cancelled-orders';
import InfoHint from '../../components/InfoHint.vue';
import SandboxPreview from '../../components/SandboxPreview.vue';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { contactError, voucherTitle } from './cancelledOrders';

const props = defineProps<{ order: CancelledOrderDetail; type: ContactType }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ sent: [] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
returnFocus(open);
const id = useId();

const vouchers = ref<ContactVoucher[] | null>(null);
const currency = ref('');
const voucherId = ref<number | null>(null);
const preview = ref<ContactPreview | null>(null);
const consent = ref(false);
const loading = ref(false);
const sending = ref(false);
const problem = ref<string | null>(null);
const cancelButton = ref<{ $el: HTMLElement } | null>(null);

const items = computed(() => (vouchers.value ?? []).map((voucher) => ({ value: voucher.id, title: voucherTitle(voucher, currency.value, locale.value, t) })));
const chosen = computed(() => vouchers.value?.find((voucher) => voucher.id === voucherId.value) ?? null);
const body = computed(() => (props.type === 'voucher' ? { type: props.type, voucherId: voucherId.value } : { type: props.type }));
const ready = computed(() => consent.value && preview.value !== null && preview.value.error === null && !loading.value);

let request = 0;
async function attempt(work: () => Promise<void>, busy: typeof loading): Promise<void> {
  busy.value = true;
  problem.value = null;
  try {
    await work();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    problem.value = t(contactError(error.problem) ?? problemKey(error.problem));
  } finally {
    busy.value = false;
  }
}

async function loadPreview(): Promise<void> {
  const current = ++request;
  preview.value = null;
  if (props.type === 'voucher' && voucherId.value === null) {
    return;
  }
  await attempt(async () => {
    const answer = await session.api().post<ContactPreview>(`/orders/cancelled/${props.order.id}/contact/preview`, body.value);
    if (current === request) {
      preview.value = answer;
    }
  }, loading);
}

watch(open, (value) => {
  request += 1;
  if (!value) {
    return;
  }
  vouchers.value = null;
  voucherId.value = null;
  preview.value = null;
  consent.value = false;
  problem.value = null;
  if (props.type === 'question') {
    void loadPreview();
    return;
  }
  void attempt(async () => {
    const answer = await session.api().get<{ data: ContactVoucher[]; currency: string }>(`/orders/cancelled/${props.order.id}/vouchers`);
    vouchers.value = answer.data;
    currency.value = answer.currency;
  }, loading).then(() => {
    // Only one to choose from: no need to choose
    if (vouchers.value?.length === 1) {
      voucherId.value = vouchers.value[0]?.id ?? null;
    }
  });
}, { immediate: true });
watch(voucherId, (value) => {
  if (value !== null) {
    void loadPreview();
  }
});

/** The question has no field to start with: as in every dialog with consequences, "cancel" comes first. */
function focusCancel(): void {
  if (props.type === 'question') {
    void nextTick(() => cancelButton.value?.$el.focus());
  }
}
function close(): void {
  if (!sending.value) {
    open.value = false;
  }
}
async function send(): Promise<void> {
  if (!ready.value || sending.value) {
    return;
  }
  await attempt(async () => {
    await session.api().post(`/orders/cancelled/${props.order.id}/contact`, { ...body.value, consent: true });
    open.value = false;
    emit('sent');
  }, sending);
}
</script>

<template>
  <!-- persistent: while the dialog opens, a click would go to the page behind -->
  <v-dialog :model-value="open" persistent max-width="760" scrollable :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }" @after-enter="focusCancel">
    <v-card @keydown.esc.stop="close">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t(`cancelledOrders.contact.action.${type}`) }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t(`cancelledOrders.contact.text.${type}`) }}</p>
        <v-alert v-if="order.running" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('cancelledOrders.running') }}</v-alert>
        <v-alert v-if="order.otherContactedOrders > 0" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('cancelledOrders.contact.other', order.otherContactedOrders) }}</v-alert>

        <template v-if="type === 'voucher' && vouchers !== null">
          <v-alert v-if="vouchers.length === 0" type="info" variant="tonal" density="compact" class="mb-3">
            {{ t('cancelledOrders.contact.noVouchers') }}
            <router-link v-if="session.can('voucher', 'read')" :to="{ name: 'vouchers' }">{{ t('cancelledOrders.contact.openVouchers') }}</router-link>
          </v-alert>
          <div v-else class="with-hint mb-3">
            <v-select v-model="voucherId" :items="items" :label="t('cancelledOrders.contact.voucher')" :aria-describedby="`${id}-voucher`" :disabled="sending" hide-details variant="outlined" density="compact" autofocus />
            <InfoHint :id="`${id}-voucher`" :label="t('cancelledOrders.contact.voucher')" :text="t('cancelledOrders.contact.voucherHint')" />
          </div>
          <p v-if="chosen && !chosen.free" class="mb-3">{{ t('cancelledOrders.contact.reserved') }}</p>
        </template>

        <v-progress-linear v-if="loading" indeterminate :aria-label="t('cancelledOrders.contact.loading')" />
        <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ problem }}</v-alert>
        <template v-if="preview">
          <v-alert v-if="preview.error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ t('cancelledOrders.contact.broken', { message: preview.error.message }) }}</v-alert>
          <template v-else>
            <dl class="head mb-3">
              <dt>{{ t('cancelledOrders.contact.to') }}</dt><dd>{{ preview.to }}</dd>
              <dt>{{ t('cancelledOrders.contact.from') }}</dt><dd>{{ preview.fromName }} &lt;{{ preview.fromMail }}&gt;</dd>
              <dt>{{ t('cancelledOrders.contact.subject') }}</dt><dd>{{ preview.subject }}</dd>
            </dl>
            <v-alert v-if="preview.fixedDetails.length > 0" type="warning" variant="tonal" density="compact" class="mb-3">
              {{ t(`cancelledOrders.contact.fixed.${type}`, { details: preview.fixedDetails.join(', ') }) }}
              <router-link v-if="session.can('mail', 'read')" :to="{ name: 'mail-templates' }">{{ t('cancelledOrders.contact.openTemplates') }}</router-link>
            </v-alert>
            <p v-if="type === 'voucher'" class="mb-2 text-body-2">{{ t('cancelledOrders.contact.exampleCode') }}</p>
            <SandboxPreview v-if="preview.html !== null" :html="preview.html" :title="t('cancelledOrders.contact.preview')" :height="300" :devices="false" />
            <pre v-else class="plain" tabindex="0" role="region" :aria-label="t('cancelledOrders.contact.preview')">{{ preview.text }}</pre>
            <div class="with-hint mt-3">
              <v-checkbox v-model="consent" :label="t('cancelledOrders.contact.consent')" :aria-describedby="`${id}-consent`" :disabled="sending" hide-details density="compact" />
              <InfoHint :id="`${id}-consent`" :label="t('cancelledOrders.contact.consent')" :text="t('cancelledOrders.contact.consentHint')" />
            </div>
          </template>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn ref="cancelButton" variant="outlined" :disabled="sending" @click="close">{{ t('cancelledOrders.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :prepend-icon="mdiSend" :loading="sending" :disabled="!ready" @click="send">{{ t('cancelledOrders.contact.send') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.with-hint {
  display: flex;
  align-items: center;
  gap: 4px;
}
.with-hint > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}
.head {
  display: grid;
  grid-template-columns: minmax(0, max-content) minmax(0, 1fr);
  gap: 4px 16px;
}
.head dt {
  font-weight: 700;
}
.head dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.plain {
  max-height: 300px;
  overflow: auto;
  white-space: pre-wrap;
  font: inherit;
}
</style>
