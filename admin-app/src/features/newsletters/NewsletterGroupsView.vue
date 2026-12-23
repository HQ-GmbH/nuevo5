<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Groups of recipients and senders: two short lists, edited in a dialog.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { formatNumber } from '../../format';
import NamedRecords from './NamedRecords.vue';

const { t, locale } = useI18n();
const groupColumns = computed(() => [{ key: 'name', title: t('newsletters.groups.name') }, { key: 'recipients', title: t('newsletters.recipients.title'), text: (value: unknown) => formatNumber(Number(value), 0, locale.value) }]);
const senderColumns = computed(() => [{ key: 'name', title: t('newsletters.field.senderName') }, { key: 'email', title: t('newsletters.field.senderMail') }]);
</script>

<template>
  <PageHeader :title="t('newsletters.groups.title')" :subtitle="t('newsletters.groups.intro')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'newsletters' }">{{ t('newsletters.backToList') }}</v-btn>
    </template>
  </PageHeader>
  <NamedRecords path="/newsletters/groups" kind="groups" usage-type="newsletter-group" :columns="groupColumns" :fields="['name']" />
  <NamedRecords path="/newsletters/senders" kind="senders" usage-type="newsletter-sender" :columns="senderColumns" :fields="['name', 'email']" />
</template>
