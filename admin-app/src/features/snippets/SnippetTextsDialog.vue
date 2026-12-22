<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Several texts below each other: one snippet in all languages, or the selection of the list in one language.
import { mdiEyeOffOutline, mdiEyeOutline, mdiUndoVariant } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SnippetSaved } from '../../api/types/snippets';
import SandboxPreview from '../../components/SandboxPreview.vue';
import { useConfirm } from '../../composables/confirm';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { changedValues, hasHtml, type TextEntry, textHints } from './snippets';
import { useSnippetSave } from './useSnippetSave';

const props = defineProps<{
  title: string;
  intro: string;
  /** null: still loading */
  entries: TextEntry[] | null;
  failed: boolean;
  maxText: number;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [result: SnippetSaved] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const { saving, conflict, message, save, fieldErrors, clear } = useSnippetSave();
returnFocus(open);

const texts = ref<string[]>([]);
const previews = ref<number[]>([]);
watch(() => props.entries, (entries) => {
  texts.value = (entries ?? []).map((entry) => entry.own ?? '');
  previews.value = [];
  clear();
}, { immediate: true });

const editable = computed(() => session.can('snippet', 'update'));
const changes = computed(() => changedValues(props.entries ?? [], texts.value));

function shown(index: number): string {
  return texts.value[index] || (props.entries?.[index]?.inherited ?? '');
}

function togglePreview(index: number): void {
  previews.value = previews.value.includes(index) ? previews.value.filter((item) => item !== index) : [...previews.value, index];
}

async function close(): Promise<void> {
  if (saving.value) {
    return;
  }
  if (changes.value.length === 0 || await ask({ title: t('unsaved.title'), text: t('unsaved.text'), confirmLabel: t('unsaved.discard'), danger: true })) {
    open.value = false;
  }
}

async function submit(force = false): Promise<void> {
  if (changes.value.length === 0) {
    return;
  }
  const result = await save(changes.value, force);
  if (result !== null) {
    open.value = false;
    emit('saved', result);
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="900" scrollable aria-labelledby="snippet-texts-title" @update:model-value="close">
    <v-card>
      <v-card-title id="snippet-texts-title" tag="h2" class="text-wrap">{{ title }}</v-card-title>
      <v-card-text>
        <p class="mb-4">{{ intro }}</p>
        <v-alert v-if="failed" type="error" variant="tonal" density="compact" role="alert">{{ t('snippets.dialog.loadFailed') }}</v-alert>
        <v-progress-linear v-else-if="entries === null" indeterminate :aria-label="t('list.loading')" />
        <form v-else @submit.prevent="submit()">
          <section v-for="(entry, index) in entries" :key="`${entry.namespace}|${entry.name}|${entry.shopId}|${entry.localeId}`" class="mb-6">
            <v-textarea
              v-model="texts[index]"
              :label="entry.title"
              :maxlength="maxText"
              :readonly="!editable"
              :error-messages="fieldErrors(index)"
              :max-errors="2"
              persistent-placeholder
              rows="2"
              max-rows="12"
              auto-grow
              variant="outlined"
              hide-details="auto"
              :id="`snippet-text-${index}`"
              :aria-describedby="`snippet-help-${index} snippet-text-${index}-messages`"
            />
            <div :id="`snippet-help-${index}`" class="text-body-2 text-medium-emphasis mt-1">
              <p v-if="entry.base">{{ t('snippets.dialog.baseHint') }}</p>
              <p v-else-if="entry.inherited" class="fallback">{{ t('snippets.dialog.fallback', { text: entry.inherited }) }}</p>
              <p v-else>{{ t('snippets.dialog.noFallback') }}</p>
            </div>
            <v-alert
              v-for="hint in textHints(entry.namespace, texts[index] ?? '', entry.own || entry.inherited)"
              :key="hint.code"
              type="warning"
              variant="tonal"
              density="compact"
              class="mt-2"
              role="status"
            >
              {{ t(`snippets.hint.${hint.code}`, { names: hint.names }) }}
            </v-alert>
            <div class="d-flex flex-wrap ga-2 mt-1">
              <v-btn v-if="editable && !entry.base && texts[index]" size="small" variant="text" :prepend-icon="mdiUndoVariant" @click="texts[index] = ''">{{ t('snippets.dialog.reset') }}</v-btn>
              <v-btn
                v-if="hasHtml(shown(index))"
                size="small"
                variant="text"
                :prepend-icon="previews.includes(index) ? mdiEyeOffOutline : mdiEyeOutline"
                :aria-expanded="previews.includes(index) ? 'true' : 'false'"
                @click="togglePreview(index)"
              >
                {{ t(previews.includes(index) ? 'snippets.dialog.hidePreview' : 'snippets.dialog.preview') }}
              </v-btn>
            </div>
            <SandboxPreview v-if="previews.includes(index)" :html="shown(index)" :title="t('snippets.dialog.previewTitle')" :height="160" :devices="false" class="mt-2" />
          </section>
        </form>
      </v-card-text>
      <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mx-4 mb-2 flex-grow-0" role="alert">
        {{ message }}
        <v-btn v-if="conflict" size="small" variant="text" @click="submit(true)">{{ t('snippets.conflictForce') }}</v-btn>
      </v-alert>
      <v-card-actions>
        <span v-if="editable && entries !== null && changes.length === 0" class="text-body-2 text-medium-emphasis ms-2">{{ t('snippets.dialog.nothing') }}</span>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t(editable ? 'snippets.cancel' : 'snippets.close') }}</v-btn>
        <v-btn v-if="editable" color="primary" variant="flat" :loading="saving" :disabled="changes.length === 0" @click="submit()">{{ t('snippets.dialog.saveCount', Math.max(1, changes.length)) }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.fallback {
  overflow-wrap: anywhere;
  white-space: pre-line;
}
</style>
