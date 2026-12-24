<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Findings of a check with links to the records, marking them as intended, and taking such a mark back.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { CheckAcknowledgement, CheckEntry, CheckFinding, CheckList, CheckRecord, CheckRun } from '../../api/types/system-check';
import { returnFocus } from '../../focus';
import { formatDate, formatNumber, isoDate } from '../../format';
import { useSessionStore } from '../../stores/session';
import { recordPage } from './checks';
import StatusChip from './StatusChip.vue';
import { useCheckTexts } from './texts';

const MAX_SECURITY_DAYS = 180;

const props = defineProps<{ entry: CheckEntry | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ changed: [run: CheckRun] }>();
const { t } = useI18n();
const session = useSessionStore();
const { title, finding } = useCheckTexts(() => (props.entry === null ? [] : [props.entry]));
returnFocus(open);
const id = useId();
const closeButton = ref<{ $el: HTMLElement } | null>(null);

const findings = ref<CheckList<CheckFinding> | null>(null);
const marked = ref<CheckList<CheckAcknowledgement> | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);
const done = ref<string | null>(null);
const selected = ref<string[]>([]);
const comment = ref('');
const expiresOn = ref('');
const errors = ref<Record<string, string>>({});

const isSecurity = computed(() => props.entry?.group === 'security');
const canMark = computed(() => session.can('systeminfo', 'update') && props.entry?.acknowledgeable === true);
const markable = computed(() => (canMark.value ? (findings.value?.data ?? []).filter((item) => item.acknowledgeable) : []));
const allSelected = computed(() => markable.value.length > 0 && selected.value.length === markable.value.length);
const latestDay = computed(() => (isSecurity.value ? isoDate(new Date(Date.now() + MAX_SECURITY_DAYS * 86400000)) : undefined));

const rowKey = (item: { entityId: number; reason: string }): string => `${item.entityId} ${item.reason}`;
const path = (part: string): string => `/system-checks/results/${props.entry?.key ?? ''}/${part}`;

function link(record: CheckRecord | null): ReturnType<typeof recordPage>['to'] | null {
  const page = record ? recordPage(record) : null;

  return page && session.can(...page.right) ? page.to : null;
}

function reset(): void {
  selected.value = [];
  comment.value = '';
  expiresOn.value = isSecurity.value ? isoDate(new Date(Date.now() + 90 * 86400000)) : '';
  errors.value = {};
}

async function load(): Promise<void> {
  busy.value = true;
  error.value = null;
  try {
    [findings.value, marked.value] = await Promise.all([
      session.api().get<CheckList<CheckFinding>>(path('findings')),
      session.api().get<CheckList<CheckAcknowledgement>>(path('acknowledgements')),
    ]);
  } catch {
    error.value = t('systemChecks.loadFailed');
  } finally {
    busy.value = false;
  }
}

watch(open, (value) => {
  if (value) {
    findings.value = marked.value = null;
    done.value = null;
    reset();
    void load();
  }
});

function toggle(key: string, on: boolean): void {
  selected.value = on ? [...selected.value, key] : selected.value.filter((item) => item !== key);
}

function toggleAll(on: boolean): void {
  selected.value = on ? markable.value.map(rowKey) : [];
}

async function change(part: string, body: object, text: string): Promise<void> {
  busy.value = true;
  error.value = done.value = null;
  errors.value = {};
  try {
    emit('changed', await session.api().post<CheckRun>(path(part), body));
    reset();
    await load();
    done.value = text;
  } catch (e) {
    if (e instanceof ApiError && e.status === 422) {
      errors.value = Object.fromEntries((e.problem.errors ?? []).map((item) => [item.field, item.code]));
      error.value = Object.keys(errors.value).some((field) => field.startsWith('findings')) ? t('systemChecks.dialog.outdated') : null;
    } else {
      error.value = t(e instanceof ApiError && e.status === 403 ? 'systemChecks.forbidden' : 'systemChecks.dialog.failed');
    }
  } finally {
    busy.value = false;
  }
}

