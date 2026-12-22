<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// A shop or language shop. The address is shown as customers see it while typing; a change that can make the shop or the
// backend unreachable is explained before saving (ConsequencesDialog.vue) and needs the password.
import { mdiOpenInNew } from '@mdi/js';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { ApiError } from '../../api/client';
import type { ShopConsequence, ShopDetail, ShopFormOptions, ShopProblem } from '../../api/types/shops';
import AttributeForm from '../../components/AttributeForm.vue';
import EntityField from '../../components/EntityField.vue';
import PageHeader from '../../components/PageHeader.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import { useDelete } from '../../composables/useDelete';
import { useSave } from '../../composables/useSave';
import { shopTitle, useShops } from '../../composables/useShops';
import { useUnsavedChanges } from '../../composables/useUnsavedChanges';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';
import ConsequencesDialog from './ConsequencesDialog.vue';
import { aliasList, bodyOf, checkUrl, editOf, normalizeHost, normalizePath, type ShopOwner, shopProblemKey, shopUrl, tidied } from './shopForm';

const props = defineProps<{ id?: string }>();
const { t, te } = useI18n();
const router = useRouter();
const session = useSessionStore();
const { shops, reload: reloadShops } = useShops();

const shop = shallowRef<ShopDetail | null>(null);
const edit = ref(editOf(null));
const options = shallowRef<ShopFormOptions | null>(null);
const optionsFailed = ref(false);
const loadError = ref<string | null>(null);
const notices = ref<ShopDetail['notices']>([]);
/** Of the chosen main shop, for the address of a language shop */
const owner = shallowRef<(ShopOwner & { id: number }) | null>(null);
const canSave = computed(() => session.can('config', props.id ? 'update' : 'create'));
const readonly = computed(() => !canSave.value);

const body = computed(() => bodyOf(edit.value, shop.value));
const original = ref('');
const dirty = computed(() => JSON.stringify(body.value) !== original.value);
let leaving = false;
useUnsavedChanges(() => dirty.value && !leaving);

function show(next: ShopDetail | null): void {
  shop.value = next;
  edit.value = editOf(next, options.value?.defaults);
  original.value = JSON.stringify(body.value);
}

async function load(): Promise<void> {
  leaving = false;
  loadError.value = null;
  notices.value = [];
  show(null);
  const { id } = props;
  if (!id) {
    return;
  }
  try {
    const answer = await session.api().get<ShopDetail>(`/shops/${id}`);
    if (props.id === id) {
      show(answer);
    }
  } catch (error) {
    loadError.value = t(error instanceof ApiError && error.status === 404 ? 'shopForm.notFound' : 'shopForm.loadFailed');
  }
}
watch(() => props.id, (id) => {
  // After creating, the answer is shown already
  if (id === undefined || String(shop.value?.id) !== id) {
    void load();
  }
}, { immediate: true });

async function loadOptions(): Promise<void> {
  try {
    options.value = await session.api().get<ShopFormOptions>('/shops/form-options');
    if (!props.id && !dirty.value) {
      show(null);
    }
  } catch {
    optionsFailed.value = true;
  }
}
void loadOptions();

// Address

watch(() => (edit.value.languageShop ? edit.value.mainId : null), async (mainId) => {
  owner.value = null;
  if (mainId === null) {
    return;
  }
  try {
    const main = await session.api().get<ShopDetail>(`/shops/${mainId}`);
    if (edit.value.mainId === mainId) {
      owner.value = { id: main.id, host: main.host, basePath: main.basePath, secure: main.secure };
    }
  } catch {
    // Only the preview is missing then
  }
}, { immediate: true });

const own = computed<ShopOwner>(() => ({ host: normalizeHost(edit.value.host), basePath: edit.value.basePath, secure: edit.value.secure }));
const address = computed(() => shopUrl(edit.value.languageShop ? owner.value : own.value, edit.value.baseUrl));
const isShared = computed(() => edit.value.languageShop && normalizePath(edit.value.baseUrl) === '');
const aliasNames = computed(() => aliasList(edit.value.aliases).join(', '));
/** The sign-in opens under every host that points to this server, so it shows whether a new one does */
const checkLink = computed(() => (options.value !== null && !edit.value.languageShop && own.value.host !== '' && own.value.host !== shop.value?.host && own.value.host !== options.value.installation.host
  ? checkUrl({ ...own.value, basePath: options.value.installation.basePath }, options.value.installation)
  : null));

