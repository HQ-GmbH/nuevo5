// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Shopping worlds: texts of the list, plan for deleting several and what the settings page sends.
import { beforeAll, describe, expect, it } from 'vitest';
import type { Usage, UsagePreview } from '../src/api/types/common';
import type { Emotion, EmotionListItem } from '../src/api/types/emotions';
import { pageSubtitle } from '../src/features/emotions/pageHead';
import { copyName, deletePlan, deleteResults, deviceText, kindText, placeText, rebase, settingsBody, settingsState, stateText, timeProblems, timeValue } from '../src/features/emotions/emotions';
import { hintTexts, visibleToNobody } from '../src/features/emotions/hints';
import module from '../src/features/emotions/module';
import { i18n, loadModuleMessages } from '../src/i18n';
import type { AdminModule } from '../src/modules';
import detail from './fixtures/shared/emotion.json';

const t = (key: string, values: Record<string, string | number> = {}): string => i18n.global.t(key, values);
beforeAll(async () => {
  i18n.global.locale.value = 'de';
  await loadModuleMessages('emotions');
});

const ROW: EmotionListItem = {
  id: 1, name: 'Start', landingPage: false, parentId: null, parentName: null, childCount: 0, active: true, position: 1, statusChanged: 's', state: 'active', validFrom: null, validTo: null,
  devices: [0, 1, 2, 3, 4], categories: [{ id: 3, name: 'Deutsch' }], categoryCount: 1, shops: [], streams: false, modifiedAt: null, mode: 'fluid', editable: true, templateId: 1, template: 'Standard', listingVisibility: 'only_start',
};
const row = (id: number, more: Partial<EmotionListItem> = {}): EmotionListItem => ({ ...ROW, id, name: `W${id}`, ...more });

describe('menu', () => {
  it('opens the list of the new backend', () => {
    const { classicPages, navPages } = module as AdminModule;
    expect(classicPages).toEqual([{ controller: 'Emotion', action: 'Index', route: 'emotions' }]);
    expect(navPages).toEqual([{ route: 'emotions', area: 'marketing', order: 10 }]);
  });
});

describe('texts of the list', () => {
  it('names devices in groups', () => {
    expect([[0, 1, 2, 3, 4], [0, 1, 2], [4, 3], [2], [0, 3], []].map((devices) => deviceText(devices, t))).toEqual(['Alle', 'Desktop, Tablet', 'Smartphone', 'Tablet hoch', 'Desktop, Smartphone quer', 'Kein Gerät']);
  });

  it('describe a shopping world the same way on all its pages', () => {
    const line = (settings: object, children: object[] = []): string => pageSubtitle({ settings: { active: true, landingPage: false, parentId: null, devices: [0, 1, 2, 3, 4], ...settings }, children } as never, t);
    expect([line({}), line({ active: false, devices: [] }), line({ landingPage: true, devices: [0] }), line({ landingPage: true }, [{}]), line({ landingPage: true, parentId: 5 })]).toEqual([
      'Aktiv, alle Geräte', 'Inaktiv, kein Gerät gewählt', `Aktiv, ${t('emotions.kind.landingPage')}, Desktop`, `Aktiv, ${t('emotions.kind.master')}, alle Geräte`, `Aktiv, ${t('emotions.settings.subpage')}, alle Geräte`,
    ]);
  });

  it('names kind and place', () => {
    expect(kindText(ROW, t)).toBe('Einkaufswelt');
    expect(kindText(row(2, { landingPage: true, childCount: 2 }), t)).toBe('Landingpage, Hauptseite');
    expect(kindText(row(2, { landingPage: true, parentId: 9, parentName: 'Neujahr' }), t)).toBe('Unterseite von Neujahr');
    expect(placeText(row(2, { categoryCount: 7 }), t)).toBe('Deutsch und 6 weitere');
    expect(placeText(row(2, { shops: [{ id: 1, name: 'Demo' }] }), t)).toBe('Deutsch · nur Demo');
    expect(placeText(row(2, { landingPage: true }), t)).toBe('Kein Shop');
  });

  it('shows the days as they were set', () => {
    expect(stateText({ state: 'scheduled', validFrom: '2027-01-01T00:00:00+01:00', validTo: null }, t, 'de')).toBe('Ab 01.01.2027');
    expect(stateText({ state: 'expired', validFrom: null, validTo: '2026-11-30T23:59:59+01:00' }, t, 'de')).toBe('Abgelaufen am 30.11.2026');
    expect(stateText({ state: 'inactive', validFrom: '2027-01-01T00:00:00+01:00', validTo: null }, t)).toBe('Inaktiv');
  });

  it('keeps the name of a copy within the limit', () => {
    expect(copyName('Start', t)).toBe('Start (Kopie)');
    expect(copyName('x'.repeat(255), t)).toHaveLength(255);
  });
});

