<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// SEO and preview in the shop of an article (C3c10): per active shop the SEO addresses (read only) and the name and
// meta information the shop shows, with their source; the preview opens the article in a shop through a one-time
// link (like "log in as customer", C3a8), also if it is inactive, instead of the backend session of the Ext JS module.
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../../api/client';
import { shopTitleOf } from '../../../composables/useShops';
import type { ArticlePreviewLink, ArticleSeo, SeoShop } from '../articleTranslations';
import { openShopAsCustomer } from '../../customers/customers';
import { useSessionStore } from '../../../stores/session';

const props = defineProps<{ articleId: number; changed: string | null }>();
const { t } = useI18n();
const session = useSessionStore();

const data = ref<ArticleSeo | null>(null);
const loadError = ref<string | null>(null);
const previewShop = ref<number | null>(null);
const opening = ref(false);
const message = ref<{ type: 'success' | 'error' | 'warning' | 'info'; text: string } | null>(null);

const shopItems = computed(() => (data.value?.shops ?? []).map((shop) => ({ value: shop.id, title: shopText(shop) })));
const textNames = ['name', 'metaTitle', 'description', 'keywords'] as const;

function problemText(error: unknown): string {
  return error instanceof ApiError && error.problem.detail ? error.problem.detail : t('error.generic');
}

/** As in every other choice of a shop; as a heading without the dash of the language shops. */
function shopText(shop: SeoShop, heading = false): string {
  return `${shopTitleOf(shop, heading)}${shop.default ? ` – ${t('articleTranslations.seo.defaultShop')}` : ''}`;
}

async function load(): Promise<void> {
  loadError.value = null;
  try {
    data.value = await session.api().get<ArticleSeo>(`/articles/${props.articleId}/seo`);
    previewShop.value ??= data.value.shops[0]?.id ?? null;
  } catch (error) {
    loadError.value = problemText(error);
  }
}

/** Opens the preview in a new tab; the tab is opened before the request, so that the browser does not block it. */
async function openPreview(): Promise<void> {
  if (previewShop.value === null) {
    return;
  }
  const shopId = previewShop.value;
  message.value = null;
  opening.value = true;
  const result: { link: ArticlePreviewLink | null } = { link: null };
  try {
    const opened = await openShopAsCustomer(
      async () => (result.link = await session.api().post<ArticlePreviewLink>(`/articles/${props.articleId}/preview`, { shopId })),
      (url, target) => window.open(url, target),
    );
    if (!opened) {
      message.value = { type: 'warning', text: t('articleTranslations.seo.previewBlocked') };
    } else if (result.link !== null && !result.link.inShop) {
      message.value = { type: 'warning', text: `${t('articleTranslations.seo.previewOpened')} ${t('articleTranslations.seo.previewNotInShop')}` };
    } else {
      message.value = { type: 'success', text: t('articleTranslations.seo.previewOpened') };
    }
  } catch (error) {
    message.value = { type: 'error', text: problemText(error) };
  } finally {
    opening.value = false;
  }
}

onMounted(load);
// The texts change with the master data and the translations: reload after every save of the article page
watch(() => props.changed, () => void load());
</script>

<template>
  <v-card class="mb-4">
    <v-card-title tag="h2">{{ t('articleTranslations.seo.title') }}</v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">{{ t('articleTranslations.seo.intro') }}</p>
      <v-alert v-if="loadError" type="warning" variant="tonal" density="compact">{{ t('articleTabs.common.loadFailed') }} {{ loadError }}</v-alert>
      <template v-else-if="data">
        <v-alert v-if="!data.active" type="info" variant="tonal" density="compact" class="mb-3">{{ t('articleTranslations.seo.inactiveArticle') }}</v-alert>

        <section class="mb-5">
          <h3>{{ t('articleTranslations.seo.preview') }}</h3>
          <template v-if="data.canPreview">
            <p class="text-body-2 mb-2">{{ t('articleTranslations.seo.previewHint') }}</p>
            <div class="d-flex flex-wrap ga-2 align-center">
              <v-select v-model="previewShop" :items="shopItems" :label="t('articleTranslations.seo.previewShop')" density="compact" hide-details class="shop" />
              <v-btn variant="tonal" :loading="opening" :disabled="previewShop === null" @click="openPreview">{{ t('articleTranslations.seo.preview') }}</v-btn>
            </div>
            <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mt-2" role="status">{{ message.text }}</v-alert>
          </template>
          <p v-else class="text-body-2">{{ t('articleTranslations.seo.previewUnavailable') }}</p>
        </section>

        <section v-for="shop in data.shops" :key="shop.id" class="mb-5">
          <h3>{{ shopText(shop, true) }}</h3>
          <v-alert v-if="!shop.inShop" type="warning" variant="tonal" density="compact" class="my-2">{{ t('articleTranslations.seo.notInShop') }}</v-alert>
          <h4 class="mt-2">{{ t('articleTranslations.seo.urls') }}</h4>
          <ul v-if="shop.urls.length > 0" class="urls text-body-2">
            <li v-for="url in shop.urls" :key="url.path">
              <a :href="url.url" target="_blank" rel="noopener noreferrer">{{ url.url }}</a>
              <span class="text-caption"> ({{ url.main ? t('articleTranslations.seo.mainUrl') : t('articleTranslations.seo.oldUrl') }})</span>
            </li>
          </ul>
          <p v-else class="text-body-2">{{ t('articleTranslations.seo.noUrls') }}</p>
          <h4 class="mt-2">{{ t('articleTranslations.seo.texts') }}</h4>
          <dl class="facts text-body-2">
            <template v-for="name in textNames" :key="name">
              <dt>{{ t(`articleTranslations.seo.field.${name}`) }}</dt>
              <dd>
                <span class="value">{{ shop.texts[name].value ?? t('articleTranslations.seo.empty') }}</span>
                <span class="text-caption">
                  ({{ t(`articleTranslations.seo.source.${shop.texts[name].source}`) }}<template v-if="shop.texts[name].value">, {{ t('articleTranslations.seo.characters', { count: shop.texts[name].value!.length }) }}</template>)
                </span>
              </dd>
            </template>
          </dl>
        </section>
      </template>
      <v-progress-linear v-else indeterminate :aria-label="t('articleTranslations.seo.title')" />
    </v-card-text>
  </v-card>
</template>

<style scoped>
.facts {
  display: grid;
  grid-template-columns: minmax(140px, max-content) 1fr;
  gap: 4px 16px;
}
.facts dt {
  font-weight: 500;
}
.value {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.urls {
  padding-left: 20px;
  overflow-wrap: anywhere;
}
.shop {
  max-width: 360px;
  min-width: 240px;
}
</style>
