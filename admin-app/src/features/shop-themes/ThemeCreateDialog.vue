<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creates an empty theme that extends another one, as a start for own templates and styles
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type FieldError } from '../../api/client';
import type { ShopTheme } from '../../api/types/shop-themes';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { KEY, suggestKey, themeProblem } from './themes';

const props = defineProps<{ themes: ShopTheme[] }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ created: [theme: ShopTheme] }>();
const { t, te } = useI18n();
const session = useSessionStore();
returnFocus(open);

const form = ref({ name: '', key: '', parentId: null as number | null, description: '', author: '', license: '' });
/** The technical name follows the name until the user changes it */
const ownKey = ref(false);
const sending = ref(false);
const message = ref<string | null>(null);
const errors = ref<FieldError[]>([]);

const parents = computed(() => props.themes.filter((theme) => theme.available && theme.supported).map((theme) => ({ value: theme.id, title: theme.name })));
const typed = computed(() => form.value.name !== '' || form.value.key !== '' || form.value.description !== '');
const ready = computed(() => form.value.name.trim() !== '' && KEY.test(form.value.key) && form.value.parentId !== null);

watch(open, (value) => {
  if (value) {
    // A theme on top of nuevo5's own one needs the fewest files
    const parent = props.themes.find((theme) => theme.key === 'Nuevo5') ?? props.themes.find((theme) => theme.key === 'Responsive');
    form.value = { name: '', key: '', parentId: parent?.id ?? null, description: '', author: '', license: '' };
    ownKey.value = false;
    message.value = null;
    errors.value = [];
  }
}, { immediate: true });
watch(() => form.value.name, (name) => {
  if (!ownKey.value) {
    form.value.key = suggestKey(name);
  }
});

function fieldErrors(field: string): string[] {
  return errors.value.filter((error) => error.field === field).map(({ code }) => t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid'));
}

async function submit(): Promise<void> {
  if (sending.value || !ready.value) {
    return;
  }
  sending.value = true;
  message.value = null;
  errors.value = [];
  try {
    const theme = await session.api().post<ShopTheme>('/shop-themes', { ...form.value, name: form.value.name.trim() });
    open.value = false;
    emit('created', theme);
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    errors.value = error.problem.errors ?? [];
    const own = themeProblem(error.problem);
    message.value = own === null ? t(problemKey(error.problem)) : t(...own);
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :persistent="sending || typed" aria-labelledby="theme-create-title">
    <v-card>
      <v-card-title id="theme-create-title" tag="h2" class="text-wrap">{{ t('themes.create.title') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t('themes.create.intro') }}</p>
        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ message }}</v-alert>
        <v-form @submit.prevent="submit">
          <v-text-field v-model="form.name" required aria-required="true" autofocus maxlength="255" :label="t('themes.create.name')" :hint="t('themes.create.nameHint')" persistent-hint :error-messages="fieldErrors('name')" class="mb-3" />
          <v-select v-model="form.parentId" :items="parents" required aria-required="true" :label="t('themes.create.parent')" :hint="t('themes.create.parentHint')" persistent-hint :error-messages="fieldErrors('parentId')" class="mb-3" />
          <v-text-field v-model="form.key" required aria-required="true" maxlength="100" autocomplete="off" spellcheck="false" :label="t('themes.create.key')" :hint="t('themes.create.keyHint')" persistent-hint :error-messages="form.key !== '' && !KEY.test(form.key) ? [t('form.error.theme_key')] : fieldErrors('key')" class="mb-3" @update:model-value="ownKey = true" />
          <v-textarea v-model="form.description" rows="2" auto-grow maxlength="255" :label="t('themes.create.description')" :error-messages="fieldErrors('description')" class="mb-1" />
          <v-text-field v-model="form.author" maxlength="255" :label="t('themes.info.author')" :error-messages="fieldErrors('author')" class="mb-1" />
          <v-text-field v-model="form.license" maxlength="255" :label="t('themes.info.license')" :hint="t('themes.create.licenseHint')" persistent-hint :error-messages="fieldErrors('license')" />
          <button type="submit" class="d-none" tabindex="-1" aria-hidden="true" />
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="sending" @click="open = false">{{ t('themes.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="sending" :disabled="!ready" @click="submit">{{ t('themes.create.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
