<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Copies one or several shopping worlds, optionally for one kind of device only.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SavedEmotion } from '../../api/types/emotions';
import { useDialogClose } from '../../composables/useDialogClose';
import { problemKey } from '../../composables/useSave';
import { focusFirstError, returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { copyName, DEVICE_GROUPS, type DeviceGroup } from './emotions';
import { nameList } from './hints';

const props = defineProps<{ items: ReadonlyArray<{ id: number; name: string; landingPage: boolean }> }>();
const open = defineModel<boolean>('open', { required: true });
/** $failed: text about those that could not be copied */
const emit = defineEmits<{ copied: [copies: SavedEmotion[], failed: string | null] }>();
const { t, te } = useI18n();
const session = useSessionStore();
const id = useId();
returnFocus(open);

const CHOICES = ['keep', 'phone', 'tablet', 'desktop'] as const;
const single = computed(() => (props.items.length === 1 ? props.items[0]! : null));
const name = ref('');
const devices = ref<'keep' | DeviceGroup>('keep');
const saving = ref(false);
const error = ref<string | null>(null);
const nameError = ref<string[]>([]);

watch(open, (value) => {
  if (value) {
    name.value = single.value === null ? '' : copyName(single.value.name, t);
    devices.value = 'keep';
    error.value = null;
    nameError.value = [];
  }
}, { immediate: true });

watch(name, () => { nameError.value = []; });
const { changed, close, onEscape } = useDialogClose(open, () => [name.value.trim(), devices.value], () => saving.value);
const form = ref<HTMLFormElement | null>(null);

async function submit(): Promise<void> {
  if (saving.value) {
    return;
  }
  error.value = null;
  nameError.value = [];
  if (single.value !== null && name.value.trim() === '') {
    nameError.value = [t('form.error.required')];
    void focusFirstError(() => form.value);
    return;
  }
  saving.value = true;
  const copies: SavedEmotion[] = [];
  const failed: string[] = [];
  let reason = '';
  try {
    for (const item of props.items) {
      try {
        copies.push(await session.api().post<SavedEmotion>(`/emotions/${item.id}/duplicate`, {
          name: single.value === null ? copyName(item.name, t) : name.value.trim(),
          ...(devices.value === 'keep' ? {} : { devices: [...DEVICE_GROUPS[devices.value]] }),
        }));
      } catch (e) {
        if (!(e instanceof ApiError)) {
          throw e;
        }
        const code = e.problem.errors?.find(({ field }) => field.split('.').pop() === 'name')?.code;
        if (single.value !== null && code !== undefined) {
          nameError.value = [t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')];
        }
        failed.push(item.name);
        reason = t(problemKey(e.problem));
      }
    }
    const text = failed.length === 0 ? null : t('emotions.copy.failed', { names: nameList(failed, t), reason });
    if (copies.length === 0) {
      error.value = text;
    } else {
      open.value = false;
      emit('copied', copies, text);
    }
  } finally {
    saving.value = false;
  }
  if (nameError.value.length > 0) {
    void focusFirstError(() => form.value);
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="560" :persistent="changed" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => value || close()" @keydown.esc="onEscape">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ single ? t('emotions.copy.title', { name: single.name }) : t('emotions.copy.titleMany', items.length) }}</v-card-title>
      <form ref="form" novalidate @submit.prevent="submit">
        <v-card-text>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ error }}</v-alert>
          <v-text-field v-if="single" v-model="name" :label="t('emotions.copy.name')" maxlength="255" autofocus required aria-required="true" :error-messages="nameError" class="mb-2" />
          <v-radio-group v-model="devices" :label="t('emotions.copy.devices')" hide-details class="mb-3">
            <v-radio v-for="choice in CHOICES" :key="choice" :value="choice" :label="t(`emotions.copy.${choice}`)" />
          </v-radio-group>
          <p>{{ t(single ? 'emotions.copy.note' : 'emotions.copy.noteMany') }}</p>
          <p v-if="items.some(({ landingPage }) => landingPage)" class="mt-2">{{ t('emotions.copy.noteLandingPage') }}</p>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="outlined" :disabled="saving" @click="close">{{ t('emotions.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" type="submit" :loading="saving">{{ t('emotions.copy.submit') }}</v-btn>
        </v-card-actions>
      </form>
    </v-card>
  </v-dialog>
</template>
