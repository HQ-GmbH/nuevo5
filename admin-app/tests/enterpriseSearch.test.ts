// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { ApiError } from '../src/api/client';
import {
  emptySynonymGroup,
  explanationLines,
  fieldsByGroup,
  isSearchUnavailable,
  problemKey,
  runSteps,
  synonymErrorField,
  synonymErrorLine,
  synonymGroupInput,
  synonymsFromText,
  syncBacklog,
  type SettingsField,
  type SynonymGroup,
} from '../src/features/enterprise-search/enterpriseSearch';
import texts from '../src/features/enterprise-search/i18n';

function field(name: string, group: SettingsField['group']): SettingsField {
  return { name, group, type: 'boolean', label: name, help: null, required: true, scope: 'shop', default: false, value: false, inherited: false, readOnly: false };
}

function keys(value: unknown, prefix = ''): string[] {
  if (typeof value !== 'object' || value === null) {
    return [prefix];
  }
  return Object.entries(value).flatMap(([key, child]) => keys(child, prefix === '' ? key : `${prefix}.${key}`)).sort();
}

describe('enterprise search', () => {
  it('groups the settings in a fixed order and leaves out empty groups', () => {
    const groups = fieldsByGroup([field('fuzziness', 'fuzzy'), field('replaceDefault', 'general'), field('displayBlogs', 'display')]);
    expect(groups.map((entry) => entry.group)).toEqual(['general', 'display', 'fuzzy']);
    expect(groups[2]?.fields.map((item) => item.name)).toEqual(['fuzziness']);
  });

  it('reads synonyms one per line', () => {
    expect(synonymsFromText(' Jeans \r\n\nChino\n  \nStoff, Hose')).toEqual(['Jeans', 'Chino', 'Stoff, Hose']);
    expect(synonymsFromText('')).toEqual([]);
  });

  it('turns a loaded group into the edit state', () => {
    const group: SynonymGroup = {
      ...emptySynonymGroup(2),
      id: 5,
      shopName: 'English',
      groupName: 'Hosen',
      normalSearchEmotionId: 3,
      synonyms: [{ id: 1, name: 'Jeans' }, { id: 2, name: 'Chino' }],
    };
    const input = synonymGroupInput(group);
    expect(input.synonyms).toEqual(['Jeans', 'Chino']);
    expect(input.shopId).toBe(2);
    expect(input.normalSearchEmotionId).toBe(3);
    expect(Object.keys(input).sort()).toEqual(Object.keys(emptySynonymGroup(1)).sort());
  });

  it('assigns synonym errors to the text area with their position', () => {
    expect(synonymErrorField('synonyms.3')).toBe('synonyms');
    expect(synonymErrorField('synonyms')).toBe('synonyms');
    expect(synonymErrorField('groupName')).toBe('groupName');
    expect(synonymErrorLine('synonyms.0')).toBe(1);
    expect(synonymErrorLine('synonyms')).toBeNull();
  });

  it('names the reason of failed requests', () => {
    expect(problemKey(new ApiError({ type: 'about:blank', title: 'Not Found', status: 404 }))).toBe('notInstalled');
    expect(problemKey(new ApiError({ type: 'about:blank', title: 'Forbidden', status: 403 }))).toBe('forbidden');
    const unavailable = new ApiError({ type: 'about:blank', title: 'Service Unavailable', status: 503, code: 'es_unavailable' });
    expect(isSearchUnavailable(unavailable)).toBe(true);
    expect(problemKey(unavailable)).toBe('unavailable');
    expect(problemKey(new ApiError({ type: 'about:blank', title: 'Bad Gateway', status: 502, code: 'index_failed' }))).toBe('failed');
    expect(problemKey(new Error('network'))).toBe('generic');
  });

  it('flattens the explanation with its depth', () => {
    const lines = explanationLines({
      value: 3,
      description: 'sum of:',
      omitted: 0,
      details: [{ value: 2, description: 'name', omitted: 4, details: [] }, { value: 1, description: 'keywords', omitted: 0, details: [] }],
    });
    expect(lines.map((line) => [line.depth, line.description])).toEqual([[0, 'sum of:'], [1, 'name'], [1, 'keywords']]);
    expect(lines[1]?.omitted).toBe(4);
    expect(explanationLines(null)).toEqual([]);
  });

  it('runs steps one after another and can stop', async () => {
    const seen: number[] = [];
    const progress: Array<[number, number]> = [];
    const done = await runSteps([1, 2, 3], async (step) => { seen.push(step); }, (count, total) => progress.push([count, total]));
    expect(done).toBe(3);
    expect(seen).toEqual([1, 2, 3]);
    expect(progress.at(-1)).toEqual([3, 3]);

    const stopped = await runSteps([1, 2, 3], async (step) => { seen.push(step); }, () => {}, () => seen.length >= 4);
    expect(stopped).toBe(1);
  });

  it('stops running steps at the first error', async () => {
    const run = runSteps([1, 2], async (step) => {
      if (step === 1) {
        throw new Error('failed');
      }
    }, () => {});
    await expect(run).rejects.toThrow('failed');
  });

  it('synchronises the backlog until it is finished', async () => {
    const batches = [
      { processed: 500, lastId: 500, pending: 200, finished: false },
      { processed: 200, lastId: 700, pending: 0, finished: true },
    ];
    const reported: number[] = [];
    const result = await syncBacklog(async () => batches.shift() ?? { processed: 0, lastId: 700, pending: 0, finished: true }, (processed) => reported.push(processed));
    expect(result).toEqual({ processed: 700, finished: true });
    expect(reported).toEqual([500, 700]);
  });

  it('gives up after the maximum number of batches', async () => {
    const result = await syncBacklog(async () => ({ processed: 10, lastId: 1, pending: 99, finished: false }), () => {}, () => false, 3);
    expect(result).toEqual({ processed: 30, finished: false });
  });

  it('has the same texts in German and English', () => {
    expect(keys(texts.en)).toEqual(keys(texts.de));
  });
});
