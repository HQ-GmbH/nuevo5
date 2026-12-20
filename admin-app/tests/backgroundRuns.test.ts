// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import { backgroundErrorKey, watchRun, type BackgroundRunFields } from '../src/backgroundRuns';
import texts from '../src/i18n/backgroundRuns';

interface Run extends BackgroundRunFields {
  done: number;
  status: 'open' | 'done';
}

const noWait = async (): Promise<void> => undefined;

describe('watchRun', () => {
  it('loads the run until it is done', async () => {
    const states: Run[] = [
      { background: true, backgroundError: null, done: 10, status: 'open' },
      { background: true, backgroundError: null, done: 20, status: 'done' },
    ];
    const seen: number[] = [];
    const result = await watchRun<Run>(
      { background: true, backgroundError: null, done: 0, status: 'open' },
      async () => states.shift()!,
      (run) => seen.push(run.done),
      (run) => run.status === 'done',
      () => false,
      noWait,
    );
    expect(result.status).toBe('done');
    expect(seen).toEqual([10, 20]);
  });

  it('stops when the run leaves the background (paused or stopped by the worker)', async () => {
    let loads = 0;
    const result = await watchRun<Run>(
      { background: true, backgroundError: null, done: 0, status: 'open' },
      async () => {
        loads++;
        return { background: false, backgroundError: 'stalled', done: 5, status: 'open' };
      },
      () => undefined,
      (run) => run.status === 'done',
      () => false,
      noWait,
    );
    expect(loads).toBe(1);
    expect(result.backgroundError).toBe('stalled');
  });

  it('does not load a run that is not in the background or when stopped', async () => {
    let loads = 0;
    const load = async (run: Run): Promise<Run> => {
      loads++;
      return run;
    };
    await watchRun<Run>({ background: false, backgroundError: null, done: 0, status: 'open' }, load, () => undefined, () => false, () => false, noWait);
    await watchRun<Run>({ background: true, backgroundError: null, done: 0, status: 'open' }, load, () => undefined, () => false, () => true, noWait);
    expect(loads).toBe(0);
  });
});

describe('backgroundErrorKey', () => {
  const known = (key: string): boolean => key.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown> | undefined)?.[part], texts.de) !== undefined;

  it('names the text of a known reason and falls back to the general error', () => {
    expect(backgroundErrorKey(null, known)).toBeNull();
    expect(backgroundErrorKey('operations_invalid', known)).toBe('backgroundRuns.errors.operations_invalid');
    expect(backgroundErrorKey('something_new', known)).toBe('backgroundRuns.errors.error');
  });

  it('has the same texts in German and English', () => {
    expect(Object.keys(texts.en.backgroundRuns.errors).sort()).toEqual(Object.keys(texts.de.backgroundRuns.errors).sort());
    expect(Object.keys(texts.en.backgroundRuns).sort()).toEqual(Object.keys(texts.de.backgroundRuns).sort());
  });
});
