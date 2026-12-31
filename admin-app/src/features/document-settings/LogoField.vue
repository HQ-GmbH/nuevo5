<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The logo as a file and a height. Anything else than one picture of the media manager opens in the text editor, so that
// nothing gets lost.
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import MediaField from '../../components/MediaField.vue';
import { useConfirm } from '../../composables/confirm';
import { LOGO_HEIGHT, logoHtml, logoOf } from './documentTypes';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

defineProps<{ label: string; disabled?: boolean; errorMessages?: string[] }>();
const value = defineModel<string>({ required: true });
const { t } = useI18n();
const ask = useConfirm();

const logo = computed(() => logoOf(value.value));
/** The text editor stays open while a text is typed, also if it is empty for a moment */
const custom = ref(logo.value === null);
let own: string | null = null;
watch(value, (next) => {
  if (next !== own) {
    custom.value = logoOf(next) === null;
  }
});

function set(next: string): void {
  own = next;
  value.value = next;
}

const height = ref<number | string>(logo.value?.height ?? LOGO_HEIGHT.default);
watch(logo, (next) => {
  if (next !== null && next.path !== null && logoHtml({ path: next.path, height: Number(height.value) }) !== value.value) {
    height.value = next.height;
  }
});

function change(path: string | null): void {
  set(logoHtml({ path, height: Number(height.value) }));
}

function resize(next: number | string): void {
  height.value = next;
  if (logo.value && logo.value.path !== null && Number(next) >= LOGO_HEIGHT.min && Number(next) <= LOGO_HEIGHT.max) {
    change(logo.value.path);
  }
}

async function replace(): Promise<void> {
  if (await ask({ title: t('documentTypes.logo.replaceTitle'), text: t('documentTypes.logo.replaceText'), confirmLabel: t('documentTypes.logo.replace'), danger: true })) {
    set('');
    custom.value = false;
  }
}
</script>

<template>
  <template v-if="custom || logo === null">
    <p class="text-body-2">{{ t('documentTypes.logo.custom') }}</p>
    <HtmlEditor :model-value="value" :label="label" :disabled="disabled" :error-messages="errorMessages" @update:model-value="set" />
    <v-btn v-if="!disabled" size="small" variant="tonal" class="mt-2" @click="replace">{{ t('documentTypes.logo.replace') }}</v-btn>
  </template>
  <template v-else>
    <MediaField :model-value="logo.path" store="path" :label="t('documentTypes.logo.file')" :hint="t('documentTypes.logo.fileHint')" :readonly="disabled" :error-messages="errorMessages" @update:model-value="change(typeof $event === 'string' ? $event : null)" />
    <v-text-field v-if="logo.path !== null" :model-value="height" type="number" :min="LOGO_HEIGHT.min" :max="LOGO_HEIGHT.max" step="1" :label="t('documentTypes.logo.height')" :readonly="disabled" class="height mt-3" hide-details @update:model-value="resize" />
    <p v-if="logo.path !== null" class="text-body-2 mt-3 mb-0">{{ t('documentTypes.logo.readAloud') }} <router-link :to="{ name: 'document-types' }">{{ t('documentTypes.logo.readAloudLink') }}</router-link></p>
  </template>
</template>

<style scoped>
.height {
  max-width: 200px;
}
</style>
