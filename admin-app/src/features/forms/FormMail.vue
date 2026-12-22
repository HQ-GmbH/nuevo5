<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// The mail of a form: recipients, subject and text with placeholders to insert, and what the shop would not replace.
import { mdiCodeBraces } from '@mdi/js';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShopFormField, ShopFormMailProblem } from '../../api/types/forms';
import CodeField from '../../components/CodeField.vue';
import { applySuggestion, type FormEdit, LIMITS, variables } from './forms';

const props = defineProps<{
  fields: readonly ShopFormField[];
  problems: readonly ShopFormMailProblem[];
  readonly: boolean;
  fieldTexts: (field: string) => string[];
}>();
const edit = defineModel<FormEdit>('edit', { required: true });
const { t } = useI18n();

const insertable = computed(() => variables(props.fields, {
  fields: t('forms.placeholder.fields'), general: t('forms.placeholder.general'), shopName: t('forms.placeholder.shopName'), dateTime: t('forms.placeholder.dateTime'), ip: t('forms.placeholder.ip'),
}));

const subject = ref<{ $el: HTMLElement } | null>(null);
const text = ref<InstanceType<typeof CodeField> | null>(null);

async function insertIntoSubject(value: string): Promise<void> {
  const input = subject.value?.$el.querySelector('input');
  const current = edit.value.emailSubject ?? '';
  const start = input?.selectionStart ?? current.length;
  edit.value.emailSubject = current.slice(0, start) + value + current.slice(input?.selectionEnd ?? start);
  await nextTick();
  input?.focus();
  input?.setSelectionRange(start + value.length, start + value.length);
}

function repair(problem: ShopFormMailProblem): void {
  edit.value[problem.field] = applySuggestion(edit.value[problem.field] ?? '', problem);
}
function show(problem: ShopFormMailProblem): void {
  if (problem.field === 'emailTemplate') {
    text.value?.goToLine(problem.line);
  } else {
    subject.value?.$el.querySelector('input')?.focus();
  }
}
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2">{{ t('forms.section.mail') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('forms.mailIntro') }}</p>
      <v-text-field v-model="edit.email" :label="t('forms.field.email')" :hint="t('forms.field.emailHint')" persistent-hint required aria-required="true" autocomplete="off" :maxlength="LIMITS.email" class="mb-3" :error-messages="fieldTexts('email')" />
      <v-text-field ref="subject" v-model="edit.emailSubject" :label="t('forms.field.emailSubject')" required aria-required="true" :maxlength="LIMITS.emailSubject" :error-messages="fieldTexts('emailSubject')" />
      <v-menu v-if="!readonly">
        <template #activator="{ props: activator }">
          <v-btn v-bind="activator" size="small" variant="tonal" :prepend-icon="mdiCodeBraces" class="mb-4">{{ t('forms.placeholder.intoSubject') }}</v-btn>
        </template>
        <v-list density="compact" max-height="360">
          <v-list-item v-for="variable in insertable" :key="variable.value" :title="variable.label" :subtitle="variable.value" @click="insertIntoSubject(variable.value)" />
        </v-list>
      </v-menu>
      <CodeField ref="text" v-model="edit.emailTemplate" :label="t('forms.field.emailTemplate')" :hint="t('forms.field.emailTemplateHint')" :readonly="readonly" :rows="12" :maxlength="LIMITS.emailTemplate" :variables="insertable" :error-messages="fieldTexts('emailTemplate')" />
      <v-alert v-if="problems.length > 0" type="warning" variant="tonal" class="mt-3" :title="t('forms.problem.title')">
        <ul class="problem-list">
          <li v-for="(problem, index) in problems" :key="index">
            {{ t(`forms.field.${problem.field}`) }}<template v-if="problem.field === 'emailTemplate'">, {{ t('forms.problem.line', { line: problem.line }) }}</template>:
            <code>{{ problem.text }}</code> – {{ t(`forms.problem.${problem.code}`) }}
            <template v-if="problem.suggestion">{{ t('forms.problem.meant') }} <code>{{ problem.suggestion }}</code></template>
            <span class="d-inline-flex ga-1 ms-1">
              <v-btn size="x-small" variant="tonal" :aria-label="t('forms.problem.showNamed', { text: problem.text })" @click="show(problem)">{{ t('forms.problem.show') }}</v-btn>
              <v-btn v-if="problem.suggestion && !readonly" size="x-small" variant="tonal" :aria-label="t('forms.problem.repairNamed', { text: problem.text })" @click="repair(problem)">{{ t('forms.problem.repair') }}</v-btn>
            </span>
          </li>
        </ul>
      </v-alert>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.problem-list {
  padding-inline-start: 1.25rem;
}
.problem-list li {
  margin-block: 4px;
}
.problem-list code {
  overflow-wrap: anywhere;
}
</style>
