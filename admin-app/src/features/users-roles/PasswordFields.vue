<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// New password twice, with its strength, showing and a suggestion. The parent checks that both are the same.
import { mdiAutoFix, mdiEyeOffOutline, mdiEyeOutline } from '@mdi/js';
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { passwordsDiffer, passwordStrength, randomPassword } from './usersRoles';

const props = defineProps<{
  label: string;
  minLength: number;
  username?: string;
  required?: boolean;
  errors?: string[];
  /** Offers a random password, for the account of someone else */
  suggest?: boolean;
}>();
const password = defineModel<string>('password', { required: true });
const repeat = defineModel<string>('repeat', { required: true });
const { t } = useI18n();
const id = useId();

const visible = ref(false);
const left = ref(false);
const strength = computed(() => passwordStrength(password.value, props.minLength, props.username));
const COLORS = ['error', 'warning', 'success', 'success'];
const mismatch = computed(() => passwordsDiffer(password.value, repeat.value) && (left.value || repeat.value.length >= password.value.length));

function suggestPassword(): void {
  // a model has the new value only after the parent has passed it back
  const suggestion = randomPassword();
  password.value = suggestion;
  repeat.value = suggestion;
  visible.value = true;
}
</script>

<template>
  <v-text-field
    v-model="password"
    :type="visible ? 'text' : 'password'"
    :label="required ? `${label} *` : label"
    :error-messages="errors ?? []"
    :aria-describedby="`${id}-hint ${id}-strength`"
    :aria-required="required"
    autocomplete="new-password"
    maxlength="255"
    class="mb-1"
    hide-details="auto"
  >
    <template #append-inner>
      <v-btn :icon="visible ? mdiEyeOffOutline : mdiEyeOutline" variant="text" size="small" :aria-label="t(visible ? 'access.passwords.hide' : 'access.passwords.show')" @click="visible = !visible" />
    </template>
  </v-text-field>
  <p :id="`${id}-hint`" class="text-body-2 text-medium-emphasis mb-1">{{ t('access.passwords.hint', { min: minLength }) }}</p>
  <div :id="`${id}-strength`" class="mb-3" role="status">
    <template v-if="password !== ''">
      <v-progress-linear :model-value="[10, 35, 70, 100][strength]" :color="COLORS[strength]" height="6" rounded aria-hidden="true" class="mb-1" />
      <span class="text-body-2">{{ t(`access.passwords.strength.${strength}`, { min: minLength }) }}</span>
    </template>
  </div>
  <v-btn v-if="suggest" variant="tonal" size="small" :prepend-icon="mdiAutoFix" class="mb-3" @click="suggestPassword">{{ t('access.passwords.generate') }}</v-btn>
  <v-text-field
    v-if="required || password !== ''"
    v-model="repeat"
    :type="visible ? 'text' : 'password'"
    :label="required || password !== '' ? `${t('access.passwords.repeat')} *` : t('access.passwords.repeat')"
    :error-messages="mismatch ? [t('access.passwords.mismatch')] : []"
    autocomplete="new-password"
    maxlength="255"
    @blur="left = repeat !== '' || password !== ''"
  />
</template>
