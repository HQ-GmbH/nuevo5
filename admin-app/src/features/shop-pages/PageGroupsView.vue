<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Page groups: which menu each one is, where the shop shows it, and deleting.
import { mdiDeleteOutline } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { PageGroup } from '../../api/types/shop-pages';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useShops } from '../../composables/useShops';
import { useSessionStore } from '../../stores/session';
import { groupState } from './shopPages';
import ShopPagesHeader from './ShopPagesHeader.vue';

const { t } = useI18n();
const session = useSessionStore();
const { shops } = useShops();
const groups = ref<PageGroup[]>([]);
const loaded = ref(false);
const loadError = ref<string | null>(null);

async function load(): Promise<void> {
  loadError.value = null;
  try {
    groups.value = (await session.api().get<{ data: PageGroup[] }>('/page-groups')).data;
    loaded.value = true;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
}
onMounted(load);

const names = computed(() => new Map(groups.value.map((group) => [group.id, group.name])));
function shownIn(group: PageGroup): string {
  const state = groupState(group, groups.value);
  if (state !== 'shown') {
    return t(`shopPages.groups.${state}`);
  }

  return group.mappingId === null ? t('shopPages.allShops') : group.shopIds.map((id) => shops.value.find((shop) => shop.id === id)?.name ?? `#${id}`).join(', ');
}

const deleting = ref<PageGroup | null>(null);
const { remove, busy, error: deleteError } = useDelete({
  type: 'page-group',
  path: (id) => `/page-groups/${id}`,
  text: () => {
    const replacements = groups.value.filter((group) => group.mappingId === deleting.value?.id).map((group) => group.name);

    return [
      t(deleting.value?.pages ? 'shopPages.groups.deletePages' : 'shopPages.groups.deleteText', { count: deleting.value?.pages ?? 0 }),
      ...(replacements.length > 0 ? [t('shopPages.groups.deleteReplacements', { names: replacements.join(', ') })] : []),
    ].join(' ');
  },
  done: () => void load(),
});
function removeGroup(group: PageGroup): void {
  deleting.value = group;
  void remove(group.id, group.name);
}
</script>

<template>
  <ShopPagesHeader create="group" />
  <p class="mb-4">{{ t('shopPages.groups.intro') }}</p>
  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <template #append><v-btn size="small" variant="text" @click="load">{{ t('shopPages.retry') }}</v-btn></template>
  </v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <v-progress-linear v-if="!loaded && !loadError" indeterminate :aria-label="t('shopPages.tab.groups')" />
  <v-table v-if="loaded">
    <thead>
      <tr>
        <th scope="col">{{ t('shopPages.groups.name') }}</th>
        <th scope="col">{{ t('shopPages.groups.shown') }}</th>
        <th scope="col">{{ t('shopPages.groups.replaces') }}</th>
        <th scope="col">{{ t('shopPages.groups.key') }}</th>
        <th scope="col" class="text-end">{{ t('shopPages.groups.pages') }}</th>
        <th v-if="session.can('site', 'deleteGroup')" scope="col" class="text-end">{{ t('shopPages.actions') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="group in groups" :key="group.id">
        <td><router-link :to="{ name: 'page-group', params: { id: String(group.id) } }">{{ group.name }}</router-link></td>
        <td>{{ group.protected ? t('shopPages.groups.draft') : shownIn(group) }}</td>
        <td>{{ group.mappingId !== null ? names.get(group.mappingId) ?? '' : '' }}</td>
        <td><code>{{ group.key }}</code></td>
        <td class="text-end">{{ group.pages }}</td>
        <td v-if="session.can('site', 'deleteGroup')" class="text-end">
          <v-btn v-if="!group.protected" :icon="mdiDeleteOutline" size="small" variant="text" :disabled="busy" :aria-label="t('shopPages.groups.remove', { name: group.name })" @click="removeGroup(group)" />
        </td>
      </tr>
    </tbody>
  </v-table>
</template>