describe('hints of the server', () => {
  it('names what the page knows', () => {
    const warnings = [{ code: 'same_category_device', emotions: [{ id: 2, name: 'Herbst' }] }, { code: 'outside_grid', elementIds: [5, 6] }];
    expect(hintTexts(warnings, t)).toEqual([expect.stringContaining('„Herbst“'), 'Einige Elemente liegen außerhalb des Rasters.']);
    expect(hintTexts(warnings, t, (id) => `E${id}`)[1]).toBe('Außerhalb des Rasters liegen: „E5“, „E6“.');
    // one of them unknown: naming only the other would be wrong
    expect(hintTexts(warnings, t, (id) => (id === 5 ? 'E5' : null))[1]).toBe('Einige Elemente liegen außerhalb des Rasters.');
    expect(hintTexts([{ code: 'from_later', elementIds: [1] }], t, () => 'E')).toEqual([t('emotionHints.warning.other')]);
    expect(hintTexts(undefined, t)).toEqual([]);
  });

  it('knows when nobody sees the shopping world', () => {
    expect([undefined, [], [{ code: 'stream_missing' }], [{ code: 'stream_list_empty' }]].map((warnings) => visibleToNobody(warnings))).toEqual([false, false, false, true]);
  });
});

describe('deleting several', () => {
  const usage = (type: string, count: number, effect: Usage['effect']): Usage => ({ type, count, effect, examples: [] });
  const found = (usages: Record<number, Usage[]>): UsagePreview['data'] => Object.entries(usages).map(([id, list]) => ({ id: Number(id), forceable: list.every(({ effect }) => effect !== 'blocks'), suggestion: null, usages: list }));
  const child = (id: number, parentId: number): EmotionListItem => row(id, { landingPage: true, parentId });
  const master = (id: number): EmotionListItem => row(id, { landingPage: true, childCount: 2 });

  it('keeps a main page with subpages that stay', () => {
    const plan = deletePlan([row(1), master(2), child(3, 2)], found({ 2: [usage('emotion', 2, 'blocks')] }));
    expect(plan).toEqual({ parts: [{ ids: [3], force: false }, { ids: [1], force: false }], count: 2, used: [], kept: [{ name: 'W2', reason: 'children' }] });
  });

  it('deletes a main page after all its subpages', () => {
    const plan = deletePlan([master(2), child(3, 2), child(4, 2)], found({ 2: [usage('emotion', 2, 'blocks')] }));
    expect(plan.parts).toEqual([{ ids: [3, 4], force: false }, { ids: [2], force: false }]);
    // a subpage that stays keeps its main page
    const kept = deletePlan([master(2), child(3, 2), child(4, 2)], found({ 2: [usage('emotion', 2, 'blocks')], 4: [usage('setting', 1, 'blocks')] }));
    expect(kept.kept).toEqual([{ name: 'W2', reason: 'children' }, { name: 'W4', reason: 'setting' }]);
  });

  it('sends force only for those whose usages the question names', () => {
    const plan = deletePlan([row(1), row(2)], found({ 2: [usage('article', 1, 'breaks')] }));
    expect([plan.parts, plan.used]).toEqual([[{ ids: [1], force: false }, { ids: [2], force: true }], ['W2']]);
  });

  it('counts what somebody else deleted as deleted', () => {
    expect(deleteResults([{ results: [{ id: 1, status: 'deleted' }, { id: 2, status: 'not_found' }] }, { results: [{ id: 3, status: 'blocked' }, { id: 4, status: 'failed' }] }])).toEqual({ deleted: [1, 2], blocked: [3], failed: [4] });
  });
});

