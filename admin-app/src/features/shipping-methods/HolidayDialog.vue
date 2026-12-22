<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Name and rule of a holiday with its next dates, so a wrong rule is seen before saving.
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Holiday, HolidayRule } from '../../api/types/shipping-methods';
import SaveMessages from '../../components/SaveMessages.vue';
import { problemKey, useSave } from '../../composables/useSave';
import { useSessionStore } from '../../stores/session';
import { daysIn, MAX_OFFSET, nextDates } from './holidays';
import { errorKey, LIMITS } from './shipping';

/** null: a new one */
const props = defineProps<{ holiday: Holiday | null }>();
const open = defineModel<boolean>({ required: true });
const emit = defineEmits<{ saved: [] }>();
const { t, te, locale } = useI18n();
const session = useSessionStore();

const name = ref('');
const type = ref<HolidayRule['type']>('fixed');
const day = ref(1);
const month = ref(1);
const offset = ref('0');
const current = ref<Holiday | null>(null);

const months = computed(() => Array.from({ length: 12 }, (_, index) => ({ value: index + 1, title: new Intl.DateTimeFormat(locale.value, { month: 'long' }).format(new Date(2024, index, 1)) })));
const days = computed(() => Array.from({ length: daysIn(month.value) }, (_, index) => index + 1));
watch(days, (list) => {
  day.value = Math.min(day.value, list.length);
});

/** null: the offset is no whole number in the allowed range */
const rule = computed<HolidayRule | null>(() => {
  if (type.value === 'fixed') {
    return { type: 'fixed', month: month.value, day: day.value };
  }
  if (type.value === 'other') {
    return { type: 'other' };
  }
  const text = offset.value.trim().replace('\u2212', '-');

  return /^-?\d{1,3}$/.test(text) && Math.abs(Number(text)) <= MAX_OFFSET ? { type: 'easter', offset: Number(text) } : null;
});
const dates = computed(() => (rule.value === null ? [] : nextDates(rule.value, 3)).map((date) => new Intl.DateTimeFormat(locale.value, { weekday: 'short', day: 'numeric', month: 'numeric', year: 'numeric' }).format(date)));

const { saving, conflict, errors, message, save, clear } = useSave<{ name: string; rule?: HolidayRule }, Holiday>({
  get method() {
    return current.value === null ? 'post' as const : 'put' as const;
  },
  path: () => (current.value === null ? '/holidays' : `/holidays/${current.value.id}`),
  changed: () => current.value?.changed ?? null,
  done: () => {
    open.value = false;
    emit('saved');
  },
});
function fieldErrors(...fields: string[]): string[] {
  return errors.value.filter((error) => fields.includes(error.field)).map(({ code }) => t(errorKey('holiday', code, te)));
}

function show(holiday: Holiday | null): void {
  clear();
  current.value = holiday;
  name.value = holiday?.name ?? '';
  type.value = holiday?.rule.type ?? 'fixed';
  month.value = holiday?.rule.type === 'fixed' ? holiday.rule.month : 1;
  day.value = holiday?.rule.type === 'fixed' ? holiday.rule.day : 1;
  offset.value = String(holiday?.rule.type === 'easter' ? holiday.rule.offset : 0);
}
watch(open, (value) => {
  if (value) {
    show(props.holiday);
  }
});

async function reload(): Promise<void> {
  if (current.value === null) {
    return;
  }
  try {
    show(await session.api().get<Holiday>(`/holidays/${current.value.id}`));
  } catch (error) {
    if (!(error instanceof ApiError)) {
      throw error;
    }
    clear();
    message.value = { type: 'error', text: t(problemKey(error.problem)) };
  }
}
async function submit(force = false): Promise<void> {
  if (rule.value !== null) {
    // The own formula is not known here, so it is not sent and stays
    await save({ name: name.value.trim(), ...(rule.value.type === 'other' ? {} : { rule: rule.value }) }, force);
  }
}
</script>

<template>
  <v-dialog v-model="open" max-width="600" scrollable :aria-label="t(current ? 'holiday.edit' : 'holiday.create')">
    <v-card>
      <v-card-title tag="h2" class="text-wrap">{{ t(current ? 'holiday.edit' : 'holiday.create') }}</v-card-title>
      <v-card-text>
        <SaveMessages :message="message" :conflict="conflict" @reload="reload" @force="submit(true)" />
        <v-text-field v-model="name" autofocus required aria-required="true" :maxlength="LIMITS.name" :label="t('holiday.field.name')" :error-messages="fieldErrors('name')" />
        <v-radio-group v-model="type" :label="t('holiday.field.type')" :error-messages="fieldErrors('rule', 'rule.type')">
          <v-radio value="fixed" :label="t('holiday.field.fixed')" />
          <v-radio value="easter" :label="t('holiday.field.easter')" />
          <v-radio v-if="current?.rule.type === 'other'" value="other" :label="t('holiday.field.other')" />
        </v-radio-group>
        <div v-if="type === 'fixed'" class="d-flex ga-4">
          <v-select v-model="day" :items="days" :label="t('holiday.field.day')" :error-messages="fieldErrors('rule.day')" />
          <v-select v-model="month" :items="months" :label="t('holiday.field.month')" :error-messages="fieldErrors('rule.month')" />
        </div>
        <v-text-field v-else-if="type === 'easter'" v-model="offset" inputmode="text" maxlength="4" :label="t('holiday.field.offset')" :hint="t('holiday.field.offsetHint')" persistent-hint class="mb-3" :error-messages="rule === null ? [t('form.error.invalid')] : fieldErrors('rule.offset')" />
        <v-alert v-else type="info" variant="tonal" density="compact" class="mb-3">{{ t('holiday.field.otherHint') }}</v-alert>
        <p v-if="dates.length > 0" aria-live="polite">{{ t('holiday.field.next', { dates: dates.join(' · ') }) }}</p>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('holiday.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="name.trim() === '' || rule === null" @click="submit()">{{ t('holiday.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
