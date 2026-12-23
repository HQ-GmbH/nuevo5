// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Presets and files of shopping worlds: steps with a mocked API, texts for problems and warnings
import { describe, expect, it, vi } from 'vitest';
import { ApiError, type Problem } from '../src/api/client';
import type { EmotionPresetDraft } from '../src/api/types/emotion-transfer';
import texts from '../src/features/emotion-transfer/i18n';
import {
  createFromPreset, doubleShops, exportFileName, missingMedia, loadProblem, presetBody, presetDraft, suggestedShops, transferProblem, warningGroups,
} from '../src/features/emotion-transfer/transfer';

const problem = (status: number, more: object = {}): Problem => ({ type: 'about:blank', title: 'x', status, ...more });
const draft = { settings: { cols: 4 }, autofill: null, elements: [{ key: 'e0' }], media: {}, warnings: [{ code: 'reference_removed' }] } as unknown as EmotionPresetDraft;
const target = { name: 'New', landingPage: false, categoryIds: [5], shopIds: [] };
const t = (key: string, values?: Record<string, unknown>): string => (key === 'emotionTransfer.place' ? `${values?.element} ${values?.component}: ${values?.fields}` : key);

describe('preset', () => {
  it('copies its files step by step before its content is read', async () => {
    const post = vi.fn().mockResolvedValueOnce({ done: 1, total: 2, finished: false }).mockResolvedValueOnce({ done: 2, total: 2, finished: true });
    const get = vi.fn().mockResolvedValue(draft);
    const steps: number[] = [];
    expect(await presetDraft({ get, post }, 7, ({ done }) => steps.push(done))).toBe(draft);
    expect(steps).toEqual([1, 2]);
    expect([post.mock.calls[0]?.[0], get.mock.calls[0]?.[0]]).toEqual(['/emotion-presets/7/assets', '/emotion-presets/7/draft']);
  });

  it('becomes an inactive shopping world', async () => {
    const post = vi.fn().mockResolvedValue({ id: 12, warnings: [{ code: 'value_missing' }] });
    const result = await createFromPreset({ get: vi.fn(), post }, draft, target);
    expect(result).toEqual({ id: 12, warnings: [{ code: 'reference_removed' }, { code: 'value_missing' }], open: false });
    expect(post.mock.calls[0]).toEqual(['/emotions', { settings: { cols: 4, ...target, active: false }, elements: draft.elements }]);
  });

  it('goes to the designer without its elements if they are not complete', async () => {
    const refused = new ApiError(problem(422, { errors: [{ field: 'elements.0.values.link', code: 'required' }] }));
    const post = vi.fn().mockRejectedValueOnce(refused).mockResolvedValueOnce({ id: 13 });
    expect(await createFromPreset({ get: vi.fn(), post }, draft, target)).toMatchObject({ id: 13, open: true });
    expect(post.mock.calls[1]?.[1]).toEqual(presetBody(draft, target, false));
  });

  it('is created without filling free areas if the settings do not fit', async () => {
    const autofill = { active: true, rows: 8 };
    const refused = new ApiError(problem(422, { errors: [{ field: 'autofill.sources.0.categoryId', code: 'required' }] }));
    const from = { ...draft, autofill } as unknown as EmotionPresetDraft;
    const post = vi.fn().mockRejectedValueOnce(refused).mockResolvedValueOnce({ id: 14 });
    expect(await createFromPreset({ get: vi.fn(), post }, from, target)).toEqual({ id: 14, warnings: [{ code: 'reference_removed' }, { code: 'autofill_off' }], open: false });
    expect(post.mock.calls[1]?.[1]).toMatchObject({ autofill: { active: false, rows: 8 }, elements: draft.elements });

    const never = vi.fn().mockRejectedValue(refused);
    await expect(createFromPreset({ get: vi.fn(), post: never }, from, target)).rejects.toBeInstanceOf(ApiError);
    expect(never).toHaveBeenCalledTimes(3);
    expect(never.mock.calls[2]?.[1]).not.toHaveProperty('autofill');
  });

  it('is not created twice because of a wrong setting', async () => {
    const post = vi.fn().mockRejectedValue(new ApiError(problem(422, { errors: [{ field: 'settings.categoryIds', code: 'required' }, { field: 'elements.0', code: 'type' }] })));
    await expect(createFromPreset({ get: vi.fn(), post }, draft, target)).rejects.toBeInstanceOf(ApiError);
    expect(post).toHaveBeenCalledTimes(1);
  });
});

