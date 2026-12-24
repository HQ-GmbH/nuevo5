<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Page of a user: person, access and role, password, language, free text fields, lock, API access, deleting. Only
// changed fields are sent; changes that sign the person out are named in a question before.
import { mdiArrowLeft, mdiContentCopy, mdiDeleteOutline, mdiKeyVariant, mdiLockOpenVariantOutline } from '@mdi/js';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError, type FieldError } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { BackendUser, BackendUserFormOptions } from '../../api/types/users-roles';
import AttributeForm from '../../components/AttributeForm.vue';
import InfoHint from '../../components/InfoHint.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useConfirm } from '../../composables/confirm';
import { useDelete } from '../../composables/useDelete';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDateTime } from '../../format';
import { attributeFields, initialValues } from '../../forms';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import PasswordFields from './PasswordFields.vue';
import { accessProblemKey, changedInput, fieldErrorKeys, languageName, passwordsDiffer } from './usersRoles';

const props = defineProps<{ id?: string }>();
const { t, locale } = useI18n();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const router = useRouter();
const ask = useConfirm();

interface Form {
  username: string;
  name: string;
  email: string;
  active: boolean;
  roleId: number | null;
  localeId: number | null;
  extendedEditor: boolean;
  disabledCache: boolean;
  attributes: Record<string, FieldValue>;
}

const creating = computed(() => props.id === undefined);
const options = ref<BackendUserFormOptions | null>(null);
const user = ref<BackendUser | null>(null);
const form = ref<Form | null>(null);
const stored = ref<Form | null>(null);
const password = ref('');
const repeat = ref('');
const loadError = ref<string | null>(null);
const missing = ref<FieldError[]>([]);
const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const apiKey = ref<string | null>(null);
const copied = ref(false);
const working = ref(false);
/** Leaving without a question, e.g. after deleting */
let leaving = false;

const readonly = computed(() => !session.can('usermanager', creating.value ? 'create' : 'update') || user.value?.editable === false);
const changedFields = computed<Partial<Form>>(() => (form.value && stored.value ? changedInput(stored.value, form.value) : {}));
const dirty = computed(() => !leaving && (Object.keys(changedFields.value).length > 0 || password.value !== ''));
const selectedRole = computed(() => options.value?.roles.find((role) => role.id === form.value?.roleId));
const roleItems = computed(() => (options.value?.roles ?? []).map((role) => ({
  title: role.name,
  value: role.id,
  props: {
    subtitle: [
      role.description,
      ...(role.assignable ? [] : [t('access.user.roleExceeds')]),
      ...(role.enabled ? [] : [t('access.user.roleDisabled')]),
    ].filter(Boolean).join(' – ') || undefined,
    disabled: !role.assignable,
  },
})));
const localeItems = computed(() => {
  const items = (options.value?.locales ?? []).map((item) => ({ value: item.id, title: languageName(item.locale, locale.value, item.name) }));
  const present = user.value?.localeId;

  return present !== undefined && !items.some((item) => item.value === present) ? [...items, { value: present, title: String(present) }] : items;
});

const { saving, conflict, errors, message, save, clear } = useSave<object, BackendUser>({
  // read with every request: the page stays when a new record gets its address
  get method() {
    return creating.value ? 'post' as const : 'put' as const;
  },
  path: () => (creating.value ? '/users' : `/users/${props.id}`),
  changed: () => user.value?.changed ?? null,
  done: take,
  problemKey: accessProblemKey,
});
const allErrors = computed(() => [...missing.value, ...errors.value]);
const fieldErrors = (field: string): string[] => fieldErrorKeys(allErrors.value, field).map((key) => t(key));
const attributeErrors = computed(() => Object.fromEntries(allErrors.value.filter((error) => error.field.startsWith('attributes.')).map((error) => [error.field.slice('attributes.'.length), error.code])));

useUnsavedChanges(() => dirty.value);

