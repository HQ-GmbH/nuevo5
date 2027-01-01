<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Contents of a newsletter in their order: the text of the form above, articles and a voucher. Contents of plugins can be
// moved, but neither changed nor removed here (docs/backend/newsletters.md).
import { mdiDeleteOutline, mdiPencilOutline, mdiPlus } from '@mdi/js';
import { computed, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { FieldError } from '../../api/client';
import type { NewsletterArticles, NewsletterElement, NewsletterVoucher } from '../../api/types/newsletters';
import SortableList from '../../components/SortableList.vue';
import { useEntityLabels } from '../../composables/useEntityLabels';
import ArticlesDialog from './ArticlesDialog.vue';
import { elementField, keyedElements, VOUCHER_CODE } from './newsletters';
import VoucherDialog from './VoucherDialog.vue';

const props = defineProps<{ locked: boolean; errors: FieldError[] }>();
const elements = defineModel<NewsletterElement[]>({ required: true });
/** The positions in the errors are no longer right */
const emit = defineEmits<{ moved: [] }>();
const { t, te } = useI18n();

const rows = computed(() => keyedElements(elements.value));
const hasVoucher = computed(() => elements.value.some((element) => element.type === 'voucher'));

// Name of the voucher; only its id is stored
const voucherNames = shallowRef(new Map<number, string>());
const labels = useEntityLabels();
async function loadNames(): Promise<void> {
  const unknown = elements.value.flatMap((element) => (element.type === 'voucher' && element.voucherId !== null && !voucherNames.value.has(element.voucherId) ? [element.voucherId] : []));
  if (unknown.length === 0) {
    return;
  }
  try {
    const { items } = await labels.resolve('voucher', 'id', unknown);
    voucherNames.value = new Map([...voucherNames.value, ...[...items].flatMap(([id, item]) => (item ? [[Number(id), item.label] as const] : []))]);
  } catch {
    // The row says "voucher" then
  }
}
watch(elements, () => void loadNames(), { immediate: true });

function title(element: NewsletterElement): string {
  if (element.type === 'other') {
    return te(`newsletters.contents.${element.kind}`) ? t(`newsletters.contents.${element.kind}`) : element.kind;
  }
  return t(`newsletters.elements.${element.type}`);
}

function facts(element: NewsletterElement): string {
  switch (element.type) {
    case 'text':
      return t('newsletters.elements.textHint');
    case 'articles':
      return [element.headline, t('newsletters.elements.count', element.articles.length)].filter((part) => part !== '').join(' · ');
    case 'voucher':
      return [element.headline, voucherNames.value.get(element.voucherId ?? 0) ?? ''].filter((part) => part !== '').join(' · ');
    default:
      return t('newsletters.elements.otherHint');
  }
}

function errorTexts(index: number | null): string[] {
  const texts = props.errors.filter(({ field }) => (index === null ? field === 'elements' : elementField(field)?.index === index)).map(({ field, code }) => {
    const name = elementField(field)?.field ?? '';
    const own = `newsletters.elements.error.${name === '' ? code : `${name}_${code}`}`;

    return te(own) ? t(own) : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid');
  });

  return [...new Set(texts)];
}

function set(next: NewsletterElement[]): void {
  elements.value = next;
  emit('moved');
}

const articles = ref<NewsletterArticles | null>(null);
const voucher = ref<NewsletterVoucher | null>(null);
/** Place of the element in the dialog, null for a new one */
const place = ref<number | null>(null);

function edit(index: number): void {
  const element = elements.value[index];
  place.value = index;
  if (element?.type === 'articles') {
    articles.value = element;
  } else if (element?.type === 'voucher') {
    voucher.value = element;
  }
}

function add(type: 'articles' | 'voucher'): void {
  place.value = null;
  if (type === 'articles') {
    articles.value = { id: null, type, headline: '', articles: [] };
  } else {
    voucher.value = { id: null, type, voucherId: null, headline: '', content: `<p>${t('newsletters.voucher.example', { code: VOUCHER_CODE })}</p>` };
  }
}

function apply(element: NewsletterElement): void {
  set(place.value === null ? [...elements.value, element] : elements.value.map((other, index) => (index === place.value ? element : other)));
  articles.value = null;
  voucher.value = null;
}
</script>

<template>
  <p class="mb-3">{{ t('newsletters.elements.intro') }}</p>
  <v-alert v-for="text in errorTexts(null)" :key="text" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ text }}</v-alert>
  <SortableList :items="rows" item-key="key" :item-label="(row) => title(row.element)" :label="t('newsletters.group.elements')" :disabled="locked" @update:items="(next) => set(next.map((row) => row.element))">
    <template #item="{ item, index }">
      <span class="font-weight-medium">{{ title(item.element) }}</span>
      <span class="d-block text-body-2 text-medium-emphasis">{{ facts(item.element) }}</span>
      <span v-for="text in errorTexts(index)" :key="text" class="d-block text-body-2 text-error" role="alert">{{ text }}</span>
    </template>
    <template #actions="{ item, index }">
      <template v-if="item.element.type === 'articles' || item.element.type === 'voucher'">
        <v-btn :icon="mdiPencilOutline" size="x-small" variant="text" :aria-label="t(locked ? 'newsletters.elements.show' : 'newsletters.elements.edit', { name: title(item.element) })" @click="edit(index)" />
        <v-btn v-if="!locked" :icon="mdiDeleteOutline" size="x-small" variant="text" :aria-label="t('newsletters.elements.remove', { name: title(item.element) })" @click="set(elements.filter((_element, other) => other !== index))" />
      </template>
    </template>
  </SortableList>
  <div v-if="!locked" class="d-flex flex-wrap align-center ga-2 mt-3">
    <v-btn variant="tonal" size="small" :prepend-icon="mdiPlus" @click="add('articles')">{{ t('newsletters.elements.addArticles') }}</v-btn>
    <v-btn variant="tonal" size="small" :prepend-icon="mdiPlus" :disabled="hasVoucher" aria-describedby="newsletter-one-voucher" @click="add('voucher')">{{ t('newsletters.elements.addVoucher') }}</v-btn>
    <span v-if="hasVoucher" id="newsletter-one-voucher" class="text-body-2">{{ t('newsletters.elements.oneVoucher') }}</span>
  </div>
  <ArticlesDialog v-if="articles" :element="articles" :locked="locked" @apply="apply" @close="articles = null" />
  <VoucherDialog v-if="voucher" :element="voucher" :locked="locked" @apply="apply" @close="voucher = null" />
</template>
