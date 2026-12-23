<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Where a banner, an area of it or a picture of a slider leads: choice of a record or an address (bannerLinks.ts). The
// stored link only changes when the user chooses or types something.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import EntityField from '../../components/EntityField.vue';
import { linkError, type LinkTarget, LINK_TARGETS, type LinkUse, readLink, writeLink } from './bannerLinks';

const props = defineProps<{
  use: LinkUse;
  /** Shows a mistake; without it only the one of an old link is shown */
  invalid?: boolean;
  disabled?: boolean;
}>();
const link = defineModel<string>({ required: true });
const { t } = useI18n();

const target = ref<LinkTarget>('none');
/** Address as it is typed; the link may have more, e.g. "https://" */
const typed = ref('');
/** Links by target, so choosing another target by mistake loses nothing */
const drafts = new Map<LinkTarget, string>();
let written: string | null = null;

function read(): void {
  const choice = readLink(link.value, props.use);
  target.value = choice.target;
  typed.value = link.value;
  drafts.clear();
}
watch(link, (value) => {
  if (value !== written) {
    read();
  }
  written = null;
}, { immediate: true, flush: 'sync' });

function set(value: string): void {
  drafts.set(target.value, value);
  if (value !== link.value) {
    written = value;
    link.value = value;
  }
}

const targets = computed(() => [...LINK_TARGETS[props.use], ...(target.value === 'other' || drafts.has('other') ? ['other' as const] : [])].map((value) => ({ value, title: t(`emotionBanner.link.${value}`) })));
const isAddress = computed(() => ['page', 'external', 'other'].includes(target.value));
const record = computed(() => {
  const choice = readLink(link.value, props.use);
  return choice.target === target.value ? choice.value : null;
});

function choose(value: LinkTarget): void {
  drafts.set(target.value, link.value);
  target.value = value;
  const next = drafts.get(value) ?? '';
  typed.value = next;
  set(next);
}

function type(value: string | null): void {
  typed.value = value ?? '';
  set(writeLink({ target: target.value, value: typed.value }, props.use));
}

/** Shows what was completed, and the target that belongs to it. */
function settle(): void {
  typed.value = link.value;
  if (link.value !== '') {
    target.value = readLink(link.value, props.use).target;
  }
}

const code = computed(() => linkError(link.value, props.use));
const errors = computed(() => (code.value !== null && (props.invalid || target.value === 'other') ? [t(code.value === 'required' ? 'form.error.required' : `emotionBanner.link.wrong.${props.use}`)] : []));
const hint = computed(() => (target.value === 'page' ? t('emotionBanner.link.pageHint') : target.value === 'external' ? t(`emotionBanner.link.externalHint.${props.use}`) : undefined));
</script>

<template>
  <div role="group" :aria-label="t('emotionBanner.link.label')" class="link-field">
    <v-select :model-value="target" :items="targets" :label="t('emotionBanner.link.label')" :disabled="disabled" hide-details @update:model-value="choose" />
    <EntityField
      v-if="target === 'category' || target === 'article'"
      :key="target"
      :model-value="record"
      :type="target === 'category' ? 'category' : use === 'area' ? 'variant' : 'article'"
      :value-key="target === 'article' && use === 'area' ? 'number' : 'id'"
      :label="t(`emotionBanner.link.${target}`)"
      :error-messages="errors"
      :disabled="disabled"
      class="mt-3"
      @update:model-value="(value) => set(writeLink({ target, value: Array.isArray(value) ? null : value }, use))"
    />
    <v-text-field
      v-else-if="isAddress"
      :model-value="typed"
      :label="t('emotionBanner.link.address')"
      :hint="hint"
      :error-messages="errors"
      :disabled="disabled"
      inputmode="url"
      autocomplete="off"
      maxlength="1000"
      persistent-hint
      class="mt-3"
      @update:model-value="type"
      @blur="settle"
    />
  </div>
</template>
