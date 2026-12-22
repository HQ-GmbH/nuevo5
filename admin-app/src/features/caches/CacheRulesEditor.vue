<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Rules of the HTTP cache: how long a page is kept, and marks of a visitor that bypass the cache.
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { focusAfterRemoval } from '../../focus';
import { type ExceptionInput, KNOWN_PAGES, type Keyed, keyed, pageKey, type TimeInput } from './caches';

defineProps<{
  readonly: boolean;
  /** Another shop is chosen: the rules apply to all shops */
  mainShopOnly: boolean;
  timeErrors: Record<string, string>;
  exceptionErrors: Record<string, string>;
}>();
const times = defineModel<Array<Keyed<TimeInput>>>('times', { required: true });
const exceptions = defineModel<Array<Keyed<ExceptionInput>>>('exceptions', { required: true });
const emit = defineEmits<{ defaults: [] }>();
const { t, te } = useI18n();

const timeList = ref<HTMLElement | null>(null);
const exceptionList = ref<HTMLElement | null>(null);
const pages = computed(() => KNOWN_PAGES.map((page) => ({ value: page, title: page, props: { subtitle: t(pageKey(page) ?? '') } })));
const units = computed(() => [{ value: 1, title: t('caches.rules.seconds') }, { value: 60, title: t('caches.rules.minutes') }, { value: 3600, title: t('caches.rules.hours') }]);

function pageName(page: string): string | undefined {
  const key = pageKey(page);
  return key === null ? undefined : t(key);
}

function errorText(code: string | undefined, own: string): string[] {
  return code === undefined ? [] : [code === 'invalid' ? t(own) : t(te(`form.error.${code}`) ? `form.error.${code}` : 'form.error.invalid')];
}

async function focusLast(list: HTMLElement | null): Promise<void> {
  await nextTick();
  const rows = list?.querySelectorAll<HTMLElement>('[data-row]');
  rows?.[rows.length - 1]?.querySelector<HTMLElement>('input')?.focus();
}

function addTime(): void {
  times.value = [...times.value, keyed({ page: '', amount: '1', unit: 3600 as const })];
  void focusLast(timeList.value);
}

function removeTime(index: number): void {
  times.value = times.value.filter((_, at) => at !== index);
  void focusAfterRemoval(() => timeList.value, index);
}

function addException(): void {
  exceptions.value = [...exceptions.value, keyed({ page: '', tags: '' })];
  void focusLast(exceptionList.value);
}

function removeException(index: number): void {
  exceptions.value = exceptions.value.filter((_, at) => at !== index);
  void focusAfterRemoval(() => exceptionList.value, index);
}
</script>