// the result stands at the top, the button also at the end of the form
watch([message, conflict], ([text, changed]) => {
  if (text !== null || changed) {
    window.scrollTo({ top: 0 });
  }
});

const { remove, busy: removing, error: removeError } = useDelete({
  type: 'user',
  path: (id) => `/users/${id}`,
  problemKey: accessProblemKey,
  done: () => {
    leaving = true;
    password.value = '';
    stored.value = form.value;
    void router.push({ name: 'users' });
  },
});

function take(data: BackendUser): void {
  user.value = data;
  form.value = {
    username: data.username,
    name: data.name,
    email: data.email,
    active: data.active,
    roleId: data.roleId,
    localeId: data.localeId,
    extendedEditor: data.extendedEditor,
    disabledCache: data.disabledCache,
    attributes: { ...data.attributes },
  };
  stored.value = JSON.parse(JSON.stringify(form.value)) as Form;
  password.value = '';
  repeat.value = '';
}

async function load(): Promise<void> {
  loadError.value = null;
  missing.value = [];
  clear();
  try {
    const [formOptions, data] = await Promise.all([
      session.api().get<BackendUserFormOptions>('/users/form-options'),
      creating.value ? null : session.api().get<BackendUser>(`/users/${props.id}`),
    ]);
    options.value = formOptions;
    if (data !== null) {
      take(data);
      return;
    }
    user.value = null;
    const own = formOptions.locales.find((item) => item.locale === session.session?.user.locale) ?? formOptions.locales[0];
    form.value = { username: '', name: '', email: '', active: true, roleId: null, localeId: own?.id ?? null, extendedEditor: false, disabledCache: false, attributes: initialValues(attributeFields(formOptions.attributes.fields, {})) };
    stored.value = JSON.parse(JSON.stringify(form.value)) as Form;
  } catch (error) {
    noteMissing(error);
    const status = error instanceof ApiError ? error.status : -1;
    loadError.value = t(status === 404 ? 'access.user.notFound' : status === 403 ? 'access.user.forbidden' : 'save.failed');
  }
}

/** What the changes mean for the person, as a question before saving; null: nothing to ask */
function consequences(input: Partial<Form>): string | null {
  const lines: string[] = [];
  if (input.roleId !== undefined && selectedRole.value?.administrator) {
    lines.push(t('access.user.confirm.admin'));
  }
  if (input.active === false) {
    lines.push(t('access.user.confirm.inactive'));
  }
  if (!creating.value && (input.roleId !== undefined || input.username !== undefined || input.active !== undefined || password.value !== '')) {
    lines.push(t(user.value?.self ? 'access.user.confirm.self' : 'access.user.confirm.signedOut'));
  }

  return lines.length > 0 ? lines.join(' ') : null;
}

async function submit(force = false): Promise<void> {
  if (form.value === null || saving.value) {
    return;
  }
  clear();
  notice.value = null;
  const now = form.value;
  missing.value = (['name', 'username', 'email', 'roleId', 'localeId'] as const)
    .filter((field) => now[field] === null || String(now[field]).trim() === '')
    .map((field) => ({ field, code: 'required' }));
  if (creating.value && password.value === '') {
    missing.value.push({ field: 'password', code: 'required' });
  }
  if (missing.value.length > 0 || passwordsDiffer(password.value, repeat.value)) {
    message.value = { type: 'error', text: t(missing.value.length > 0 ? 'save.invalid' : 'access.passwords.mismatch') };
    return;
  }
  const input = creating.value ? now : changedFields.value;
  const text = consequences(input);
  if (text !== null && !(await ask({ title: creating.value ? t('access.users.new') : t('access.user.confirmTitle', { name: now.name }), text, confirmLabel: t(creating.value ? 'access.user.create' : 'access.user.save') }))) {
    return;
  }
  const isNew = creating.value;
  if (!(await save({ ...input, ...(password.value !== '' ? { password: password.value } : {}) }, force)) || user.value === null) {
    return;
  }
  if (user.value.self && user.value.signedOut) {
    session.expired();
    await router.replace({ name: 'login' });
  } else if (isNew) {
    await router.replace({ name: 'user', params: { id: String(user.value.id) } });
  }
}

