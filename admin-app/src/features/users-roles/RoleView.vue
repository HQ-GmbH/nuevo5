<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Page of a role: details and, saved separately, its rights. Creating asks only for the details and leads to the rights.
import { mdiArrowLeft, mdiDeleteOutline } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type FieldError } from '../../api/client';
import type { BackendRoleDetail, RolePrivileges } from '../../api/types/users-roles';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import PrivilegeEditor from './PrivilegeEditor.vue';
import { buildCatalog, changes, type Choice, isPowerful, sameChoice, storedChoice } from './privileges';
import { useRightNames } from './rightNames';
import { accessProblemKey, changedInput, fieldErrorKeys } from './usersRoles';

const props = defineProps<{ id?: string }>();
const { t } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const router = useRouter();
const ask = useConfirm();
const { areaLabel, rightLabel, fullName } = useRightNames();

interface Form { name: string; description: string; enabled: boolean; admin: boolean }

const creating = computed(() => props.id === undefined);
const roles = ref<BackendRoleDetail[]>([]);
const role = ref<BackendRoleDetail | null>(null);
const form = ref<Form | null>(null);
const stored = ref<Form | null>(null);
const copyFrom = ref<number | null>(null);
const loadError = ref<string | null>(null);
const missing = ref<FieldError[]>([]);
const rights = ref<RolePrivileges | null>(null);
const rightsError = ref(false);
const choice = ref<Choice>({ resources: new Set(), privileges: new Set() });
const confirming = ref(false);
let leaving = false;

const callerIsAdministrator = computed(() => session.session?.user.role?.admin === true || roles.value.some((item) => item.own && item.administrator));
const readonly = computed(() => !session.can('usermanager', creating.value ? 'create' : 'update') || role.value?.editable === false);
const changedFields = computed<Partial<Form>>(() => (form.value && stored.value ? changedInput(stored.value, form.value) : {}));
const detailsDirty = computed(() => Object.keys(changedFields.value).length > 0 || (creating.value && copyFrom.value !== null));
const original = computed(() => storedChoice(rights.value?.resources ?? []));
const rightsDirty = computed(() => rights.value !== null && !sameChoice(original.value, choice.value));
const catalog = computed(() => buildCatalog(rights.value?.resources ?? []));
const areaChanges = computed(() => changes(catalog.value, original.value, choice.value));
const changeTexts = computed(() => {
  const text = (kind: 'added' | 'removed'): string[] => areaChanges.value.flatMap((change) => {
    if (change.whole === kind) {
      return [`${areaLabel(change.resource)}: ${t('access.editor.levels.whole')}`];
    }
    const list = change[kind];

    return list.length > 0 ? [`${areaLabel(change.resource)}: ${list.map((privilege) => rightLabel(change.resource, privilege)).join(', ')}`] : [];
  });

  return { added: text('added'), removed: text('removed') };
});
const powerful = computed(() => areaChanges.value.some((change) => change.added.some((privilege) => isPowerful(change.resource.name, privilege.name))));
const copyItems = computed(() => [
  { title: t('access.role.copyNone'), value: null },
  ...roles.value.filter((item) => !item.administrator).map((item) => ({ title: item.name, value: item.id, props: { disabled: !item.editable, subtitle: item.editable ? undefined : t('access.roles.exceeds') } })),
]);

const details = useSave<object, BackendRoleDetail>({
  // read with every request: the page stays when a new record gets its address
  get method() {
    return creating.value ? 'post' as const : 'put' as const;
  },
  path: () => (creating.value ? '/roles' : `/roles/${props.id}`),
  changed: () => role.value?.changed ?? null,
  done: take,
  problemKey: accessProblemKey,
});
const { saving, conflict, message } = details;
const rightsSave = useSave<object, RolePrivileges>({
  path: () => `/roles/${props.id}/privileges`,
  changed: () => rights.value?.changed ?? null,
  done: takeRights,
  problemKey: accessProblemKey,
});
const { saving: savingRights, conflict: rightsConflict, message: rightsMessage } = rightsSave;
const fieldErrors = (field: string): string[] => fieldErrorKeys([...missing.value, ...details.errors.value], field).map((key) => t(key));

useUnsavedChanges(() => !leaving && (detailsDirty.value || rightsDirty.value));

const { remove, busy: removing, error: removeError } = useDelete({
  type: 'role',
  path: (id) => `/roles/${id}`,
  problemKey: accessProblemKey,
  done: () => {
    leaving = true;
    void router.push({ name: 'roles' });
  },
});

function take(data: BackendRoleDetail): void {
  role.value = data;
  form.value = { name: data.name, description: data.description, enabled: data.enabled, admin: data.admin };
  stored.value = { ...form.value };
}

function takeRights(data: RolePrivileges): void {
  rights.value = data;
  choice.value = storedChoice(data.resources);
}

