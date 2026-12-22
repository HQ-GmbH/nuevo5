// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Main menu of the signed-in user, as the layout, the search and the page of all settings show it.
import { computed, type ComputedRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { buildNavigation, type Navigation } from '../navigation';
import { useSessionStore } from '../stores/session';

export function useNavigation(): ComputedRef<Navigation> {
  const { t, te } = useI18n();
  const session = useSessionStore();

  return computed(() => buildNavigation(
    session.menu,
    // optional texts ("was") are asked for first, vue-i18n would warn about them
    (key, values) => (te(key) || te(key, 'de') ? t(key, values ?? {}) : key),
    { admin: session.session?.user.role?.admin === true, canAny: session.canAny },
  ));
}
