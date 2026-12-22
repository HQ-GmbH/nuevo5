<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Field with its info symbol beside it; the field gets the id of the explanation for aria-describedby.
import { useId } from 'vue';
import InfoHint from '../../components/InfoHint.vue';

defineProps<{ label: string; text: string }>();
defineSlots<{ default(props: { describedBy: string }): unknown }>();
const id = useId();
</script>

<template>
  <div class="hint-field">
    <slot :described-by="id" />
    <InfoHint :id="id" :label="label" :text="text" />
  </div>
</template>

<style scoped>
.hint-field {
  display: flex;
  align-items: flex-start;
  gap: 4px;
}
.hint-field > :first-child {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
