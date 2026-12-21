<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<template>
  <v-app>
    <router-view />
  </v-app>
</template>

<style>
/* Links in lists: calm text colour, underlined only on hover and keyboard focus (WCAG: focus stays visible) */
.row-link {
  color: inherit;
  font-weight: 500;
  text-decoration: none;
}
.row-link:hover {
  text-decoration: underline;
}
.row-link:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: 2px;
  border-radius: 2px;
  text-decoration: underline;
}
</style>