describe('settings', () => {
  const emotion = (settings: Partial<Emotion['settings']> = {}): Emotion => {
    const base = structuredClone(detail) as unknown as Emotion;

    return { ...base, settings: { ...base.settings, ...settings }, attributes: { attr1: null, attr2: 'x' } };
  };

  it('sends nothing without a change', () => {
    for (const settings of [{}, { validFrom: '2026-12-01T00:00:05+01:00', validTo: '2026-12-31T23:59:59+01:00' }, { templateId: null, parentId: 7, landingPage: true, position: 0 }, { categoryIds: [9, 3], replacementIds: [9, 3] }]) {
      const data = emotion(settings);
      expect(settingsBody(data, settingsState(data))).toEqual({});
      // inputs that were cleared and filled again, and free text fields the form presets
      expect(settingsBody(data, { ...settingsState(data), position: String(data.settings.position), attributes: { attr1: '', attr2: 'x' } })).toEqual({});
    }
  });

  it('sends what changed, and only that', () => {
    const data = emotion({ categoryIds: [3, 9], position: 1, seoTitle: 'alt' });
    const edit = { ...settingsState(data), name: 'Neu', categoryIds: [9, 3], position: '4', seoTitle: null as unknown as string, attributes: { attr1: 'a', attr2: 'x' } };
    expect(settingsBody(data, edit)).toEqual({ settings: { name: 'Neu', seoTitle: '', position: 4 }, attributes: { attr1: 'a' } });
    expect(settingsBody(data, { ...edit, position: '' }).settings?.position).toBeNull();
  });

  it('leaves out a main page chosen before the switch to a category', () => {
    const page = emotion({ landingPage: true, parentId: 7 });
    // refused by the server, and the form has no input for it any more
    expect(settingsBody(page, { ...settingsState(page), landingPage: false, parentId: 8 })).toEqual({ settings: { landingPage: false } });
    expect(settingsBody(page, { ...settingsState(page), landingPage: false, parentId: null })).toEqual({ settings: { landingPage: false, parentId: null } });
    const category = emotion({ landingPage: false, parentId: null });
    expect(settingsBody(category, { ...settingsState(category), parentId: 8 })).toEqual({});
    expect(settingsBody(category, { ...settingsState(category), landingPage: true, parentId: 8 })).toEqual({ settings: { landingPage: true, parentId: 8 } });
  });

  it('keeps the seconds of a time nobody changed', () => {
    const stored = '2026-12-31T23:59:59+01:00';
    expect(timeValue({ date: '2027-01-05', time: '23:59' }, stored)).toBe('2027-01-05T23:59:59');
    expect(timeValue({ date: '2026-12-31', time: '12:00' }, stored)).toBe('2026-12-31T12:00:00');
    expect(timeValue({ date: '2026-12-31', time: '' }, stored)).toBe('2026-12-31');
    expect(timeValue({ date: '', time: '' }, stored)).toBeNull();
    expect(timeValue({ date: '2026-12-31', time: '08:00' }, null)).toBe('2026-12-31T08:00:00');
  });

  it('asks for the day of a time', () => {
    const edit = { ...settingsState(emotion()), validTo: { date: '', time: '10:00' } };
    expect(timeProblems(edit)).toEqual(['validTo']);
  });

  it('keeps what was typed since the state an answer belongs to', () => {
    const base = settingsState(emotion());
    const edit = { ...base, name: 'Getippt', attributes: { ...base.attributes, attr1: 'neu' } };
    const next = { ...base, active: !base.active, name: 'Server', attributes: { attr1: null, attr2: 'server' } };
    expect(rebase(base, edit, next)).toEqual({ ...next, name: 'Getippt', attributes: { attr1: 'neu', attr2: 'server' } });
  });
});
