<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// All content types: own ones, which can be changed and deleted here, and those of plugins, which can only be looked at.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ContentTypeSummary } from '../../api/types/content-types';
import PageHeader from '../../components/PageHeader.vue';
import { formatNumber } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { entryRight } from '../content-entries/rights';
import { menuIcon } from './menuIcons';
import { useDeleteTypes } from './useDeleteTypes';

const { t, locale } = useI18n();
const session = useSessionStore();
const { deleting, message, remove } = useDeleteTypes();

const types = shallowRef<ContentTypeSummary[]>([]);
const state = ref<'loading' | 'ready' | 'failed'>('loading');
const chosen = ref<string[]>([]);

const canEdit = computed(() => session.can('contenttypemanager', 'edit'));
const canDelete = computed(() => session.can('contenttypemanager', 'delete'));
const classic = computed(() => findMenuItemByController(session.menu, 'ContentTypeManager'));
const own = computed(() => types.value.filter((type) => type.origin === 'own'));
const plugin = computed(() => types.value.filter((type) => type.origin === 'plugin'));

function facts(type: ContentTypeSummary): string {
  return [
    t('contentTypes.list.fields', type.fields),
    type.entries === null ? '' : t('contentTypes.list.entries', { count: formatNumber(type.entries, undefined, locale.value) }, type.entries),
    t(type.showInFrontend ? 'contentTypes.list.shown' : 'contentTypes.list.hidden'),
  ].filter((text) => text !== '').join(' · ');
}

/** Every type has a right of its own: whoever manages the types may not necessarily see their entries. */
function entriesRoute(type: ContentTypeSummary): { name: string; params: { name: string } } | null {
  return type.tableState !== 'missing' && session.can(entryRight(type.name), 'read') ? { name: 'content-entries', params: { name: type.name } } : null;
}

async function load(): Promise<void> {
  state.value = types.value.length > 0 ? 'ready' : 'loading';
  try {
    types.value = (await session.api().get<{ types: ContentTypeSummary[] }>('/content-types')).types;
    state.value = 'ready';
  } catch {
    state.value = 'failed';
  }
}

async function removeChosen(): Promise<void> {
  const deleted = await remove(chosen.value);
  chosen.value = chosen.value.filter((name) => !deleted.includes(name));
  if (deleted.length > 0) {
    await load();
  }
}

onMounted(load);
</script>

<template>
  <PageHeader :title="t('contentTypes.title')" :subtitle="t('contentTypes.subtitle')" preview :classic-to="classic ? { name: 'legacy', params: { id: String(classic.id) } } : null">
    <template v-if="canEdit" #actions>
      <v-btn color="primary" :prepend-icon="mdiPlus" :to="{ name: 'content-type-new' }">{{ t('contentTypes.new') }}</v-btn>
    </template>
  </PageHeader>

  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'">{{ message.text }}</v-alert>
  <v-alert v-if="state === 'failed'" type="warning" variant="tonal" role="alert">{{ t('contentTypes.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('contentTypes.retry') }}</v-btn></v-alert>
  <v-progress-linear v-else-if="state === 'loading'" indeterminate :aria-label="t('contentTypes.loading')" />
  <template v-else>
    <section class="how mb-4" aria-labelledby="content-types-how">
      <h2 id="content-types-how" class="text-subtitle-1">{{ t('contentTypes.how.title') }}</h2>
      <ol class="ps-5 text-body-2">
        <li>{{ t('contentTypes.how.step1') }}</li>
        <li>{{ t('contentTypes.how.step2') }}</li>
        <li>{{ t('contentTypes.how.step3') }}</li>
      </ol>
    </section>

    <v-card v-for="group in [{ name: 'own', types: own }, { name: 'plugin', types: plugin }].filter((entry) => entry.name === 'own' || entry.types.length > 0)" :key="group.name" class="mb-4">
      <v-card-title tag="h2" class="text-h6 text-wrap">{{ t(`contentTypes.list.${group.name}`) }}</v-card-title>
      <v-card-text>
        <p class="text-body-2 text-medium-emphasis">{{ t(`contentTypes.list.${group.name}Text`) }}</p>
        <p v-if="group.types.length === 0">{{ t('contentTypes.list.none') }}</p>
        <ul v-else class="types">
          <li v-for="type in group.types" :key="type.name">
            <v-checkbox-btn v-if="group.name === 'own' && canDelete" v-model="chosen" :value="type.name" :aria-label="t('contentTypes.list.choose', { name: type.label })" class="types__check" />
            <v-icon :icon="menuIcon(type.menuIcon)" aria-hidden="true" />
            <div class="types__text">
              <router-link :to="{ name: 'content-type', params: { name: type.name } }" class="font-weight-medium">{{ type.label }}</router-link>
              <span class="text-body-2 text-medium-emphasis">{{ facts(type) }}</span>
              <span v-if="type.plugin" class="text-body-2 text-medium-emphasis">{{ t('contentTypes.list.fromPlugin', { name: type.plugin }) }}</span>
              <span v-if="type.tableState !== 'ok'" class="text-body-2 text-error">{{ t('contentTypes.list.repair') }}</span>
            </div>
            <v-btn v-if="entriesRoute(type)" :to="entriesRoute(type) ?? undefined" size="small" variant="tonal" :aria-label="t('contentTypes.list.openEntriesOf', { name: type.label })">{{ t('contentTypes.list.openEntries') }}</v-btn>
          </li>
        </ul>
        <v-btn v-if="group.name === 'own' && chosen.length > 0" color="error" variant="tonal" size="small" class="mt-3" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="removeChosen">{{ t('contentTypes.list.delete', chosen.length) }}</v-btn>
      </v-card-text>
    </v-card>
  </template>
</template>

<style scoped>
.how {
  padding: 12px 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
}
.types {
  margin: 0;
  padding: 0;
  list-style: none;
}
.types li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  padding: 8px 0;
}
.types li + li {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.types__check {
  flex: 0 0 auto;
}
.types__text {
  display: flex;
  flex: 1 1 220px;
  flex-direction: column;
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
