<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Roles with their kind of rights and the number of users and access tokens.
import { mdiPlus } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BackendRoleDetail } from '../../api/types/users-roles';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

const { t } = useI18n();
const session = useSessionStore();

const classicModule = computed(() => findMenuItemByController(session.menu, 'UserManager'));
const roles = ref<BackendRoleDetail[] | null>(null);
const error = ref<string | null>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    roles.value = (await session.api().get<{ items: BackendRoleDetail[] }>('/roles')).items;
  } catch (e) {
    error.value = t(e instanceof ApiError && e.status === 403 ? 'access.user.forbidden' : 'access.roles.loadFailed');
  }
}

onMounted(load);
</script>

<template>
  <PageHeader
    :title="t('access.roles.title')"
    :subtitle="t('access.roles.intro')"
    :classic-to="classicModule ? { name: 'legacy', params: { id: String(classicModule.id) } } : null"
    :classic-label="t('access.classic')"
  >
    <template #actions>
      <v-btn v-if="session.can('usermanager', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'role-new' }">{{ t('access.roles.new') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="error" type="error" variant="tonal" role="alert">
    {{ error }}
    <v-btn size="small" variant="text" @click="load">{{ t('access.roles.retry') }}</v-btn>
  </v-alert>
  <v-progress-linear v-else-if="roles === null" indeterminate :aria-label="t('access.roles.loading')" />
  <p v-else-if="roles.length === 0">{{ t('access.roles.empty') }}</p>
  <v-table v-else>
    <thead>
      <tr>
        <th scope="col">{{ t('access.roles.name') }}</th>
        <th scope="col">{{ t('access.roles.rights') }}</th>
        <th scope="col" class="text-end">{{ t('access.roles.users') }}</th>
        <th scope="col" class="text-end">{{ t('access.roles.tokens') }}</th>
        <th scope="col">{{ t('access.roles.state') }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="role in roles" :key="role.id">
        <td class="py-2">
          <router-link :to="{ name: 'role', params: { id: String(role.id) } }" class="row-link">{{ role.name }}</router-link>
          <v-chip v-if="role.own" size="x-small" color="primary" variant="tonal" label class="ml-2">{{ t('access.roles.own') }}</v-chip>
          <span v-if="role.description" class="d-block text-body-2 text-medium-emphasis">{{ role.description }}</span>
        </td>
        <td>
          {{ t(role.administrator ? 'access.roles.all' : 'access.roles.chosen') }}
          <span v-if="!role.editable" class="d-block text-body-2 text-medium-emphasis">{{ t('access.roles.exceeds') }}</span>
        </td>
        <td class="text-end">
          <router-link v-if="role.users > 0" :to="{ name: 'users', query: { role: String(role.id) } }" :aria-label="t('access.roles.usersOf', { n: role.users, role: role.name })">{{ role.users }}</router-link>
          <template v-else>0</template>
        </td>
        <td class="text-end">{{ role.tokens }}</td>
        <td><v-chip size="small" :color="role.enabled ? 'success' : undefined" variant="tonal" label>{{ t(role.enabled ? 'access.roles.enabled' : 'access.roles.disabled') }}</v-chip></td>
      </tr>
    </tbody>
  </v-table>
</template>
