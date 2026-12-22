// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// HQ Enterprise Search (bundled plugin HQGmbHEnterpriseSearch): types and helpers of its pages. The endpoints belong
// to the plugin (custom/project/HQGmbHEnterpriseSearch/Resources/admin-api/openapi.yaml) and exist only while it is
// installed and active.
import { ApiError } from '../../api/client';
import type { ConfigField } from '../../api/types/common';

/** Base path of the endpoints of the plugin. */
export const SEARCH_API = '/plugins/hq-enterprise-search';

export type Privilege = 'read' | 'update' | 'create' | 'delete' | 'index';
export type QueryType = 'fuzzy' | 'prefix' | 'match';

/** Answer of GET …/options. */
export interface SearchOptions {
  shops: Array<{ id: number; name: string }>;
  emotions: Array<{ id: number; name: string; active: boolean }>;
  productStreams: Array<{ id: number; name: string }>;
  queryTypes: QueryType[];
  phoneticTypes: string[];
  searchOperations: string[];
  /** Text fields of the product mapping; null if the search server is not reachable */
  searchFields: string[] | null;
  indexTypes: string[];
  privileges: Record<Privilege, boolean>;
}

export type SettingsGroup = 'general' | 'display' | 'fuzzy' | 'prefix' | 'suggestion' | 'additional';
export type SettingsField = ConfigField & { group: SettingsGroup };

/** Answer of GET/PUT …/settings. */
export interface SearchSettings {
  shopId: number;
  shops: Array<{ id: number; name: string }>;
  stored: boolean;
  fields: SettingsField[];
}

/** Row of GET …/synonym-groups. */
export interface SynonymGroupSummary {
  id: number;
  groupName: string;
  shopId: number;
  shopName: string | null;
  active: boolean;
  validFrom: string | null;
  validTo: string | null;
  redirectUrl: string;
  synonymCount: number;
  synonyms: string[];
}

/** Fields of a synonym group that are written (POST/PUT …/synonym-groups). */
export interface SynonymGroupInput {
  shopId: number;
  groupName: string;
  active: boolean;
  normalSearchValidFrom: string | null;
  normalSearchValidTo: string | null;
  normalSearchRedirectUrl: string;
  normalSearchEmotionId: number | null;
  normalSearchProductStreamId: number | null;
  normalSearchBanner: string;
  normalSearchLink: string;
  normalSearchHeader: string;
  normalSearchDescription: string;
  ajaxSearchBanner: string;
  ajaxSearchLink: string;
  ajaxSearchHeader: string;
  ajaxSearchDescription: string;
  synonyms: string[];
}

/** Answer of GET …/synonym-groups/{id}. */
export type SynonymGroup = Omit<SynonymGroupInput, 'synonyms'> & {
  id: number;
  shopName: string | null;
  synonyms: Array<{ id: number; name: string }>;
};

/** Relevance entry (…/relevance). */
export interface RelevanceEntry {
  id: number;
  name: string;
  boost: number;
  field: string;
  queryType: QueryType;
  shopId: number;
  active: boolean;
}

export type RelevanceInput = Omit<RelevanceEntry, 'id'>;

/** Score explanation of the search server, bounded by the server. */
export interface ExplanationNode {
  value: number;
  description: string;
  details: ExplanationNode[];
  omitted: number;
}

/** Answer of GET …/preview. */
export interface PreviewResult {
  shopId: number;
  term: string;
  data: Array<{
    id: number;
    variantId: number;
    number: string;
    name: string | null;
    score: number | null;
    topSeller: boolean;
    explanation: ExplanationNode | null;
  }>;
  meta: { total: number; page: number; limit: number };
  maxScore: number | null;
}

/** Row of GET …/statistics. */
export interface SearchStatistic {
  id: number;
  searchTerm: string;
  shopId: number;
  shopName: string | null;
  firstSearchDate: string | null;
  lastSearchDate: string | null;
  searchesCount: number;
  resultsCount: number;
  minScore: number;
  avgScore: number;
  maxScore: number;
  suggestions: number;
}

export type StatusProblem = 'disabled' | 'client_missing' | 'unreachable' | 'indices_missing';

/** Answer of GET …/status. */
export interface SearchStatus {
  elasticsearch: {
    enabled: boolean;
    reachable: boolean | null;
    server: { name: string; version: string } | null;
    phoneticPlugin: boolean | null;
    missingIndices: string[] | null;
    problem: StatusProblem | null;
  };
  backlog: { lastId: number; pending: number };
}

export interface IndexStep {
  shopId: number;
  shop: string;
  index: string;
}

/** Answer of POST …/backlog/sync. */
export interface BacklogBatch {
  processed: number;
  lastId: number;
  pending: number;
  finished: boolean;
}

export const SETTINGS_GROUPS: readonly SettingsGroup[] = ['general', 'display', 'fuzzy', 'prefix', 'suggestion', 'additional'];

