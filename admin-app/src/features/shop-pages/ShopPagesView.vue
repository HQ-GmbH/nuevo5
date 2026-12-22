<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Shop pages by group, each group with its tree: find, sort, move, create and delete pages.
import { mdiDeleteOutline, mdiLinkVariant, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { PageGroup, ShopPageTree } from '../../api/types/shop-pages';
import TreeView from '../../components/TreeView.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import type { TreeHit, TreeLoader, TreeMove } from '../../trees';
import { ancestors, groupLoader, groupState, groupsWithoutParent, type PageNode, previousPage, searchGroup } from './shopPages';
import ShopPagesHeader from './ShopPagesHeader.vue';

const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const ask = useConfirm();

const data = shallowRef<ShopPageTree>({ groups: [], pages: [] });
const loaded = ref(false);
const loadError = ref<string | null>(null);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const trees = ref<Array<{ reload: () => Promise<void> }>>([]);
const text = ref('');

const canCreate = computed(() => session.can('site', 'createSite'));
const canUpdate = computed(() => session.can('site', 'updateSite'));
const canDelete = computed(() => session.can('site', 'deleteSite'));

/** One loader for each group, so that the trees stay open when the pages are loaded again */
const loaders = new Map<number, TreeLoader<PageNode>>();
function loader(id: number): TreeLoader<PageNode> {
  let load = loaders.get(id);
  if (!load) {
    load = groupLoader(() => data.value.pages, id);
    loaders.set(id, load);
  }

  return load;
}

const hits = computed(() => {
  const wanted = (text.value ?? '').trim().toLocaleLowerCase();
  if (wanted === '') {
    return null;
  }

  return data.value.pages.filter((page) => page.name.toLocaleLowerCase().includes(wanted) || String(page.id) === wanted).map((page) => ({
    page,
    path: ancestors(data.value.pages, page).map((item) => item.name),
    groups: data.value.groups.filter((group) => page.groupIds.includes(group.id)).map((group) => group.name),
  }));
});
/** Pages of no group stand in no tree */
const withoutGroup = computed(() => data.value.pages.filter((page) => page.groupIds.length === 0));

async function load(): Promise<void> {
  loadError.value = null;
  try {
    data.value = await session.api().get<ShopPageTree>('/shop-pages/tree');
    loaded.value = true;
    await Promise.all(trees.value.map((tree) => tree.reload()));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    loadError.value = t(problemKey(error.problem));
  }
}
onMounted(load);

function groupHint(group: PageGroup): string {
  if (group.protected) {
    return t('shopPages.group.draft');
  }
  const state = groupState(group, data.value.groups);
  if (state !== 'shown') {
    return t(`shopPages.group.${state}`);
  }
  const replaced = data.value.groups.find((item) => item.id === group.mappingId);

  return replaced ? t('shopPages.group.replaces', { name: replaced.name, count: group.shopIds.length }) : t('shopPages.group.shown');
}

async function search(group: PageGroup, wanted: string): Promise<TreeHit[]> {
  return Promise.resolve(searchGroup(data.value.pages, group.id, wanted));
}

async function move(group: PageGroup, change: TreeMove<PageNode>): Promise<void> {
  message.value = null;
  const { page } = change.node;
  // Here it stands on the first level, but sorting it would take it from its parent in every other group
  const former = change.parentId === null && change.node.lost ? data.value.pages.find((item) => item.id === page.parentId) : undefined;
  if (former && !(await ask({
    title: t('shopPages.move.title', { name: page.name }),
    text: t('shopPages.move.detach', { name: page.name, parent: former.name }),
    confirmLabel: t('shopPages.move.confirm'),
  }))) {
    await load();
    return;
  }
  const parent = data.value.pages.find((item) => item.id === change.parentId) ?? null;
  const hidden = parent?.id === page.parentId ? [] : groupsWithoutParent(data.value.groups, page.groupIds, parent);
  if (hidden.length > 0 && !(await ask({
    title: t('shopPages.move.title', { name: page.name }),
    text: t('shopPages.move.hidden', { parent: parent?.name ?? '', groups: hidden.map((item) => item.name).join(', ') }),
    confirmLabel: t('shopPages.move.confirm'),
  }))) {
    await load();
    return;
  }
  try {
    await session.api().put(`/shop-pages/${page.id}/position`, { parentId: change.parentId, previousId: previousPage(data.value.pages, group.id, change) });
    message.value = { type: 'success', text: t('shopPages.move.done', { name: page.name }) };
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: error.problem.errors?.[0]?.code === 'own_branch' ? t('shopPages.error.ownBranch') : t(problemKey(error.problem)) };
  }
  await load();
}

const deleting = ref<number | null>(null);
const { remove, busy, error: deleteError } = useDelete({
  type: 'shop-page',
  path: (id) => `/shop-pages/${id}`,
  text: () => {
    const children = data.value.pages.filter((page) => page.parentId === deleting.value).map((page) => page.name);

    return children.length > 0 ? t('shopPages.delete.children', { names: children.join(', ') }) : t('shopPages.delete.text');
  },
  done: () => {
    message.value = { type: 'success', text: t('shopPages.delete.done') };
    void load();
  },
});
function removePage(id: number, name: string): void {
  deleting.value = id;
  void remove(id, name);
}
</script>