/** One of the actions beside the form, with its message */
async function run(action: () => Promise<string | null>): Promise<void> {
  if (working.value) {
    return;
  }
  working.value = true;
  notice.value = null;
  try {
    const text = await action();
    if (text !== null) {
      notice.value = { type: 'success', text };
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    notice.value = { type: 'error', text: t(accessProblemKey(error.problem) ?? problemKey(error.problem)) };
  } finally {
    working.value = false;
  }
}

/** Takes over the state of lock and API access without touching the input in the form */
async function refresh(): Promise<void> {
  const data = await session.api().get<BackendUser>(`/users/${props.id}`);
  const present = user.value;
  if (present !== null) {
    user.value = { ...present, lockedUntil: data.lockedUntil, failedLogins: data.failedLogins, apiAccess: data.apiAccess };
  }
}

const unlock = (): Promise<void> => run(async () => {
  await session.api().post(`/users/${props.id}/unlock`);
  await refresh();

  return t('access.user.unlocked');
});

const createKey = (): Promise<void> => run(async () => {
  if (user.value?.apiAccess && !(await ask({ title: t('access.user.apiRenewTitle'), text: t('access.user.apiRenewText'), confirmLabel: t('access.user.apiRenew'), danger: true }))) {
    return null;
  }
  const answer = await session.api().post<{ apiKey: string }>(`/users/${props.id}/api-key`);
  copied.value = false;
  apiKey.value = answer.apiKey;
  await refresh();

  return null;
});

const removeKey = (): Promise<void> => run(async () => {
  if (!(await ask({ title: t('access.user.apiRemoveTitle'), text: t('access.user.apiRemoveText'), confirmLabel: t('access.user.apiRemove'), danger: true }))) {
    return null;
  }
  await session.api().delete(`/users/${props.id}/api-key`);
  await refresh();

  return t('access.user.apiRemoved');
});

async function copy(): Promise<void> {
  if (apiKey.value !== null) {
    await navigator.clipboard.writeText(apiKey.value).then(() => { copied.value = true; }, () => undefined);
  }
}

onMounted(load);
watch(() => props.id, (id) => {
  // after creating, the page has the new user already
  if (id === undefined || user.value?.id !== Number(id)) {
    void load();
  }
});
</script>

<template>
  <PageHeader :title="creating ? t('access.users.new') : user?.name || t('access.user.unnamed', { id })">
    <template #actions>
      <v-btn variant="text" :prepend-icon="mdiArrowLeft" :to="{ name: 'users' }">{{ t('access.user.back') }}</v-btn>
      <v-btn v-if="form && !readonly" color="primary" variant="flat" :loading="saving" :disabled="!creating && !dirty" @click="submit()">{{ t(creating ? 'access.user.create' : 'access.user.save') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-progress-linear v-else-if="!form || !options" indeterminate :aria-label="t('access.users.title')" />
  <template v-else>
    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="submit(true)" />
    <v-alert v-if="notice" :type="notice.type" variant="tonal" density="compact" class="mb-3" :role="notice.type === 'success' ? 'status' : 'alert'">{{ notice.text }}</v-alert>
    <v-alert v-if="removeError" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ removeError }}</v-alert>
    <v-alert v-if="readonly" type="info" variant="tonal" class="mb-3">{{ t('access.user.readonly') }}</v-alert>
    <v-alert v-else-if="user?.self" type="info" variant="tonal" class="mb-3">
      {{ t('access.user.self') }}
      <router-link :to="{ name: 'profile' }">{{ t('access.user.toProfile') }}</router-link>
    </v-alert>
    <v-alert v-if="user?.lockedUntil" type="warning" variant="tonal" class="mb-3">
      <p>{{ t('access.user.lockedUntil', { n: user.failedLogins, date: formatDateTime(user.lockedUntil, locale) }, user.failedLogins) }}</p>
      <p class="mt-1">{{ t('access.user.lockedText') }}</p>
      <v-btn v-if="!readonly" size="small" variant="tonal" class="mt-2" :prepend-icon="mdiLockOpenVariantOutline" :loading="working" @click="unlock">{{ t('access.user.unlock') }}</v-btn>
    </v-alert>

    <v-form class="user" :readonly="readonly" @submit.prevent="submit()">
      <v-card variant="outlined">
        <v-card-title tag="h2">{{ t('access.user.person') }}</v-card-title>
        <v-card-text>
          <div class="user__field">
            <v-text-field v-model="form.name" :label="`${t('access.user.name')} *`" :error-messages="fieldErrors('name')" aria-describedby="user-hint-name" maxlength="255" autocomplete="off" />
            <InfoHint id="user-hint-name" :label="t('access.user.name')" :text="t('access.user.nameHint')" />
          </div>
          <div class="user__field">
            <v-text-field v-model="form.email" type="email" :label="`${t('access.user.email')} *`" :error-messages="fieldErrors('email')" aria-describedby="user-hint-email" maxlength="120" autocomplete="off" />
            <InfoHint id="user-hint-email" :label="t('access.user.email')" :text="t('access.user.emailHint')" />
          </div>
          <p v-if="user" class="text-body-2 text-medium-emphasis">{{ t('access.user.lastLogin', { date: user.lastLogin ? formatDateTime(user.lastLogin, locale) : t('access.users.never') }) }}</p>
        </v-card-text>
      </v-card>

      <v-card variant="outlined">
        <v-card-title tag="h2">{{ t('access.user.access') }}</v-card-title>
        <v-card-text>
          <div class="user__field">
            <v-text-field v-model="form.username" :label="`${t('access.user.username')} *`" :error-messages="fieldErrors('username')" aria-describedby="user-hint-username" maxlength="255" autocomplete="off" />
            <InfoHint id="user-hint-username" :label="t('access.user.username')" :text="t('access.user.usernameHint')" />
          </div>
          <div class="user__field">
            <v-select v-model="form.roleId" :items="roleItems" :label="`${t('access.user.role')} *`" :error-messages="fieldErrors('roleId')" aria-describedby="user-hint-role" />
            <InfoHint id="user-hint-role" :label="t('access.user.role')" :text="t('access.user.roleHint')" />
          </div>
          <p v-if="selectedRole" class="mb-3 text-body-2">
            <span v-if="selectedRole.description" class="d-block">{{ selectedRole.description }}</span>
            <router-link :to="{ name: 'role', params: { id: String(selectedRole.id) } }" target="_blank">{{ t('access.user.showRole') }}</router-link>
          </p>
          <v-alert v-if="selectedRole?.administrator" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('access.user.adminWarning') }}</v-alert>
          <v-switch v-model="form.active" :label="t('access.user.active')" :disabled="user?.self || readonly" color="primary" :hint="t('access.user.activeHint')" persistent-hint />
        </v-card-text>
      </v-card>

      <v-card v-if="!readonly" variant="outlined">
        <v-card-title tag="h2">{{ t('access.user.password') }}</v-card-title>
        <v-card-text>
          <p class="mb-3">{{ t(creating ? 'access.user.passwordShare' : 'access.user.passwordKeep') }}</p>
          <PasswordFields v-model:password="password" v-model:repeat="repeat" :label="t(creating ? 'access.user.password' : 'access.user.passwordNew')" :min-length="options.minPasswordLength" :username="form.username" :errors="fieldErrors('password')" :required="creating" suggest />
          <p v-if="!creating && password !== ''" class="text-body-2">{{ t('access.user.passwordShare') }}</p>
        </v-card-text>
      </v-card>

      <v-card variant="outlined">
        <v-card-title tag="h2">{{ t('access.user.comfort') }}</v-card-title>
        <v-card-text>
          <v-select v-model="form.localeId" :items="localeItems" :label="`${t('access.user.language')} *`" :error-messages="fieldErrors('localeId')" :hint="t('access.user.languageHint')" persistent-hint class="mb-3" />
          <v-checkbox v-model="form.extendedEditor" :label="t('access.user.extendedEditor')" :hint="t('access.user.extendedEditorHint')" :disabled="readonly" persistent-hint />
          <v-checkbox v-model="form.disabledCache" :label="t('access.user.disabledCache')" :hint="t('access.user.disabledCacheHint')" :disabled="readonly" persistent-hint />
        </v-card-text>
      </v-card>

      <v-card v-if="options.attributes.fields.length > 0 || options.attributes.unsupported.length > 0" variant="outlined">
        <v-card-title tag="h2">{{ t('access.user.attributes') }}</v-card-title>
        <v-card-text>
          <AttributeForm v-model="form.attributes" table="s_core_auth_attributes" :errors="attributeErrors" :readonly="readonly" />
        </v-card-text>
      </v-card>
      <div v-if="!readonly" class="d-flex justify-end">
        <v-btn type="submit" color="primary" variant="flat" :loading="saving" :disabled="!creating && !dirty">{{ t(creating ? 'access.user.create' : 'access.user.save') }}</v-btn>
      </div>
    </v-form>

    <div v-if="user" class="user mt-4">
      <v-card variant="outlined">
        <v-card-title tag="h2" class="text-wrap">{{ t('access.user.api') }}</v-card-title>
        <v-card-text>
          <p>{{ t('access.user.apiText') }}</p>
          <p class="mt-2 font-weight-medium">{{ t(user.apiAccess ? 'access.user.apiOn' : 'access.user.apiOff') }}</p>
          <p v-if="user.activeTokens > 0" class="mt-2">{{ t('access.user.tokens', user.activeTokens) }}</p>
          <div class="d-flex flex-wrap ga-2 mt-3">
            <v-btn variant="tonal" size="small" :to="{ name: 'integration-tokens' }">{{ t('access.user.toTokens') }}</v-btn>
            <template v-if="!readonly">
              <v-btn variant="tonal" size="small" :prepend-icon="mdiKeyVariant" :loading="working" @click="createKey">{{ t(user.apiAccess ? 'access.user.apiRenew' : 'access.user.apiCreate') }}</v-btn>
              <v-btn v-if="user.apiAccess" variant="text" color="error" size="small" :loading="working" @click="removeKey">{{ t('access.user.apiRemove') }}</v-btn>
            </template>
          </div>
        </v-card-text>
      </v-card>
      <div v-if="session.can('usermanager', 'delete') && user.editable && !user.self">
        <v-btn variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="removing" @click="remove(user.id, user.name)">{{ t('access.user.delete') }}</v-btn>
      </div>
    </div>
  </template>

  <v-dialog :model-value="apiKey !== null" max-width="640" persistent aria-labelledby="user-api-key-title">
    <v-card v-if="apiKey">
      <v-card-title id="user-api-key-title" tag="h2">{{ t('access.user.apiCreatedTitle') }}</v-card-title>
      <v-card-text>
        <v-alert type="warning" variant="tonal" class="mb-4">{{ t('access.user.apiCreatedText') }}</v-alert>
        <v-text-field :model-value="apiKey" :label="t('access.user.apiKey')" readonly autocomplete="off" class="user__key" @focus="($event.target as HTMLInputElement).select()" />
      </v-card-text>
      <v-card-actions>
        <v-btn variant="text" :prepend-icon="mdiContentCopy" @click="copy">{{ t(copied ? 'access.user.copied' : 'access.user.copy') }}</v-btn>
        <v-spacer />
        <v-btn color="primary" variant="flat" @click="apiKey = null">{{ t('access.user.done') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.user {
  display: grid;
  gap: 16px;
  max-width: 760px;
}
.user__field {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.user__key :deep(input) {
  font-family: monospace;
}
</style>
