<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head of the three overviews of the module: pages by group, all pages, groups.
import { mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ create: 'page' | 'group' }>();
const { t } = useI18n();
const session = useSessionStore();
const classic = computed(() => findMenuItemByController(session.menu, 'Site'));
const canCreate = computed(() => session.can('site', props.create === 'page' ? 'createSite' : 'createGroup'));
</script>

<template>
  <PageHeader :title="t('shopPages.title')" :subtitle="t('shopPages.subtitle')" :classic-to="classic ? { name: 'legacy', params: { id: String(classic.id) } } : null">
    <template #actions>
      <v-btn v-if="canCreate" color="primary" :prepend-icon="mdiPlus" :to="{ name: create === 'page' ? 'shop-page-new' : 'page-group-new' }">{{ t(create === 'page' ? 'shopPages.create' : 'shopPages.groups.create') }}</v-btn>
    </template>
  </PageHeader>
  <v-tabs class="mb-4" :aria-label="t('shopPages.title')">
    <v-tab :to="{ name: 'shop-pages' }" exact>{{ t('shopPages.tab.tree') }}</v-tab>
    <v-tab :to="{ name: 'shop-page-list' }" exact>{{ t('shopPages.tab.list') }}</v-tab>
    <v-tab :to="{ name: 'page-groups' }" exact>{{ t('shopPages.tab.groups') }}</v-tab>
  </v-tabs>
</template>
