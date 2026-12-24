<!-- SPDX-License-Identifier: MIT-0 -->
<script setup lang="ts">
// Drawn for every line of the list: no requests here.
import type { CellProps } from '@nuevo5/admin-sdk';

defineProps<CellProps>();
</script>

<template>
  <v-chip v-if="value" size="small">{{ value }}</v-chip>
  <span v-else>–</span>
</template>