/** Leaves a stored value alone when the user only passes through the field */
function tidy(field: 'host' | 'basePath' | 'baseUrl' | 'aliases'): void {
  const next = tidied(edit.value, shop.value)[field];
  edit.value[field] = typeof next === 'string' ? next : next.join('\n');
}

// Selections

const mainShops = computed(() => shops.value.filter((item) => item.mainId === null && item.id !== shop.value?.id).map((item) => ({ value: item.id, title: item.name })));
const fallbackShops = computed(() => [
  { value: null, title: t('shopForm.fallbackNone') },
  ...shops.value.filter((item) => item.id !== shop.value?.id).map((item) => ({ value: item.id as number | null, title: shopTitle(item) })),
]);
const templates = computed(() => (options.value?.templates ?? []).map((item) => ({ value: item.id, title: `${item.name} (${item.directory})` })));
const pageGroups = computed(() => (options.value?.pageGroups ?? [])
  // The general ones are in every shop; one that is stored stays visible
  .filter((group) => group.replaces !== null || edit.value.pageGroupIds.includes(group.id))
  .map((group) => ({
    value: group.id,
    title: (group.replaces !== null ? t('shopForm.pageGroup', { name: group.name, replaces: group.replaces }) : t('shopForm.pageGroupGeneral', { name: group.name }))
      + (group.active ? '' : ` – ${t('shopForm.inactive')}`),
  })));
const attributes = computed({
  get: () => edit.value.attributes,
  set: (value) => {
    edit.value.attributes = value;
  },
});

// Saving

const question = shallowRef<{ consequences: ShopConsequence[]; answer: (confirmed: boolean) => void } | null>(null);
let consequences: ShopConsequence[] | null = null;
const saver = useSave<object, ShopDetail>({
  // read with every saving: after creating, the same component goes on as the page of the new shop
  get method() { return props.id ? 'put' : 'post'; },
  path: () => (props.id ? `/shops/${props.id}` : '/shops'),
  changed: () => shop.value?.changed ?? null,
  problemKey: (problem) => {
    if (problem.code === 'confirm_changes') {
      consequences = (problem as ShopProblem).consequences ?? [];
    }

    return shopProblemKey(problem);
  },
  done: (answer) => {
    show(answer);
    notices.value = answer.notices;
    // Selections and lists of other pages
    void reloadShops();
    if (!props.id) {
      leaving = true;
      void router.replace({ name: 'shop', params: { id: answer.id } }).then(() => {
        leaving = false;
      });
    }
  },
});

watch(() => props.id, (id) => {
  if (String(shop.value?.id) !== id) {
    saver.clear();
  }
});

async function save(force = false): Promise<boolean> {
  if (readonly.value) {
    return false;
  }
  notices.value = [];
  consequences = null;
  if (edit.value.languageShop && edit.value.mainId === null) {
    saver.clear();
    saver.errors.value = [{ field: 'mainId', code: 'main_required' }];
    saver.message.value = { type: 'error', text: t('save.invalid') };

    return false;
  }
  if (await saver.save(body.value, force)) {
    return true;
  }
  const found = consequences as ShopConsequence[] | null;
  if (found === null) {
    return false;
  }
  const agreed = await new Promise<boolean>((resolve) => {
    question.value = { consequences: found, answer: resolve };
  });
  question.value = null;
  if (!agreed) {
    saver.clear();

    return false;
  }

  return saver.save({ ...body.value, confirmed: true }, force);
}

function errors(field: string): string[] {
  return saver.errors.value.filter((error) => error.field === field)
    .map(({ code }) => t([`shopForm.error.${code}`, `form.error.${code}`].find((key) => te(key)) ?? 'form.error.invalid'));
}
const attributeErrors = computed(() => Object.fromEntries(saver.errors.value
  .filter((error) => error.field.startsWith('attributes.'))
  .map((error) => [error.field.slice('attributes.'.length), error.code])));
const performance = computed(() => findMenuItemByController(session.menu, 'Performance'));

/** As in the classic form: Ctrl+S (Cmd+S) saves. */
function onKeydown(event: KeyboardEvent): void {
  if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 's') {
    event.preventDefault();
    if (!event.repeat && dirty.value && question.value === null) {
      void save();
    }
  }
}
onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

// Deactivating and deleting

const canDeactivate = computed(() => shop.value !== null && canSave.value && shop.value.active && !shop.value.default);
async function deactivate(): Promise<void> {
  edit.value.active = false;
  if (!(await save()) && !saver.conflict.value) {
    edit.value.active = shop.value?.active ?? false;
  }
}

