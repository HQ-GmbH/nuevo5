<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// New shopping world from a preset: its files go into the media manager, then the inactive shopping world is created.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { EmotionPreset, PresetFiles } from '../../api/types/emotion-transfer';
import { useDialogClose } from '../../composables/useDialogClose';
import { focusFirstError, returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import TargetFields from './TargetFields.vue';
import { type CreatedFromPreset, createFromPreset, presetDraft, type Target, transferProblem } from './transfer';
import TransferWarnings from './TransferWarnings.vue';

const props = defineProps<{ preset: EmotionPreset | null; /** Already filled in elsewhere: created at once, the fields are there to correct it */ start?: Target }>();
const open = defineModel<boolean>('open', { required: true });
returnFocus(open);
const { t } = useI18n();
const router = useRouter();
const session = useSessionStore();
const id = useId();
const mayInsert = computed(() => session.can('emotion', 'update'));

const target = ref<Target>({ name: '', landingPage: false, categoryIds: [], shopIds: [] });
const errors = ref<Partial<Record<keyof Target, string>>>({});
const busy = ref(false);
/** Title of the second step */
const heading = ref<{ $el: HTMLElement } | null>(null);
const files = ref<PresetFiles | null>(null);
const problem = ref<string | null>(null);
/** The shopping world is there, but something is missing in this shop */
const created = ref<CreatedFromPreset | null>(null);

watch(open, (value) => {
  if (value) {
    target.value = props.start ?? { name: props.preset?.label ?? '', landingPage: false, categoryIds: [], shopIds: [] };
    errors.value = {};
    problem.value = null;
    files.value = null;
    created.value = null;
    if (props.start !== undefined) {
      void submit();
    }
  }
});

/** What was filled in elsewhere would be lost as well; once the shopping world is there, nothing is */
const { changed, close, onEscape, keep } = useDialogClose(open, () => target.value, () => busy.value, () => props.start !== undefined);
watch(target, (next, before) => {
  const same = (name: keyof Target): boolean => JSON.stringify(next[name]) === JSON.stringify(before[name]);
  errors.value = Object.fromEntries(Object.entries(errors.value).filter(([name]) => same(name as keyof Target)));
});
const content = (): HTMLElement | null => document.getElementById(`${id}-content`);

const percent = computed(() => (files.value === null || files.value.total === 0 ? 100 : Math.floor((files.value.done / files.value.total) * 100)));

async function toDesigner({ id: emotionId, open: insert }: CreatedFromPreset): Promise<void> {
  open.value = false;
  await router.push({ name: 'emotion-designer', params: { id: emotionId }, query: insert ? { preset: String(props.preset?.id) } : {} });
}

async function submit(): Promise<void> {
  const { preset } = props;
  if (preset === null || busy.value) {
    return;
  }
  errors.value = {
    ...(target.value.name.trim() === '' ? { name: t('emotionTransfer.target.nameRequired') } : {}),
    ...(!target.value.landingPage && target.value.categoryIds.length === 0 ? { categoryIds: t('emotionTransfer.target.categoryRequired') } : {}),
  };
  if (Object.keys(errors.value).length > 0) {
    void focusFirstError(content);
    return;
  }
  busy.value = true;
  problem.value = null;
  try {
    const draft = await presetDraft(session.api(), preset.id, (step) => { files.value = step; });
    const { landingPage } = target.value;
    const result = await createFromPreset(session.api(), draft, { ...target.value, name: target.value.name.trim(), categoryIds: landingPage ? [] : target.value.categoryIds, shopIds: landingPage ? target.value.shopIds : [] });
    if (result.warnings.length > 0 || (result.open && !mayInsert.value)) {
      created.value = result;
      keep();
      // the form with the focused button is gone
      await nextTick();
      heading.value?.$el.focus();
    } else {
      await toDesigner(result);
    }
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    problem.value = t(...transferProblem(error.problem));
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="600" scrollable :persistent="changed" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => value || close()" @keydown.esc="onEscape">
    <v-card v-if="preset && created">
      <v-card-title :id="`${id}-title`" ref="heading" tag="h2" tabindex="-1" class="text-wrap">{{ t('emotionTransfer.use.created', { name: target.name }) }}</v-card-title>
      <v-card-text>
        <p class="mb-3" role="status">{{ t(!created.open ? 'emotionTransfer.use.createdText' : mayInsert ? 'emotionTransfer.use.openText' : 'emotionTransfer.use.emptyText') }}</p>
        <TransferWarnings :warnings="created.warnings" />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('confirm.close') }}</v-btn>
        <v-btn color="primary" variant="flat" @click="toDesigner(created)">{{ t('emotionTransfer.toDesigner') }}</v-btn>
      </v-card-actions>
    </v-card>
    <v-card v-else-if="preset" tag="form" novalidate @submit.prevent="submit">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('emotionTransfer.use.title', { name: preset.label }) }}</v-card-title>
      <v-card-text :id="`${id}-content`">
        <p class="mb-4">{{ t('emotionTransfer.use.text') }}</p>
        <TargetFields v-model="target" :errors="errors" :disabled="busy" />
        <div v-if="busy && files && !files.finished" class="mt-4">
          <p role="status">{{ t('emotionTransfer.use.files') }}</p>
          <v-progress-linear :model-value="percent" color="primary" height="8" rounded :aria-label="t('emotionTransfer.use.files')" />
        </div>
        <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mt-4" role="alert">{{ problem }}</v-alert>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="busy" @click="close">{{ t('confirm.cancel') }}</v-btn>
        <v-btn type="submit" color="primary" variant="flat" :loading="busy">{{ t('emotionTransfer.use.create') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
