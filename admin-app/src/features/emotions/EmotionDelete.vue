<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Deletes one shopping world after a question that also offers to deactivate it (steps: composables/useDelete.ts).
import { computed, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { type DeleteFindings, deleteRecord } from '../../composables/useDelete';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

export interface DeleteTarget {
  id: number;
  name: string;
  active: boolean;
  /** Number of elements, if the page knows it */
  elements?: number;
}

const emit = defineEmits<{ deleted: [target: DeleteTarget]; deactivate: [target: DeleteTarget]; failed: [text: string] }>();
const { t } = useI18n();
const session = useSessionStore();

const target = shallowRef<DeleteTarget | null>(null);
const findings = shallowRef<DeleteFindings | null>(null);
const open = ref(false);
const busy = ref(false);
let answer: ((confirmed: boolean) => void) | null = null;

const mayDeactivate = computed(() => target.value?.active === true && session.can('emotion', 'update'));
/** The list of usages says only "settings": name the one that shop owners know, and what happens there when the page is deactivated */
const blockedText = computed(() => [
  t('emotions.remove.blockedText'),
  ...(findings.value?.usages.some(({ type }) => type === 'setting') ? [t('emotions.remove.blockedSetting'), ...(mayDeactivate.value ? [t('emotions.remove.deactivateSetting')] : [])] : []),
].join(' '));

function reply(confirmed: boolean): void {
  open.value = false;
  answer?.(confirmed);
  answer = null;
}

function deactivate(): void {
  const chosen = target.value;
  reply(false);
  if (chosen !== null) {
    emit('deactivate', chosen);
  }
}

async function remove(next: DeleteTarget): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  target.value = next;
  try {
    const result = await deleteRecord(session.api(), { type: 'emotion', id: next.id, path: `/emotions/${next.id}` }, (found) => new Promise((resolve) => {
      findings.value = found;
      answer = resolve;
      open.value = true;
    }));
    if (result === 'deleted') {
      emit('deleted', next);
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    emit('failed', t(problemKey(error.problem)));
  } finally {
    busy.value = false;
  }
}

defineExpose({ remove, busy });
</script>

<template>
  <ConfirmDialog
    v-if="target && findings"
    :open="open"
    :title="t(findings.forceable ? 'confirm.deleteTitle' : 'emotions.remove.blockedTitle', findings.forceable ? { label: target.name } : { name: target.name })"
    :text="!findings.forceable ? blockedText : target.elements === undefined ? t('emotions.remove.text') : t('emotions.remove.textCount', target.elements)"
    :confirm-label="t('emotions.delete')"
    danger
    :usages="findings.usages"
    :blocked="!findings.forceable"
    @update:open="(value: boolean) => { if (!value) reply(false); }"
    @confirm="reply(true)"
  >
    <template #actions>
      <v-btn v-if="mayDeactivate" variant="outlined" @click="deactivate">{{ t('emotions.remove.deactivate') }}</v-btn>
    </template>
  </ConfirmDialog>
</template>
