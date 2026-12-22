<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Question for the own password before a critical action (passwordPrompt.ts). A wrong password keeps the dialog open; the
// action behind it goes on by itself after the confirmation. Texts: i18n/shared.ts.
import { mdiEyeOffOutline, mdiEyeOutline } from '@mdi/js';
import { onBeforeUnmount, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../api/client';
import { returnFocus } from '../focus';
import type { PasswordQuestion } from '../passwordPrompt';
import { useSessionStore } from '../stores/session';

const props = defineProps<{ question: PasswordQuestion }>();
const { t } = useI18n();
const session = useSessionStore();
const id = useId();

const password = ref('');
const visible = ref(false);
const busy = ref(false);
const error = ref<string | null>(null);
let answered = false;
const open = ref(true);
returnFocus(open);

function answer(confirmed: boolean): void {
  if (!answered) {
    answered = true;
    props.question.answer(confirmed);
  }
}

async function submit(): Promise<void> {
  if (busy.value) {
    return;
  }
  if (password.value === '') {
    error.value = t('passwordPrompt.required');
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    await session.api().post('/auth/confirm-password', { password: password.value });
    answer(true);
  } catch (e) {
    const status = e instanceof ApiError ? e.status : -1;
    error.value = t(status === 422 ? 'passwordPrompt.wrong' : status === 0 ? 'passwordPrompt.offline' : 'passwordPrompt.failed');
    password.value = '';
  } finally {
    busy.value = false;
  }
}

function cancel(): void {
  if (!busy.value) {
    answer(false);
  }
}

// the session has ended meanwhile: the layout goes away with the question
onBeforeUnmount(() => {
  answer(false);
  open.value = false;
});
</script>

<template>
  <!-- persistent: as in ConfirmDialog.vue -->
  <v-dialog :model-value="true" persistent max-width="480" :aria-labelledby="`${id}-title`" :aria-describedby="`${id}-text`" @update:model-value="cancel">
    <v-card @keydown.esc.stop="!busy && cancel()">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('passwordPrompt.title') }}</v-card-title>
      <v-form @submit.prevent="submit">
        <v-card-text>
          <p :id="`${id}-text`" class="mb-4">{{ t('passwordPrompt.text') }}</p>
          <!-- for password managers: whose password it is -->
          <input type="text" name="username" autocomplete="username" :value="session.session?.user.username" hidden readonly />
          <v-text-field
            v-model="password"
            :type="visible ? 'text' : 'password'"
            :label="t('passwordPrompt.password')"
            :error-messages="error ? [error] : []"
            autocomplete="current-password"
            autofocus
            maxlength="4096"
          >
            <template #append-inner>
              <v-btn
                :icon="visible ? mdiEyeOffOutline : mdiEyeOutline"
                variant="text"
                size="small"
                :aria-label="t(visible ? 'passwordPrompt.hide' : 'passwordPrompt.show')"
                @click="visible = !visible"
              />
            </template>
          </v-text-field>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="cancel">{{ t('confirm.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('passwordPrompt.confirm') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>
