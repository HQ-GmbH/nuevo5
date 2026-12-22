<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Order of all payment methods in the checkout, saved in one request (PUT /v1/payment-methods/order).
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ListPage } from '../../api/types/common';
import type { PaymentMethodListItem } from '../../api/types/payment-methods';
import SortableList from '../../components/SortableList.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const items = ref<PaymentMethodListItem[]>([]);
const busy = ref(false);
const loaded = ref(false);
const error = ref<string | null>(null);

function fail(reason: unknown): void {
  if (!(reason instanceof ApiError)) {
    throw reason;
  }
  error.value = t(problemKey(reason.problem));
}

async function load(): Promise<void> {
  busy.value = true;
  loaded.value = false;
  try {
    // the order of the shop, whatever the list on the page shows
    const all: PaymentMethodListItem[] = [];
    let next: string | null | undefined = null;
    do {
      const query: string = new URLSearchParams({ limit: '500', sort: 'position,name', ...(next ? { after: next } : {}) }).toString();
      const page: ListPage<PaymentMethodListItem> = await session.api().get<ListPage<PaymentMethodListItem>>(`/payment-methods?${query}`);
      all.push(...page.data);
      next = page.meta.next;
    } while (next);
    items.value = all;
    loaded.value = true;
  } catch (reason) {
    fail(reason);
  } finally {
    busy.value = false;
  }
}
watch(open, (value) => {
  if (value) {
    error.value = null;
    void load();
  }
});

async function save(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    await session.api().put('/payment-methods/order', { ids: items.value.map((item) => item.id) });
    open.value = false;
    emit('saved');
  } catch (reason) {
    if (reason instanceof ApiError && reason.problem.code === 'changed') {
      await load();
      error.value = t('payment.order.changed');
    } else {
      fail(reason);
    }
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :aria-label="t('payment.order.title')">
    <v-card>
      <v-card-title tag="h2" class="text-wrap">{{ t('payment.order.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-3">{{ t('payment.order.text') }}</p>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
        <v-progress-linear v-if="busy" indeterminate :aria-label="t('payment.order.title')" />
        <SortableList v-if="loaded" v-model:items="items" item-key="id" :item-label="(item) => item.description || item.name" :label="t('payment.order.title')" :disabled="busy">
          <template #item="{ item }">
            <span>{{ item.description || item.name }}</span>
            <span v-if="!item.active" class="text-body-2 text-medium-emphasis ml-2">{{ t('payment.order.inactive') }}</span>
          </template>
        </SortableList>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('payment.order.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="busy" :disabled="!loaded" @click="save">{{ t('payment.order.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
