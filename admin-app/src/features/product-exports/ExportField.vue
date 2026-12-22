<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A field of the product export with its name and the info symbol. The slot gets both and the id for aria-describedby.
import { useI18n } from 'vue-i18n';
import InfoHint from '../../components/InfoHint.vue';

const props = defineProps<{ name: string }>();
const { t } = useI18n();
const id = `product-export-${props.name}-hint`;
</script>

<template>
  <div class="d-flex align-start ga-1 mb-3">
    <div class="field"><slot :label="t(`productExports.field.${name}`)" :hint-id="id" /></div>
    <InfoHint :id="id" :label="t(`productExports.field.${name}`)" :text="t(`productExports.help.${name}`)" />
  </div>
</template>

<style scoped>
.field {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
