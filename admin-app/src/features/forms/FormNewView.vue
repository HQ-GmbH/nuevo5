<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// New form: only what is needed for the beginning. It is created inactive, everything else stands on its page.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import type { ShopForm } from '../../api/types/forms';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { useSessionStore } from '../../stores/session';
import { LIMITS, type Starter, starter } from './forms';

const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();

const kind = ref<Starter>('contact');
const name = ref('');
const email = ref('');
const created = ref(false);
const mayCreate = computed(() => session.can('form', 'createupdate'));
useUnsavedChanges(() => !created.value && ((name.value ?? '') !== '' || (email.value ?? '') !== ''));

const { saving, conflict, message, save, errors, fieldErrors } = useSave<object, ShopForm>({
  method: 'post',
  path: () => '/forms',
  changed: () => null,
  done: (answer) => {
    created.value = true;
    void router.replace({ name: 'form', params: { id: String(answer.id) } });
  },
});

function fieldTexts(field: string): string[] {
  const code = errors.value.find((error) => error.field === field)?.code ?? '';
  const key = `forms.error.${field}_${code}`;

  return te(key) ? [t(key)] : fieldErrors(field);
}

async function create(): Promise<void> {
  await save({ name: name.value ?? '', email: email.value ?? '', ...starter(kind.value, locale.value) });
}
</script>

<template>
  <PageHeader :title="t('forms.new')" :subtitle="t('forms.newIntro')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'forms' }">{{ t('forms.back') }}</v-btn>
    </template>
  </PageHeader>
  <SaveMessages :message="message" :conflict="conflict" />
  <v-alert v-if="!mayCreate" type="info" variant="tonal">{{ t('forms.mayNotCreate') }}</v-alert>
  <v-form v-else @submit.prevent="create">
    <v-card tag="section">
      <v-card-text>
        <v-radio-group v-model="kind" :label="t('forms.starter.label')" class="mb-2">
          <v-radio v-for="value in (['contact', 'empty'] as const)" :key="value" :value="value" :label="t(`forms.starter.${value}`)" />
        </v-radio-group>
        <v-text-field v-model="name" :label="t('forms.field.name')" :hint="t('forms.field.nameHint')" persistent-hint required aria-required="true" :maxlength="LIMITS.name" class="mb-3" :error-messages="fieldTexts('name')" />
        <v-text-field v-model="email" :label="t('forms.field.email')" :hint="t('forms.field.emailHint')" persistent-hint required aria-required="true" autocomplete="off" :maxlength="LIMITS.email" class="mb-4" :error-messages="fieldTexts('email')" />
        <div class="save-row">
          <v-btn type="submit" color="primary" variant="flat" :loading="saving">{{ t('forms.createNow') }}</v-btn>
        </div>
      </v-card-text>
    </v-card>
  </v-form>
</template>
