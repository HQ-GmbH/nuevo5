<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Question with the elements it is about and, if needed, a second way (questions.ts)
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import type { Answer, Question } from './questions';

defineProps<{ question: Question | null; open: boolean }>();
const emit = defineEmits<{ answer: [value: Answer] }>();
</script>

<template>
  <ConfirmDialog
    :open="open"
    :title="question?.title ?? ''"
    :text="question?.text"
    :confirm-label="question?.confirmLabel ?? ''"
    :cancel-label="question?.cancelLabel"
    :danger="question?.danger"
    @update:open="(value: boolean) => { if (!value) emit('answer', 'cancel'); }"
    @confirm="emit('answer', 'confirm')"
  >
    <ul v-if="question?.items?.length" class="mt-3 ps-5">
      <li v-for="(item, index) in question.items" :key="index">{{ item }}</li>
    </ul>
    <template #actions>
      <v-btn v-if="question?.extraLabel" @click="emit('answer', 'extra')">{{ question.extraLabel }}</v-btn>
    </template>
  </ConfirmDialog>
</template>
