// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Links to modules of the classic backend, only for roles that see them in the menu
import { computed, type ComputedRef } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { findMenuItemByController } from '../../legacy';
import { useSessionStore } from '../../stores/session';

export function useClassicCategories(): { classicTo: ComputedRef<RouteLocationRaw | null>; emotionsTo: ComputedRef<RouteLocationRaw | null> } {
  const session = useSessionStore();
  const link = (controller: string): ComputedRef<RouteLocationRaw | null> => computed(() => {
    const item = findMenuItemByController(session.menu, controller);

    return item === null ? null : { name: 'legacy', params: { id: String(item.id) } };
  });

  return { classicTo: link('Category'), emotionsTo: link('Emotion') };
}
