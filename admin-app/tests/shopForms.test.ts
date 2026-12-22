// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { ShopForm, ShopFormField } from '../src/api/types/forms';
import {
  applySuggestion, changedNames, changeType, fieldBody, fieldState, fieldTitle, formBody, formState, looksLikeEmail, mergeEdit, previewValues, proposedName, renamePlaceholders, starter,
  usesField, variables,
} from '../src/features/forms/forms';

const field = (extra: Partial<ShopFormField> = {}): ShopFormField => ({ id: 1, name: 'email', label: 'E-Mail', type: 'email', class: 'normal', value: '', note: '', errorMessage: '', required: true, position: 1, changed: 'a', ...extra });
const STREET = field({ id: 2, name: 'street;no', label: 'Straße;Nr.', type: 'text2', class: 'strasse;nr' });
const FORM: ShopForm = {
  id: 5, name: 'Kontakt', active: true, email: 'a@example.org', emailSubject: 'Von {sVars.email}', emailTemplate: '{sVars.email}\r\n', text: '<p>{x}</p>', text2: '', metaTitle: '', metaKeywords: '', metaDescription: '',
  shopIds: [2, 1], attributes: { own: null }, fields: [field(), STREET], mailProblems: [], addresses: [], changed: 'x',
};

describe('form', () => {
  it('sends only what was changed', () => {
    const edit = formState(FORM);
    edit.shopIds.reverse();
    edit.attributes.own = '';
    expect(formBody(formState(FORM), edit)).toEqual({});
    edit.active = false;
    edit.shopIds = [1];
    (edit as { metaTitle: string | null }).metaTitle = null;
    edit.emailSubject = 'x';
    expect(formBody(formState(FORM), edit)).toEqual({ active: false, shopIds: [1], emailSubject: 'x' });
    expect(Object.keys(previewValues(edit))).toEqual(['name', 'email', 'emailSubject', 'emailTemplate', 'text', 'text2']);
  });

  it('keeps unsaved input when a field changes, with the new name of its placeholder', () => {
    const edit = { ...formState(FORM), emailTemplate: 'Neu: {sVars.email} {sVars.no}', attributes: { own: 'x' } };
    const next = { ...formState(FORM), emailSubject: 'Von {sVars.mail}', emailTemplate: '{sVars.mail}\r\n' };
    expect(mergeEdit(formState(FORM), edit, next, { email: 'mail' })).toMatchObject({ emailSubject: 'Von {sVars.mail}', emailTemplate: 'Neu: {sVars.mail} {sVars.no}', attributes: { own: 'x' } });
  });
});

describe('placeholders', () => {
  it('follow the names of the inputs', () => {
    expect(renamePlaceholders('{sVars.a}{sVars.b}{sVars.constructor}', { a: 'b', b: 'a' })).toBe('{sVars.b}{sVars.a}{sVars.constructor}');
    expect(changedNames(STREET, { type: 'text2', name: 'road;no' })).toEqual({ street: 'road' });
    expect(changedNames(STREET, { type: 'text', name: 'street' })).toEqual({});
    expect(usesField(['x', '{sVars.no}'], STREET)).toBe(true);
    expect(usesField(['{sVars.now}'], STREET)).toBe(false);
  });

  it('are offered with the labels of the fields', () => {
    const offered = variables([field({ label: 'E-Mail <a href="x">Info</a> &amp; mehr' }), STREET], { fields: 'F', general: 'G', shopName: 'Shop', dateTime: 'Zeit', ip: 'IP' });
    expect(offered.map(({ value, label }) => [value, label])).toEqual([
      ['{sVars.email}', 'E-Mail Info & mehr'], ['{sVars.street}', 'Straße'], ['{sVars.no}', 'Nr.'], ['{sShopname}', 'Shop'], ['{sDateTime}', 'Zeit'], ['{sIP}', 'IP'],
    ]);
    expect(fieldTitle(STREET)).toBe('Straße / Nr.');
    expect(fieldTitle(field({ label: '' }))).toBe('email');
  });

  it('are repaired everywhere in the text', () => {
    expect(applySuggestion('{$sShopname} {$sShopname}', { text: '{$sShopname}', suggestion: '{sShopname}' })).toBe('{sShopname} {sShopname}');
    expect(applySuggestion('{if}', { text: '{if}', suggestion: null })).toBe('{if}');
  });
});

describe('field', () => {
  it('sends the changes of a stored field and what is filled of a new one', () => {
    const edit = fieldState(STREET);
    expect(fieldBody(STREET, edit)).toEqual({});
    edit.labels[1] = 'Hausnummer';
    expect(fieldBody(STREET, edit)).toEqual({ label: 'Straße;Hausnummer' });
    expect(fieldBody(null, { ...fieldState(null), labels: ['Farbe', ''], names: ['farbe', ''], type: 'select', choices: ' rot \n\nblau' })).toEqual({ name: 'farbe', label: 'Farbe', type: 'select', value: 'rot;blau' });
  });

  it('keeps a type of a plugin with its values', () => {
    const special = field({ type: 'plugin', value: 'a;b', class: '' });
    expect(fieldBody(special, fieldState(special))).toEqual({});
  });

  it('adjusts what depends on the type', () => {
    expect(changeType({ ...fieldState(field({ type: 'text' })), value: 'x' }, 'nourl').value).toBe('x');
    expect(changeType({ ...fieldState(field()), value: 'x' }, 'checkbox')).toMatchObject({ value: '1', required: true });
    expect(changeType(fieldState(field()), 'text2').classes).toEqual(['', '']);
    expect(changeType(fieldState(field()), 'hidden').required).toBe(false);
    expect(changeType({ ...fieldState(field({ type: 'text' })), value: 'x' }, 'textarea').value).toBe('x');
  });

  it('gets a technical name the API accepts', () => {
    expect(proposedName('Straße & Hausnummer', [])).toBe('strasse_hausnummer');
    expect(proposedName('<a href="x">Datenschutz</a> gelesen', [])).toBe('datenschutz_gelesen');
    expect(proposedName('E-Mail', ['e_mail', 'E_Mail_2'])).toBe('e_mail_3');
    expect(proposedName('2. Adresse', [])).toBe('feld_2_adresse');
    expect(proposedName('ID', [])).toBe('feld_id');
    expect(proposedName('日本', [])).toBe('feld');
  });

  it('notices a text field for the mail address', () => {
    expect(looksLikeEmail({ type: 'text', labels: ['Deine E-Mail', ''] })).toBe(true);
    expect(looksLikeEmail({ type: 'email', labels: ['E-Mail', ''] })).toBe(false);
    expect(looksLikeEmail({ type: 'text', labels: ['Telefon', ''] })).toBe(false);
  });
});

describe('starter', () => {
  it('uses only placeholders of its own fields', () => {
    for (const kind of ['contact', 'empty'] as const) {
      for (const locale of ['de', 'en']) {
        const { emailSubject, emailTemplate, fields } = starter(kind, locale);
        const names = fields.map((item) => item.name);
        for (const [, name] of `${emailSubject}${emailTemplate}`.matchAll(/\{sVars\.([^}]+)\}/g)) {
          expect(names).toContain(name);
        }
        expect(kind === 'empty' || fields.some((item) => item.type === 'email' && item.required)).toBe(true);
      }
    }
  });
});
