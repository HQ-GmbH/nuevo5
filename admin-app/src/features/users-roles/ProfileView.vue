<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Own profile: details, language and password. For every signed-in user, without a right.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError } from '../../api/client';
import type { BackendProfile } from '../../api/types/users-roles';
import PageHeader from '../../components/PageHeader.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import PasswordFields from './PasswordFields.vue';
import { fieldErrorKeys, languageName } from './usersRoles';

const { t, locale } = useI18n();
const session = useSessionStore();

interface Message { type: 'success' | 'error'; text: string }

const profile = ref<BackendProfile | null>(null);
const loadError = ref(false);
const localeId = ref<number | null>(null);
const savingLanguage = ref(false);
const languageMessage = ref<Message | null>(null);
const current = ref('');
const password = ref('');
const repeat = ref('');
const savingPassword = ref(false);
const passwordMessage = ref<Message | null>(null);
const errors = ref<FieldError[]>([]);

const languages = computed(() => (profile.value?.locales ?? []).map((item) => ({ value: item.id, title: languageName(item.locale, locale.value, item.name) })));
const details = computed(() => profile.value === null ? [] : [
  { label: t('access.user.name'), value: profile.value.name },
  { label: t('access.user.username'), value: profile.value.username },
  { label: t('access.user.email'), value: profile.value.email },
  { label: t('access.user.role'), value: [profile.value.role ?? t('access.profile.none'), profile.value.roleDescription].filter(Boolean).join(' – ') },
]);

function take(data: BackendProfile): void {
  profile.value = data;
  localeId.value = data.localeId;
}

async function load(): Promise<void> {
  loadError.value = false;
  try {
    take(await session.api().get<BackendProfile>('/profile'));
  } catch {
    loadError.value = true;
  }
}

function errorText(error: unknown): string {
  if (!(error instanceof ApiError)) {
    throw error;
  }

  return t(problemKey(error.problem));
}

async function saveLanguage(): Promise<void> {
  if (savingLanguage.value) {
    return;
  }
  savingLanguage.value = true;
  languageMessage.value = null;
  try {
    take(await session.api().put<BackendProfile>('/profile', { localeId: localeId.value }));
    // the page follows the language of the user (main.ts), the menu has translated entries
    await session.restore();
    await session.loadMenu().catch(() => undefined);
    languageMessage.value = { type: 'success', text: t('access.profile.languageSaved') };
  } catch (error) {
    languageMessage.value = { type: 'error', text: errorText(error) };
  } finally {
    savingLanguage.value = false;
  }
}

async function savePassword(): Promise<void> {
  if (savingPassword.value) {
    return;
  }
  errors.value = [];
  passwordMessage.value = null;
  if (current.value === '' || password.value === '' || password.value !== repeat.value) {
    errors.value = [
      ...(current.value === '' ? [{ field: 'currentPassword', code: 'required' }] : []),
      ...(password.value === '' ? [{ field: 'newPassword', code: 'required' }] : []),
    ];
    passwordMessage.value = { type: 'error', text: t(errors.value.length > 0 ? 'save.invalid' : 'access.passwords.mismatch') };
    return;
  }
  savingPassword.value = true;
  try {
    await session.api().post('/profile/password', { currentPassword: current.value, newPassword: password.value });
    current.value = password.value = repeat.value = '';
    passwordMessage.value = { type: 'success', text: t('access.profile.passwordSaved') };
  } catch (error) {
    passwordMessage.value = { type: 'error', text: errorText(error) };
    errors.value = error instanceof ApiError ? error.problem.errors ?? [] : [];
  } finally {
    savingPassword.value = false;
  }
}

const fieldErrors = (field: string): string[] => fieldErrorKeys(errors.value, field).map((key) => t(key));

onMounted(load);
</script>

<template>
  <PageHeader :title="t('access.profile.title')" :subtitle="t('access.profile.intro')" />
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">
    {{ t('access.profile.loadFailed') }}
    <v-btn size="small" variant="text" @click="load">{{ t('access.profile.retry') }}</v-btn>
  </v-alert>
  <v-progress-linear v-else-if="!profile" indeterminate :aria-label="t('access.profile.title')" />
  <div v-else class="profile">
    <v-card variant="outlined">
      <v-card-title tag="h2" class="text-h6">{{ t('access.profile.about') }}</v-card-title>
      <v-card-text>
        <dl class="profile__details">
          <template v-for="item in details" :key="item.label">
            <dt>{{ item.label }}</dt>
            <dd>{{ item.value }}</dd>
          </template>
        </dl>
        <p class="text-body-2 text-medium-emphasis mt-3">{{ t('access.profile.aboutText') }}</p>
      </v-card-text>
    </v-card>
    <v-card variant="outlined">
      <v-card-title tag="h2" class="text-h6">{{ t('access.profile.language') }}</v-card-title>
      <v-form @submit.prevent="saveLanguage">
        <v-card-text>
          <v-alert v-if="languageMessage" :type="languageMessage.type" variant="tonal" density="compact" class="mb-3" :role="languageMessage.type === 'success' ? 'status' : 'alert'">{{ languageMessage.text }}</v-alert>
          <v-select v-model="localeId" :items="languages" :label="t('access.user.language')" :hint="t('access.user.languageHint')" persistent-hint />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn type="submit" color="primary" variant="flat" :loading="savingLanguage" :disabled="localeId === profile.localeId">{{ t('access.profile.saveLanguage') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
    <v-card variant="outlined">
      <v-card-title tag="h2" class="text-h6">{{ t('access.profile.password') }}</v-card-title>
      <v-form @submit.prevent="savePassword">
        <v-card-text>
          <v-alert v-if="passwordMessage" :type="passwordMessage.type" variant="tonal" density="compact" class="mb-3" :role="passwordMessage.type === 'success' ? 'status' : 'alert'">{{ passwordMessage.text }}</v-alert>
          <p class="mb-3">{{ t('access.profile.passwordText') }}</p>
          <input type="text" name="username" autocomplete="username" :value="profile.username" hidden readonly />
          <v-text-field v-model="current" type="password" :label="`${t('access.profile.current')} *`" :error-messages="fieldErrors('currentPassword')" autocomplete="current-password" maxlength="4096" />
          <PasswordFields v-model:password="password" v-model:repeat="repeat" :label="t('access.profile.newPassword')" :min-length="profile.minPasswordLength" :username="profile.username" :errors="fieldErrors('newPassword')" required />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn type="submit" color="primary" variant="flat" :loading="savingPassword">{{ t('access.profile.savePassword') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </div>
</template>

<style scoped>
.profile {
  display: grid;
  gap: 16px;
  max-width: 720px;
}
.profile__details {
  display: grid;
  grid-template-columns: minmax(120px, max-content) 1fr;
  gap: 6px 16px;
}
.profile__details dt {
  color: rgba(var(--v-theme-on-surface), 0.7);
}
.profile__details dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
