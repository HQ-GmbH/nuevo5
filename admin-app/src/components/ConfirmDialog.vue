<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Question before something with consequences: what happens, where the record is used and what to do instead. The first
// focus is on "cancel", so Enter alone never deletes. From code: composables/confirm.ts. Texts: i18n/shared.ts.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Usage, UsageSuggestion } from '../api/types/common';
import { returnFocus } from '../focus';
import { formatNumber } from '../format';
import { isPluginCheck, realUsages } from '../usages';

const props = defineProps<{
  title: string;
  text?: string;
  /** Risk the user should know before, below the text */
  warning?: string;
  confirmLabel: string;
  /** Instead of "cancel", if that would leave open what happens then */
  cancelLabel?: string;
  /** Keeping is what is suggested: its button is the filled one */
  suggestCancel?: boolean;
  /** Red button, for deleting */
  danger?: boolean;
  /** Where the record is used */
  usages?: Usage[];
  suggestion?: UsageSuggestion;
  /** Not possible at all: the dialog only informs */
  blocked?: boolean;
  /** The user must type this text, for consequences that cannot be undone */
  requireText?: string;
  busy?: boolean;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: []; cancel: [] }>();
const { t, te, locale } = useI18n();
returnFocus(open);
const id = useId();

const typed = ref('');
const cancelButton = ref<{ $el: HTMLElement } | null>(null);

const usageItems = computed(() => realUsages(props.usages ?? []).map((usage) => {
  const key = `usage.type.${usage.type}`;
  return {
    key: usage.type,
    title: t('usage.count', { type: usage.label ?? (te(key) ? t(key) : usage.type), count: formatNumber(usage.count, undefined, locale.value) }),
    effect: t(`usage.effect.${usage.effect}`),
    examples: usage.examples.map((example) => (example.description ? `${example.label} (${example.description})` : example.label)),
    more: usage.examples.length > 0 ? Math.max(0, usage.count - usage.examples.length) : 0,
  };
}));
/** Plugins that cannot answer. If nothing else is in the way, the texts about usages would be wrong. */
const checks = computed(() => (props.usages ?? []).filter(isPluginCheck));
const onlyChecks = computed(() => props.blocked === true && checks.value.length > 0 && usageItems.value.length === 0);
const ready = computed(() => !props.requireText || typed.value.trim() === props.requireText);

watch(open, (value) => {
  if (value) {
    typed.value = '';
  }
});

function focusCancel(): void {
  void nextTick(() => cancelButton.value?.$el.focus());
}

function cancel(): void {
  if (props.busy) {
    return;
  }
  open.value = false;
  emit('cancel');
}

function confirm(): void {
  if (ready.value && !props.busy) {
    emit('confirm');
  }
}
</script>

<template>
  <!-- persistent: while the dialog opens, a click on its buttons goes to the page behind and would cancel unnoticed -->
  <v-dialog
    :model-value="open"
    persistent
    max-width="560"
    scrollable
    role="alertdialog"
    :aria-labelledby="`${id}-title`"
    :aria-describedby="`${id}-text`"
    @update:model-value="(value: boolean) => { if (!value) cancel(); }"
    @after-enter="focusCancel"
  >
    <v-card @keydown.esc.stop="cancel">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ onlyChecks ? t('confirm.uncheckedTitle') : title }}</v-card-title>
      <v-card-text :id="`${id}-text`">
        <p v-if="text && !onlyChecks">{{ text }}</p>
        <p v-for="check in checks" :key="check.label" :class="{ 'mt-3': !onlyChecks }">{{ check.label }}</p>
        <v-alert v-if="warning" type="warning" variant="tonal" density="compact" class="mt-3" role="note">{{ warning }}</v-alert>
        <template v-if="usageItems.length > 0">
          <p class="mt-3 mb-1 font-weight-medium">{{ t('usage.title') }}</p>
          <ul class="usages">
            <li v-for="usage in usageItems" :key="usage.key">
              {{ usage.title }} – {{ usage.effect }}
              <span v-if="usage.examples.length > 0" class="d-block text-body-2 text-medium-emphasis">
                {{ usage.examples.join(', ') }}<template v-if="usage.more > 0"> {{ t('usage.more', { n: formatNumber(usage.more, undefined, locale) }) }}</template>
              </span>
            </li>
          </ul>
        </template>
        <p v-if="suggestion && !onlyChecks" class="mt-3">{{ t(`usage.suggestion.${suggestion}`) }}</p>
        <slot />
        <v-text-field
          v-if="requireText && !blocked"
          v-model="typed"
          :label="t('confirm.typeText', { text: requireText })"
          :disabled="busy"
          autocomplete="off"
          class="mt-4"
          hide-details
          @keydown.enter.prevent="confirm"
        />
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn ref="cancelButton" :variant="suggestCancel ? 'flat' : 'outlined'" :color="suggestCancel ? 'primary' : undefined" :disabled="busy" @click="cancel">{{ blocked ? t('confirm.close') : cancelLabel ?? t('confirm.cancel') }}</v-btn>
        <!-- another way out, e.g. "save" when leaving a page -->
        <slot name="actions" />
        <v-btn v-if="!blocked" :color="danger ? 'error' : 'primary'" :variant="suggestCancel ? 'outlined' : 'flat'" :loading="busy" :disabled="!ready" @click="confirm">{{ confirmLabel }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.usages {
  padding-inline-start: 1.25rem;
}
.usages li + li {
  margin-top: 0.5rem;
}
</style>
