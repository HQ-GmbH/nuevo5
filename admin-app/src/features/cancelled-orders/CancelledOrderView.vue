<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One cancelled order: customer, positions, mails to the customer, converting and deleting.
import { mdiDeleteOutline, mdiDotsVertical, mdiEmailOutline, mdiTicketPercentOutline } from '@mdi/js';
import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { CancelledOrderDetail, ContactType } from '../../api/types/cancelled-orders';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { formatDateTime, formatMoney, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { customerName, shopName } from './cancelledOrders';
import ContactDialog from './ContactDialog.vue';
import ConvertDialog from './ConvertDialog.vue';

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const { shops } = useShops();

const data = ref<CancelledOrderDetail | null>(null);
const loading = ref(false);
const loadError = ref<string | null>(null);
const message = ref<string | null>(null);
/** Number of the regular order this one has become */
const converted = ref<{ id: number; number: string } | null>(null);
const convertOpen = ref(false);
const contactOpen = ref(false);
const contactType = ref<ContactType>('question');

const time = computed(() => (data.value?.orderTime ? formatDateTime(data.value.orderTime, locale.value) : t('cancelledOrders.noTime')));
const title = computed(() => (data.value ? t('cancelledOrders.detailHeading', { time: time.value }) : t('cancelledOrders.single')));
const mayContact = computed(() => session.can('canceledorder', 'update'));
const mayConvert = computed(() => session.can('order', 'update'));
const deviceText = computed(() => {
  const name = data.value?.deviceType ?? '';
  return te(`cancelledOrders.device.${name}`) ? t(`cancelledOrders.device.${name}`) : name;
});
const money = (value: number): string => formatMoney(value, data.value?.currency ?? '', locale.value);

async function load(): Promise<void> {
  const { id } = props;
  loading.value = true;
  loadError.value = null;
  try {
    const answer = await session.api().get<CancelledOrderDetail>(`/orders/cancelled/${id}`);
    if (id === props.id) {
      data.value = answer;
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (id === props.id) {
      data.value = null;
      loadError.value = t(error.status === 404 ? 'cancelledOrders.gone' : problemKey(error.problem));
    }
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, () => {
  data.value = null;
  message.value = null;
  converted.value = null;
  void load();
}, { immediate: true });

function contact(type: ContactType): void {
  contactType.value = type;
  message.value = null;
  contactOpen.value = true;
}
/** The button that opened the dialog is gone after sending or converting; the keyboard goes on at the result. */
const result = ref<HTMLElement | null>(null);
async function focusResult(): Promise<void> {
  await nextTick();
  // in the middle, because the head of the page covers what is at the top
  result.value?.scrollIntoView({ block: 'center' });
  result.value?.focus({ preventScroll: true });
}
async function sent(): Promise<void> {
  message.value = t(`cancelledOrders.contact.sent.${contactType.value}`);
  await load();
  await focusResult();
}
async function done(order: { id: number; number: string }): Promise<void> {
  message.value = null;
  converted.value = order;
  await nextTick();
  await focusResult();
}

const { remove, busy, error: deleteError } = useDelete({
  type: 'cancelled-order',
  path: (id) => `/orders/cancelled/${id}`,
  text: () => [t('cancelledOrders.delete.text'), ...(data.value?.transactionId ? [t('cancelledOrders.transactionWarning')] : [])].join(' '),
  problemKey: (problem) => (problem.code === 'accounting_documents' ? 'cancelledOrders.delete.documents' : problem.status === 404 ? 'cancelledOrders.gone' : null),
  done: () => void router.push({ name: 'cancelled-orders' }),
});
</script>

<template>
  <PageHeader :title="title">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'cancelled-orders' }">{{ t('cancelledOrders.backToList') }}</v-btn>
      <v-menu v-if="data && !converted && session.can('canceledorder', 'delete')">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" variant="text" :append-icon="mdiDotsVertical" :loading="busy">{{ t('cancelledOrders.more') }}</v-btn>
        </template>
        <v-list>
          <v-list-item :prepend-icon="mdiDeleteOutline" base-color="error" :title="t('cancelledOrders.delete.action')" @click="remove(data.id, title)" />
        </v-list>
      </v-menu>
      <v-btn v-if="data && !converted && mayConvert" color="primary" variant="flat" :disabled="data.customer === null" @click="convertOpen = true">{{ t('cancelledOrders.convert') }}</v-btn>
    </template>
  </PageHeader>

  <div ref="result" tabindex="-1">
    <v-alert v-if="converted" type="success" variant="tonal" class="mb-4" role="status">
      {{ t('cancelledOrders.converted', { number: converted.number }) }}
      <router-link v-if="session.can('order', 'read')" :to="{ name: 'order', params: { id: String(converted.id) } }">{{ t('cancelledOrders.openOrder') }}</router-link>
    </v-alert>
    <v-alert v-if="message" type="success" variant="tonal" density="compact" class="mb-4" role="status">{{ message }}</v-alert>
  </div>
  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ deleteError }}</v-alert>
  <v-progress-linear v-if="loading && data === null" indeterminate :aria-label="t('cancelledOrders.single')" />

  <template v-if="data">
    <v-alert v-if="data.running && !converted" type="info" variant="tonal" density="compact" class="mb-4">{{ t('cancelledOrders.running') }}</v-alert>
    <v-alert v-if="data.customer === null" type="info" variant="tonal" density="compact" class="mb-4">{{ t('cancelledOrders.customerMissing') }}</v-alert>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('cancelledOrders.section.order') }}</v-card-title>
      <v-card-text>
        <dl class="facts">
          <div>
            <dt>{{ t('cancelledOrders.column.customer') }}</dt>
            <dd>
              <template v-if="data.customer">
                <router-link v-if="session.can('customer', 'detail')" :to="{ name: 'customer', params: { id: String(data.customer.id) } }">{{ customerName(data.customer) }}</router-link>
                <template v-else>{{ customerName(data.customer) }}</template>
                <span class="d-block">{{ data.customer.email }}</span>
              </template>
              <template v-else>{{ t('cancelledOrders.noCustomer') }}</template>
            </dd>
          </div>
          <div><dt>{{ t('cancelledOrders.column.amount') }}</dt><dd>{{ money(data.invoiceAmount) }}</dd></div>
          <div><dt>{{ t('cancelledOrders.column.payment') }}</dt><dd>{{ data.payment?.name ?? '–' }}</dd></div>
          <div v-if="data.transactionId">
            <dt>{{ t('cancelledOrders.column.transaction') }} <InfoHint id="cancelled-transaction" :label="t('cancelledOrders.column.transaction')" :text="t('cancelledOrders.transactionWarning')" /></dt>
            <dd class="long">{{ data.transactionId }}</dd>
          </div>
          <div><dt>{{ t('cancelledOrders.column.shop') }}</dt><dd>{{ shopName(data.shop, shops) || '–' }}</dd></div>
          <div v-if="data.deviceType"><dt>{{ t('cancelledOrders.column.device') }}</dt><dd>{{ deviceText }}</dd></div>
          <div v-if="data.customerComment"><dt>{{ t('cancelledOrders.customerComment') }}</dt><dd class="long">{{ data.customerComment }}</dd></div>
          <div v-if="data.comment"><dt>{{ t('cancelledOrders.comment') }}</dt><dd class="long">{{ data.comment }}</dd></div>
        </dl>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('cancelledOrders.section.items') }}</v-card-title>
      <v-table density="compact">
        <thead>
          <tr>
            <th scope="col">{{ t('cancelledOrders.item.name') }}</th>
            <th scope="col">{{ t('cancelledOrders.item.number') }}</th>
            <th scope="col" class="text-end">{{ t('cancelledOrders.item.quantity') }}</th>
            <th scope="col" class="text-end">{{ t(data.net ? 'cancelledOrders.item.priceNet' : 'cancelledOrders.item.price') }}</th>
            <th scope="col" class="text-end">{{ t('cancelledOrders.item.total') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in data.items" :key="item.id">
            <td>
              <router-link v-if="item.articleId !== null && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(item.articleId) } }">{{ item.name }}</router-link>
              <template v-else>{{ item.name }}</template>
            </td>
            <td>{{ item.number }}</td>
            <td class="text-end">{{ formatNumber(item.quantity, 0, locale) }}</td>
            <td class="text-end">{{ money(item.price) }}</td>
            <td class="text-end">{{ money(item.total) }}</td>
          </tr>
          <tr v-if="data.items.length === 0"><td colspan="5">{{ t('cancelledOrders.item.none') }}</td></tr>
          <tr v-if="data.shipping > 0">
            <td colspan="4">{{ t('cancelledOrders.item.shipping') }}</td>
            <td class="text-end">{{ money(data.shipping) }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <v-card v-if="data.customer && !converted" tag="section">
      <v-card-title tag="h2">{{ t('cancelledOrders.section.contact') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('cancelledOrders.contact.consentNote') }}</p>
        <p class="mb-3">{{ t('cancelledOrders.contact.already') }}: <strong>{{ t(`cancelledOrders.contact.state.${data.contact}`) }}</strong></p>
        <p v-if="data.otherContactedOrders > 0" class="mb-3">{{ t('cancelledOrders.contact.other', data.otherContactedOrders) }}</p>
        <div v-if="mayContact" class="d-flex flex-wrap ga-2">
          <v-btn v-if="data.possibleContacts.includes('question')" variant="outlined" :prepend-icon="mdiEmailOutline" @click="contact('question')">{{ t('cancelledOrders.contact.action.question') }}</v-btn>
          <v-btn v-if="data.possibleContacts.includes('voucher')" variant="outlined" :prepend-icon="mdiTicketPercentOutline" @click="contact('voucher')">{{ t('cancelledOrders.contact.action.voucher') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>

    <ConvertDialog v-model:open="convertOpen" :order="data" @converted="done" @gone="load" />
    <ContactDialog v-model:open="contactOpen" :order="data" :type="contactType" @sent="sent" />
  </template>
</template>

<style scoped>
.facts {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(240px, 100%), 1fr));
  gap: 16px;
}
.facts dt {
  font-weight: 700;
}
.facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.long {
  white-space: pre-wrap;
}
</style>