<template>
  <ShopPagesHeader create="page" />
  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">
    {{ loadError }}
    <template #append><v-btn size="small" variant="text" @click="load">{{ t('shopPages.retry') }}</v-btn></template>
  </v-alert>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'error' ? 'alert' : 'status'">{{ message.text }}</v-alert>
  <v-alert v-if="deleteError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ deleteError }}</v-alert>
  <v-progress-linear v-if="!loaded && !loadError" indeterminate :aria-label="t('shopPages.title')" />

  <template v-if="loaded">
    <v-text-field v-model="text" type="search" :label="t('shopPages.search')" clearable hide-details density="compact" class="mb-3 page-search" />
    <template v-if="hits">
      <p class="mb-2" role="status">{{ hits.length === 0 ? t('shopPages.noHits') : t('shopPages.hits', { count: hits.length }) }}</p>
      <ul v-if="hits.length > 0" class="page-hits">
        <li v-for="hit in hits" :key="hit.page.id">
          <router-link :to="{ name: 'shop-page', params: { id: String(hit.page.id) } }">{{ hit.page.name }}</router-link>
          <span class="text-medium-emphasis"> – {{ [hit.groups.join(', ') || t('shopPages.noGroup'), ...hit.path].join(' › ') }}</span>
        </li>
      </ul>
    </template>

    <div v-show="!hits">
      <p class="text-body-2 text-medium-emphasis mb-3">{{ t(canUpdate ? 'shopPages.treeHintMove' : 'shopPages.treeHint') }}</p>
      <v-alert v-if="withoutGroup.length > 0" type="warning" variant="tonal" density="compact" class="mb-4">
        {{ t('shopPages.withoutGroup') }}
        <template v-for="(page, index) in withoutGroup" :key="page.id"><template v-if="index > 0">, </template><router-link :to="{ name: 'shop-page', params: { id: String(page.id) } }">{{ page.name }}</router-link></template>
      </v-alert>
      <v-card v-for="group in data.groups" :key="group.id" tag="section" variant="outlined" class="mb-4">
        <v-card-title tag="h2" class="d-flex flex-wrap align-center ga-2 text-wrap">
          {{ group.name }}
          <v-chip size="small" label>{{ t('shopPages.count', group.pages) }}</v-chip>
          <v-chip v-if="groupState(group, data.groups) !== 'shown'" size="small" label :color="group.protected ? undefined : 'warning'" variant="tonal">{{ t('shopPages.group.notShown') }}</v-chip>
          <v-spacer />
          <v-btn v-if="canCreate" size="small" variant="text" :prepend-icon="mdiPlus" :to="{ name: 'shop-page-new', query: { group: group.id } }" :aria-label="t('shopPages.createInGroup', { name: group.name })">{{ t('shopPages.create') }}</v-btn>
          <v-btn v-if="canUpdate" size="small" variant="text" :prepend-icon="mdiPencilOutline" :to="{ name: 'page-group', params: { id: String(group.id) } }" :aria-label="t('shopPages.groups.edit', { name: group.name })">{{ t('shopPages.groups.editShort') }}</v-btn>
        </v-card-title>
        <v-card-text>
          <p class="text-body-2 text-medium-emphasis mb-2">{{ groupHint(group) }}</p>
          <p v-if="group.pages === 0" class="mb-0">{{ t('shopPages.group.empty') }}</p>
          <TreeView
            v-show="group.pages > 0"
            ref="trees"
            :load="loader(group.id)"
            :label="t('shopPages.treeLabel', { name: group.name })"
            :search="(wanted: string) => search(group, wanted)"
            :movable="canUpdate"
            @open="(node) => router.push({ name: 'shop-page', params: { id: String(node.id) } })"
            @move="(change) => move(group, change)"
          >
            <template #label="{ node }">
              <span :class="{ 'text-medium-emphasis': !node.page.active }">{{ node.name }}</span>
              <span class="text-medium-emphasis text-body-2 ms-2">{{ t('shopPages.number', { id: node.id }) }}</span>
              <v-chip v-if="!node.page.active" size="x-small" label class="ms-2">{{ t('shopPages.inactive') }}</v-chip>
              <v-chip v-if="node.page.link" size="x-small" label class="ms-2" :prepend-icon="mdiLinkVariant" :title="node.page.link">{{ t('shopPages.link') }}</v-chip>
              <v-chip v-if="node.lost" size="x-small" label color="warning" variant="tonal" class="ms-2" :title="t('shopPages.lostHint')">{{ t('shopPages.lost') }}</v-chip>
            </template>
            <template #actions="{ node }">
              <v-btn v-if="canCreate" :icon="mdiPlus" size="x-small" variant="text" :to="{ name: 'shop-page-new', query: { parent: node.id, group: group.id } }" :aria-label="t('shopPages.createBelow', { name: node.name })" :title="t('shopPages.createBelow', { name: node.name })" />
              <v-btn :icon="mdiPencilOutline" size="x-small" variant="text" :to="{ name: 'shop-page', params: { id: String(node.id) } }" :aria-label="t('shopPages.edit', { name: node.name })" :title="t('shopPages.edit', { name: node.name })" />
              <v-btn v-if="canDelete" :icon="mdiDeleteOutline" size="x-small" variant="text" :disabled="busy" :aria-label="t('shopPages.remove', { name: node.name })" :title="t('shopPages.remove', { name: node.name })" @click="removePage(node.id, node.name)" />
            </template>
          </TreeView>
        </v-card-text>
      </v-card>
    </div>
  </template>
</template>

<style scoped>
.page-search {
  max-width: 420px;
}
.page-hits {
  list-style: none;
  padding: 0;
}
.page-hits li {
  padding: 4px 0;
}
</style>
