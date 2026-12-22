<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// One kind of maintenance run: what it is good for, its progress with pause and cancel, its last result. The slot
// takes the choices of a kind, shown while no run is open.
import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import type { Run } from '../../api/types/common';
import type { MaintenanceEntry, MaintenanceKind, MaintenanceOptions, MaintenanceRun } from '../../api/types/maintenance-runs';
import RunProgress from '../../components/RunProgress.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useConfirm } from '../../composables/confirm';
import { shopTitle, useShops } from '../../composables/useShops';
import { formatDateTime, formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';
import { outcome, PER_SHOP, refusalKey, STAGES, startRights } from './maintenance';

const props = defineProps<{
  kind: MaintenanceKind;
  entry: MaintenanceEntry;
  /** Fields of the request the slot asks for */
  options?: MaintenanceOptions;
  /** The choices of the slot are not complete */
  disabled?: boolean;
  /** Own question before the start */
  question?: { text: string; confirmLabel?: string; danger?: boolean };
}>();
const emit = defineEmits<{ changed: [run: MaintenanceRun | null]; refused: [code: string | undefined] }>();
/** null: all shops */
const shopId = defineModel<number | null>('shopId', { default: null });
const { t, te, locale } = useI18n();
const session = useSessionStore();
const ask = useConfirm();
const { shops } = useShops();
const titleId = useId();

const progress = ref<InstanceType<typeof RunProgress> | null>(null);
const sending = ref(false);
const message = ref<string | null>(null);

const run = computed(() => props.entry.run);
const open = computed(() => run.value?.status === 'open');
/** The progress is newer than the entry: an error can have stopped the run in the meantime */
const working = computed(() => progress.value?.run?.background ?? run.value?.background ?? false);
const result = computed(() => outcome(run.value));
const allowed = computed(() => session.canAny(startRights(props.kind)));
const withShop = computed(() => PER_SHOP.includes(props.kind) && shops.value.filter((shop) => shop.active && (props.kind !== 'theme-warmup' || shop.mainId === null)).length > 1);

/** Start, end and cancellation replace the buttons: the keyboard focus stays in the card. */
watch(open, () => {
  const title = typeof document === 'undefined' ? null : document.getElementById(titleId);
  const card = title?.closest('.card');
  if (title && card?.contains(document.activeElement)) {
    void nextTick(() => {
      if (!card.contains(document.activeElement)) {
        title.focus({ preventScroll: true });
      }
    });
  }
}, { flush: 'pre' });

function shopName(id: number): string {
  const shop = shops.value.find((entry) => entry.id === id);
  return shop ? shopTitle(shop) : `#${id}`;
}

function stageText(current: Run): string | null {
  const { stage, stageShopId } = current.result ?? {};
  if (typeof stage !== 'string') {
    return null;
  }
  const page = `maintenance.page.${stage}`;
  const name = props.kind === 'http-warmup' && te(page) ? t(page) : (STAGES as readonly string[]).includes(stage) ? t(`maintenance.stage.${stage}`) : stage;
  return t('maintenance.working', { stage: typeof stageShopId === 'number' ? `${name} (${shopName(stageShopId)})` : name });
}

async function send(path: string, body: object = {}): Promise<boolean> {
  sending.value = true;
  message.value = null;
  try {
    emit('changed', await session.api().post<MaintenanceRun>(path, body));
    return true;
  } catch (error) {
    const problem = error instanceof ApiError ? error.problem : null;
    message.value = t(problem ? refusalKey(problem) : 'save.failed');
    if (problem?.status === 409 || problem?.status === 404) {
      // Somebody else was faster: show the current state
      emit('changed', null);
      emit('refused', typeof problem.code === 'string' ? problem.code : undefined);
    }
    return false;
  } finally {
    sending.value = false;
  }
}

async function start(): Promise<void> {
  const { text, confirmLabel, danger } = props.question ?? { text: t(`maintenance.kind.${props.kind}.confirm`) };
  if (await ask({ title: t('maintenance.startTitle', { name: t(`maintenance.kind.${props.kind}.title`) }), text, confirmLabel: confirmLabel ?? t('maintenance.start'), danger })) {
    await send('/maintenance-runs', { kind: props.kind, ...(PER_SHOP.includes(props.kind) ? { shopId: shopId.value } : {}), ...props.options });
  }
}

async function change(action: 'pause' | 'resume'): Promise<void> {
  if (run.value !== null && (await send(`/maintenance-runs/${run.value.id}/${action}`))) {
    await progress.value?.reload();
  }
}

async function cancel(): Promise<void> {
  if (run.value !== null && (await ask({ title: t('maintenance.cancelTitle'), text: t('maintenance.cancelText'), confirmLabel: t('maintenance.cancel'), danger: true }))) {
    await send(`/maintenance-runs/${run.value.id}/cancel`);
  }
}
</script>

<template>
  <v-card tag="section" :aria-labelledby="titleId" class="card">
    <v-card-title :id="titleId" tag="h3" tabindex="-1" class="text-wrap">{{ t(`maintenance.kind.${kind}.title`) }}</v-card-title>
    <v-card-text>
      <p class="mb-1">{{ t(`maintenance.kind.${kind}.text`) }}</p>
      <p class="text-medium-emphasis mb-3">{{ t(`maintenance.kind.${kind}.when`) }}</p>
      <p v-if="entry.lastUpdate" class="mb-3">{{ t('maintenance.lastUpdate', { date: formatDateTime(entry.lastUpdate, locale) }) }}</p>

      <v-alert v-if="message" type="warning" variant="tonal" density="compact" class="mb-3" role="alert">{{ message }}</v-alert>

      <template v-if="open && run">
        <p v-if="run.shopId !== null" class="mb-1">{{ t('maintenance.onlyShop', { shop: shopName(run.shopId) }) }}</p>
        <RunProgress ref="progress" run-type="maintenance" :run-id="run.id" :title="t('maintenance.progress')" :stopped-hint="allowed ? t('maintenance.stoppedHint') : undefined" @finished="emit('changed', null)">
          <template #default="{ run: current }">
            <p v-if="stageText(current)" class="text-body-2">{{ stageText(current) }}</p>
          </template>
        </RunProgress>
        <div v-if="allowed" class="d-flex flex-wrap ga-2 mt-3">
          <!-- one button for both, so that it keeps the keyboard focus -->
          <v-btn :variant="working ? 'tonal' : 'flat'" :color="working ? undefined : 'primary'" :loading="sending" @click="change(working ? 'pause' : 'resume')">{{ t(working ? 'maintenance.pause' : 'maintenance.resume') }}</v-btn>
          <v-btn variant="text" :readonly="sending" @click="cancel">{{ t('maintenance.cancel') }}</v-btn>
        </div>
      </template>

      <template v-else>
        <v-alert v-if="result && run" :type="result.type" variant="tonal" density="compact" class="mb-3">
          {{ t(result.key, { date: formatDateTime(run.finishedAt, locale), failed: formatNumber(run.failed, 0, locale), removed: formatNumber(run.removed, 0, locale), shops: run.failedShopIds.map(shopName).join(', ') }) }}
        </v-alert>
        <template v-if="allowed">
          <ShopSelect v-if="withShop" v-model="shopId" allow-all :main-only="kind === 'theme-warmup'" :hint="t('maintenance.shopHint')" class="shop mb-3" />
          <slot />
          <v-btn color="primary" variant="tonal" :loading="sending" :disabled="disabled" @click="start">{{ t(`maintenance.kind.${kind}.start`) }}</v-btn>
        </template>
        <p v-else class="mb-0 text-medium-emphasis">{{ t('maintenance.readOnly') }}</p>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.shop {
  max-width: 420px;
}
</style>