async function load(): Promise<void> {
  loadError.value = null;
  missing.value = [];
  details.clear();
  try {
    const [list, data] = await Promise.all([
      session.api().get<{ items: BackendRoleDetail[] }>('/roles'),
      creating.value ? null : session.api().get<BackendRoleDetail>(`/roles/${props.id}`),
    ]);
    roles.value = list.items;
    if (data !== null) {
      take(data);
      await loadRights();
      return;
    }
    role.value = null;
    rights.value = null;
    form.value = { name: '', description: '', enabled: true, admin: false };
    stored.value = { ...form.value };
  } catch (error) {
    noteMissing(error);
    const status = error instanceof ApiError ? error.status : -1;
    loadError.value = t(status === 404 ? 'access.role.notFound' : status === 403 ? 'access.user.forbidden' : 'save.failed');
  }
}

async function loadRights(): Promise<void> {
  rightsError.value = false;
  rightsSave.clear();
  try {
    takeRights(await session.api().get<RolePrivileges>(`/roles/${props.id}/privileges`));
  } catch {
    rightsError.value = true;
  }
}

function consequences(input: Partial<Form>): string | null {
  const lines: string[] = [];
  if (input.admin === true) {
    lines.push(t('access.role.confirm.admin'));
  }
  if (input.admin === false) {
    lines.push(t('access.role.confirm.noAdmin'));
  }
  if (input.enabled === false) {
    lines.push(t('access.role.confirm.disabled'));
  }
  const users = role.value?.users ?? 0;
  if (users > 0 && (input.admin !== undefined || input.enabled !== undefined || input.name !== undefined)) {
    lines.push(t('access.role.confirm.signedOut', { n: users }));
    if (role.value?.own) {
      lines.push(t('access.role.confirm.self'));
    }
  }

  return lines.length > 0 ? lines.join(' ') : null;
}

async function submit(force = false): Promise<void> {
  if (form.value === null || saving.value) {
    return;
  }
  details.clear();
  missing.value = form.value.name.trim() === '' ? [{ field: 'name', code: 'required' }] : [];
  if (missing.value.length > 0) {
    message.value = { type: 'error', text: t('save.invalid') };
    return;
  }
  if (creating.value) {
    if (form.value.admin && !(await ask({ title: t('access.roles.new'), text: t('access.role.confirm.admin'), confirmLabel: t('access.role.create') }))) {
      return;
    }
    const body = { ...form.value, ...(copyFrom.value !== null && !form.value.admin ? { copyFrom: copyFrom.value } : {}) };
    if (await details.save(body) && role.value) {
      copyFrom.value = null;
      await router.replace({ name: 'role', params: { id: String(role.value.id) } });
    }
    return;
  }
  const input = changedFields.value;
  const text = consequences(input);
  if (text !== null && !(await ask({ title: t('access.role.confirmTitle', { name: stored.value?.name ?? '' }), text, confirmLabel: t('access.role.save') }))) {
    return;
  }
  if (!(await details.save(input, force)) || role.value === null) {
    return;
  }
  if (role.value.own && role.value.signedOut) {
    leaving = true;
    session.expired();
    await router.replace({ name: 'login' });
  } else if (input.admin !== undefined) {
    await loadRights();
  }
}

async function saveRights(force = false): Promise<void> {
  confirming.value = false;
  if (!(await rightsSave.save({ resources: [...choice.value.resources], privileges: [...choice.value.privileges] }, force))) {
    return;
  }
  // e.g. a role stored without a right that another one needs: the user has not seen these in the question before
  const added = rights.value?.added ?? [];
  if (added.length > 0) {
    rightsMessage.value = { type: 'warning', text: t('access.editor.addedByServer', { list: added.map((id) => fullName(catalog.value, id)).join(', ') }) };
  }
  if (role.value?.own) {
    // menu and buttons follow the own rights
    await session.restore();
    await session.loadMenu().catch(() => undefined);
  }
}

onMounted(load);
watch(() => props.id, () => void load());
</script>

