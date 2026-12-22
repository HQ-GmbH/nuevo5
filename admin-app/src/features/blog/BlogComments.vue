<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Comments of one article or of all: read, approve, hide, assign to a shop and delete. The mail address is only loaded
// for the comment someone opens. No state in the address: people are searched for by name and mail address.
import { mdiCheck, mdiDeleteOutline, mdiEyeOffOutline } from '@mdi/js';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { BlogComment, BlogCommentListItem } from '../../api/types/blog';
import ResourceList from '../../components/ResourceList.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { problemKey, useSave } from '../../composables/useSave';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { chunks, sendParts } from '../manufacturers/manufacturers';
import { cut } from '../shop-pages/shopPages';
import StarRating from './StarRating.vue';

const props = defineProps<{
  /** Only the comments of this article */
  blogId?: number;
}>();
/** The number of comments may be another one now */
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();

const list = ref<{ reload: () => Promise<void> } | null>(null);
const selected = ref<unknown[]>([]);
const busy = ref(false);
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);

/** All articles: work through the open ones; one article: show what there is */
const state = ref<'open' | 'approved' | 'all'>(props.blogId === undefined ? 'open' : 'all');
const conditions = computed(() => ({
  ...(props.blogId !== undefined ? { blogId: { eq: props.blogId } } : {}),
  ...(state.value !== 'all' ? { active: { eq: state.value === 'open' ? 0 : 1 } } : {}),
}) as Record<string, Record<string, string | number | null>>);
const columns = computed(() => [
  { key: 'active', title: t('blog.comments.status'), format: 'boolean' as const },
  { key: 'created', title: t('blog.comments.created'), format: 'datetime' as const },
  { key: 'name', title: t('blog.comments.name') },
  { key: 'points', title: t('blog.comments.rating') },
  { key: 'headline', title: t('blog.comments.headline') },
  { key: 'comment', title: t('blog.comments.comment') },
  ...(props.blogId === undefined ? [{ key: 'blogTitle', title: t('blog.article'), link: (item: Record<string, unknown>) => ({ name: 'blog-article', params: { id: String(item.blogId) } }) }] : []),
  { key: 'shop', title: t('blog.comments.shop') },
]);
const row = (item: unknown): BlogCommentListItem => item as BlogCommentListItem;

async function refresh(): Promise<void> {
  selected.value = [];
  await list.value?.reload();
  emit('changed');
}

async function run(action: () => Promise<string>): Promise<boolean> {
  if (busy.value) {
    return false;
  }
  busy.value = true;
  message.value = null;
  try {
    message.value = { type: 'success', text: await action() };

    return true;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };

    return false;
  } finally {
    busy.value = false;
  }
}

/** The selection can cover several pages of the list. After an error the list shows what was changed before it. */
async function sendAll<T>(ids: number[], send: (part: number[]) => Promise<T>): Promise<T[]> {
  const answers: T[] = [];
  try {
    await sendParts(chunks(ids), send, answers);
  } finally {
    if (answers.length > 0) {
      await refresh();
    }
  }

  return answers;
}

async function setActive(active: boolean): Promise<void> {
  const ids = selected.value.map(Number);
  await run(async () => {
    const answers = await sendAll(ids, (part) => session.api().post<{ updated: number[] }>('/blog/comments/status', { ids: part, active }));

    return t(active ? 'blog.comments.approved' : 'blog.comments.hidden', answers.flatMap((answer) => answer.updated).length);
  });
}

async function remove(ids: number[]): Promise<boolean> {
  if (ids.length === 0 || !(await ask({ title: t('blog.comments.deleteTitle', ids.length), text: t('blog.comments.deleteText'), confirmLabel: t('blog.delete.action'), danger: true }))) {
    return false;
  }

  return run(async () => {
    const answers = await sendAll(ids, (part) => session.api().post<{ deleted: number[] }>('/blog/comments/delete', { ids: part }));

    return t('blog.comments.deleted', answers.flatMap((answer) => answer.deleted).length);
  });
}

// One comment with everything there is about it

const open = ref(false);
const comment = ref<BlogComment | null>(null);
const shopId = ref<number | null>(null);

async function show(id: number): Promise<void> {
  message.value = null;
  clear();
  try {
    comment.value = await session.api().get<BlogComment>(`/blog/comments/${id}`);
    shopId.value = comment.value.shopId;
    open.value = true;
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  }
}

const { saving, conflict, message: saveMessage, save, fieldErrors, clear } = useSave<{ active?: boolean; shopId?: number | null }, BlogComment>({
  path: () => `/blog/comments/${comment.value?.id}`,
  changed: () => comment.value?.changed ?? null,
  done: (answer) => {
    comment.value = answer;
    shopId.value = answer.shopId;
    void refresh();
  },
});
const shopChanged = computed(() => shopId.value !== (comment.value?.shopId ?? null));
let lastBody: { active?: boolean; shopId?: number | null } = {};
async function store(active?: boolean, force = false): Promise<void> {
  if (!force) {
    lastBody = { ...(active !== undefined ? { active } : {}), ...(shopChanged.value ? { shopId: shopId.value } : {}) };
  }
  await save(lastBody, force);
}
async function removeOpen(): Promise<void> {
  if (comment.value && await remove([comment.value.id])) {
    open.value = false;
  }
}
</script>

