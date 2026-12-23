// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { RolePrivilege, RoleResource } from '../src/api/types/users-roles';
import { add, AREAS, buildCatalog, changes, type Choice, groupAreas, has, isPowerful, notGrantable, readable, remove, sameChoice, setWhole, storedChoice } from '../src/features/users-roles/privileges';
import texts from '../src/features/users-roles/i18nPrivileges';
import { accessProblemKey, changedInput, fieldErrorKeys, languageName, passwordsDiffer, passwordStrength, randomPassword, roleFilter } from '../src/features/users-roles/usersRoles';

const right = (id: number, name: string, more: Partial<RolePrivilege> = {}): RolePrivilege => ({ id, name, label: null, requires: [], granted: false, inherited: false, grantable: true, ...more });
const area = (id: number, name: string, privileges: RolePrivilege[], more: Partial<RoleResource> = {}): RoleResource => ({ id, name, plugin: null, label: null, granted: false, inherited: false, grantable: true, privileges, ...more });

const RESOURCES = [
  area(1, 'article', [right(11, 'read'), right(12, 'save', { requires: [11] }), right(13, 'delete', { requires: [11] })]),
  area(2, 'articlelist', [right(21, 'read', { requires: [11] }), right(22, 'import', { requires: [21, 12] })]),
  area(3, 'usermanager', [right(31, 'read', { grantable: false }), right(32, 'update', { requires: [31] })], { grantable: false }),
  area(4, 'order', [right(41, 'read', { inherited: true }), right(42, 'update', { requires: [41] })]),
  area(5, 'my_Plugin', [right(51, 'doSomething')], { plugin: 'Mein Plugin' }),
];
const catalog = buildCatalog(RESOURCES);
const NONE: Choice = { resources: new Set(), privileges: new Set() };
const sorted = (ids: Iterable<number>): number[] => [...ids].sort((a, b) => a - b);

describe('rights of a role', () => {
  it('adds the rights a chosen one needs, over several steps', () => {
    const step = add(catalog, NONE, [22]);
    expect(sorted(step.privileges)).toEqual([11, 12, 21, 22]);
    expect(sorted(step.also)).toEqual([11, 12, 21]);
    expect(add(catalog, step, [21]).also).toEqual([]);
  });

  it('does not store inherited rights again', () => {
    expect(sorted(add(catalog, NONE, [42]).privileges)).toEqual([42]);
    expect(has(catalog, NONE, 41)).toBe(true);
  });

  it('takes away the rights that need a removed one', () => {
    const step = remove(catalog, add(catalog, NONE, [22, 13]), [12]);
    expect(sorted(step.privileges)).toEqual([11, 13, 21]);
    expect(step.also).toEqual([22]);
    expect(sorted(remove(catalog, add(catalog, NONE, [22, 13]), [11]).privileges)).toEqual([]);
  });

  it('gives whole areas and turns them into single rights', () => {
    const whole = setWhole(catalog, add(catalog, NONE, [21]), 2, true);
    expect(sorted(whole.resources)).toEqual([2]);
    expect(sorted(whole.privileges)).toEqual([11, 12]);
    expect(whole.also).toEqual([12]);
    const single = setWhole(catalog, whole, 2, false);
    expect(sorted(single.resources)).toEqual([]);
    expect(sorted(single.privileges)).toEqual([11, 12, 21, 22]);
    // a right the whole area needs is gone: the rest of the area stays as single rights
    const without = remove(catalog, whole, [12]);
    expect(sorted(without.resources)).toEqual([]);
    expect(sorted(without.privileges)).toEqual([11, 21]);
    expect(without.also).toEqual([22]);
  });

  it('finds rights the user cannot give, also needed ones', () => {
    expect(notGrantable(catalog, NONE, [32])).toEqual([31]);
    expect(notGrantable(catalog, NONE, [22])).toEqual([]);
    expect(notGrantable(catalog, { ...NONE, privileges: new Set([31]) }, [32])).toEqual([]);
  });

  it('lists the changes by area', () => {
    const before: Choice = { resources: new Set([1]), privileges: new Set([51]) };
    const now: Choice = { resources: new Set([5]), privileges: new Set([11]) };
    expect(changes(catalog, before, now).map((change) => [change.resource.id, change.whole, change.added.map((item) => item.id), change.removed.map((item) => item.id)])).toEqual([
      [1, 'removed', [], [12, 13]],
      [5, 'added', [], []],
    ]);
    expect(changes(catalog, before, before)).toEqual([]);
  });

  it('starts with the stored rights', () => {
    const stored = storedChoice([area(1, 'a', [right(11, 'read', { granted: true }), right(12, 'x')]), area(2, 'b', [], { granted: true })]);
    expect([sorted(stored.resources), sorted(stored.privileges)]).toEqual([[2], [11]]);
    expect(sameChoice(stored, { resources: new Set([2]), privileges: new Set([11]) })).toBe(true);
    expect(sameChoice(stored, NONE)).toBe(false);
  });

  it('groups the areas; unknown ones come at the end', () => {
    const groups = groupAreas(RESOURCES, (resource) => resource.name);
    expect(groups.map((entry) => [entry.group, entry.resources.map((resource) => resource.name)])).toEqual([
      ['products', ['article', 'articlelist']], ['sales', ['order']], ['system', ['usermanager']], ['other', ['my_Plugin']],
    ]);
  });

  it('has a name and an explanation for every area of the shop', () => {
    const names = Object.values(AREAS).flat();
    expect(new Set(names).size).toBe(names.length);
    for (const { rights } of [texts.de, texts.en]) {
      expect(Object.keys(rights.area).sort()).toEqual([...names].sort());
    }
  });

  it('names unknown rights readably and knows the far-reaching ones', () => {
    expect(readable('doSomething')).toBe('Do something');
    expect(readable('my_plugin-area')).toBe('My plugin area');
    expect(isPowerful('usermanager', 'update')).toBe(true);
    expect(isPowerful('usermanager', 'read')).toBe(false);
  });
});