<template>
  <PageHeader :title="creating ? t('access.role.newTitle') : role?.name ?? t('access.roles.title')" :subtitle="creating ? t('access.role.newIntro') : undefined">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'roles' }">{{ t('access.role.back') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-else-if="!form" indeterminate :aria-label="t('access.roles.loading')" />
  <template v-else>
    <v-alert v-if="removeError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ removeError }}</v-alert>
    <v-alert v-if="readonly" type="info" variant="tonal" class="mb-3">{{ t('access.role.readonly') }}</v-alert>
    <v-card variant="outlined" class="mb-4 details">
      <v-card-title tag="h2">{{ t('access.role.about') }}</v-card-title>
      <v-form :readonly="readonly" @submit.prevent="submit()">
        <v-card-text>
          <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
          <v-alert v-if="role?.protected" type="info" variant="tonal" density="compact" class="mb-3">{{ t('access.role.protected') }}</v-alert>
          <v-alert v-if="role?.parent" type="info" variant="tonal" density="compact" class="mb-3">{{ t('access.role.parent', { name: role.parent.name }) }}</v-alert>
          <div class="details__field">
            <v-text-field v-model="form.name" :label="`${t('access.role.name')} *`" :error-messages="fieldErrors('name')" :disabled="role?.protected" aria-describedby="role-hint-name" maxlength="255" autocomplete="off" />
            <InfoHint id="role-hint-name" :label="t('access.role.name')" :text="t('access.role.nameHint')" />
          </div>
          <div class="details__field">
            <v-textarea v-model="form.description" :label="t('access.role.description')" :error-messages="fieldErrors('description')" aria-describedby="role-hint-description" rows="2" auto-grow maxlength="5000" />
            <InfoHint id="role-hint-description" :label="t('access.role.description')" :text="t('access.role.descriptionHint')" />
          </div>
          <v-select v-if="creating && !form.admin" v-model="copyFrom" :items="copyItems" :label="t('access.role.copyFrom')" :error-messages="fieldErrors('copyFrom')" :hint="t('access.role.copyHint')" persistent-hint class="mb-3" />
          <v-switch v-model="form.enabled" :label="t('access.role.enabled')" :hint="t('access.role.enabledHint')" :disabled="readonly || role?.protected || role?.own" color="primary" persistent-hint />
          <v-switch
            v-model="form.admin"
            :label="t('access.role.admin')"
            :hint="[t('access.role.adminHint'), ...(callerIsAdministrator ? [] : [t('access.role.adminOnly')])].join(' ')"
            :disabled="readonly || role?.protected || !callerIsAdministrator"
            color="warning"
            persistent-hint
          />
          <p v-if="role && role.users > 0" class="mt-4">
            <router-link :to="{ name: 'users', query: { role: String(role.id) } }">{{ t('access.role.users', role.users) }}</router-link>
          </p>
        </v-card-text>
        <v-card-actions v-if="!readonly" class="save-row">
          <v-btn v-if="role && !role.protected && !role.own && session.can('usermanager', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="removing" @click="remove(role.id, role.name)">{{ t('access.role.delete') }}</v-btn>
          <v-spacer />
          <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!creating && !detailsDirty">{{ t(creating ? 'access.role.create' : 'access.role.save') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>

    <v-card v-if="role" variant="outlined" class="rights">
      <v-card-title tag="h2">{{ t('access.editor.title') }}</v-card-title>
      <v-card-text>
        <v-alert v-if="role.administrator" type="info" variant="tonal">{{ t('access.editor.all') }}</v-alert>
        <v-alert v-else-if="rightsError" type="error" variant="tonal" role="alert">
          {{ t('access.editor.loadFailed') }}
          <v-btn size="small" variant="text" @click="loadRights">{{ t('access.roles.retry') }}</v-btn>
        </v-alert>
        <v-progress-linear v-else-if="!rights" indeterminate :aria-label="t('access.editor.title')" />
        <template v-else>
          <v-alert v-if="role.own && !readonly" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('access.editor.own') }}</v-alert>
          <PrivilegeEditor v-model="choice" :data="rights" :readonly="readonly || !rights.editable" />
          <div v-if="!readonly && rights.editable" class="save-bar">
            <SaveMessages :message="rightsMessage" :conflict="rightsConflict" class="save-bar__message" @reload="loadRights" @force="saveRights(true)" />
            <span v-if="rightsDirty" role="status">{{ t('access.editor.unsaved', areaChanges.length) }}</span>
            <v-spacer />
            <v-btn variant="text" :disabled="!rightsDirty || savingRights" @click="choice = original">{{ t('access.editor.reset') }}</v-btn>
            <v-btn color="primary" variant="flat" :disabled="!rightsDirty" :loading="savingRights" @click="confirming = true">{{ t('access.editor.save') }}</v-btn>
          </div>
        </template>
      </v-card-text>
    </v-card>

    <ConfirmDialog
      v-if="role"
      v-model:open="confirming"
      :title="t('access.editor.confirmTitle')"
      :text="t('access.editor.confirmText', { users: role.users, tokens: role.tokens })"
      :confirm-label="t('access.editor.save')"
      @confirm="saveRights()"
    >
      <template v-for="kind in (['added', 'removed'] as const)" :key="kind">
        <template v-if="changeTexts[kind].length > 0">
          <p class="mt-3 mb-1 font-weight-medium">{{ t(kind === 'added' ? 'access.editor.confirmAdded' : 'access.editor.confirmRemoved') }}</p>
          <ul class="changes">
            <li v-for="line in changeTexts[kind]" :key="line">{{ line }}</li>
          </ul>
        </template>
      </template>
      <v-alert v-if="powerful" type="warning" variant="tonal" density="compact" class="mt-3">{{ t('access.editor.confirmPowerful') }}</v-alert>
    </ConfirmDialog>
  </template>
</template>

<style scoped>
/* the notice and the buttons inside stay in view while scrolling */
.rights {
  overflow: visible;
}
.details {
  max-width: 760px;
}
.details__field {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.changes {
  padding-inline-start: 1.25rem;
}
.save-bar {
  position: sticky;
  bottom: var(--shell-bottom, 0px);
  z-index: 2;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 0;
  background: rgb(var(--v-theme-surface));
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.save-bar__message {
  flex: 1 1 100%;
}
</style>
