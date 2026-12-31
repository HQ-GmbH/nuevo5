// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// System check: order, what runs when, and a text in both languages for every check and finding of the server.
import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';
import type { CheckEntry, RecordType } from '../src/api/types/system-check';
import { batches, merge, needsCronSetup, outdated, recordPage, runnable, sortEntries, statusOf, urgent, worst } from '../src/features/system-check/checks';
import texts from '../src/features/system-check/i18n';
import { requirementValue, useCheckTexts } from '../src/features/system-check/texts';
import { i18n } from '../src/i18n';

const entry = (key: string, changes: Partial<CheckEntry> = {}): CheckEntry => ({
  key, group: 'server', status: 'ok', restricted: false, count: 0, details: [], acknowledged: 0, checkedAt: '2026-12-22T10:00:00+01:00',
  live: false, onDemand: false, nightly: true, listed: false, acknowledgeable: true, plugin: null, ...changes,
});

const now = Date.parse('2026-12-22T10:10:00+01:00');

describe('system check', () => {
  it('shows first what needs attention', () => {
    const entries = [entry('a'), entry('b', { status: 'hint' }), entry('c', { status: null }), entry('d', { status: 'warning' }), entry('e', { status: 'error' }), entry('f', { status: 'unknown' })];
    expect(sortEntries(entries).map((item) => item.key)).toEqual(['e', 'd', 'c', 'f', 'b', 'a']);
    expect(entries[0]?.key).toBe('a');
    expect(worst(entries)).toBe('error');
    expect(worst([])).toBe('ok');
    expect(worst([entry('a'), entry('b', { status: null, onDemand: true, nightly: false })])).toBe('ok');
    expect(worst([entry('a'), entry('b', { status: null, onDemand: true })])).toBe('unchecked');
    expect(statusOf(entry('c', { status: null }))).toBe('unchecked');
  });

  it('checks server and security on opening if the results are old, never the shop data', () => {
    expect(outdated([entry('a'), entry('b', { group: 'data', checkedAt: null })], now)).toEqual([]);
    expect(outdated([entry('a', { checkedAt: null }), entry('s', { group: 'security', checkedAt: '2026-12-22T09:50:00+01:00' })], now)).toEqual(['server', 'security']);
    expect(outdated([entry('s', { group: 'security', checkedAt: null, onDemand: true }), entry('m', { checkedAt: null, live: true }), entry('r', { checkedAt: null, restricted: true })], now)).toEqual([]);
  });

  it('checks shop data one by one and leaves out what takes long or is not allowed', () => {
    const entries = [entry('a'), entry('b'), entry('live', { live: true }), entry('x', { group: 'data' }), entry('y', { group: 'data' }), entry('slow', { group: 'data', onDemand: true }), entry('no', { group: 'data', restricted: true })];
    expect(runnable(entries, 'data')).toEqual(['x', 'y']);
    expect(batches(entries, ['server', 'security', 'data'])).toEqual([['a', 'b'], ['x'], ['y']]);
  });

  it('checks plugins on opening, one by one', () => {
    const entries = [entry('extensions-off', { group: 'plugins', checkedAt: null }), entry('acme-empty', { group: 'plugins', checkedAt: null })];
    expect(outdated(entries, now)).toEqual(['plugins']);
    expect(batches(entries, ['plugins'])).toEqual([['extensions-off'], ['acme-empty']]);
  });

  it('replaces only what was checked', () => {
    expect(merge([entry('a'), entry('b')], [entry('b', { status: 'error' })]).map((item) => item.status)).toEqual(['ok', 'error']);
  });

  it('names a closed shop and standing cron jobs on the start page, whatever else is wrong', () => {
    const top = ['a', 'b', 'c'].map((key) => entry(key, { status: 'error' }));
    expect(urgent({ closed: true, cron: 'error', top })).toEqual(['maintenance-mode', 'cron', 'a', 'b', 'c']);
    expect(urgent({ closed: false, cron: 'error', top: [entry('cron', { status: 'error' })] })).toEqual(['cron']);
    expect(urgent({ closed: false, cron: 'ok', top })).toEqual(['a', 'b', 'c']);
  });

  it('tells a new shop calmly to set up the cron jobs', () => {
    expect((['ok', 'hint', 'unknown', 'warning', 'error'] as const).filter((cron) => needsCronSetup({ cron }))).toEqual(['hint']);
    expect(urgent({ closed: false, cron: 'hint', top: [] })).toEqual([]);
  });

  it('links records to their pages', () => {
    expect(recordPage({ type: 'variant', id: 5, name: null })).toEqual({ to: { name: 'article', params: { id: '5' } }, right: ['article', 'read'] });
    expect(recordPage({ type: 'integration_token', id: 5, name: null }).to).toEqual({ name: 'integration-tokens' });
    expect(recordPage({ type: 'setting', id: 5, name: 'Checkout' }).to).toEqual({ name: 'settings-form', params: { name: 'Checkout' } });
    expect(recordPage({ type: 'content_type', id: 5, name: 'recipe' }).to).toEqual({ name: 'content-type', params: { name: 'recipe' } });
    expect(recordPage({ type: 'snippet', id: 5, name: 'Text' }).to).toEqual({ name: 'snippets', query: { q: 'Text' } });
  });
});

