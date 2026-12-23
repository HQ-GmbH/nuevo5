<!--
  nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
  SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
-->
<script setup lang="ts">
// Creates a shopping world with what it needs at least; everything else gets the presets of the server. With a preset the
// page goes on with UsePresetDialog.
import { ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { EmotionPreset } from '../../api/types/emotion-transfer';
import type { EmotionSettings, SavedEmotion } from '../../api/types/emotions';
import EntityField from '../../components/EntityField.vue';
import SaveMessages from '../../components/SaveMessages.vue';
import ShopSelect from '../../components/ShopSelect.vue';
import { useDialogClose } from '../../composables/useDialogClose';
import { useErrorReset } from '../../composables/useErrorReset';
import { useSave } from '../../composables/useSave';
import { focusFirstError, returnFocus } from '../../focus';
import PresetSelect from '../emotion-transfer/PresetSelect.vue';
import type { Target } from '../emotion-transfer/transfer';
import { useSettingErrors } from './useSettingErrors';

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ created: [emotion: SavedEmotion]; preset: [preset: EmotionPreset, target: Target] }>();
const { t } = useI18n();
const id = useId();
returnFocus(open);

const name = ref('');
const landingPage = ref(false);
const categoryIds = ref<number[]>([]);
const shopIds = ref<number[]>([]);
const withPreset = ref(false);
const preset = shallowRef<EmotionPreset | null>(null);
/** With a preset nothing is sent from here, so the page checks what is needed */
const missing = ref<{ name?: string; categoryIds?: string; preset?: string }>({});

const { save, saving, message, conflict, errors, clear } = useSave<{ settings: Partial<EmotionSettings> }, SavedEmotion>({
  method: 'post',
  path: () => '/emotions',
  changed: () => null,
  done: (answer) => {
    open.value = false;
    emit('created', answer);
  },
});
const texts = useSettingErrors(errors);
useErrorReset({ name: () => name.value, categoryIds: () => [categoryIds.value, landingPage.value], shopIds: () => [shopIds.value, landingPage.value] }, { errors, message }, 'settings');
watch(name, () => { delete missing.value.name; });
watch([categoryIds, landingPage], () => { delete missing.value.categoryIds; });
watch([preset, withPreset], () => { delete missing.value.preset; });

watch(open, (value) => {
  if (value) {
    name.value = '';
    landingPage.value = false;
    categoryIds.value = [];
    shopIds.value = [];
    withPreset.value = false;
    preset.value = null;
    missing.value = {};
    clear();
  }
}, { immediate: true });

const { changed, close, onEscape } = useDialogClose(open, () => [name.value.trim(), landingPage.value, categoryIds.value, shopIds.value, withPreset.value, preset.value?.id ?? null], () => saving.value);
const form = ref<HTMLFormElement | null>(null);

async function submit(): Promise<void> {
  missing.value = {};
  if (withPreset.value) {
    clear();
    missing.value = {
      ...(name.value.trim() === '' ? { name: t('emotions.new.nameRequired') } : {}),
      ...(!landingPage.value && categoryIds.value.length === 0 ? { categoryIds: t('emotions.error.categoryIds_required') } : {}),
      ...(preset.value === null ? { preset: t('emotionTransfer.save.chooseRequired') } : {}),
    };
    if (preset.value !== null && Object.keys(missing.value).length === 0) {
      open.value = false;
      emit('preset', preset.value, { name: name.value.trim(), landingPage: landingPage.value, categoryIds: [...categoryIds.value], shopIds: [...shopIds.value] });
    } else {
      void focusFirstError(() => form.value);
    }
    return;
  }
  // only what is on screen: a category chosen before the switch to the landing page does not count
  const saved = await save({ settings: { name: name.value.trim(), landingPage: landingPage.value, ...(landingPage.value ? { shopIds: shopIds.value } : { categoryIds: categoryIds.value }) } });
  if (!saved) {
    void focusFirstError(() => form.value);
  }
}
</script>

<template>
  <v-dialog :model-value="open" max-width="600" scrollable :persistent="changed" :aria-labelledby="`${id}-title`" @update:model-value="(value: boolean) => value || close()" @keydown.esc="onEscape">
    <v-card>
      <v-card-title :id="`${id}-title`" tag="h2" class="text-wrap">{{ t('emotions.new.title') }}</v-card-title>
      <v-card-text>
        <form :id="`${id}-form`" ref="form" novalidate @submit.prevent="submit">
          <SaveMessages :message="message?.type === 'success' ? null : message" :conflict="conflict" />
          <v-text-field v-model="name" :label="t('emotions.new.name')" :hint="t('emotions.new.nameHint')" persistent-hint maxlength="255" autofocus required aria-required="true" :error-messages="missing.name ? [missing.name] : texts('name')" class="mb-4" />
          <v-radio-group v-model="landingPage" :label="t('emotions.new.where')" hide-details class="mb-4">
            <v-radio v-for="kind in (['category', 'landingPage'] as const)" :key="kind" class="my-1" :value="kind === 'landingPage'">
              <template #label>
                <span>{{ t(`emotions.new.${kind}`) }}<span class="d-block text-body-2 text-medium-emphasis">{{ t(`emotions.new.${kind}Hint`) }}</span></span>
              </template>
            </v-radio>
          </v-radio-group>
          <ShopSelect v-if="landingPage" v-model="shopIds" multiple :label="t('emotions.new.shops')" :hint="t('emotions.new.shopsHint')" :error-messages="texts('shopIds')" />
          <EntityField v-else v-model="categoryIds" type="category" multiple :label="t('emotions.new.categories')" :hint="t('emotions.new.categoriesHint')" :error-messages="missing.categoryIds ? [missing.categoryIds] : texts('categoryIds')" />
          <v-radio-group v-model="withPreset" :label="t('emotions.new.from')" hide-details class="my-4">
            <v-radio :value="false" :label="t('emotions.new.empty')" />
            <v-radio :value="true" :label="t('emotions.new.preset')" />
          </v-radio-group>
          <PresetSelect v-if="withPreset" v-model="preset" :error="missing.preset" />
          <p class="mt-4 mb-0">{{ t('emotions.new.note') }}</p>
        </form>
      </v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="outlined" :disabled="saving" @click="close">{{ t('emotions.cancel') }}</v-btn>
        <v-btn color="primary" variant="flat" type="submit" :form="`${id}-form`" :loading="saving">{{ t('emotions.new.submit') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
