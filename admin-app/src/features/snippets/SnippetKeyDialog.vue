<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creates a snippet, or gives one another namespace and name (all shops and languages).
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { SnippetSet, SnippetSetKey } from '../../api/types/snippets';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { setKey, setTitle } from './snippets';

const props = defineProps<{
  /** Snippet to rename; null: create one */
  rename: { namespace: string; name: string } | null;
  sets: SnippetSet[];
  /** Chosen in the list */
  set: SnippetSetKey;
  namespace: string | null;
  maxText: number;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ done: [cachesCleared: boolean, text: string] }>();
const { t, te } = useI18n();
const session = useSessionStore();
returnFocus(open);

const namespace = ref('');
const name = ref('');
const text = ref('');
const target = ref('');
const sending = ref(false);
const message = ref<string | null>(null);
const errors = ref<Record<string, string[]>>({});
/** A click beside the dialog does not throw typed text away */
const typed = computed(() => text.value !== '' || name.value !== (props.rename?.name ?? ''));
const choices = computed(() => props.sets.map((set) => ({ value: setKey(set), title: setTitle(set) })));

watch(open, (value) => {
  if (value) {
    namespace.value = props.rename?.namespace ?? props.namespace ?? '';
    name.value = props.rename?.name ?? '';
    text.value = '';
    target.value = setKey(props.set);
    message.value = null;
    errors.value = {};
  }
}, { immediate: true });

function fieldErrors(field: string): string[] {
  return errors.value[field] ?? [];
}

async function submit(): Promise<void> {
  if (sending.value) {
    return;
  }
  sending.value = true;
  message.value = null;
  errors.value = {};
  const set = props.sets.find((item) => setKey(item) === target.value) ?? props.set;
  try {
    const answer = props.rename !== null
      ? await session.api().post<{ cachesCleared: boolean }>('/snippets/rename', { ...props.rename, newNamespace: namespace.value, newName: name.value })
      : await session.api().post<{ cachesCleared: boolean }>('/snippets', { namespace: namespace.value, name: name.value, shopId: set.shopId, localeId: set.localeId, text: text.value });
    open.value = false;
    emit('done', answer.cachesCleared, t(props.rename !== null ? 'snippets.key.renamed' : 'snippets.key.created'));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = t(problemKey(error.problem));
    for (const { field, code } of error.problem.errors ?? []) {
      const detail = error.problem.templateErrors?.find((item) => item.field === field);
      const key = `snippets.problem.${code}`;
      const plain = field.replace(/^new(.)/, (_all, first: string) => first.toLowerCase());
      errors.value = { ...errors.value, [plain]: [detail && detail.line !== null ? t('snippets.problem.templateLine', { line: detail.line }) : t(te(key) ? key : 'save.invalid'), ...(detail ? [t('snippets.problem.technical', { message: detail.message })] : [])] };
    }
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="640" scrollable :persistent="sending || typed" aria-labelledby="snippet-key-title">
    <v-card>
      <v-card-title id="snippet-key-title" tag="h2" class="text-wrap">{{ t(rename ? 'snippets.key.renameTitle' : 'snippets.key.createTitle') }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ t(rename ? 'snippets.key.renameIntro' : 'snippets.key.createIntro') }}</p>
        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4" role="alert">{{ message }}</v-alert>
        <v-form @submit.prevent="submit">
          <v-text-field v-model="namespace" :label="t('snippets.key.namespace')" :hint="t('snippets.key.namespaceHint')" persistent-hint maxlength="255" autocomplete="off" spellcheck="false" :error-messages="fieldErrors('namespace')" class="mb-3" />
          <v-text-field v-model="name" :label="t('snippets.key.name')" :hint="t('snippets.key.nameHint')" persistent-hint maxlength="255" autocomplete="off" spellcheck="false" :error-messages="fieldErrors('name')" class="mb-3" />
          <template v-if="rename === null">
            <v-select v-model="target" :items="choices" :label="t('snippets.set')" :error-messages="fieldErrors('shopId')" class="mb-3" />
            <v-textarea v-model="text" :label="t('snippets.key.text')" rows="2" max-rows="12" auto-grow :maxlength="maxText" :error-messages="fieldErrors('text')" :max-errors="2" />
          </template>
        </v-form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="sending" @click="open = false">{{ t('snippets.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="sending" @click="submit">{{ t(rename ? 'snippets.key.submitRename' : 'snippets.key.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
