<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Name and file of a template; without a template a new one.
import { ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionTemplate } from '../../api/types/emotions';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDialogClose } from '../../composables/useDialogClose';
import { useErrorReset } from '../../composables/useErrorReset';
import { useSave } from '../../composables/useSave';
import { focusFirstError, returnFocus } from '../../focus';

const props = defineProps<{ template: EmotionTemplate | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [template: EmotionTemplate]; reload: [] }>();
const { t } = useI18n();
const id = useId();
returnFocus(open);

const name = ref('');
const file = ref('');
const { save, saving, message, conflict, errors, fieldErrors, clear } = useSave<{ name: string; file: string }, EmotionTemplate>({
  get method() {
    return props.template === null ? 'post' as const : 'put' as const;
  },
  path: () => (props.template === null ? '/emotion-templates' : `/emotion-templates/${props.template.id}`),
  changed: () => props.template?.changed ?? null,
  done: (answer) => {
    open.value = false;
    emit('saved', answer);
  },
});

watch(open, (value) => {
  if (value) {
    name.value = props.template?.name ?? '';
    file.value = props.template?.file ?? '';
    clear();
  }
}, { immediate: true });

useErrorReset({ name: () => name.value, file: () => file.value }, { errors, message });
const { changed, close, onEscape } = useDialogClose(open, () => [name.value.trim(), file.value.trim()], () => saving.value);
const form = ref<HTMLFormElement | null>(null);

const fileErrors = (): string[] => (errors.value.some(({ field, code }) => field === 'file' && code === 'format') ? [t('emotions.template.fileFormat')] : fieldErrors('file'));

async function submit(force = false): Promise<void> {
  if (!await save({ name: name.value.trim(), file: file.value.trim() }, force)) {
    void focusFirstError(() => form.value);
  }
}

/** The list loads the current state; the input would belong to the old one */
function reload(): void {
  open.value = false;
  emit('reload');
}
</script>

<template>
  <v-dialog :model-value="open" max-width="560" :persistent="changed" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => value || close()" @keydown.esc="onEscape">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ template === null ? t('emotions.template.create') : t('emotions.template.edit', { name: template.name }) }}</v-card-title>
      <form ref="form" novalidate @submit.prevent="submit()">
        <v-card-text>
          <SaveMessages :message="message?.type === 'success' ? null : message" :conflict="conflict" @reload="reload" @force="submit(true)" />
          <v-text-field v-model="name" :label="t('emotions.template.name')" :hint="t('emotions.template.nameHint')" persistent-hint maxlength="255" autofocus required aria-required="true" class="mb-3" :error-messages="fieldErrors('name')" />
          <v-text-field v-model="file" :label="t('emotions.template.file')" :hint="t('emotions.template.fileHint')" persistent-hint maxlength="255" required aria-required="true" autocapitalize="off" spellcheck="false" :error-messages="fileErrors()" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="outlined" :disabled="saving" @click="close">{{ t('emotions.cancel') }}</v-btn>
          <v-btn color="primary" variant="flat" type="submit" :loading="saving">{{ t('emotions.template.save') }}</v-btn>
        </v-card-actions>
      </form>
    </v-card>
  </v-dialog>
</template>
