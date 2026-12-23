<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Blog articles of a product: the assignment of the blog, maintained from the product. It has its own "changed"; the
// article itself stays as it is, so saving here does not disturb the other cards.
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EntityItem } from '../../../api/types/common';
import EntityField from '../../../components/EntityField.vue';
import { reportDirtyPart } from '../../../composables/useDirtyParts';
import { formatDateTime } from '../../../format';
import { useSessionStore } from '../../../stores/session';
import { type ArticleBlog, blogBody } from '../articleTabs';
import { useTabSave } from './useTabSave';

const props = defineProps<{ articleId: number }>();
const { t } = useI18n();
const session = useSessionStore();

const data = ref<ArticleBlog | null>(null);
const ids = ref<number[]>([]);
const loadError = ref<string | null>(null);

const canSave = computed(() => data.value?.canSave ?? false);
const body = computed(() => blogBody(ids.value, data.value));
const dirty = computed(() => body.value !== null);
reportDirtyPart(() => dirty.value);
const records = computed<EntityItem[]>(() => (data.value?.blogArticles ?? []).map((item) => ({ id: item.id, value: item.id, label: item.title, description: item.category, active: item.active, image: null })));

const { saving, conflict, message, save, fieldError, problemText } = useTabSave<ArticleBlog>(path, () => data.value?.changed ?? null, apply, () => undefined);

function path(): string {
  return `/articles/${props.articleId}/blog-articles`;
}

function apply(result: ArticleBlog): void {
  data.value = result;
  ids.value = result.blogArticles.map((item) => item.id);
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    apply(await session.api().get<ArticleBlog>(path()));
    conflict.value = false;
    message.value = null;
  } catch (error) {
    loadError.value = problemText(error);
  }
}

async function submit(force = false): Promise<void> {
  if (body.value !== null) {
    await save(body.value, force);
  }
}

function reset(): void {
  if (data.value) {
    apply(data.value);
  }
  message.value = null;
}

onMounted(load);
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTabs.blog.title') }}</v-card-title>
    <v-card-text>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="data">
        <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" role="status">{{ message.text }}</v-alert>
        <v-alert v-if="conflict" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">
          {{ t('articleTabs.blog.conflict') }}
          <div class="mt-2 d-flex ga-2">
            <v-btn size="small" variant="tonal" @click="load">{{ t('articleTabs.blog.reload') }}</v-btn>
            <v-btn size="small" variant="tonal" @click="submit(true)">{{ t('articleTabs.common.overwrite') }}</v-btn>
          </div>
        </v-alert>

        <p class="text-body-2 mb-3">{{ t('articleTabs.blog.intro') }}</p>
        <p class="text-body-2 mb-3">{{ data.shops.length > 0 ? t('articleTabs.blog.shownIn', { shops: data.shops.join(', ') }) : t('articleTabs.blog.off') }}</p>

        <EntityField v-model="ids" type="blog-article" multiple :max-items="200" :label="t('articleTabs.blog.search')" :initial="records" :readonly="!canSave" :error-messages="fieldError('blogArticleIds', 'blog')" />

        <template v-if="data.blogArticles.length > 0">
          <h3 class="mt-4">{{ t('articleTabs.blog.open') }}</h3>
          <ul class="ps-5">
            <li v-for="item in data.blogArticles" :key="item.id" class="text-body-2">
              <router-link :to="{ name: 'blog-article', params: { id: String(item.id) } }">{{ item.title }}</router-link>
              <span v-if="!item.active"> ({{ t('articleTabs.blog.inactive') }})</span>
              <span v-else-if="item.planned"> ({{ t('articleTabs.blog.planned', { date: formatDateTime(item.displayDate) }) }})</span>
            </li>
          </ul>
        </template>

        <div v-if="canSave" class="d-flex ga-2 mt-4 align-center">
          <v-btn color="primary" :loading="saving" :disabled="!dirty" @click="submit()">{{ t('articleTabs.common.save') }}</v-btn>
          <v-btn variant="text" :disabled="!dirty || saving" @click="reset">{{ t('articleTabs.common.reset') }}</v-btn>
          <span v-if="dirty" class="text-caption">{{ t('articleTabs.common.unsaved') }}</span>
        </div>
        <p v-else class="text-caption mt-2">{{ t('articleTabs.blog.readOnly') }}</p>
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTabs.blog.title')" />
    </v-card-text>
  </v-card>
</template>
