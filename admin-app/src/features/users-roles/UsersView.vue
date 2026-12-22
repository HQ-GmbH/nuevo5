<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Users of the backend: search, filters by role and state, deleting several.
import { mdiDeleteOutline, mdiPlus, mdiShieldAccountOutline } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { BackendRoleDetail, BackendUserListItem } from '../../api/types/users-roles';
import PageHeader from '../../components/PageHeader.vue';
import ResourceList from '../../components/ResourceList.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import { accessProblemKey, codeKey, languageName, roleFilter } from './usersRoles';

const { t, locale } = useI18n();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const ask = useConfirm();

const classicModule = computed(() => findMenuItemByController(session.menu, 'UserManager'));
const columns = computed(() => [
  { key: 'username', title: t('access.user.username') },
  { key: 'name', title: t('access.user.name') },
  { key: 'email', title: t('access.user.email') },
  { key: 'role', title: t('access.users.role') },
  { key: 'active', title: t('access.roles.state') },
  { key: 'locale', title: t('access.users.language') },
  { key: 'lastLogin', title: t('access.users.lastLogin') },
]);
const booleanFilters = computed(() => [
  { key: 'active', title: t('access.users.active') },
  { key: 'locked', title: t('access.users.locked') },
  { key: 'apiAccess', title: t('access.users.apiAccess') },
]);

// "?role=3": link from the list of roles
const fromLink = Number(route.query.role);
const panel = ref<{ roleId: number | null }>({ roleId: Number.isInteger(fromLink) && fromLink > 0 ? fromLink : null });
const roles = ref<Array<{ id: number; name: string }>>([]);
const roleLabel = (_path: string, value: unknown): string => `${t('access.users.role')}: ${roles.value.find((role) => role.id === value)?.name ?? String(value)}`;

onMounted(async () => {
  try {
    roles.value = (await session.api().get<{ items: BackendRoleDetail[] }>('/roles')).items;
  } catch {
    // the list shows its own error if the user may not read users
  }
});

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const rows = new Map<number, string>();
const deleting = ref(false);
const message = ref<{ type: 'success' | 'warning' | 'error'; text: string } | null>(null);

function user(row: Record<string, unknown>): BackendUserListItem {
  const item = row as unknown as BackendUserListItem;
  rows.set(item.id, item.username);

  return item;
}

function open(row: Record<string, unknown>): void {
  void router.push({ name: 'user', params: { id: String(user(row).id) } });
}

interface DeleteAnswer { deleted: number[]; failed: Array<{ id: number; code: string }> }

async function deleteSelected(): Promise<void> {
  const ids = selected.value.map(Number);
  if (deleting.value || ids.length === 0 || !(await ask({ title: t('access.users.deleteTitle', ids.length), text: t('access.users.deleteText'), confirmLabel: t('access.users.delete'), danger: true }))) {
    return;
  }
  deleting.value = true;
  message.value = null;
  try {
    const { deleted, failed } = await session.api().post<DeleteAnswer>('/users/delete', { ids });
    const reasons = failed.map(({ id, code }) => `${rows.get(id) ?? id} (${code === 'in_use' ? t('access.users.inUse') : t(codeKey(code) ?? 'save.refused')})`);
    message.value = {
      type: failed.length > 0 ? 'warning' : 'success',
      text: [deleted.length > 0 ? t('access.users.deleted', deleted.length) : '', failed.length > 0 ? t('access.users.refused', { list: reasons.join('; ') }) : ''].filter(Boolean).join(' '),
    };
    selected.value = [];
    await list.value?.reload();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(accessProblemKey(error.problem) ?? problemKey(error.problem)) };
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <PageHeader
    :title="t('access.users.title')"
    :subtitle="t('access.users.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('access.classic')"
  >
    <template #actions>
      <v-btn variant="tonal" :prepend-icon="mdiShieldAccountOutline" :to="{ name: 'roles' }">{{ t('access.roles.title') }}</v-btn>
      <v-btn v-if="session.can('usermanager', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'user-new' }">{{ t('access.users.new') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-2" :role="message.type === 'success' ? 'status' : 'alert'" closable @click:close="message = null">{{ message.text }}</v-alert>
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/users"
    item-key="id"
    :columns="columns"
    exportable
    :boolean-filters="booleanFilters"
    v-model:panel="panel"
    :panel-empty="{ roleId: null }"
    :panel-conditions="(state) => roleFilter(state.roleId)"
    :panel-label="roleLabel"
    :search-label="t('access.users.search')"
    :empty-text="t('access.users.empty')"
    :selectable="session.can('usermanager', 'delete')"
    clickable
    @select="open"
  >
    <template #filters>
      <v-select v-model="panel.roleId" :items="roles" item-title="name" item-value="id" :label="t('access.users.role')" :placeholder="t('access.users.allRoles')" persistent-placeholder variant="outlined" density="compact" hide-details clearable class="role-filter" />
    </template>
    <template #bulk>
      <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDeleteOutline" :loading="deleting" @click="deleteSelected">{{ t('access.users.delete') }}</v-btn>
    </template>
    <template #item.username="{ item }">
      <router-link :to="{ name: 'user', params: { id: String(user(item).id) } }" class="row-link" @click.stop>{{ user(item).username }}</router-link>
      <v-chip v-if="user(item).self" size="x-small" color="primary" variant="tonal" label class="ml-2">{{ t('access.users.self') }}</v-chip>
    </template>
    <template #item.email="{ item }"><a :href="`mailto:${user(item).email}`" class="row-link font-weight-regular" @click.stop>{{ user(item).email }}</a></template>
    <template #item.role="{ item }">
      {{ user(item).role ?? '–' }}
      <v-chip v-if="user(item).administrator" size="x-small" color="warning" variant="tonal" label class="ml-1">{{ t('access.users.administrator') }}</v-chip>
    </template>
    <template #item.active="{ item }">
      <v-chip v-if="user(item).locked" size="small" color="error" variant="tonal" label class="mr-1 my-1">{{ t('access.users.locked') }}</v-chip>
      <v-chip size="small" :color="user(item).active ? 'success' : undefined" variant="tonal" label>{{ t(user(item).active ? 'access.users.active' : 'access.users.inactive') }}</v-chip>
    </template>
    <template #item.locale="{ item }">{{ languageName(user(item).locale, locale) }}</template>
    <template #item.lastLogin="{ item }">{{ user(item).lastLogin ? formatDateTime(user(item).lastLogin, locale) : t('access.users.never') }}</template>
  </ResourceList>
</template>

<style scoped>
.role-filter {
  min-width: 200px;
  max-width: 280px;
}
</style>
