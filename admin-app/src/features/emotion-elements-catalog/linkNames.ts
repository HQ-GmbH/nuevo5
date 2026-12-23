// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names of the categories and articles the areas of a banner lead to, for their list.
import { shallowRef, type ShallowRef } from 'vue';
import type { EntityResolver } from '../../composables/useEntityLabels';
import { type LinkChoice, readLink } from './bannerLinks';

export interface LinkNames {
  names: Readonly<ShallowRef<ReadonlyMap<string, string>>>;
  nameOf: (choice: LinkChoice) => string | undefined;
  /** Asks for the names that are missing. Each only once: the areas change with every step of a movement. */
  learn: (links: readonly string[]) => Promise<void>;
}

const keyOf = ({ target, value }: LinkChoice): string => `${target}|${value}`;

export function useLinkNames(entities: Pick<EntityResolver, 'resolve'>): LinkNames {
  const names = shallowRef<ReadonlyMap<string, string>>(new Map());
  const asked = new Set<string>();

  return {
    names,
    nameOf: (choice) => names.value.get(keyOf(choice)),
    async learn(links) {
      const wanted = links.map((link) => readLink(link, 'area')).filter((choice) => (choice.target === 'category' || choice.target === 'article') && choice.value !== null && !asked.has(keyOf(choice)));
      wanted.forEach((choice) => asked.add(keyOf(choice)));
      await Promise.all(([['category', 'category', 'id'], ['article', 'variant', 'number']] as const).map(async ([target, type, key]) => {
        const values = wanted.flatMap((choice) => (choice.target === target && choice.value !== null ? [choice.value] : []));
        if (values.length === 0) {
          return;
        }
        // without a name the list shows the number
        const items = await entities.resolve(type, key, [...new Set(values)]).then((answer) => answer.items, () => null);
        if (items !== null) {
          names.value = new Map([...names.value, ...[...items].map(([value, item]): [string, string] => [keyOf({ target, value }), item.label])]);
        }
      }));
    },
  };
}
