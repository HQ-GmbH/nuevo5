<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head of the two lists of the module: what sets, properties and values are, and the switch between the lists.
import { mdiArrowRight, mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

defineProps<{ createTo: string; createLabel: string }>();
const { t } = useI18n();
const session = useSessionStore();
const classic = computed(() => findMenuItemByController(session.menu, 'Property'));
const TERMS = ['set', 'group', 'value'] as const;
</script>

<template>
  <PageHeader :title="t('properties.title')" :subtitle="t('properties.subtitle')" preview :classic-to="classic ? { name: 'legacy', params: { id: String(classic.id) } } : null">
    <template #actions>
      <v-btn v-if="session.can('property', 'create')" color="primary" :prepend-icon="mdiPlus" :to="{ name: createTo }">{{ createLabel }}</v-btn>
    </template>
  </PageHeader>

  <ol class="terms" :aria-label="t('properties.terms.label')">
    <li v-for="(term, index) in TERMS" :key="term" class="terms__item">
      <v-icon v-if="index > 0" :icon="mdiArrowRight" class="terms__arrow" size="20" aria-hidden="true" />
      <div>
        <strong>{{ t(`properties.terms.${term}`) }}</strong> <span class="text-medium-emphasis">{{ t(`properties.terms.${term}Example`) }}</span>
        <p class="text-body-2 mb-0">{{ t(`properties.terms.${term}Text`) }}</p>
      </div>
    </li>
  </ol>

  <v-tabs class="mb-4" :aria-label="t('properties.title')">
    <v-tab :to="{ name: 'property-sets' }" exact>{{ t('properties.sets.title') }}</v-tab>
    <v-tab :to="{ name: 'property-groups' }" exact>{{ t('properties.groups.title') }}</v-tab>
  </v-tabs>
</template>

<style scoped>
.terms {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 16px;
  margin: 0 0 16px;
  padding: 12px 16px;
  list-style: none;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.terms__item {
  display: flex;
  flex: 1 1 240px;
  gap: 12px;
}
.terms__arrow {
  flex: none;
  margin-top: 2px;
}
</style>
