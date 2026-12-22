<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Head of the two overviews of the module: articles, comments of all articles.
import { mdiPlus } from '@mdi/js';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '../../components/PageHeader.vue';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

defineProps<{
  /** Category of a new article */
  categoryId?: number | null;
}>();
const { t } = useI18n();
const session = useSessionStore();
const classic = computed(() => findMenuItemByController(session.menu, 'Blog'));
</script>

<template>
  <PageHeader :title="t('blog.title')" :subtitle="t('blog.subtitle')" :classic-to="classic ? { name: 'legacy', params: { id: String(classic.id) } } : null">
    <template #actions>
      <v-btn v-if="session.can('blog', 'create')" color="primary" variant="flat" :prepend-icon="mdiPlus" :to="{ name: 'blog-article-new', query: categoryId ? { category: String(categoryId) } : {} }">{{ t('blog.create') }}</v-btn>
    </template>
  </PageHeader>
  <v-tabs v-if="session.can('blog', 'comments')" class="mb-4" :aria-label="t('blog.title')">
    <v-tab :to="{ name: 'blog' }" exact>{{ t('blog.tab.articles') }}</v-tab>
    <v-tab :to="{ name: 'blog-comments' }" exact>{{ t('blog.tab.comments') }}</v-tab>
  </v-tabs>
</template>
