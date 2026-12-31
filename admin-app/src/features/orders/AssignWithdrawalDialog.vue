<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Choice of the order a withdrawal belongs to: suggestions by order number and mail address, or a search.
import { ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { UnassignedWithdrawal, WithdrawalOrderSuggestion } from '../../api/types/orders';
import EntityField from '../../components/EntityField.vue';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { assignProblem } from './withdrawals';

const props = defineProps<{ withdrawal: UnassignedWithdrawal | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ assigned: [orderId: number] }>();
const { t, locale } = useI18n();
const session = useSessionStore();
returnFocus(open);
const id = useId();

const orderId = ref<number | string | Array<number | string> | null>(null);
const suggestions = ref<WithdrawalOrderSuggestion[] | null>(null);
const suggestionsFailed = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);
const missing = ref(false);

watch(open, async (value) => {
  const { withdrawal } = props;
  if (!value || withdrawal === null) {
    return;
  }
  orderId.value = null;
  suggestions.value = null;
  suggestionsFailed.value = false;
  error.value = null;
  missing.value = false;
  try {
    const { items } = await session.api().get<{ items: WithdrawalOrderSuggestion[] }>(`/orders/withdrawals/${withdrawal.id}/suggestions`);
    if (props.withdrawal?.id === withdrawal.id) {
      suggestions.value = items;
    }
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    suggestionsFailed.value = props.withdrawal?.id === withdrawal.id;
  }
});

function label(order: WithdrawalOrderSuggestion): string {
  const matches = [...(order.numberMatches ? [t('unassignedWithdrawals.assign.numberMatches')] : []), ...(order.emailMatches ? [t('unassignedWithdrawals.assign.emailMatches')] : [])];

  return [`${order.number}, ${formatDateTime(order.orderTime, locale.value)}, ${order.customer}`, ...(matches.length > 0 ? [`(${matches.join(', ')})`] : [])].join(' ');
}

async function save(): Promise<void> {
  const chosen = orderId.value;
  missing.value = typeof chosen !== 'number';
  if (props.withdrawal === null || typeof chosen !== 'number' || saving.value) {
    return;
  }
  saving.value = true;
  error.value = null;
  try {
    await session.api().post(`/orders/withdrawals/${props.withdrawal.id}/assign`, { orderId: chosen });
    open.value = false;
    emit('assigned', chosen);
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(assignProblem(e.problem) ?? problemKey(e.problem));
  } finally {
    saving.value = false;
  }
}

function close(): void {
  if (!saving.value) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" persistent max-width="680" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card v-if="withdrawal" @keydown.esc.stop="close">
      <v-form @submit.prevent="save">
        <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('unassignedWithdrawals.assign.title') }}</v-card-title>
        <v-card-text>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
          <p class="mb-3 facts">{{ t('unassignedWithdrawals.assign.facts', { date: formatDateTime(withdrawal.receivedAt, locale, 'medium'), name: withdrawal.name, email: withdrawal.email, number: withdrawal.orderNumber }) }}</p>
          <v-progress-linear v-if="suggestions === null && !suggestionsFailed" indeterminate :aria-label="t('unassignedWithdrawals.assign.suggestions')" class="mb-3" />
          <p v-else-if="suggestionsFailed" class="mb-3">{{ t('unassignedWithdrawals.assign.failed') }}</p>
          <p v-else-if="suggestions?.length === 0" class="mb-3">{{ t('unassignedWithdrawals.assign.none') }}</p>
          <v-radio-group v-else v-model="orderId" :label="t('unassignedWithdrawals.assign.suggestions')" hide-details class="mb-3">
            <v-radio v-for="order in suggestions" :key="order.id" :value="order.id" :label="label(order)" />
          </v-radio-group>
          <EntityField v-model="orderId" type="order" :label="t('unassignedWithdrawals.assign.other')" :error-messages="missing ? [t('unassignedWithdrawals.assign.required')] : []" class="mb-2" />
          <p class="text-body-2 text-medium-emphasis">{{ t('unassignedWithdrawals.assign.hint') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="saving" @click="close">{{ t('unassignedWithdrawals.assign.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="saving">{{ t('unassignedWithdrawals.assign.save') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.facts {
  overflow-wrap: anywhere;
}
</style>
