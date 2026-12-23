// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Checks what a plugin adds and brings it into the form of registry.ts. Plugins without TypeScript can pass anything:
// every function throws an error that names the mistake for the developer, and facade.ts leaves out this one addition.
import type { Component } from 'vue';
import type { ActionDefinition, CardDefinition, Confirmation, EmotionElement, ListKind, PageDefinition, RecordKind, Right, TabDefinition, Text } from '../../../plugin-sdk/admin/index';
import type { ExtensionAction, ExtensionCard, ExtensionCell, ExtensionElement, ExtensionPage, ExtensionQuestion, ExtensionTab, ExtensionText, ExtensionTile, LoadComponent, Owner, Registration } from './types';

const RECORDS: readonly RecordKind[] = ['customer', 'order', 'article', 'category'];
const LISTS: readonly ListKind[] = ['customers', 'orders', 'articles'];
const AREAS = ['orders', 'articles', 'customers', 'content', 'marketing', 'reports', 'settings', 'own'];
/** Folders the web server blocks everywhere: after a reload the page would not be found */
const BLOCKED = ['engine', 'files', 'templates', 'themes', 'web'];
const NAME = /^[a-z0-9-]+$/;
const NUMBER_PART = /^:[a-z][A-Za-z0-9]*\(\\d\+\)$/;
const X_TYPE = /^[A-Za-z0-9][A-Za-z0-9_-]{0,254}$/;
const ICON = /^[MmLlHhVvCcSsQqTtAaZz0-9eE ,.+-]{1,4000}$/;
const DEFAULT_ORDER = 100;
/** Most rows an action gets at once */
const MAX_SELECTION = 500;

type Values = Record<string, unknown>;

function record(value: unknown, what: string): Values {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    throw new Error(`${what} must be an object`);
  }
  return value as Values;
}

function oneOf<T extends string>(value: unknown, allowed: readonly T[], what: string): T {
  if (!allowed.includes(value as T)) {
    throw new Error(`${what} must be one of: ${allowed.join(', ')}`);
  }
  return value as T;
}

function name(value: unknown): string {
  if (typeof value !== 'string' || !NAME.test(value)) {
    throw new Error('name may only have small letters, digits and hyphens');
  }
  return value;
}

function unique<T>(items: readonly T[], same: (item: T) => boolean, what: string): void {
  if (items.some(same)) {
    throw new Error(`${what} is used twice`);
  }
}

function lazy(value: unknown): LoadComponent {
  if (typeof value !== 'function') {
    throw new Error('component must be a function that loads the component');
  }
  return async () => {
    const loaded: unknown = await value();
    // import() gives a module, sdk.load() the component itself
    return typeof loaded === 'object' && loaded !== null && 'default' in loaded ? loaded as { default: Component } : { default: loaded as Component };
  };
}

function rights(value: unknown): Right[] | null {
  if (value === undefined) {
    return null;
  }
  const isRight = (item: unknown): boolean => Array.isArray(item) && item.length === 2 && item.every((part) => typeof part === 'string' && part !== '');
  if (!Array.isArray(value) || value.length === 0 || !value.every(isRight)) {
    throw new Error('rights must be a list of [resource, privilege]; leave it out for every signed-in user');
  }
  return value.map(([resource, privilege]: Right) => [resource, privilege]);
}

function order(value: unknown): number {
  if (value !== undefined && !Number.isFinite(value)) {
    throw new Error('order must be a number');
  }
  return (value as number | undefined) ?? DEFAULT_ORDER;
}

function icon(value: unknown): string | null {
  if (value === undefined) {
    return null;
  }
  if (typeof value !== 'string' || !ICON.test(value)) {
    throw new Error('icon must be the path data of an SVG');
  }
  return value;
}

/** Key of a text of the plugin, with its namespace. */
export function text(value: unknown, owner: Pick<Owner, 'prefix'>, what: string): ExtensionText {
  const { key, values } = typeof value === 'string' ? { key: value, values: undefined } : record(value, what) as { key?: unknown; values?: unknown };
  if (typeof key !== 'string' || key === '' || (values !== undefined && (typeof values !== 'object' || values === null))) {
    throw new Error(`${what} must be the key of a text`);
  }
  return { key: `plugin.${owner.prefix}.${key}`, values: { ...values } as ExtensionText['values'] };
}