describe('texts of the checks', () => {
  const folder = '../engine/Nuevo5/AdminApi/SystemCheck/';
  const available = (() => {
    try {
      return readdirSync(`${folder}Check`).length > 0;
    } catch {
      return false;
    }
  })();
  const checks = texts.de.systemChecks.checks as Record<string, { finding: Record<string, string> }>;

  it('has the same findings in both languages, and no plural lost', () => {
    const english = texts.en.systemChecks.checks as typeof checks;
    expect(Object.keys(english)).toEqual(Object.keys(checks));
    for (const [key, check] of Object.entries(checks)) {
      expect(Object.keys(english[key]?.finding ?? {})).toEqual(Object.keys(check.finding));
      for (const [code, text] of Object.entries(check.finding)) {
        expect((english[key]?.finding[code] ?? '').split(' | ').length, `${key}.${code}`).toBe(text.split(' | ').length);
        // Values the other language does not show would be missing there
        const names = (value: string): string[] => [...new Set(value.match(/\{\w+\}/g) ?? [])].sort();
        expect(names(english[key]?.finding[code] ?? ''), `${key}.${code}`).toEqual(names(text));
      }
    }
  });

  it('shows the texts a plugin brings, with the number, and those of the core for everything else', () => {
    i18n.global.locale.value = 'de';
    i18n.global.mergeLocaleMessage('de', texts.de as never);
    const plugin = { name: 'Acme', label: 'Acme', title: 'Größentabellen', description: '', advice: 'Fülle sie', findings: { empty: 'Ohne Zeilen' }, link: null };
    let result: ReturnType<typeof useCheckTexts> | undefined;
    const app = createSSRApp({ setup: () => { result = useCheckTexts(() => [entry('acme-empty', { plugin })]); return () => null; } }).use(i18n);
    return renderToString(app).then(() => {
      const item = { severity: 'warning' as const, count: 1200, params: {} };
      expect([result?.title('acme-empty'), result?.meaning('acme-empty'), result?.advice('acme-empty')]).toEqual(['Größentabellen', '', 'Fülle sie']);
      expect(result?.finding('acme-empty', { ...item, code: 'empty' })).toBe('Ohne Zeilen: 1.200');
      expect(result?.finding('acme-empty', { ...item, code: 'other' })).toBe('other: 1.200');
      expect(result?.finding('acme-empty', { ...item, code: 'check_failed' })).toBe(texts.de.systemChecks.failed);
      expect(result?.title('cron')).toBe(texts.de.systemChecks.checks.cron.title);
    });
  });

  it('says what a requirement needs instead of 1 and nothing', () => {
    const both = (params: Record<string, string>): Array<string | null> => [requirementValue(params, 'required'), requirementValue(params, 'found')];
    expect(both({ group: 'extension', required: '1', found: '' })).toEqual(['on', 'absent']);
    expect(both({ group: 'config', required: '0', found: '1' })).toEqual(['off', 'on']);
    expect(both({ group: 'config', required: '1', found: '' })).toEqual(['on', 'off']);
    expect(both({ group: 'config', required: '256M', found: '128M' })).toEqual([null, null]);
    expect(checks.requirements?.finding.not_met).toContain('{name}');
  });

  // The test run without the PHP part of the repository has nothing to compare with
  it.skipIf(!available)('has a text for every check of the server', () => {
    const source = readdirSync(`${folder}Check`).map((file) => readFileSync(`${folder}Check/${file}`, 'utf8')).join('\n');
    const keys = [...source.matchAll(/(?:new ListCheck|this->(?:sql|check|web))\(\s*'([a-z][a-z0-9-]+)'/g)].map((match) => match[1] ?? '');
    expect(keys.length).toBeGreaterThan(10);
    expect(keys.filter((key) => !(key in checks))).toEqual([]);
  });

  it('names every reason why plugins cannot be tried', () => {
    // Codes of PluginLoadObstacle
    expect(Object.keys(checks['plugin-trial']?.finding ?? {})).toEqual(['disabled', 'functions_blocked', 'no_php', 'not_started', 'other_version', 'missing_extensions', 'shop_fails']);
  });

  it('knows a page for every kind of record', () => {
    const types: RecordType[] = ['article', 'variant', 'category', 'product_stream', 'shipping_method', 'country', 'payment_method', 'shop', 'currency', 'customer', 'user', 'integration_token', 'cronjob', 'mail_template', 'document_type', 'newsletter', 'product_export', 'emotion', 'shop_page', 'snippet', 'setting', 'content_type'];
    expect(types.every((type) => recordPage({ type, id: 1, name: null }).right.length === 2)).toBe(true);
  });
});
