<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The mail as recipients of a shop get it, with invented data and with changes that are not saved yet. New input is
// shown after a short pause; the last preview stays visible until then.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type TemplateError } from '../../api/client';
import type { MailTemplatePreview } from '../../api/types/mail-templates';
import SandboxPreview from '../../components/SandboxPreview.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useShops } from '../../composables/useShops';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { invalidValues } from './mailTemplates';
import TemplateErrorAlert from './TemplateErrorAlert.vue';

const PAUSE_MS = 700;

const props = defineProps<{
  templateId: number;
  /** Texts that are not saved yet */
  values: Record<string, string | boolean>;
  /** Changes when the stored template or its translation changed */
  version: number;
}>();
const shopId = defineModel<number | null>('shopId', { required: true });
const emit = defineEmits<{ show: [error: TemplateError]; rendered: [preview: MailTemplatePreview] }>();
const { t } = useI18n();
const session = useSessionStore();
const { shops } = useShops();

const preview = ref<MailTemplatePreview | null>(null);
const shown = ref<MailTemplatePreview | null>(null);
const problem = ref<string | null>(null);
const loading = ref(false);
const kind = ref<'html' | 'text'>('html');
let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const unsaved = computed(() => Object.keys(props.values).length > 0);
const translated = computed(() => (preview.value?.translatedFields ?? []).map((field) => t(`mailTemplates.field.${field}`)).join(', '));

async function load(): Promise<void> {
  clearTimeout(timer);
  const current = ++request;
  loading.value = true;
  problem.value = null;
  try {
    const path = `/mail-templates/${props.templateId}/preview`;
    const answer = unsaved.value
      ? await session.api().post<MailTemplatePreview>(path, { shopId: shopId.value, values: props.values })
      : await session.api().get<MailTemplatePreview>(shopId.value === null ? path : `${path}?shopId=${shopId.value}`);
    if (current !== request) {
      return;
    }
    preview.value = answer;
    if (answer.error === null) {
      shown.value = answer;
    }
    emit('rendered', answer);
  } catch (error) {
    if (current !== request) {
      return;
    }
    if (!(error instanceof ApiError)) {
      throw error;
    }
    const invalid = invalidValues(error.problem).map((field) => t(`mailTemplates.field.${field}`));
    problem.value = invalid.length > 0 ? t('mailTemplates.error.invalidFields', { fields: invalid.join(', ') }) : t(problemKey(error.problem));
  } finally {
    if (current === request) {
      loading.value = false;
    }
  }
}

watch(() => JSON.stringify(props.values), () => {
  clearTimeout(timer);
  timer = setTimeout(() => void load(), PAUSE_MS);
});
watch([() => props.version, shopId], () => void load());
watch(() => props.templateId, () => {
  preview.value = null;
  shown.value = null;
  void load();
}, { immediate: true });
// The default shop stands for "no choice"
watch(shops, (list) => {
  shopId.value ??= list.find((shop) => shop.default)?.id ?? null;
}, { immediate: true });
onBeforeUnmount(() => {
  request += 1;
  clearTimeout(timer);
});
</script>

<template>
  <div class="d-flex flex-wrap align-center ga-3 mb-3">
    <ShopSelect v-model="shopId" :label="t('mailTemplates.preview.shop')" class="shop" />
    <v-btn-toggle v-if="shown && shown.html !== null" v-model="kind" mandatory density="compact" variant="outlined" :aria-label="t('mailTemplates.version.label')">
      <v-btn value="html">{{ t('mailTemplates.version.html') }}</v-btn>
      <v-btn value="text">{{ t('mailTemplates.version.text') }}</v-btn>
    </v-btn-toggle>
  </div>
  <p class="text-body-2 mb-3">{{ t('mailTemplates.preview.sample') }} <template v-if="unsaved">{{ t('mailTemplates.preview.unsaved') }}</template></p>

  <v-alert v-if="problem" type="error" variant="tonal" density="compact" class="mb-3" role="alert">
    {{ problem }}
    <v-btn size="small" variant="text" @click="load">{{ t('mailTemplates.preview.refresh') }}</v-btn>
  </v-alert>
  <TemplateErrorAlert v-if="preview?.error" :error="preview.error" :translated="preview.translatedFields.includes(preview.error.field)" class="mb-3" @show="emit('show', $event)" />
  <v-alert v-if="translated !== ''" type="info" variant="tonal" density="compact" class="mb-3">{{ t('mailTemplates.preview.translated', { fields: translated }) }}</v-alert>
  <v-alert v-if="preview && preview.hiddenSettings.length > 0" type="info" variant="tonal" density="compact" class="mb-3">{{ t('mailTemplates.preview.hidden', { names: preview.hiddenSettings.join(', ') }) }}</v-alert>

  <div class="progress"><v-progress-linear v-if="loading" indeterminate :aria-label="t('mailTemplates.preview.loading')" /></div>
  <div v-if="shown" :class="{ outdated: preview?.error }">
    <dl class="head mb-3">
      <dt>{{ t('mailTemplates.preview.from') }}</dt>
      <dd>{{ shown.fromName }} &lt;{{ shown.fromMail }}&gt;</dd>
      <dt>{{ t('mailTemplates.preview.subject') }}</dt>
      <dd class="font-weight-medium">{{ shown.subject }}</dd>
    </dl>
    <SandboxPreview v-if="shown.html !== null && kind === 'html'" :html="shown.html" :title="t('mailTemplates.preview.frame')" :height="620" />
    <pre v-else class="plain" tabindex="0" role="region" :aria-label="t('mailTemplates.preview.frame')">{{ shown.text }}</pre>
  </div>
</template>

<style scoped>
.shop {
  flex: 0 1 360px;
  min-width: 220px;
}
.progress {
  height: 4px;
}
.outdated {
  opacity: 0.6;
}
.head {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.head dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.plain {
  max-height: 620px;
  overflow: auto;
  padding: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.8125rem;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
