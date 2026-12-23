<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Button and dialog for the preview of a shopping world with its unsaved changes (docs/backend/emotion-preview.md).
import { mdiOpenInNew } from '@mdi/js';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionPreview } from '../../api/types/emotions';
import { shopTitleOf, useShops } from '../../composables/useShops';
import { returnFocus } from '../../focus';
import { formatDateTime } from '../../format';
import { useSessionStore } from '../../stores/session';
import { type Alias, DEVICES } from '../emotion-designer/types';
import { openPreview } from './previewWindow';

const props = defineProps<{
  id: number;
  name: string;
  /** There are unsaved changes */
  changed: boolean;
  /** Numbers of the devices the shopping world is shown on */
  devices: readonly number[];
  /** Only shown to customers of certain streams */
  streams: boolean;
  /** Creates the preview; null: refused, the page says why */
  create: () => Promise<EmotionPreview | null>;
  disabled?: boolean;
}>();
const { t, locale } = useI18n();
const session = useSessionStore();
const titleId = useId();

const open = ref(false);
returnFocus(open);
const loading = ref(false);
/** The page was left, maybe while the preview was being created */
let left = false;
const preview = ref<EmotionPreview | null>(null);
const shopId = ref<number | null>(null);
const shop = computed(() => preview.value?.shops.find((entry) => entry.shopId === shopId.value) ?? preview.value?.shops[0] ?? null);
useShops();
/** The preview shows every width, the shop only those of the chosen devices */
const hiddenOn = (alias: string): boolean => !props.devices.includes(DEVICES[alias as Alias]);
const shopItems = computed(() => (preview.value?.shops ?? []).map((entry) => ({ value: entry.shopId, title: shopTitleOf({ id: entry.shopId, name: entry.name }) })));

async function show(): Promise<void> {
  if (loading.value) {
    return;
  }
  loading.value = true;
  try {
    const { id } = props;
    const created = await props.create();
    if (created === null || left || id !== props.id) {
      open.value = false;
      if (created !== null) {
        end(id);
      }
      return;
    }
    preview.value = created;
    shopId.value = shop.value?.shopId ?? null;
    open.value = true;
  } finally {
    loading.value = false;
  }
}

function end(id: number): void {
  session.api().delete(`/emotions/${id}/preview`).catch(() => undefined);
}

/** Open windows stay usable while the dialog is closed; the copy goes with the designer, otherwise after a day. */
function remove(id: number): void {
  if (preview.value !== null) {
    preview.value = null;
    end(id);
  }
}
watch(() => props.id, (_id, previous) => remove(previous));
onBeforeUnmount(() => {
  left = true;
  remove(props.id);
});
</script>

<template>
  <v-btn variant="outlined" :loading="loading && !open" :disabled="disabled" aria-haspopup="dialog" @click="show">{{ t('emotionPreview.open') }}</v-btn>
  <v-dialog v-model="open" content-class="designer-dialog" max-width="560" scrollable :aria-labelledby="titleId">
    <v-card v-if="preview">
      <v-card-title :id="titleId" tag="h2" class="text-wrap">{{ t('emotionPreview.title', { name }) }}</v-card-title>
      <v-card-text>
        <p>{{ t(changed ? 'emotionPreview.changed' : 'emotionPreview.stored') }}</p>
        <v-alert v-if="shop === null" type="warning" variant="tonal" class="mt-4">{{ t('emotionPreview.noShop') }}</v-alert>
        <template v-else>
          <v-select v-if="preview.shops.length > 1" v-model="shopId" :items="shopItems" :label="t('emotionPreview.shop')" hide-details class="mt-4" />
          <h3 class="mt-5 mb-2">{{ t('emotionPreview.devices') }}</h3>
          <ul class="preview__devices">
            <li v-for="device in preview.devices" :key="device.alias">
              <v-btn
                variant="outlined"
                block
                min-height="44"
                :append-icon="mdiOpenInNew"
                :href="shop.url"
                target="_blank"
                rel="noopener noreferrer"
                :aria-describedby="hiddenOn(device.alias) ? `${titleId}-${device.alias}` : undefined"
                @click="(event: MouseEvent) => shop && openPreview(event, shop.url, device.width)"
              >
                {{ t(`emotions.device.${DEVICES[device.alias as Alias]}`) }}, {{ t('emotionPreview.width', { width: device.width }) }}<span class="d-sr-only">, {{ t('emotionPreview.newWindow') }}</span>
              </v-btn>
              <p v-if="hiddenOn(device.alias)" :id="`${titleId}-${device.alias}`" class="text-body-2 text-medium-emphasis mt-1 mb-0">{{ t('emotionPreview.hiddenOn') }}</p>
            </li>
          </ul>
        </template>
        <v-alert v-if="streams" type="info" color="primary" variant="tonal" density="compact" class="mt-4">{{ t('emotionPreview.streams') }}</v-alert>
        <p class="text-body-2 mt-4">{{ t('emotionPreview.note', { time: formatDateTime(preview.expiresAt, locale) }) }}</p>
      </v-card-text>
      <v-card-actions>
        <v-btn min-height="44" :loading="loading" @click="show">{{ t('emotionPreview.renew') }}</v-btn>
        <v-spacer />
        <v-btn min-height="44" @click="open = false">{{ t('emotionPreview.close') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.preview__devices {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
