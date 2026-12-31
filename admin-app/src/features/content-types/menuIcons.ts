// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Icons of the content types. The definition stores the CSS class of the classic backend, so both backends show an icon;
// here every class offered has a symbol. A class of a plugin stays as it is and gets the general symbol.
import {
  mdiAccountOutline, mdiAccountStarOutline, mdiApplicationOutline, mdiBriefcaseOutline, mdiBullhornOutline, mdiCalendarMonthOutline, mdiCameraOutline,
  mdiChartBar, mdiChartPie, mdiClockOutline, mdiCogOutline, mdiCreditCardOutline, mdiEarth, mdiFileDocumentMultipleOutline, mdiFileDocumentOutline,
  mdiFolderOutline, mdiFormSelect, mdiHammerWrench, mdiHardHat, mdiImageMultipleOutline, mdiImageOutline, mdiInformationOutline, mdiLeaf, mdiLifebuoy,
  mdiLightningBoltOutline, mdiMessageOutline, mdiMessageTextOutline, mdiMovieOpenOutline, mdiMusicNoteOutline, mdiNewspaperVariantOutline, mdiPackageVariantClosed,
  mdiPinOutline, mdiPostOutline, mdiShapeOutline, mdiStarOutline, mdiStoreOutline, mdiTable, mdiTarget, mdiToolboxOutline, mdiTruckOutline,
  mdiAccountMultipleOutline, mdiViewGridOutline,
} from '@mdi/js';
import { computed, type Ref, ref, type WritableComputedRef } from 'vue';

export const MENU_ICONS = {
  'sprite-application-block': mdiViewGridOutline,
  'sprite-application-text': mdiApplicationOutline,
  'sprite-application-blog': mdiPostOutline,
  'sprite-application-form': mdiFormSelect,
  'sprite-documents': mdiFileDocumentMultipleOutline,
  'sprite-report-paper': mdiFileDocumentOutline,
  'sprite-newspapers': mdiNewspaperVariantOutline,
  'sprite-blue-folder': mdiFolderOutline,
  'sprite-table': mdiTable,
  'sprite-information': mdiInformationOutline,
  'sprite-lifebuoy': mdiLifebuoy,
  'sprite-balloon': mdiMessageOutline,
  'sprite-balloons-box': mdiMessageTextOutline,
  'sprite-megaphone': mdiBullhornOutline,
  'sprite-star': mdiStarOutline,
  'sprite-target': mdiTarget,
  'sprite-lightning': mdiLightningBoltOutline,
  'sprite-pin': mdiPinOutline,
  'sprite-calendar-month': mdiCalendarMonthOutline,
  'sprite-clock': mdiClockOutline,
  'sprite-picture': mdiImageOutline,
  'sprite-pictures': mdiImageMultipleOutline,
  'sprite-camera-lens': mdiCameraOutline,
  'sprite-films': mdiMovieOpenOutline,
  'sprite-music-beam': mdiMusicNoteOutline,
  'sprite-user': mdiAccountOutline,
  'sprite-users': mdiAccountMultipleOutline,
  'sprite-xfn-colleague': mdiAccountStarOutline,
  'sprite-store': mdiStoreOutline,
  'sprite-box': mdiPackageVariantClosed,
  'sprite-truck': mdiTruckOutline,
  'sprite-credit-cards': mdiCreditCardOutline,
  'sprite-globe-green': mdiEarth,
  'sprite-leaf': mdiLeaf,
  'sprite-toolbox': mdiToolboxOutline,
  'sprite-wrench-screwdriver': mdiHammerWrench,
  'sprite-hard-hat': mdiHardHat,
  'sprite-gear': mdiCogOutline,
  'sprite-briefcase--arrow': mdiBriefcaseOutline,
  'sprite-chart': mdiChartBar,
  'sprite-chart-pie-separate': mdiChartPie,
} as const satisfies Record<string, string>;

export type MenuIconClass = keyof typeof MENU_ICONS;

export function isKnownIcon(name: string): name is MenuIconClass {
  return Object.hasOwn(MENU_ICONS, name);
}

/** Symbol for a class of the classic backend; classes nobody here knows get a general one. */
export function menuIcon(name: string): string {
  return isKnownIcon(name) ? MENU_ICONS[name] : mdiShapeOutline;
}

/** Choice for any other class */
export const OTHER_ICON = 'other';

/** The list with its last entry for any other class, which is typed in. */
export function useIconChoice(value: Ref<string>): { isOther: Readonly<Ref<boolean>>; choice: WritableComputedRef<string>; type: (text: string) => void } {
  // stays set while typing, even if the class happens to have a symbol
  const typing = ref(false);
  const isOther = computed(() => typing.value || (value.value !== '' && !isKnownIcon(value.value)));
  const choice = computed({
    get: () => (isOther.value ? OTHER_ICON : value.value),
    set: (name: string | null) => {
      typing.value = name === OTHER_ICON;
      if (name !== null && name !== OTHER_ICON) {
        value.value = name;
      }
    },
  }) as WritableComputedRef<string>;
  const type = (text: string): void => {
    typing.value = true;
    value.value = text.trim();
  };

  return { isOther, choice, type };
}
