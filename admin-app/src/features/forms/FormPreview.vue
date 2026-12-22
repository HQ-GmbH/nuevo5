<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The form, the text after sending and the mail as a shop shows and sends them, with changes that are not saved yet. New
// input is shown after a short pause; the last preview stays visible until then. No mail is sent.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { ShopFormPreview } from '../../api/types/forms';
import SandboxPreview from '../../components/SandboxPreview.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { problemKey } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';

const PAUSE_MS = 700;

const props = defineProps<{
  formId: number;
  values: Record<string, string>;
  /** Changes when the stored form, its fields or a translation changed */
  version: number;
}>();
const emit = defineEmits<{ rendered: [preview: ShopFormPreview] }>();
const { t } = useI18n();
const session = useSessionStore();

const shopId = ref<number | null>(null);
const tab = ref<'form' | 'sent' | 'mail'>('form');
const preview = ref<ShopFormPreview | null>(null);
const problem = ref<string | null>(null);
const loading = ref(false);
let request = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const translated = computed(() => (preview.value?.translated ?? []).map((name) => t(name === 'fields' ? 'forms.section.fields' : `forms.field.${name}`)).join(', '));

async function load(): Promise<void> {
  clearTimeout(timer);
  const current = ++request;
  loading.value = true;
  problem.value = null;
  try {
    const answer = await session.api().post<ShopFormPreview>(`/forms/${props.formId}/preview`, { shopId: shopId.value, ...props.values });
    if (current !== request) {
      return;
    }
    preview.value = answer;
    if (shopId.value === null) {
      shopId.value = answer.shopId;
    }
    emit('rendered', answer);
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    if (current === request) {
      problem.value = t(problemKey(error.problem));
    }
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
watch(() => [props.formId, props.version], () => void load(), { immediate: true });
watch(shopId, (value) => {
  // The first answer names the default shop, which is shown already
  if (value !== preview.value?.shopId) {
    void load();
  }
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  request++;
});
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('forms.section.preview') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('forms.preview.intro') }}</p>
      <ShopSelect v-model="shopId" :label="t('forms.preview.shop')" class="shop-choice mb-2" />
      <v-tabs v-model="tab" density="compact" class="mb-3">
        <v-tab value="form">{{ t('forms.preview.form') }}</v-tab>
        <v-tab value="sent">{{ t('forms.preview.sent') }}</v-tab>
        <v-tab value="mail">{{ t('forms.preview.mail') }}</v-tab>
      </v-tabs>
      <v-progress-linear v-if="loading" indeterminate :aria-label="t('forms.section.preview')" class="mb-2" />
      <v-alert v-if="problem" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ problem }}</v-alert>
      <template v-if="preview">
        <p v-if="translated" class="text-body-2 mb-2">{{ t('forms.preview.translated', { fields: translated }) }}</p>
        <template v-if="tab === 'form'">
          <p v-if="!preview.themeStyles" class="text-body-2 mb-2">{{ t('forms.preview.noTheme') }}</p>
          <SandboxPreview :html="preview.html" :title="t('forms.preview.form')" :height="640" shop-assets />
        </template>
        <template v-else-if="tab === 'sent'">
          <SandboxPreview v-if="preview.confirmationHtml" :html="preview.confirmationHtml" :title="t('forms.preview.sent')" :height="240" shop-assets />
          <p v-else>{{ t('forms.preview.nothingSent') }}</p>
        </template>
        <template v-else>
          <p class="text-body-2 mb-2">{{ t('forms.preview.mailIntro') }}</p>
          <dl class="mail-head mb-3">
            <dt>{{ t('forms.preview.from') }}</dt><dd>{{ preview.mail.from || '–' }}</dd>
            <dt>{{ t('forms.preview.to') }}</dt><dd>{{ preview.mail.to.join(', ') }}</dd>
            <dt>{{ t('forms.preview.replyTo') }}</dt><dd>{{ preview.mail.replyTo ?? t('forms.preview.noReplyTo') }}</dd>
            <dt>{{ t('forms.field.emailSubject') }}</dt><dd>{{ preview.mail.subject }}</dd>
          </dl>
          <pre class="mail-text" tabindex="0" :aria-label="t('forms.field.emailTemplate')">{{ preview.mail.text }}</pre>
        </template>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.shop-choice {
  max-width: 420px;
}
.mail-head {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.mail-head dt {
  font-weight: 600;
}
.mail-head dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.mail-text {
  padding: 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
