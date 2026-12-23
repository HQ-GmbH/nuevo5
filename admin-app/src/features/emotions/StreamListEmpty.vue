<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// An empty list of customer streams is stored: the shop shows the shopping world to nobody. The way out changes the shop,
// so it needs a click and a confirmation. It is saved on its own; other input stays as it is. Texts: i18n/hints.ts.
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Emotion, SavedEmotion } from '../../api/types/emotions';
import { useConfirm } from '../../composables/confirm';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { visibleToNobody } from './hints';

const props = defineProps<{
  emotion: Emotion;
  /** The page has other input that is not saved */
  unsaved?: boolean;
  /** The page is saving */
  disabled?: boolean;
}>();
const emit = defineEmits<{ saved: [answer: SavedEmotion] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const shown = computed(() => visibleToNobody(props.emotion.warnings));
const busy = ref(false);
const done = ref(false);
const error = ref<string | null>(null);

async function open(): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    const { id, settings } = props.emotion;
    const text = [t(settings.active ? 'emotionHints.everybody.active' : 'emotionHints.everybody.inactive'), ...(props.unsaved ? [t('emotionHints.everybody.unsaved')] : [])].join(' ');
    if (!await ask({ title: t('emotionHints.everybody.question'), text, confirmLabel: t('emotionHints.everybody.action') })) {
      return;
    }
    // null, not []: an empty list is what is stored already and would change nothing
    const answer = await session.api().put<SavedEmotion>(`/emotions/${id}`, { changed: props.emotion.changed, settings: { customerStreamIds: null } });
    done.value = true;
    emit('saved', answer);
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(e.problem.code === 'changed' ? 'emotionHints.everybody.conflict' : problemKey(e.problem));
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-alert v-if="shown" type="warning" variant="tonal" density="compact" class="mb-3">
    <p>{{ t('emotionHints.everybody.text') }}</p>
    <p v-if="error" role="alert" class="mt-2">{{ error }}</p>
    <v-btn v-if="session.can('emotion', 'update')" variant="outlined" size="small" class="mt-2" :loading="busy" :disabled="disabled" @click="open">{{ t('emotionHints.everybody.action') }}</v-btn>
  </v-alert>
  <v-alert v-else-if="done" type="success" variant="tonal" density="compact" class="mb-3" role="status">{{ t('emotionHints.everybody.done') }}</v-alert>
</template>
