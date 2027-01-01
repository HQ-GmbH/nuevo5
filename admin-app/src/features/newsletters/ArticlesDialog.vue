<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Articles of a newsletter: chosen ones by search, and places the shop fills when sending. Name, picture and price come from
// the shop at that moment.
import { mdiClose, mdiPlus } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EntityItem } from '../../api/types/common';
import type { NewsletterArticle, NewsletterArticles } from '../../api/types/newsletters';
import EntityField from '../../components/EntityField.vue';
import SortableList from '../../components/SortableList.vue';
import { AUTOMATIC_ARTICLES, LIMITS, MAX_ARTICLES } from './newsletters';

const props = defineProps<{ element: NewsletterArticles; locked: boolean }>();
const emit = defineEmits<{ apply: [element: NewsletterArticles]; close: [] }>();
const { t, te } = useI18n();

interface Row {
  key: number;
  article: NewsletterArticle;
}
let keys = 0;
const row = (article: NewsletterArticle): Row => ({ key: keys += 1, article });

const headline = ref<string | null>(props.element.headline);
const rows = ref<Row[]>(props.element.articles.map(row));
const full = computed(() => rows.value.length >= MAX_ARTICLES);

function title({ article }: Row): string {
  if (article.mode !== 'fix') {
    return te(`newsletters.articles.mode.${article.mode}`) ? t(`newsletters.articles.mode.${article.mode}`) : article.mode;
  }
  return article.name || article.number;
}

function picked(items: EntityItem[]): void {
  rows.value = [...rows.value, ...items.map((item) => row({ mode: 'fix', number: String(item.value), name: item.label }))].slice(0, MAX_ARTICLES);
}

function addAutomatic(mode: string): void {
  rows.value = [...rows.value, row({ mode, number: '', name: '' })];
}

function apply(): void {
  emit('apply', { ...props.element, headline: (headline.value ?? '').trim(), articles: rows.value.map(({ article }) => article) });
}
</script>

<template>
  <v-dialog :model-value="true" max-width="720" :persistent="!locked" scrollable aria-labelledby="newsletter-articles-title" @keydown.esc="emit('close')" @update:model-value="emit('close')">
    <v-card>
      <v-card-title id="newsletter-articles-title" tag="h2">{{ t('newsletters.elements.articles') }}</v-card-title>
      <v-card-text>
        <v-text-field v-model="headline" autofocus :readonly="locked" :maxlength="LIMITS.headline" :label="t('newsletters.field.headline')" :hint="t('newsletters.articles.headlineHint')" persistent-hint class="mb-4" />
        <template v-if="!locked">
          <!-- only for searching: what is found goes to the list below -->
          <EntityField :model-value="[]" type="article" value-key="number" multiple :filter="{ active: true }" :disabled="full" :label="t('newsletters.articles.add')" :hint="full ? t('newsletters.articles.full', { n: MAX_ARTICLES }) : t('newsletters.articles.addHint')" @update:model-value="() => undefined" @picked="picked" />
          <div class="d-flex flex-wrap align-center ga-2 my-3" role="group" :aria-label="t('newsletters.articles.automatic')">
            <span class="text-body-2">{{ t('newsletters.articles.automatic') }}</span>
            <v-btn v-for="mode in AUTOMATIC_ARTICLES" :key="mode" size="small" variant="tonal" :prepend-icon="mdiPlus" :disabled="full" @click="addAutomatic(mode)">{{ t(`newsletters.articles.mode.${mode}`) }}</v-btn>
          </div>
        </template>
        <p v-if="rows.length === 0">{{ t('newsletters.articles.none') }}</p>
        <SortableList v-else v-model:items="rows" item-key="key" :item-label="title" :label="t('newsletters.elements.articles')" :disabled="locked">
          <template #item="{ item }">
            {{ title(item) }}<span v-if="item.article.mode === 'fix' && item.article.name" class="d-block text-caption text-medium-emphasis">{{ item.article.number }}</span>
          </template>
          <template v-if="!locked" #actions="{ item }">
            <v-btn :icon="mdiClose" size="x-small" variant="text" :aria-label="t('newsletters.elements.remove', { name: title(item) })" @click="rows = rows.filter((other) => other.key !== item.key)" />
          </template>
        </SortableList>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="emit('close')">{{ t(locked ? 'newsletters.close' : 'newsletters.elements.cancel') }}</v-btn>
        <v-btn v-if="!locked" color="primary" variant="flat" :disabled="rows.length === 0" @click="apply">{{ t('newsletters.elements.apply') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
