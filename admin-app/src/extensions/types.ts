// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// What the backend knows about plugins with a part in it: the answer of the server and what they have added. The types
// for the plugins themselves are in plugin-sdk/admin/index.d.ts.
import type { Component } from 'vue';
import type { ActionResult, AreaId, CardKind, EmotionElement, ListKind, RecordKind, Right } from '../../../plugin-sdk/admin/index';

export type ExtensionStatus = 'ok' | 'sdk_too_old' | 'sdk_too_new' | 'invalid_manifest' | 'prefix_taken' | 'not_public' | 'invalid_files' | 'missing_rights';

/** Entry of GET /v1/extensions. Address, files and hash only with status "ok". */
export interface ExtensionEntry {
  /** Technical name */
  plugin: string;
  label: string;
  version: string;
  /** null: extension.json is missing or has mistakes ("invalid_manifest") */
  prefix: string | null;
  status: ExtensionStatus;
  /** Versions of the SDK the plugin names */
  sdk?: string[];
  /** Address of Resources/admin/ with slashes at both ends */
  baseUrl?: string | null;
  /** null: the plugin has only parts on the server */
  entry?: string | null;
  styles?: string[];
  hash?: string | null;
}

/** Answer of GET /v1/extensions. */
export interface ExtensionList {
  /** false: switched off in config.php */
  enabled: boolean;
  /** Version of the SDK on the server */
  sdk: string;
  /** Checksum over the active plugins, also in GET /v1/menu ("extensions") */
  state: string;
  data: ExtensionEntry[];
}

/** Entry of a plugin the backend starts. */
export type StartableEntry = ExtensionEntry & { prefix: string };

/** Text of a plugin with its key as vue-i18n knows it: "plugin.<prefix>.<key>" */
export interface ExtensionText {
  key: string;
  values: Record<string, string | number>;
}

/** Plugin an addition belongs to. */
export type Owner = Pick<StartableEntry, 'plugin' | 'label' | 'prefix'>;

/** Always the same function for the same addition, as ExtensionBoundary.vue loads anew for another one. */
export type LoadComponent = () => Promise<{ default: Component }>;

interface Addition {
  owner: Owner;
  /** "<prefix>.<name>", unique in its place; also the value of "tab" in the address */
  key: string;
  /** One is enough; null: every signed-in user */
  rights: Right[] | null;
}

export interface ExtensionPage extends Addition {
  /** Name of the route: "ext.<prefix>.<name>" */
  route: string;
  /** Address below the path of the backend, may contain ":id(\\d+)" */
  path: string;
  title: ExtensionText;
  component: LoadComponent;
  fluid: boolean;
  menu: { area: AreaId | 'own'; order: number; label: ExtensionText; hint: ExtensionText | null; icon: string | null } | null;
  replaces: { controller: string; action?: string } | null;
}

export interface ExtensionTab extends Addition {
  kind: RecordKind;
  title: ExtensionText;
  order: number;
  component: LoadComponent;
  /** Never throws: with an error the tab is hidden */
  visible: (record: { id: number }) => boolean;
}

export interface ExtensionCard extends Omit<ExtensionTab, 'kind'> {
  kind: CardKind;
  position: 'main' | 'side';
}

export interface ExtensionQuestion {
  title: ExtensionText;
  text: ExtensionText | null;
  confirmLabel: ExtensionText;
  danger: boolean;
}

export type ActionPlace = 'record' | 'row' | 'selection' | 'toolbar';

/** What an action gets: "id" for a record or row, "ids" for a selection, nothing for a toolbar. */
export interface ActionTarget {
  id?: number;
  ids?: number[];
}

export interface ExtensionAction extends Addition {
  place: ActionPlace;
  on: RecordKind | ListKind;
  label: ExtensionText;
  icon: string | null;
  order: number;
  confirm: ExtensionQuestion | null;
  /** Most rows of a selection */
  max: number;
  visible: (record: { id: number }) => boolean;
  /** Rejects if the plugin throws; the message in the result is ready for t() */
  run: (target: ActionTarget) => Promise<Omit<ActionResult, 'message'> & { message?: ExtensionText }>;
}

export interface ExtensionCell {
  owner: Owner;
  list: ListKind;
  /** Key of the column in the list: "ext.<prefix>.<column>" */
  column: string;
  component: LoadComponent;
}

export interface ExtensionTile {
  owner: Owner;
  /** Name of the tile on the server */
  tile: string;
  component: LoadComponent;
}

export interface ExtensionElement {
  owner: Owner;
  element: Omit<EmotionElement, 'form'> & { form?: LoadComponent };
}

/** Everything one plugin adds. */
export interface Registration {
  pages: ExtensionPage[];
  tabs: ExtensionTab[];
  cards: ExtensionCard[];
  actions: ExtensionAction[];
  cells: ExtensionCell[];
  tiles: ExtensionTile[];
  elements: ExtensionElement[];
}
