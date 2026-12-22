<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Order of the values. Short lists are sorted here and saved together; in long lists the server sorts or moves one
// value, and that is saved at once.
import { mdiSortAlphabeticalAscending, mdiSortNumericAscending } from '@mdi/js';
import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { PropertyGroupDetail, PropertyValueOrder } from '../../api/types/properties';
import EntityField from '../../components/EntityField.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import SortableList from '../../components/SortableList.vue';
import { useConfirm } from '../../composables/confirm';
import { useSave } from '../../composables/useSave';
import { leaveGuard } from '../../composables/useUnsavedChanges';
import { returnFocus } from '../../focus';
import { useSessionStore } from '../../stores/session';
import { MAX_SORTABLE, SORT_NUMERIC, SORT_POSITION, sortAlphabetically, sortValues, wholeNumber } from './properties';

type Entry = PropertyValueOrder['data'][number];

const props = defineProps<{ groupId: number; groupName: string; sets: PropertyGroupDetail['sets'] }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const id = useId();
returnFocus(open);

const stored = shallowRef<PropertyValueOrder | null>(null);
const items = ref<Entry[]>([]);
const loadError = ref(false);
const long = computed(() => (stored.value?.total ?? 0) > MAX_SORTABLE);
const ordered = computed(() => props.sets.filter((set) => set.sortMode === SORT_POSITION).map((set) => set.name));

function take(order: PropertyValueOrder): void {
  stored.value = order;
  items.value = order.total > MAX_SORTABLE ? [] : [...order.data];
}
const { save, saving, message, conflict, fieldErrors, clear } = useSave<object, PropertyValueOrder>({
  path: () => `/property-groups/${props.groupId}/values/order`,
  changed: () => stored.value?.changed ?? null,
  done: take,
});

async function load(): Promise<void> {
  stored.value = null;
  loadError.value = false;
  moving.value = null;
  place.value = '';
  clear();
  try {
    take(await session.api().get<PropertyValueOrder>(`/property-groups/${props.groupId}/values/order`));
  } catch {
    loadError.value = true;
  }
}

const dirty = computed(() => !long.value && stored.value !== null && items.value.some((item, index) => item.id !== stored.value?.data[index]?.id));
/** Last request, repeated by "save anyway" */
const request = shallowRef<object>({});
async function send(body: object, force = false): Promise<boolean> {
  request.value = body;
  const done = await save(body, force);
  if (done) {
    emit('saved');
  }

  return done;
}
async function submit(): Promise<void> {
  if (await send({ valueIds: items.value.map((item) => item.id) })) {
    open.value = false;
  }
}

async function sort(mode: 'alphanumeric' | 'numeric'): Promise<void> {
  if (!long.value) {
    items.value = mode === 'numeric' ? sortValues(items.value, SORT_NUMERIC) : sortAlphabetically(items.value);
    return;
  }
  if (await ask({ title: t('properties.order.sortTitle'), text: t('properties.order.sortText', { count: stored.value?.total ?? 0 }), confirmLabel: t('properties.order.sortConfirm') })) {
    await send({ sort: mode });
  }
}

// One value of a long list

const moving = ref<number | null>(null);
const place = ref('');
const target = computed(() => wholeNumber(place.value, 1, stored.value?.total ?? 1));
async function move(): Promise<void> {
  if (moving.value !== null && target.value !== null && await send({ move: { valueId: moving.value, to: target.value } })) {
    moving.value = null;
    place.value = '';
  }
}

watch(open, (value) => {
  if (value) {
    void load();
  }
});
const confirmLeave = leaveGuard(() => dirty.value, () => ask({ title: t('unsaved.title'), text: t('unsaved.text'), confirmLabel: t('unsaved.discard'), danger: true }));
async function close(): Promise<void> {
  if (!saving.value && await confirmLeave()) {
    open.value = false;
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="640" scrollable persistent :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => { if (!value) close(); }" @keydown.esc="close">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('properties.order.title', { name: groupName }) }}</v-card-title>
      <v-card-text>
        <v-alert v-if="loadError" type="warning" variant="tonal" role="alert">{{ t('properties.loadFailed') }} <v-btn size="small" variant="text" @click="load">{{ t('properties.retry') }}</v-btn></v-alert>
        <v-progress-linear v-else-if="stored === null" indeterminate :aria-label="t('properties.loading')" />
        <template v-else>
          <SaveMessages :message="message" :conflict="conflict" @reload="load" @force="send(request, true)" />
          <v-alert v-if="fieldErrors('valueIds').length > 0" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">
            {{ t('properties.order.valuesChanged') }} <v-btn size="small" variant="text" @click="load">{{ t('save.reload') }}</v-btn>
          </v-alert>
          <v-alert type="info" variant="tonal" density="compact" class="mb-3">
            {{ ordered.length > 0 ? t('properties.order.usedBy', { names: ordered.join(', ') }) : t('properties.order.unused') }}
          </v-alert>
          <p v-if="stored.total === 0" class="text-body-2">{{ t('properties.values.empty') }}</p>
          <template v-else>
            <div class="d-flex flex-wrap ga-2 mb-3">
              <v-btn size="small" variant="tonal" :prepend-icon="mdiSortAlphabeticalAscending" :disabled="saving" @click="sort('alphanumeric')">{{ t('properties.order.alphanumeric') }}</v-btn>
              <v-btn size="small" variant="tonal" :prepend-icon="mdiSortNumericAscending" :disabled="saving" @click="sort('numeric')">{{ t('properties.order.numeric') }}</v-btn>
            </div>
            <form v-if="long" @submit.prevent="move">
              <p class="text-body-2 mb-3">{{ t('properties.order.long', { count: stored.total }) }}</p>
              <EntityField :model-value="moving" type="property-value" :filter="{ groupId }" :label="t('properties.order.moveValue')" class="mb-3" @update:model-value="moving = typeof $event === 'number' ? $event : null" />
              <v-text-field v-model="place" :label="t('properties.order.movePlace', { total: stored.total })" inputmode="numeric" :error-messages="place !== '' && target === null ? [t('properties.order.placeInvalid', { total: stored.total })] : []" />
              <v-btn type="submit" variant="tonal" :loading="saving" :disabled="moving === null || target === null">{{ t('properties.order.move') }}</v-btn>
            </form>
            <SortableList v-else v-model:items="items" item-key="id" :item-label="(item: Entry) => item.value" :label="t('properties.order.title', { name: groupName })">
              <template #item="{ item }">{{ item.value }}</template>
            </SortableList>
          </template>
        </template>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" :disabled="saving" @click="close">{{ t(long ? 'properties.close' : 'properties.cancel') }}</v-btn>
        <v-btn v-if="!long" color="primary" :loading="saving" :disabled="!dirty" @click="submit">{{ t('properties.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