export function question(value: Confirmation, owner: Owner): ExtensionQuestion {
  const data = record(value, 'confirm');
  return {
    title: text(data.title, owner, 'title'),
    text: data.text === undefined ? null : text(data.text, owner, 'text'),
    confirmLabel: text(data.confirmLabel, owner, 'confirmLabel'),
    danger: data.danger === true,
  };
}

/** A mistake in the function of a plugin hides the addition. */
function visibility(value: unknown, owner: Owner): (item: { id: number }) => boolean {
  if (value === undefined) {
    return () => true;
  }
  if (typeof value !== 'function') {
    throw new Error('visible must be a function');
  }
  return ({ id }) => {
    try {
      return value({ id }) === true;
    } catch (error) {
      console.error(`Plugin "${owner.plugin}": visible() failed`, error);
      return false;
    }
  };
}

function pagePath(value: unknown): string {
  const parts = typeof value === 'string' ? (value === '' ? [] : value.split('/')) : null;
  if (parts === null || !parts.every((part) => (NAME.test(part) && !BLOCKED.includes(part)) || NUMBER_PART.test(part))) {
    throw new Error(`path may only have parts of small letters, digits and hyphens or ":id(\\\\d+)", not ${BLOCKED.join(', ')}`);
  }
  const numbers = parts.filter((part) => part.startsWith(':'));
  if (new Set(numbers).size < numbers.length) {
    throw new Error('path has the same placeholder twice');
  }
  return parts.join('/');
}

function menu(value: unknown, path: string, owner: Owner): ExtensionPage['menu'] {
  if (value === undefined) {
    return null;
  }
  if (path.includes(':')) {
    throw new Error('a page with a number in its address cannot be in the menu');
  }
  const data = record(value, 'menu');
  return {
    area: oneOf(data.area, AREAS, 'menu.area') as NonNullable<ExtensionPage['menu']>['area'],
    order: order(data.order),
    label: text(data.label, owner, 'menu.label'),
    hint: data.hint === undefined ? null : text(data.hint, owner, 'menu.hint'),
    icon: icon(data.icon),
  };
}

function replaces(value: unknown): ExtensionPage['replaces'] {
  if (value === undefined) {
    return null;
  }
  const { controller, action } = record(value, 'replaces');
  if (typeof controller !== 'string' || controller === '' || (action !== undefined && typeof action !== 'string')) {
    throw new Error('replaces needs the controller of the classic menu entry');
  }
  return { controller, ...(action !== undefined ? { action } : {}) };
}

export function page(value: PageDefinition, owner: Owner, known: Registration): ExtensionPage {
  const data = record(value, 'page');
  const own = name(data.name);
  const path = pagePath(data.path);
  const address = `/ext/${owner.prefix}${path === '' ? '' : `/${path}`}`;
  const shape = (item: string): string => item.replace(/:[A-Za-z0-9]+/g, ':');
  unique(known.pages, (item) => item.key === `${owner.prefix}.${own}`, 'name');
  unique(known.pages, (item) => shape(item.path) === shape(address), 'path');
  return {
    owner,
    key: `${owner.prefix}.${own}`,
    route: `ext.${owner.prefix}.${own}`,
    path: address,
    title: text(data.title, owner, 'title'),
    component: lazy(data.component),
    rights: rights(data.rights),
    fluid: data.fluid === true,
    menu: menu(data.menu, path, owner),
    replaces: replaces(data.replaces),
  };
}

export function tab(kind: RecordKind, value: TabDefinition, owner: Owner, known: ReadonlyArray<{ kind: RecordKind; key: string }>): ExtensionTab {
  const data = record(value, 'tab');
  const key = `${owner.prefix}.${name(data.name)}`;
  oneOf(kind, RECORDS, 'kind');
  unique(known, (item) => item.kind === kind && item.key === key, 'name');
  return {
    owner, kind, key,
    title: text(data.title, owner, 'title'),
    order: order(data.order),
    rights: rights(data.rights),
    component: lazy(data.component),
    visible: visibility(data.visible, owner),
  };
}

