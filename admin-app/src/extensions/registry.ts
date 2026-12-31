// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Everything plugins have added to the backend. The menu, the pages of the records, the lists, the start page and the
// designer read it; only loader.ts writes, and only what a plugin has added completely.
import { shallowReactive } from 'vue';
import type { CardKind, ListKind, RecordKind, Right } from '../../../plugin-sdk/admin/index';
import type { ActionPlace, ExtensionAction, ExtensionCard, ExtensionCell, ExtensionElement, ExtensionPage, ExtensionTab, ExtensionTile, Registration } from './types';

/** Whether the role has one of the rights (session.canAny). */
export type CanAny = (rights: ReadonlyArray<readonly [string, string]>) => boolean;

export function emptyRegistration(): Registration {
  return { pages: [], tabs: [], cards: [], actions: [], cells: [], tiles: [], elements: [] };
}

const registry = shallowReactive<Registration>(emptyRegistration());

/** Takes over the additions of a plugin, all at once. */
export function commit(registration: Registration): void {
  for (const place of Object.keys(registry) as Array<keyof Registration>) {
    (registry[place] as unknown[]) = [...registry[place], ...registration[place]];
  }
}

export function clearRegistry(): void {
  Object.assign(registry, emptyRegistration());
}

const mayUse = (rights: Right[] | null, canAny: CanAny): boolean => rights === null || canAny(rights);
/** Ascending; with the same number in the order of the plugins */
const sorted = <T extends { order: number }>(items: T[]): T[] => items.sort((a, b) => a.order - b.order);

export function extensionPages(): readonly ExtensionPage[] {
  return registry.pages;
}

/** Pages of one plugin a link can open: the role may see them, and their address has no number. */
export function pagesOf(plugin: string, canAny: CanAny): ExtensionPage[] {
  return registry.pages.filter((page) => page.owner.plugin === plugin && !page.path.includes(':') && mayUse(page.rights, canAny));
}

/** Tabs for a page of a record, without those the role or the plugin itself hides. */
export function tabsFor(kind: RecordKind, id: number, canAny: CanAny): ExtensionTab[] {
  return sorted(registry.tabs.filter((tab) => tab.kind === kind && mayUse(tab.rights, canAny) && tab.visible({ id })));
}

export function cardsFor(kind: CardKind, position: ExtensionCard['position'], id: number, canAny: CanAny): ExtensionCard[] {
  return sorted(registry.cards.filter((card) => card.kind === kind && card.position === position && mayUse(card.rights, canAny) && card.visible({ id })));
}

/** $id: only for actions of a record, whose plugin may hide them for some records. */
export function actionsFor(place: ActionPlace, on: RecordKind | ListKind, canAny: CanAny, id?: number): ExtensionAction[] {
  return sorted(registry.actions.filter((action) => action.place === place && action.on === on && mayUse(action.rights, canAny) && (id === undefined || action.visible({ id }))));
}

/** Own display of a column; $column: its key in the list, "ext.<prefix>.<name>". */
export function cellFor(list: ListKind, column: string): ExtensionCell | null {
  return registry.cells.find((cell) => cell.list === list && cell.column === column) ?? null;
}

export function tileFor(name: string): ExtensionTile | null {
  return registry.tiles.find((tile) => tile.tile === name) ?? null;
}

export function emotionElements(): readonly ExtensionElement[] {
  return registry.elements;
}
