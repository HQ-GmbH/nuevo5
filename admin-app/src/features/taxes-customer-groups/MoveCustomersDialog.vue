<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Moves all customers of a customer group to another one, step by step with progress. Closing is possible only between
// the runs; what has been moved stays moved.
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { CustomerGroup, MoveStep } from '../../api/types/taxes-customer-groups';
import EntityField from '../../components/EntityField.vue';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { moveCustomers, type MoveResult } from './groups';

const props = defineProps<{ group: CustomerGroup }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ moved: [] }>();
const { t } = useI18n();
const session = useSessionStore();

const targetId = ref<number | null>(null);
const targetError = ref('');
const running = ref(false);
const done = ref(0);
const total = ref(0);
const result = ref<MoveResult | null>(null);
const failed = ref(false);
const MAX_NAMES = 20;

watch(open, (value) => {
  if (value) {
    targetId.value = null;
    targetError.value = '';
    result.value = null;
    failed.value = false;
  }
});

async function run(): Promise<void> {
  if (targetId.value === null || targetId.value === props.group.id) {
    targetError.value = t('customerGroups.moveOther');
    return;
  }
  targetError.value = '';
  failed.value = false;
  result.value = null;
  running.value = true;
  done.value = 0;
  total.value = props.group.customerCount;
  try {
    result.value = await moveCustomers(
      (afterId) => session.api().post<MoveStep>(`/customer-groups/${props.group.id}/customers/move`, { targetId: targetId.value, afterId }),
      (moved) => { done.value = moved; },
    );
  } catch {
    failed.value = true;
  } finally {
    running.value = false;
    emit('moved');
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="560" :persistent="running" aria-labelledby="move-customers-title">
    <v-card>
      <v-card-title id="move-customers-title" tag="h2">{{ t('customerGroups.moveTitle', { name: group.name }) }}</v-card-title>
      <v-card-text>
        <template v-if="!result">
          <p>{{ t('customerGroups.moveText', { count: formatNumber(group.customerCount, 0) }, group.customerCount) }}</p>
          <EntityField v-model="targetId" type="customer-group" :label="`${t('customerGroups.moveTarget')} *`" :error-messages="targetError ? [targetError] : []" :disabled="running" />
        </template>
        <div v-if="running" class="mt-3">
          <v-progress-linear :model-value="done" :max="Math.max(1, total)" height="8" :aria-label="t('customerGroups.move')" />
          <p role="status">{{ t('customerGroups.moveProgress', { done: formatNumber(done, 0), total: formatNumber(total, 0) }) }}</p>
        </div>
        <v-alert v-if="failed" type="error" variant="tonal" role="alert" class="mt-3">{{ t('customerGroups.moveFailed') }}</v-alert>
        <template v-if="result">
          <p role="status">{{ t('customerGroups.moveDone', { count: formatNumber(result.moved, 0) }, result.moved) }}</p>
          <v-alert v-if="result.failed.length > 0" type="warning" variant="tonal">
            {{ t('customerGroups.moveRefused', { count: result.failed.length }, result.failed.length) }}
            <ul class="ms-4">
              <li v-for="customer in result.failed.slice(0, MAX_NAMES)" :key="customer.id">
                <router-link :to="{ name: 'customer', params: { id: customer.id } }">{{ customer.number || customer.id }}</router-link>
              </li>
            </ul>
            <span v-if="result.failed.length > MAX_NAMES">{{ t('usage.more', { n: result.failed.length - MAX_NAMES }) }}</span>
          </v-alert>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="running" @click="open = false">{{ t(result ? 'confirm.close' : 'confirm.cancel') }}</v-btn>
        <v-btn v-if="!result" color="primary" variant="flat" :loading="running" @click="run">{{ t('customerGroups.moveStart') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