export function card(kind: ExtensionCard['kind'], value: CardDefinition, owner: Owner, known: Registration): ExtensionCard {
  oneOf(kind, RECORDS.filter((item) => item !== 'category'), 'kind');
  const position = oneOf(record(value, 'card').position, ['main', 'side'] as const, 'position');
  return { ...tab(kind, value, owner, known.cards), kind, position };
}

export function action(value: ActionDefinition, owner: Owner, known: Registration): ExtensionAction {
  const data = record(value, 'action');
  const place = oneOf(data.place, ['record', 'row', 'selection', 'toolbar'] as const, 'place');
  const on = place === 'record' ? oneOf(data.on, RECORDS, 'on') : oneOf(data.on, LISTS, 'on');
  const key = `${owner.prefix}.${name(data.name)}`;
  unique(known.actions, (item) => item.place === place && item.on === on && item.key === key, 'name');
  const run = data.run;
  if (typeof run !== 'function') {
    throw new Error('run must be a function');
  }
  const max = data.max ?? MAX_SELECTION;
  if (!Number.isInteger(max) || (max as number) < 1) {
    throw new Error('max must be a whole number from 1');
  }
  return {
    owner, key, place, on,
    label: text(data.label, owner, 'label'),
    icon: icon(data.icon),
    order: order(data.order),
    rights: rights(data.rights),
    confirm: data.confirm === undefined ? null : question(data.confirm as Confirmation, owner),
    max: Math.min(max as number, MAX_SELECTION),
    visible: visibility(data.visible, owner),
    run: async (target) => {
      const result: unknown = await run(target);
      if (typeof result !== 'object' || result === null) {
        return {};
      }
      const { message, failed, reload } = result as { message?: Text; failed?: unknown; reload?: unknown };
      return {
        ...(message !== undefined ? { message: text(message, owner, 'message') } : {}),
        ...(Array.isArray(failed) ? { failed: failed as Array<{ id: number; reason: string }> } : {}),
        reload: reload === true,
      };
    },
  };
}

export function cell(list: ListKind, column: string, component: unknown, owner: Owner, known: Registration): ExtensionCell {
  oneOf(list, LISTS, 'list');
  if (typeof column !== 'string' || !/^[a-z0-9_-]+$/i.test(column)) {
    throw new Error('column must be the name of a column of the plugin');
  }
  const key = `ext.${owner.prefix}.${column}`;
  unique(known.cells, (item) => item.list === list && item.column === key, 'column');
  return { owner, list, column: key, component: lazy(component) };
}

export function tile(value: string, component: unknown, owner: Owner, known: Registration): ExtensionTile {
  if (typeof value !== 'string' || (value !== owner.prefix && !value.startsWith(`${owner.prefix}-`))) {
    throw new Error(`the name of the tile must begin with "${owner.prefix}"`);
  }
  unique(known.tiles, (item) => item.tile === value, 'tile');
  return { owner, tile: value, component: lazy(component) };
}

export function element(value: EmotionElement, owner: Owner, known: Registration): ExtensionElement {
  const { xType, form, summary, icon: path, validate } = record(value, 'element');
  if (typeof xType !== 'string' || !X_TYPE.test(xType)) {
    throw new Error('xType is missing or has characters that are not allowed');
  }
  unique(known.elements, (item) => item.element.xType === xType, 'xType');
  if ([summary, validate].some((item) => item !== undefined && typeof item !== 'function')) {
    throw new Error('summary and validate must be functions');
  }
  const symbol = icon(path);
  return {
    owner,
    element: {
      xType,
      ...(form !== undefined ? { form: lazy(form) } : {}),
      ...(summary !== undefined ? { summary: summary as EmotionElement['summary'] } : {}),
      ...(symbol !== null ? { icon: symbol } : {}),
      ...(validate !== undefined ? { validate: validate as EmotionElement['validate'] } : {}),
    },
  };
}
