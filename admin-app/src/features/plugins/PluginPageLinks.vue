<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Links to the pages a plugin adds to the backend, only those the role may open.
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { pagesOf } from '../../extensions/registry';
import { useSessionStore } from '../../stores/session';

const props = defineProps<{ plugin: string }>();
const { t } = useI18n();
const session = useSessionStore();
const pages = computed(() => pagesOf(props.plugin, session.canAny));
</script>

<template>
  <ul v-if="pages.length > 0" class="links">
    <li v-for="page in pages" :key="page.key">
      <router-link :to="{ name: page.route }">{{ t(page.title.key, page.title.values) }}</router-link>
    </li>
  </ul>
</template>

<style scoped>
.links {
  list-style: none;
  margin: 0;
  padding: 0;
  overflow-wrap: anywhere;
}
.links a {
  display: inline-block;
  padding: 4px 0;
}
</style>
