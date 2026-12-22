<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Locales: languages with a country, for shops and users.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { LocaleListItem } from '../../api/types/countries-currencies';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();
const classicModule = computed(() => findMenuItemByController(session.menu, 'Config'));

const columns = computed(() => [
  { key: 'language', title: t('locales.language'), link: (item: LocaleListItem) => ({ name: 'locale', params: { id: item.id } }) },
  { key: 'territory', title: t('locales.territory') },
  { key: 'code', title: t('locales.code') },
  { key: 'shopCount', title: t('locales.shops'), format: 'number' as const },
  { key: 'userCount', title: t('locales.users'), format: 'number' as const },
]);
const filters = computed(() => [{ key: 'used', title: t('locales.used'), type: 'boolean' as const }]);
</script>

<template>
  <PageHeader
    :title="t('locales.title')"
    :subtitle="t('locales.intro')"
    preview
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
  >
    <template v-if="session.can('config', 'create')" #actions>
      <v-btn color="primary" variant="flat" :to="{ name: 'locale-new' }">{{ t('locales.create') }}</v-btn>
    </template>
  </PageHeader>
  <ResourceList
    resource="/locales"
    item-key="id"
    :columns="columns"
    :filters="filters"
    :search-label="t('locales.search')"
    url-state=""
    exportable
    :empty-text="t('locales.empty')"
  > </ResourceList>
</template>