<template>
  <v-card tag="section" class="mb-4">
    <v-card-title tag="h2" class="text-wrap">{{ t('caches.rules.title') }}</v-card-title>
    <v-card-text>
      <p class="mb-3">{{ t('caches.rules.intro') }}</p>
      <v-alert v-if="mainShopOnly" type="info" color="primary" variant="tonal" density="compact" class="mb-3">{{ t('caches.rules.mainShop') }}</v-alert>

      <div ref="timeList">
        <h3 class="text-subtitle-1 font-weight-medium">{{ t('caches.rules.timesTitle') }}</h3>
        <p class="text-body-2 mb-3">{{ t('caches.rules.timesText') }}</p>
        <p v-if="timeErrors['']" class="text-error mb-2" role="alert">{{ errorText(timeErrors[''], 'caches.rules.pageInvalid')[0] }}</p>
        <p v-if="times.length === 0" class="text-body-2 mb-3">{{ t('caches.rules.timesEmpty') }}</p>
        <div v-for="(rule, index) in times" :key="rule.key" data-row role="group" :aria-label="pageName(rule.page) ?? (rule.page || t('caches.rules.newRow'))" class="rule">
          <v-combobox
            :model-value="rule.page"
            :items="pages"
            :return-object="false"
            :label="t('caches.rules.page')"
            :hint="pageName(rule.page)"
            persistent-hint
            :readonly="readonly"
            :error-messages="errorText(timeErrors[`${index}.page`] ?? timeErrors[`${index}.`], 'caches.rules.pageInvalid')"
            density="compact"
            class="rule__page"
            @update:model-value="(page: string | null) => (rule.page = page ?? '')"
          />
          <v-text-field v-model="rule.amount" inputmode="numeric" maxlength="9" :label="t('caches.rules.time')" :readonly="readonly" :error-messages="errorText(timeErrors[`${index}.seconds`], 'caches.rules.timeInvalid')" density="compact" class="rule__amount" />
          <v-select v-model="rule.unit" :items="units" :label="t('caches.rules.unit')" :readonly="readonly" density="compact" class="rule__unit" />
          <v-btn v-if="!readonly" :icon="mdiDeleteOutline" variant="text" size="small" data-action="remove" :aria-label="t('caches.rules.remove', { page: pageName(rule.page) ?? rule.page })" :title="t('caches.rules.remove', { page: pageName(rule.page) ?? rule.page })" @click="removeTime(index)" />
        </div>
        <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" @click="addTime">{{ t('caches.rules.addTime') }}</v-btn>
      </div>

      <div ref="exceptionList" class="mt-6">
        <h3 class="text-subtitle-1 font-weight-medium">{{ t('caches.rules.exceptionsTitle') }}</h3>
        <p class="text-body-2 mb-3">{{ t('caches.rules.exceptionsText') }}</p>
        <p v-if="exceptionErrors['']" class="text-error mb-2" role="alert">{{ errorText(exceptionErrors[''], 'caches.rules.pageInvalid')[0] }}</p>
        <p v-if="exceptions.length === 0" class="text-body-2 mb-3">{{ t('caches.rules.exceptionsEmpty') }}</p>
        <div v-for="(rule, index) in exceptions" :key="rule.key" data-row role="group" :aria-label="pageName(rule.page) ?? (rule.page || t('caches.rules.newRow'))" class="rule">
          <v-combobox
            :model-value="rule.page"
            :items="pages"
            :return-object="false"
            :label="t('caches.rules.page')"
            :hint="pageName(rule.page)"
            persistent-hint
            :readonly="readonly"
            :error-messages="errorText(exceptionErrors[`${index}.page`] ?? exceptionErrors[`${index}.`], 'caches.rules.pageInvalid')"
            density="compact"
            class="rule__page"
            @update:model-value="(page: string | null) => (rule.page = page ?? '')"
          />
          <v-text-field v-model="rule.tags" :label="t('caches.rules.tags')" :hint="t('caches.rules.tagsHint')" persistent-hint :readonly="readonly" :error-messages="errorText(exceptionErrors[`${index}.tags`], 'caches.rules.tagsInvalid')" density="compact" class="rule__page" />
          <v-btn v-if="!readonly" :icon="mdiDeleteOutline" variant="text" size="small" data-action="remove" :aria-label="t('caches.rules.remove', { page: pageName(rule.page) ?? rule.page })" :title="t('caches.rules.remove', { page: pageName(rule.page) ?? rule.page })" @click="removeException(index)" />
        </div>
        <v-btn v-if="!readonly" variant="tonal" size="small" :prepend-icon="mdiPlus" @click="addException">{{ t('caches.rules.addException') }}</v-btn>
      </div>

      <div v-if="!readonly" class="mt-6">
        <v-btn variant="text" @click="emit('defaults')">{{ t('caches.rules.defaults') }}</v-btn>
        <p class="text-body-2">{{ t('caches.rules.defaultsHint') }}</p>
      </div>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.rule {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px;
  margin-bottom: 12px;
}
.rule__page {
  flex: 1 1 220px;
}
.rule__amount {
  flex: 0 1 110px;
}
.rule__unit {
  flex: 0 1 140px;
}
</style>