describe('users and passwords', () => {
  it('rates passwords', () => {
    expect(passwordStrength('kurz', 8)).toBe(0);
    expect(passwordStrength('aaaaaaaaaaaaaaaaaaaa', 8)).toBe(1);
    expect(passwordStrength('MeinPasswort2026!', 8)).toBe(1);
    expect(passwordStrength('erika.muster-2026-x', 8, 'Erika')).toBe(1);
    expect(passwordStrength('vogelhaus', 8)).toBe(1);
    expect(passwordStrength('vogelhausdach', 8)).toBe(2);
    expect(passwordStrength('vogel haus dach regen', 8)).toBe(3);
  });

  it('compares the repetition only with an entered password', () => {
    expect(passwordsDiffer('geheim-1', 'geheim-2')).toBe(true);
    expect(passwordsDiffer('geheim-1', 'geheim-1')).toBe(false);
    // password cleared again: the field for the repetition is hidden and must not block saving
    expect(passwordsDiffer('', 'geheim-1')).toBe(false);
  });

  it('suggests strong passwords', () => {
    const password = randomPassword();
    expect(password).toHaveLength(20);
    expect(password).not.toBe(randomPassword());
    expect(password).toMatch(/^[a-zA-Z2-9\-_+=!?]+$/);
  });

  it('names languages in the language of the page', () => {
    expect(languageName('de_DE', 'de')).toContain('Deutsch');
    expect(languageName('de_DE', 'en')).toContain('German');
    expect(languageName('x', 'de', 'Fallback')).toBe('Fallback');
    expect(languageName(null, 'de')).toBe('–');
  });

  it('sends only changed fields', () => {
    expect(changedInput({ name: 'a', active: true, attributes: { x: 1 } }, { name: 'b', active: true, attributes: { x: 1 } })).toEqual({ name: 'b' });
    expect(changedInput({ attributes: { x: 1 } }, { attributes: { x: 2 } })).toEqual({ attributes: { x: 2 } });
  });

  it('has own texts for the codes of the API', () => {
    expect(accessProblemKey({ type: '', title: '', status: 409, code: 'last_admin' })).toBe('access.problem.lastAdmin');
    expect(accessProblemKey({ type: '', title: '', status: 409, code: 'toString' })).toBeNull();
    expect(fieldErrorKeys([{ field: 'username', code: 'taken' }, { field: 'name', code: 'length' }], 'username')).toEqual(['access.error.usernameTaken']);
    expect(fieldErrorKeys([{ field: 'name', code: 'length' }], 'name')).toEqual(['form.error.length']);
  });

  it('narrows the list to a role', () => {
    expect(roleFilter(null)).toEqual({});
    expect(roleFilter(3)).toEqual({ roleId: { eq: 3 } });
  });
});
