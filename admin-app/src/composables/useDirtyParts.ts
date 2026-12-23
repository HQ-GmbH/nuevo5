// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Pages with cards that save on their own (article page): each card reports whether it has unsaved input, the page asks one
// question for all of them. A question per card would open several dialogs at once.
import { computed, type ComputedRef, inject, type InjectionKey, onBeforeUnmount, provide, shallowReactive } from 'vue';

type Dirty = () => boolean;

const PARTS: InjectionKey<Set<Dirty>> = Symbol('dirtyParts');

/** To be called in setup() of the page: the number of cards with unsaved input. */
export function provideDirtyParts(): ComputedRef<number> {
  const parts = shallowReactive(new Set<Dirty>());
  provide(PARTS, parts);

  return computed(() => [...parts].filter((dirty) => dirty()).length);
}

/** To be called in setup() of a card; without such a page above it nothing happens. */
export function reportDirtyPart(dirty: Dirty): void {
  const parts = inject(PARTS, null);
  if (parts === null) {
    return;
  }
  parts.add(dirty);
  onBeforeUnmount(() => parts.delete(dirty));
}
