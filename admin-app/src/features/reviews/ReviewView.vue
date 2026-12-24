<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One review: what the customer wrote stays as it is; the shop approves, answers and deletes (docs/backend/reviews.md).
import { mdiCheckDecagramOutline, mdiDeleteOutline, mdiEyeOffOutline, mdiEyeOutline, mdiHelpCircleOutline } from '@mdi/js';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { Review } from '../../api/types/reviews';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, useSave } from '../../composables/useSave';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { formatDate, formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { useMissingRecord } from '../../missingRecord';
import { type ReviewBody, reviewBody, type ReviewEdit, reviewState } from './reviews';
import ReviewStars from './ReviewStars.vue';

const HtmlEditor = defineAsyncComponent(() => import('../../components/HtmlEditor.vue'));

const props = defineProps<{ id: string }>();
const { t, te, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const noteMissing = useMissingRecord();
const ask = useConfirm();

const data = ref<Review | null>(null);
const edit = ref<ReviewEdit>(reviewState(null));
const loading = ref(false);
const loadError = ref<string | null>(null);
const busy = ref<'approve' | 'delete' | null>(null);
const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
const removed = ref(false);

const readonly = computed(() => !session.can('vote', 'comment'));
const body = computed(() => reviewBody(reviewState(data.value), edit.value));
const dirty = computed(() => Object.keys(body.value).length > 0);
useUnsavedChanges(() => dirty.value && !removed.value);

function apply(answer: Review): void {
  data.value = answer;
  edit.value = reviewState(answer);
}

const { saving, conflict, errors, message, save, fieldErrors, clear } = useSave<ReviewBody, Review>({
  path: () => `/reviews/${props.id}`,
  changed: () => data.value?.changed ?? null,
  done: apply,
});
const answerErrors = computed(() => {
  const code = errors.value.find((error) => error.field === 'answer')?.code ?? '';
  const key = `reviews.error.${code}`;

  return code !== '' && te(key) ? [t(key)] : fieldErrors('answer');
});

async function load(): Promise<void> {
  const { id } = props;
  loadError.value = null;
  notice.value = null;
  clear();
  loading.value = true;
  try {
    const answer = await session.api().get<Review>(`/reviews/${id}`);
    if (id === props.id) {
      apply(answer);
    }
  } catch (error) {
    noteMissing(error);
    if (!(error instanceof ApiError)) {
      throw error;
    }
    data.value = null;
    loadError.value = t(problemKey(error.problem));
  } finally {
    loading.value = false;
  }
}
watch(() => props.id, () => {
  data.value = null;
  void load();
}, { immediate: true });

async function run(action: 'approve' | 'delete', request: () => Promise<void>): Promise<void> {
  busy.value = action;
  notice.value = null;
  clear();
  try {
    await request();
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    notice.value = { type: 'error', text: t(problemKey(error.problem)) };
  } finally {
    busy.value = null;
  }
}

/** Shows the review in the shop or hides it. An answer that is not saved yet stays in the form. */
async function setApproved(approved: boolean): Promise<void> {
  if (!approved && !(await ask({ title: t('reviews.hide.title', 1), text: t('reviews.hide.text'), confirmLabel: t('reviews.hide.action') }))) {
    return;
  }
  await run('approve', async () => {
    await session.api().post('/reviews/approve', { ids: [Number(props.id)], approved });
    if (data.value !== null) {
      data.value = { ...data.value, active: approved };
    }
    notice.value = { type: 'success', text: t(approved ? 'reviews.approve.done' : 'reviews.hide.done', 1) };
  });
}

async function remove(): Promise<void> {
  if (!(await ask({ title: t('reviews.delete.title', 1), text: t('reviews.delete.text'), confirmLabel: t('reviews.delete.action'), danger: true }))) {
    return;
  }
  await run('delete', async () => {
    await session.api().delete(`/reviews/${props.id}`);
    removed.value = true;
    await router.push({ name: 'reviews' });
  });
}
</script>

<template>
  <PageHeader :title="data ? data.headline || t('reviews.noHeadline') : t('reviews.title')">
    <template #actions>
      <v-btn variant="text" :to="{ name: 'reviews' }">{{ t('reviews.back') }}</v-btn>
      <v-btn v-if="data && session.can('vote', 'delete')" variant="text" color="error" :prepend-icon="mdiDeleteOutline" :loading="busy === 'delete'" @click="remove">{{ t('reviews.delete.action') }}</v-btn>
      <template v-if="data && session.can('vote', 'accept')">
        <v-btn v-if="data.active" variant="text" :prepend-icon="mdiEyeOffOutline" :loading="busy === 'approve'" @click="setApproved(false)">{{ t('reviews.hide.action') }}</v-btn>
        <v-btn v-else color="primary" variant="flat" :prepend-icon="mdiEyeOutline" :loading="busy === 'approve'" @click="setApproved(true)">{{ t('reviews.approve.action') }}</v-btn>
      </template>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="warning" variant="tonal" class="mb-4" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="notice" :type="notice.type" variant="tonal" density="compact" class="mb-3" :role="notice.type === 'success' ? 'status' : 'alert'">{{ notice.text }}</v-alert>
  <v-progress-linear v-if="loading" indeterminate :aria-label="t('reviews.title')" />

  <template v-if="data">
    <v-alert v-if="!data.active" type="info" variant="tonal" class="mb-4">{{ t('reviews.hiddenHint') }}</v-alert>
    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('reviews.section.review') }}</v-card-title>
      <v-card-text>
        <div class="d-flex flex-wrap align-center ga-3 mb-2">
          <ReviewStars :points="data.points" />
          <v-chip size="small" variant="tonal" :color="data.active ? 'success' : 'warning'">{{ t(data.active ? 'reviews.state.visible' : 'reviews.state.hidden') }}</v-chip>
        </div>
        <p class="font-weight-medium">{{ data.headline }}</p>
        <p class="review-comment mb-3">{{ data.comment || t('reviews.noComment') }}</p>
        <dl class="review-facts">
          <dt>{{ t('reviews.column.author') }}</dt><dd>{{ data.author }}<template v-if="data.customer"> (<router-link v-if="session.can('customer', 'detail')" :to="{ name: 'customer', params: { id: String(data.customer.id) } }">{{ t('reviews.customer', data.customer) }}</router-link><template v-else>{{ t('reviews.customer', data.customer) }}</template>)</template></dd>
          <template v-if="data.email"><dt>{{ t('reviews.column.email') }}</dt><dd>{{ data.email }} <span class="text-medium-emphasis">– {{ t('reviews.emailHint') }}</span></dd></template>
          <dt>{{ t('reviews.column.date') }}</dt><dd>{{ formatDateTime(data.date, locale) }}</dd>
          <dt>{{ t('reviews.column.article') }}</dt>
          <dd>
            <router-link v-if="data.article !== null && session.can('article', 'read')" :to="{ name: 'article', params: { id: String(data.articleId) } }">{{ data.article }}</router-link>
            <template v-else>{{ data.article ?? t('reviews.articleGone') }}</template>
            <template v-if="data.article !== null && !data.articleActive"> – {{ t('reviews.articleInactive') }}</template>
          </dd>
        </dl>
        <p class="text-body-2 text-medium-emphasis mt-3 mb-0">{{ t('reviews.unchangeable') }}</p>
      </v-card-text>
    </v-card>

    <v-card tag="section" class="mb-4">
      <v-card-title tag="h2">{{ t('reviews.section.verified') }}</v-card-title>
      <v-card-text>
        <p class="font-weight-medium mb-1">
          <v-icon :icon="data.verified ? mdiCheckDecagramOutline : mdiHelpCircleOutline" :color="data.verified ? 'success' : undefined" size="20" aria-hidden="true" />
          {{ t(data.verified ? 'reviews.verified' : 'reviews.unchecked') }}
        </p>
        <p>{{ t(data.verified ? 'reviews.verifiedText' : 'reviews.uncheckedText') }}</p>
        <p v-if="data.order">
          {{ t('reviews.proof') }}
          <router-link :to="{ name: 'order', params: { id: String(data.order.id) } }">{{ t('reviews.order', { number: data.order.number, date: formatDate(data.order.date, locale) }) }}</router-link>
        </p>
        <p class="text-body-2 text-medium-emphasis mb-0">{{ t('reviews.verifiedBy') }}</p>
      </v-card-text>
    </v-card>

    <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="save(body, true)" />
    <v-form :readonly="readonly" @submit.prevent="save(body)">
      <v-card tag="section" class="mb-4">
        <v-card-title tag="h2">{{ t('reviews.section.answer') }}</v-card-title>
        <v-card-text>
          <v-alert v-if="readonly" type="info" variant="tonal" density="compact" class="mb-3">{{ t('reviews.readOnly') }}</v-alert>
          <p class="mb-2">{{ t('reviews.answerText') }}</p>
          <p v-if="data.answerDate" class="mb-2 text-body-2">{{ t('reviews.answeredAt', { date: formatDateTime(data.answerDate, locale) }) }}</p>
          <HtmlEditor :key="data.id" v-model="edit.answer" :label="t('reviews.answer')" :hint="t('reviews.answerHint')" :disabled="readonly" :error-messages="answerErrors" class="mb-4" />
          <ShopSelect v-model="edit.shopId" allow-all :label="t('reviews.column.shop')" :hint="t('reviews.shopHint')" :readonly="readonly" :error-messages="fieldErrors('shopId')" />
        </v-card-text>
      </v-card>
      <v-btn v-if="!readonly" type="submit" color="primary" variant="flat" :loading="saving" :disabled="!dirty">{{ t('reviews.save') }}</v-btn>
    </v-form>
  </template>
</template>

<style scoped>
.review-comment {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.review-facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.review-facts dt {
  font-weight: 500;
}
.review-facts dd {
  overflow-wrap: anywhere;
}
</style>