<template>
  <v-alert v-if="message" :type="message.type" variant="tonal" density="compact" class="mb-3" :role="message.type === 'success' ? 'status' : 'alert'" closable @click:close="message = null">{{ message.text }}</v-alert>
  <ResourceList
    ref="list"
    v-model:selected="selected"
    resource="/blog/comments"
    item-key="id"
    :columns="columns"
    :operator-filters="conditions"
    :search-label="t('blog.comments.search')"
    :empty-text="t(state === 'open' ? 'blog.comments.emptyOpen' : 'blog.comments.empty')"
    selectable
    exportable
  >
    <template #toolbar>
      <v-btn-toggle v-model="state" mandatory density="compact" variant="outlined" :aria-label="t('blog.comments.status')">
        <v-btn value="open">{{ t('blog.comments.filter.open') }}</v-btn>
        <v-btn value="approved">{{ t('blog.comments.filter.approved') }}</v-btn>
        <v-btn value="all">{{ t('blog.comments.filter.all') }}</v-btn>
      </v-btn-toggle>
    </template>
    <template #bulk>
      <v-btn variant="tonal" size="small" :prepend-icon="mdiCheck" :disabled="busy" @click="setActive(true)">{{ t('blog.comments.approve') }}</v-btn>
      <v-btn variant="tonal" size="small" :prepend-icon="mdiEyeOffOutline" :disabled="busy" @click="setActive(false)">{{ t('blog.comments.hide') }}</v-btn>
      <v-btn variant="tonal" size="small" color="error" :prepend-icon="mdiDeleteOutline" :disabled="busy" @click="remove(selected.map(Number))">{{ t('blog.delete.action') }}</v-btn>
    </template>
    <template #[`item.active`]="{ item }">
      <v-chip size="small" :color="row(item).active ? 'success' : 'warning'" variant="tonal" label>{{ t(row(item).active ? 'blog.comments.isApproved' : 'blog.comments.isOpen') }}</v-chip>
    </template>
    <template #[`item.points`]="{ item }"><StarRating :points="row(item).points" /></template>
    <template #[`item.headline`]="{ item }">
      <button type="button" class="comment-link text-primary" @click="show(row(item).id)">{{ row(item).headline || t('blog.comments.open') }}</button>
    </template>
    <template #[`item.comment`]="{ item }"><span class="comment-text">{{ cut(row(item).comment, 300) }}</span></template>
    <template #[`item.shop`]="{ item }">{{ row(item).shop ?? t('blog.allShops') }}</template>
  </ResourceList>

  <v-dialog v-model="open" max-width="720" persistent scrollable aria-labelledby="blog-comment-title" @keydown.esc="open = false">
    <v-card v-if="comment">
      <v-card-title id="blog-comment-title" tag="h2" class="comment-text">{{ comment.headline || t('blog.comments.one') }}</v-card-title>
      <v-card-text>
        <!-- the message of the page stands behind the dialog -->
        <v-alert v-if="message?.type === 'error'" type="error" variant="tonal" density="compact" class="mb-3" role="alert">{{ message.text }}</v-alert>
        <SaveMessages :message="saveMessage" :conflict="conflict" @reload="show(comment.id)" @force="store(undefined, true)" />
        <dl class="comment-facts mb-4">
          <dt>{{ t('blog.comments.status') }}</dt><dd>{{ t(comment.active ? 'blog.comments.isApproved' : 'blog.comments.isOpen') }}</dd>
          <dt>{{ t('blog.comments.name') }}</dt><dd>{{ comment.name }}</dd>
          <dt>{{ t('blog.comments.email') }}</dt><dd><a v-if="comment.email" :href="`mailto:${comment.email}`">{{ comment.email }}</a><template v-else>–</template></dd>
          <dt>{{ t('blog.comments.created') }}</dt><dd>{{ formatDateTime(comment.created) }}</dd>
          <dt>{{ t('blog.comments.rating') }}</dt><dd><StarRating :points="comment.points" /></dd>
          <dt>{{ t('blog.article') }}</dt><dd><router-link v-if="blogId === undefined" :to="{ name: 'blog-article', params: { id: String(comment.blogId) } }">{{ comment.blogTitle }}</router-link><template v-else>{{ comment.blogTitle }}</template></dd>
        </dl>
        <p class="comment-body mb-4">{{ comment.comment }}</p>
        <ShopSelect v-model="shopId" allow-all :label="t('blog.comments.shop')" :hint="t('blog.comments.shopHint')" :error-messages="fieldErrors('shopId')" />
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-btn color="error" variant="text" :prepend-icon="mdiDeleteOutline" :disabled="busy || saving" @click="removeOpen">{{ t('blog.delete.action') }}</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('blog.comments.close') }}</v-btn>
        <v-btn v-if="shopChanged" variant="tonal" :loading="saving" @click="store()">{{ t('blog.save') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="store(!comment.active)">{{ t(comment.active ? 'blog.comments.hide' : 'blog.comments.approve') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.comment-link {
  text-align: start;
  text-decoration: underline;
  overflow-wrap: anywhere;
}
.comment-text {
  overflow-wrap: anywhere;
  white-space: normal;
}
.comment-body {
  overflow-wrap: anywhere;
  white-space: pre-line;
}
.comment-facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
}
.comment-facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