/** Fields by group, in the order of SETTINGS_GROUPS; empty groups are left out. */
export function fieldsByGroup(fields: readonly SettingsField[]): Array<{ group: SettingsGroup; fields: SettingsField[] }> {
  return SETTINGS_GROUPS
    .map((group) => ({ group, fields: fields.filter((field) => field.group === group) }))
    .filter((entry) => entry.fields.length > 0);
}

/** New, empty synonym group of a shop. */
export function emptySynonymGroup(shopId: number): SynonymGroupInput {
  return {
    shopId,
    groupName: '',
    active: true,
    normalSearchValidFrom: null,
    normalSearchValidTo: null,
    normalSearchRedirectUrl: '',
    normalSearchEmotionId: null,
    normalSearchProductStreamId: null,
    normalSearchBanner: '',
    normalSearchLink: '',
    normalSearchHeader: '',
    normalSearchDescription: '',
    ajaxSearchBanner: '',
    ajaxSearchLink: '',
    ajaxSearchHeader: '',
    ajaxSearchDescription: '',
    synonyms: [],
  };
}

/** Edit state of a loaded group: the synonyms as a list of names. */
export function synonymGroupInput(group: SynonymGroup): SynonymGroupInput {
  const input = emptySynonymGroup(group.shopId);
  for (const key of Object.keys(input) as Array<keyof SynonymGroupInput>) {
    if (key !== 'synonyms') {
      Object.assign(input, { [key]: group[key] });
    }
  }
  return { ...input, synonyms: group.synonyms.map((synonym) => synonym.name) };
}

/**
 * Synonyms typed one per line. Commas are not allowed in a synonym (the server answers "characters"), so they are
 * kept as typed and the server reports the position.
 */
export function synonymsFromText(text: string): string[] {
  return text
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter((line) => line !== '');
}

/**
 * Field of a 422 error of the synonym group in the form: "synonyms.3" belongs to the text area of the synonyms.
 */
export function synonymErrorField(field: string): string {
  return /^synonyms\.\d+$/.test(field) ? 'synonyms' : field;
}

/** Line (from 1) of a synonym error "synonyms.<index>", or null. */
export function synonymErrorLine(field: string): number | null {
  const match = /^synonyms\.(\d+)$/.exec(field);
  return match ? Number.parseInt(match[1] ?? '0', 10) + 1 : null;
}

/** True if the server answered that the search server cannot be used (503, code "es_unavailable"). */
export function isSearchUnavailable(error: unknown): boolean {
  return error instanceof ApiError && error.problem.status === 503 && error.problem.code === 'es_unavailable';
}

/** Reason for a failed request as i18n key below "hqSearch.error". */
export function problemKey(error: unknown): 'notInstalled' | 'forbidden' | 'unavailable' | 'failed' | 'generic' {
  if (!(error instanceof ApiError)) {
    return 'generic';
  }
  if (error.problem.status === 404 && error.problem.errors === undefined) {
    return 'notInstalled';
  }
  if (error.problem.status === 403) {
    return 'forbidden';
  }
  if (isSearchUnavailable(error)) {
    return 'unavailable';
  }
  if (error.problem.status === 502) {
    return 'failed';
  }
  return 'generic';
}

/** Lines of an explanation for display: depth (for indentation), value and text. */
export function explanationLines(node: ExplanationNode | null, depth = 0): Array<{ depth: number; value: number; description: string; omitted: number }> {
  if (node === null) {
    return [];
  }
  const lines = [{ depth, value: node.value, description: node.description, omitted: node.omitted }];
  for (const child of node.details) {
    lines.push(...explanationLines(child, depth + 1));
  }
  return lines;
}

/** Score with up to 4 decimals in the language of the user. */
export function formatScore(value: number | null, locale: string): string {
  return value === null ? '–' : new Intl.NumberFormat(locale, { maximumFractionDigits: 4 }).format(value);
}

/**
 * Runs the steps one after another (one request each) and reports the progress; stops at the first error or when
 * shouldStop() is true. Returns the number of finished steps.
 */
export async function runSteps<T>(
  steps: readonly T[],
  run: (step: T) => Promise<unknown>,
  onProgress: (done: number, total: number, step: T | null) => void,
  shouldStop: () => boolean = () => false,
): Promise<number> {
  let done = 0;
  for (const step of steps) {
    if (shouldStop()) {
      break;
    }
    onProgress(done, steps.length, step);
    await run(step);
    done++;
  }
  onProgress(done, steps.length, null);
  return done;
}

/**
 * Synchronises the backlog batch by batch until the server reports "finished". At most maxBatches requests, so a
 * backlog that grows faster than it is processed does not keep the page busy forever.
 */
export async function syncBacklog(
  sync: () => Promise<BacklogBatch>,
  onProgress: (processed: number, pending: number) => void,
  shouldStop: () => boolean = () => false,
  maxBatches = 1000,
): Promise<{ processed: number; finished: boolean }> {
  let processed = 0;
  for (let batch = 0; batch < maxBatches && !shouldStop(); batch++) {
    const result = await sync();
    processed += result.processed;
    onProgress(processed, result.pending);
    if (result.finished || result.processed === 0) {
      return { processed, finished: result.finished };
    }
  }
  return { processed, finished: false };
}
