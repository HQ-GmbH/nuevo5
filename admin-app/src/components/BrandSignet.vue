<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// nuevo5 signet, drawn inline (no image request, no data URL for the Content-Security-Policy).
// Same shapes and colours as build/branding/nuevo5-signet.svg.
withDefaults(defineProps<{ size?: number; outline?: boolean }>(), { size: 48, outline: false });
</script>

<template>
  <svg :width="size" :height="size" viewBox="0 0 48 48" aria-hidden="true" focusable="false" class="brand-signet">
    <rect width="48" height="48" rx="12" fill="#0B6E69" :stroke="outline ? '#FFFFFF' : undefined" :stroke-width="outline ? 2 : undefined" />
    <path d="M14 35V21a9 9 0 0 1 18 0v14" fill="none" stroke="#FFFFFF" stroke-width="6" stroke-linecap="round" />
    <circle cx="36.5" cy="12" r="5.5" fill="#FFFFFF" />
    <circle cx="36.5" cy="12" r="4" fill="#D33B07" />
  </svg>
</template>

<style scoped>
.brand-signet {
  display: block;
  flex: none;
}
</style>
