<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Where visitors of an address go from now on.
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { type NotFoundPage, type RedirectTargetType, TARGET_TYPES } from '../../api/types/not-found-pages';
import EntityField from '../../components/EntityField.vue';
import { problemKey } from '../../composables/useSave';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { readable, redirectProblem } from './notFoundPages';

const props = defineProps<{ page: NotFoundPage | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();
const session = useSessionStore();
returnFocus(open);
const id = useId();

const type = ref<RedirectTargetType>('article');
const targetId = ref<number | string | Array<number | string> | null>(null);
const saving = ref(false);
const error = ref<string | null>(null);
const missing = ref(false);
const types = computed(() => TARGET_TYPES.map((value) => ({ value, title: t(`notFoundPages.redirect.type.${value}`) })));

watch(open, (value) => {
  if (value) {
    type.value = 'article';
    targetId.value = null;
    error.value = null;
    missing.value = false;
  }
});
watch(type, () => { targetId.value = null; });

async function save(): Promise<void> {
  missing.value = typeof targetId.value !== 'number';
  if (props.page === null || missing.value || saving.value) {
    return;
  }
  saving.value = true;
  error.value = null;
  try {
    await session.api().put(`/not-found-pages/${props.page.id}/redirect`, { type: type.value, targetId: targetId.value });
    open.value = false;
    emit('saved');
  } catch (e) {
    if (!(e instanceof ApiError)) {
      throw e;
    }
    error.value = t(redirectProblem(e.problem) ?? problemKey(e.problem));
  } finally {
    saving.value = false;
  }
}

function close(): void {
  if (!saving.value) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" persistent max-width="600" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }">
    <v-card v-if="page" @keydown.esc.stop="close">
      <v-form @submit.prevent="save">
        <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('notFoundPages.redirect.title') }}</v-card-title>
        <v-card-text>
          <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mb-3">{{ error }}</v-alert>
          <p class="mb-3 address"><strong>{{ readable(page.path) }}</strong></p>
          <p class="mb-3">{{ t('notFoundPages.redirect.text') }}</p>
          <v-select v-model="type" :items="types" :label="t('notFoundPages.redirect.target')" class="mb-2" />
          <EntityField v-model="targetId" :type="type" :label="t(`notFoundPages.redirect.type.${type}`)" :error-messages="missing ? [t('notFoundPages.redirect.required')] : []" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="saving" @click="close">{{ t('notFoundPages.redirect.cancel') }}</v-btn>
          <v-btn type="submit" color="primary" variant="flat" :loading="saving">{{ t('notFoundPages.redirect.save') }}</v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.address {
  overflow-wrap: anywhere;
}
</style>