const remover = useDelete({
  type: 'shop',
  path: (id) => `/shops/${id}`,
  text: () => t('shopForm.deleteText'),
  problemKey: (problem) => (problem.code === 'default_shop' ? 'shopForm.problem.default_shop' : null),
  done: () => {
    leaving = true;
    void reloadShops();
    void router.push({ name: 'shops' });
  },
});
</script>

<template>
  <PageHeader :title="id ? (shop?.name ?? t('shopForm.one')) : t('shopForm.create')" preview>
    <template #actions>
      <v-btn variant="text" :to="{ name: 'shops' }">{{ t('shopForm.back') }}</v-btn>
      <v-btn v-if="canDeactivate" variant="text" :disabled="dirty" :loading="saver.saving.value" @click="deactivate">{{ t('shopForm.deactivate') }}</v-btn>
      <v-btn v-if="shop && !shop.protected && session.can('config', 'delete')" variant="text" color="error" :loading="remover.busy.value" @click="remover.remove(shop.id, shop.name)">{{ t('confirm.delete') }}</v-btn>
    </template>
  </PageHeader>
  <v-alert v-if="loadError" type="error" variant="tonal" role="alert">{{ loadError }}</v-alert>
  <v-alert v-if="optionsFailed" type="warning" variant="tonal" role="alert" class="mb-3">{{ t('shopForm.optionsFailed') }}</v-alert>
  <v-alert v-if="remover.error.value" type="error" variant="tonal" role="alert" class="mb-3">{{ remover.error.value }}</v-alert>
  <v-progress-linear v-if="id && !shop && !loadError" indeterminate :aria-label="t('shopForm.loading')" />

  <form v-if="!id || shop" @submit.prevent="save()">
    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.type') }}</v-card-title>
      <v-card-text>
        <v-radio-group v-model="edit.languageShop" :label="t('shopForm.type.label')" :readonly="readonly" :disabled="shop?.protected" :hint="shop?.protected ? t('shopForm.type.locked') : undefined" persistent-hint>
          <v-radio :value="false" aria-describedby="shop-type-main">
            <template #label>{{ t('shopForm.type.main') }}</template>
          </v-radio>
          <p id="shop-type-main" class="shop-choice text-body-2 text-medium-emphasis">{{ t('shopForm.type.mainHint') }}</p>
          <v-radio :value="true" aria-describedby="shop-type-language">
            <template #label>{{ t('shopForm.type.language') }}</template>
          </v-radio>
          <p id="shop-type-language" class="shop-choice text-body-2 text-medium-emphasis">{{ t('shopForm.type.languageHint') }}</p>
        </v-radio-group>
        <v-alert v-if="shop && shop.mainId === null && edit.languageShop" type="warning" variant="tonal" density="compact" class="mb-3">{{ t('shopForm.type.become') }}</v-alert>
        <div class="d-flex flex-wrap ga-4 mt-3">
          <v-select v-if="edit.languageShop" v-model="edit.mainId" class="shop-field" :items="mainShops" :label="`${t('shopForm.main')} *`" :hint="t('shopForm.mainHint')" persistent-hint :readonly="readonly" :error-messages="errors('mainId')" />
          <v-text-field v-model="edit.name" class="shop-field" :label="`${t('shopForm.name')} *`" :hint="t('shopForm.nameHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="errors('name')" />
          <v-text-field v-model="edit.title" class="shop-field" :label="t('shopForm.shopTitle')" :hint="t('shopForm.shopTitleHint')" persistent-hint maxlength="255" :readonly="readonly" :error-messages="errors('title')" />
          <v-text-field v-model="edit.position" class="shop-field" type="number" step="1" :label="t('shopForm.position')" :hint="t('shopForm.positionHint')" persistent-hint :readonly="readonly" :error-messages="errors('position')" />
        </div>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.address') }}</v-card-title>
      <v-card-text>
        <v-switch v-if="!edit.languageShop" v-model="edit.secure" color="primary" :label="t('shopForm.secure')" :hint="t('shopForm.secureHint')" persistent-hint :readonly="readonly" :error-messages="errors('secure')" />
        <v-alert v-if="!edit.languageShop && !edit.secure" type="warning" variant="tonal" density="compact" class="my-2">{{ t('shopForm.secureOff') }}</v-alert>
        <div class="d-flex flex-wrap ga-4 mt-3">
          <v-text-field
            v-if="!edit.languageShop"
            v-model="edit.host"
            class="shop-field"
            :label="`${t('shopForm.host')} *`"
            :hint="t('shopForm.hostHint')"
            persistent-hint
            maxlength="255"
            inputmode="url"
            autocapitalize="off"
            spellcheck="false"
            :readonly="readonly"
            :error-messages="errors('host')"
            @blur="tidy('host')"
          />
          <v-text-field
            v-model="edit.baseUrl"
            class="shop-field"
            :label="t('shopForm.baseUrl')"
            :hint="t(edit.languageShop ? 'shopForm.baseUrlLanguageHint' : 'shopForm.baseUrlHint')"
            persistent-hint
            maxlength="255"
            autocapitalize="off"
            spellcheck="false"
            :readonly="readonly"
            :error-messages="errors('baseUrl')"
            @blur="tidy('baseUrl')"
          />
          <v-textarea
            v-if="!edit.languageShop"
            v-model="edit.aliases"
            class="shop-field"
            rows="2"
            auto-grow
            :label="t('shopForm.aliases')"
            :hint="t('shopForm.aliasesHint')"
            persistent-hint
            autocapitalize="off"
            spellcheck="false"
            :readonly="readonly"
            :error-messages="errors('aliases')"
            @blur="tidy('aliases')"
          />
        </div>
        <div class="shop-preview mt-4" role="status">
          <template v-if="address === null">{{ t(edit.languageShop ? 'shopForm.previewNoMain' : 'shopForm.previewMissing') }}</template>
          <template v-else-if="isShared">{{ t('shopForm.previewShared', { url: address }) }}</template>
          <template v-else>
            {{ t('shopForm.preview') }} <strong>{{ address }}</strong>
            <div v-if="!edit.languageShop && aliasNames" class="mt-1">{{ t('shopForm.previewAliases', { names: aliasNames }) }}</div>
          </template>
        </div>
        <v-alert v-if="checkLink" type="info" variant="tonal" density="compact" class="mt-3" :title="t('shopForm.check')">
          <p>{{ t('shopForm.checkText') }}</p>
          <a :href="checkLink" target="_blank" rel="noopener noreferrer">{{ checkLink }}<v-icon :icon="mdiOpenInNew" size="16" class="ms-1" aria-hidden="true" /><span class="d-sr-only">{{ t('shopForm.newWindow') }}</span></a>
        </v-alert>
        <details v-if="!edit.languageShop" class="mt-4" :open="edit.basePath !== '' || errors('basePath').length > 0">
          <summary>{{ t('shopForm.advanced') }}</summary>
          <v-text-field
            v-model="edit.basePath"
            class="shop-field mt-3"
            :label="t('shopForm.basePath')"
            :hint="t('shopForm.basePathHint')"
            persistent-hint
            maxlength="255"
            autocapitalize="off"
            spellcheck="false"
            :readonly="readonly"
            :error-messages="errors('basePath')"
            @blur="tidy('basePath')"
          />
          <p v-if="options" class="text-body-2 mt-2 mb-0">{{ t('shopForm.basePathInUse', { path: options.installation.basePath || '/' }) }}</p>
        </details>
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.language') }}</v-card-title>
      <v-card-text class="d-flex flex-wrap ga-4">
        <EntityField v-model="edit.localeId" class="shop-field" type="locale" :label="`${t('shopForm.locale')} *`" :hint="t('shopForm.localeHint')" :readonly="readonly" :error-messages="errors('localeId')" />
        <v-select v-if="!shop?.default" v-model="edit.fallbackId" class="shop-field" :items="fallbackShops" :label="t('shopForm.fallback')" :hint="t('shopForm.fallbackHint')" persistent-hint :readonly="readonly" :error-messages="errors('fallbackId')" />
        <EntityField v-model="edit.currencyId" class="shop-field" type="currency" :label="`${t('shopForm.currency')} *`" :hint="t('shopForm.currencyHint')" :readonly="readonly" :error-messages="errors('currencyId')" />
        <EntityField v-if="!edit.languageShop" v-model="edit.currencyIds" class="shop-field" type="currency" multiple :label="t('shopForm.currencies')" :hint="t('shopForm.currenciesHint')" :readonly="readonly" :error-messages="errors('currencyIds')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.content') }}</v-card-title>
      <v-card-text class="d-flex flex-wrap ga-4">
        <EntityField v-model="edit.categoryId" class="shop-field" type="category" :label="`${t('shopForm.category')} *`" :hint="t('shopForm.categoryHint')" :readonly="readonly" :error-messages="errors('categoryId')" />
        <v-select v-if="pageGroups.length > 0" v-model="edit.pageGroupIds" class="shop-field" :items="pageGroups" multiple chips :label="t('shopForm.pageGroups')" :hint="t('shopForm.pageGroupsHint')" persistent-hint :readonly="readonly" :error-messages="errors('pageGroupIds')" />
        <p v-else-if="options" class="shop-field text-body-2 mb-0">{{ t('shopForm.pageGroupsNone') }}</p>
      </v-card-text>
    </v-card>

    <v-card v-if="!edit.languageShop" variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.design') }}</v-card-title>
      <v-card-text class="d-flex flex-wrap ga-4">
        <v-select v-model="edit.templateId" class="shop-field" :items="templates" :label="`${t('shopForm.template')} *`" :hint="t('shopForm.templateHint')" persistent-hint :readonly="readonly" :error-messages="errors('templateId')" />
        <v-select v-model="edit.documentTemplateId" class="shop-field" :items="templates" :label="`${t('shopForm.documentTemplate')} *`" :hint="t('shopForm.documentTemplateHint')" persistent-hint :readonly="readonly" :error-messages="errors('documentTemplateId')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.customers') }}</v-card-title>
      <v-card-text>
        <EntityField v-model="edit.customerGroupId" class="shop-field" type="customer-group" :label="`${t('shopForm.customerGroup')} *`" :hint="t('shopForm.customerGroupHint')" :readonly="readonly" :error-messages="errors('customerGroupId')" />
        <v-switch v-if="!edit.languageShop" v-model="edit.customerScope" color="primary" :label="t('shopForm.customerScope')" :hint="t('shopForm.customerScopeHint')" persistent-hint :readonly="readonly" :error-messages="errors('customerScope')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.status') }}</v-card-title>
      <v-card-text>
        <v-switch v-model="edit.active" color="primary" :label="t('shopForm.active')" :hint="t(shop?.default ? 'shopForm.activeDefault' : 'shopForm.activeHint')" persistent-hint :readonly="readonly" :disabled="shop?.default && shop.active" :error-messages="errors('active')" />
      </v-card-text>
    </v-card>

    <v-card variant="outlined" class="mb-4">
      <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.attributes') }}</v-card-title>
      <v-card-text>
        <AttributeForm v-model="attributes" table="s_core_shops_attributes" :errors="attributeErrors" :readonly="readonly" />
      </v-card-text>
    </v-card>

    <SaveMessages :message="saver.message.value" :conflict="saver.conflict.value" @reload="() => { saver.clear(); void load(); }" @force="save(true)" />
    <v-alert v-for="notice in notices" :key="notice" :type="notice === 'cache_failed' ? 'warning' : 'info'" variant="tonal" density="compact" class="mb-3" role="status">
      {{ t(`shopForm.notice.${notice}`) }}
      <router-link v-if="performance" :to="{ name: 'legacy', params: { id: String(performance.id) } }">{{ t('shopForm.notice.seo_urls_link') }}</router-link>
    </v-alert>
    <v-btn v-if="canSave" type="submit" color="primary" variant="flat" :loading="saver.saving.value" :disabled="!dirty">{{ t('shopForm.save') }}</v-btn>
  </form>

  <v-card v-if="shop && shop.languageShops.length > 0" variant="outlined" class="mt-6">
    <v-card-title tag="h2" class="text-subtitle-1">{{ t('shopForm.section.languageShops') }}</v-card-title>
    <v-card-text>
      <p>{{ t('shopForm.languageShopsText') }}</p>
      <ul class="ms-6">
        <li v-for="child in shop.languageShops" :key="child.id">
          <router-link :to="{ name: 'shop', params: { id: child.id } }">{{ child.name }}</router-link>
          <template v-if="child.url"> – {{ child.url }}</template>
          <template v-if="!child.active"> ({{ t('shopForm.inactive') }})</template>
        </li>
      </ul>
    </v-card-text>
  </v-card>
  <ConsequencesDialog :question="question" />
</template>

<style scoped>
.shop-field {
  flex: 1 1 320px;
  max-width: 480px;
}
.shop-choice {
  margin: -4px 0 8px 40px;
  max-width: 72ch;
}
.shop-preview {
  padding: 8px 12px;
  border-inline-start: 4px solid rgb(var(--v-theme-primary));
  overflow-wrap: anywhere;
}
summary {
  cursor: pointer;
}
</style>
