<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Risk rules of one payment method as a page of its own, for users without the right to see payment methods.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RiskRuleSet } from '../../api/types/payment-methods';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import RiskRuleEditor from './RiskRuleEditor.vue';

const props = defineProps<{ id: string }>();
const { t } = useI18n();
const session = useSessionStore();
const payment = ref<RiskRuleSet['payment'] | null>(null);
const classicModule = computed(() => findMenuItemByController(session.menu, 'RiskManagement'));
</script>

<template>
  <PageHeader
    :title="payment ? t('risk.pageTitle', { name: payment.description || payment.name }) : t('risk.title')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template #actions>
      <v-btn variant="text" :to="{ name: 'risk-rules' }">{{ t('risk.backToList') }}</v-btn>
      <v-btn v-if="session.can('payment', 'read')" variant="text" :to="{ name: 'payment-method', params: { id: props.id } }">{{ t('risk.toPayment') }}</v-btn>
    </template>
  </PageHeader>
  <h2 v-if="payment" class="text-subtitle-1 mb-2">{{ t('risk.heading') }}</h2>
  <RiskRuleEditor :key="props.id" :payment-id="Number(props.id)" @loaded="(set) => { payment = set.payment; }" />
</template>
