<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useSdk } from './sdk';

const sdk = useSdk();
const { PageHeader, ErrorMessage } = sdk.ui;
const text = ref('');
const error = ref<unknown>(null);

async function load(): Promise<void> {
  error.value = null;
  try {
    text.value = (await sdk.api.get<{ text: string }>(`${sdk.apiBase}/hello`)).text;
  } catch (problem) {
    error.value = problem;
  }
}

onMounted(load);
</script>

<template>
  <div>
    <PageHeader :title="sdk.t('title')" />
    <ErrorMessage v-if="error" :error="error" @retry="load" />
    <p v-else class="acme-example-text">{{ sdk.t('hello', { text }) }}</p>
  </div>
</template>
