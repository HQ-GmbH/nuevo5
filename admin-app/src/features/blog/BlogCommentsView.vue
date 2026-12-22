<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Comments of all articles, those to be approved first.
import { useI18n } from 'vue-i18n';
import BlogComments from './BlogComments.vue';
import BlogHeader from './BlogHeader.vue';

const { t } = useI18n();
</script>

<template>
  <BlogHeader />
  <p class="mb-3">{{ t('blog.comments.intro') }}</p>
  <BlogComments />
</template>