describe('import', () => {
  it('suggests each shop once', () => {
    const translations = [['a', 2], ['b', 2], ['c', null]].map(([key, suggestedShopId]) => ({ key, suggestedShopId, locale: 'en_GB', shopName: 'x' }));
    expect(suggestedShops({ translations } as never)).toEqual({ a: 2, b: null, c: null });
    expect(doubleShops({ a: 2, b: 2, c: null, d: null, e: 3 })).toEqual(['a', 'b']);
  });
});

describe('texts', () => {
  it('exist for every problem and warning', () => {
    const codes = ['protected', 'busy', 'closed', 'plugins_missing', 'assets_failed', 'assets_open', 'preset_invalid', 'user_locked', 'size'];
    for (const code of codes) {
      expect(transferProblem(problem(409, { code }))[0]).toBe(`emotionTransfer.problem.${code}`);
      expect(Object.keys(texts.de.emotionTransfer.problem)).toContain(code);
    }
    for (const code of ['format', 'asset_invalid']) {
      expect(transferProblem(problem(422, { errors: [{ field: 'file', code }] }))[0]).toBe(`emotionTransfer.problem.${code}`);
    }
    expect(transferProblem(problem(422, { code: 'archive_invalid', archive: { reason: 'path', entry: '../a' } }))).toEqual(['archive.path', { entry: '../a' }]);
    // the general text names the vendor of a plugin
    expect(transferProblem(problem(422, { code: 'archive_invalid', archive: { reason: 'unreadable' } }))[0]).toBe('emotionTransfer.problem.unreadable');
    expect([loadProblem(problem(403))[0], transferProblem(problem(403))[0], loadProblem(problem(0))[0]]).toEqual(['emotionTransfer.presets.forbidden', 'save.forbidden', 'save.offline']);
    expect(transferProblem(problem(0))[0]).toBe('save.offline');
    expect(transferProblem(problem(409, { code: 'plugins_missing', plugins: [{ name: 'A', label: 'Plugin A' }], components: ['x'] }))[1]).toEqual({ names: 'Plugin A, x' });
  });

  it('group the warnings', () => {
    const groups = warningGroups([
      { code: 'outside_grid' }, { code: 'no_text_for_this' }, { code: 'reference_missing', element: 2, component: 'Artikel', fields: ['Artikel'] },
      { code: 'asset_missing', element: 1, component: 'Banner', fields: ['Bild'] }, { code: 'asset_missing', element: 1, component: 'Banner', fields: ['Bild'] },
      { code: 'autofill_sources_missing', names: ['Neu', ''] }, { code: 'characters_removed', names: ['seoTitle'] }, { code: 'characters_removed', names: ['English (en_GB)'] },
      { code: 'characters_removed', element: 3, component: 'Text', fields: ['Text'] }, { code: 'value_invalid', element: 4, component: 'Slider', fields: ['Bilder'] },
    ], t);
    expect(groups).toEqual([
      { code: 'asset_missing', items: ['1 Banner: Bild'] }, { code: 'reference_missing', items: ['2 Artikel: Artikel'] },
      { code: 'autofill_sources_missing', items: ['Neu'] },
      { code: 'value_invalid', items: ['4 Slider: Bilder'] }, { code: 'characters_removed', items: ['emotionTransfer.setting.seoTitle', 'English (en_GB)', '3 Text: Text'] },
      { code: 'outside_grid', items: [] }, { code: 'other', items: [] },
    ]);
    for (const { code } of groups) {
      expect(Object.keys(texts.de.emotionTransfer.warning)).toContain(code);
    }
  });
});

describe('export', () => {
  it('names the file after the shopping world', () => {
    expect(exportFileName('Winter: 50 % / Größe')).toBe('Winter- 50 - - Größe.zip');
    expect(exportFileName('..')).toBe('einkaufswelt.zip');
  });

  it('reads the missing pictures', () => {
    expect(missingMedia(problem(409, { code: 'media_missing', media: ['a.jpg'], mediaCount: 3 }))).toEqual({ paths: ['a.jpg'], count: 3 });
    expect(missingMedia(problem(404))).toBeNull();
  });
});