async function mark(): Promise<void> {
  if (comment.value.trim() === '' || (isSecurity.value && expiresOn.value === '')) {
    errors.value = { ...(comment.value.trim() === '' ? { comment: 'required' } : {}), ...(isSecurity.value && expiresOn.value === '' ? { expiresOn: 'required' } : {}) };
    return;
  }
  const chosen = markable.value.filter((item) => selected.value.includes(rowKey(item)));
  await change('acknowledgements', {
    findings: chosen.map(({ entityId, reason }) => ({ entityId, reason })),
    comment: comment.value.trim(),
    expiresOn: expiresOn.value,
  }, t('systemChecks.dialog.marked'));
}

function takeBack(item: CheckAcknowledgement): Promise<void> {
  return change('acknowledgements/delete', { entityId: item.entityId, reason: item.reason }, t('systemChecks.dialog.takenBack'));
}

/** expiresAt is the start of the day after */
function lastDay(value: string): string {
  return formatDate(new Date(Date.parse(value) - 1000).toISOString());
}

function close(): void {
  if (!busy.value) {
    open.value = false;
  }
}
</script>

<template>
  <!-- persistent: a click beside the dialog must not throw away the reason someone has just typed -->
  <v-dialog :model-value="open" persistent max-width="860" scrollable :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }" @after-enter="() => void nextTick(() => closeButton?.$el.focus())">
    <v-card v-if="entry" @keydown.esc.stop="close">
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ title(entry.key) }}</v-card-title>
      <!-- Outside of the part that scrolls: the form is at the end of a long list -->
      <v-alert v-if="error" type="error" variant="tonal" density="compact" role="alert" class="mx-4 mb-2 flex-0-0">
        {{ error }}
        <v-btn size="small" variant="text" @click="load">{{ t('systemChecks.retry') }}</v-btn>
      </v-alert>
      <v-alert v-if="done" type="success" variant="tonal" density="compact" role="status" class="mx-4 mb-2 flex-0-0">{{ done }}</v-alert>
      <v-card-text>
        <v-progress-linear v-if="busy" indeterminate class="mb-3" :aria-label="t('systemChecks.loading')" />

        <template v-if="findings">
          <p v-if="findings.data.length === 0" class="mb-3">{{ t('systemChecks.dialog.empty') }}</p>
          <template v-else>
            <p v-if="findings.total > findings.data.length" class="mb-3">{{ t('systemChecks.dialog.limited', { shown: formatNumber(findings.data.length, 0), total: formatNumber(findings.total, 0) }) }}</p>
            <v-table density="comfortable" class="mb-4">
              <caption class="d-sr-only">{{ t('systemChecks.dialog.findings') }}</caption>
              <thead>
                <tr>
                  <th v-if="markable.length > 0" scope="col" class="check">
                    <v-checkbox :model-value="allSelected" :indeterminate="selected.length > 0 && !allSelected" :aria-label="t('systemChecks.dialog.selectAll')" density="compact" hide-details @update:model-value="(value) => toggleAll(value === true)" />
                  </th>
                  <th scope="col">{{ t('systemChecks.dialog.what') }}</th>
                  <th scope="col">{{ t('systemChecks.dialog.status') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in findings.data" :key="rowKey(item)">
                  <td v-if="markable.length > 0" class="check">
                    <v-checkbox v-if="item.acknowledgeable" :model-value="selected.includes(rowKey(item))" :aria-label="t('systemChecks.dialog.select', { name: item.label ?? finding(entry.key, item) })" density="compact" hide-details @update:model-value="(value) => toggle(rowKey(item), value === true)" />
                  </td>
                  <td class="py-2 text">
                    <template v-if="item.label !== null">
                      <router-link v-if="link(item.record)" :to="link(item.record)!">{{ item.label || t('systemChecks.dialog.noName') }}</router-link>
                      <strong v-else>{{ item.label || t('systemChecks.dialog.noName') }}</strong>
                    </template>
                    <div class="text-body-2">{{ finding(entry.key, item) }}<template v-if="item.code === 'group_without_price' || item.code === 'gap'"> {{ t('systemChecks.dialog.group', { group: item.reason }) }}</template></div>
                  </td>
                  <td><StatusChip :status="item.severity" /></td>
                </tr>
              </tbody>
            </v-table>
          </template>

          <v-card v-if="markable.length > 0" variant="outlined" class="mb-4">
            <v-card-title tag="h3" class="text-wrap">{{ t('systemChecks.dialog.markTitle') }}</v-card-title>
            <v-card-text>
              <p class="mb-3">{{ t(isSecurity ? 'systemChecks.dialog.markSecurity' : 'systemChecks.dialog.markText') }}</p>
              <v-text-field v-model="comment" :label="t('systemChecks.dialog.comment')" :hint="t('systemChecks.dialog.commentHint')" persistent-hint maxlength="500" class="mb-3" :error-messages="errors.comment ? t('systemChecks.dialog.commentRequired') : []" />
              <v-text-field v-model="expiresOn" type="date" :label="t('systemChecks.dialog.expiresOn')" :hint="t(isSecurity ? 'systemChecks.dialog.expiresSecurity' : 'systemChecks.dialog.expiresHint')" persistent-hint :min="isoDate(new Date())" :max="latestDay" class="date mb-3" :error-messages="errors.expiresOn ? t('systemChecks.dialog.expiresInvalid') : []" />
              <v-btn variant="tonal" color="primary" :disabled="selected.length === 0 || busy" @click="mark">{{ selected.length === 0 ? t('systemChecks.dialog.markNone') : t('systemChecks.dialog.mark', { count: formatNumber(selected.length, 0) }, selected.length) }}</v-btn>
            </v-card-text>
          </v-card>
        </template>

        <template v-if="marked && marked.data.length > 0">
          <h3 class="mb-1">{{ t('systemChecks.dialog.intended') }}</h3>
          <v-table density="comfortable">
            <caption class="d-sr-only">{{ t('systemChecks.dialog.intended') }}</caption>
            <thead>
              <tr>
                <th scope="col">{{ t('systemChecks.dialog.what') }}</th>
                <th scope="col">{{ t('systemChecks.dialog.why') }}</th>
                <th v-if="canMark" scope="col"><span class="d-sr-only">{{ t('systemChecks.dialog.takeBack') }}</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in marked.data" :key="rowKey(item)">
                <td class="py-2 text">
                  <router-link v-if="link(item.record)" :to="link(item.record)!">{{ item.label || t('systemChecks.dialog.noName') }}</router-link>
                  <strong v-else>{{ item.label ?? finding(entry.key, { code: item.code, count: 1, params: {} }) }}</strong>
                </td>
                <td class="py-2 text">
                  {{ item.comment }}
                  <div class="text-body-2 text-medium-emphasis">
                    {{ item.user === null ? formatDate(item.createdAt) : t('systemChecks.dialog.by', { user: item.user, date: formatDate(item.createdAt) }) }}<template v-if="item.expiresAt">, {{ t('systemChecks.dialog.until', { date: lastDay(item.expiresAt) }) }}</template>
                  </div>
                </td>
                <td v-if="canMark"><v-btn size="small" variant="text" :disabled="busy" @click="takeBack(item)">{{ t('systemChecks.dialog.takeBack') }}</v-btn></td>
              </tr>
            </tbody>
          </v-table>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn ref="closeButton" :disabled="busy" @click="close">{{ t('confirm.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.text {
  overflow-wrap: anywhere;
}
.check {
  width: 56px;
}
.date {
  max-width: 320px;
}
</style>
