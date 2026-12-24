<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
import type { TileProps } from '@nuevo5/admin-sdk';
import { computed } from 'vue';
import { useSdk } from './sdk';

const props = defineProps<TileProps>();
const sdk = useSdk();
const missing = computed(() => Number(props.data.missing));
const active = computed(() => Number(props.data.active));
const text = computed(() => sdk.t('gaps', { missing: missing.value, active: active.value }));
</script>

<template>
  <div>
    <p>{{ text }}</p>
    <v-progress-linear :model-value="active > 0 ? (100 * (active - missing)) / active : 100" color="primary" height="8" aria-hidden="true" />
  </div>
</template>
