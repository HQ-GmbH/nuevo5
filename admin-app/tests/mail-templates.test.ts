// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
import { describe, expect, it } from 'vitest';
import type { Problem } from '../src/api/client';
import type { MailTemplate, MailTemplateListItem } from '../src/api/types/mail-templates';
import texts from '../src/features/mail-templates/i18n';
import { codeVariables, groupTemplates, hasVariables, invalidValues, previewValues, templateBody, templateState, visibleSelection } from '../src/features/mail-templates/mailTemplates';

const template: MailTemplate = {
  id: 2,
  name: 'sORDER',
  group: 'system',
  label: null,
  fromMail: '{config name=mail}',
  fromName: '',
  subject: 'Your order',
  content: 'Text',
  contentHtml: '<p>Text</p>',
  isHtml: true,
  edited: false,
  nameEditable: false,
  deletable: false,
  attributes: { own_text: 'a', own_flag: null },
  changed: 'h:1',
};
const item = (values: Partial<MailTemplateListItem>): MailTemplateListItem => ({
  id: 1, name: 'x', group: 'user', label: null, subject: '', isHtml: true, edited: false, attachments: 0, deletable: false, ...values,
});

describe('mail template form', () => {
  it('sends only changed fields', () => {
    const stored = templateState(template);
    const edit = templateState(template);
    edit.attributes.own_flag = false;
    expect(templateBody(stored, edit)).toEqual({});
    edit.subject = 'Hello';
    edit.isHtml = false;
    edit.attributes.own_text = '';
    expect(templateBody(stored, edit)).toEqual({ subject: 'Hello', isHtml: false, attributes: { own_text: '' } });
  });

  it('previews texts, but not the name and free text fields', () => {
    expect(previewValues({ name: 'x', subject: 'Hello', isHtml: false, attributes: { a: 'b' } })).toEqual({ subject: 'Hello', isHtml: false });
  });

  it('names the fields that prevent a preview', () => {
    const problem = { title: '', status: 422, errors: [{ field: 'values.subject', code: 'required' }, { field: 'values.subject', code: 'length' }, { field: 'values.other', code: 'unknown' }, { field: 'recipient', code: 'invalid' }] };
    expect(invalidValues(problem as Problem)).toEqual(['subject']);
    expect(invalidValues({ title: '', status: 500 } as Problem)).toEqual([]);
  });

  it('finds variables, but not plain brackets', () => {
    expect(hasVariables('{config name=mail}')).toBe(true);
    expect(hasVariables('Order {$sOrderNumber}')).toBe(true);
    expect(hasVariables('a { b } {}')).toBe(false);
  });
});

describe('list of mail templates', () => {
  const items = [
    item({ id: 1, name: 'own', group: 'user', subject: 'Summer sale' }),
    item({ id: 2, name: 'sORDER', group: 'system', subject: 'Your order' }),
    item({ id: 3, name: 'sORDERSTATEMAIL1', group: 'orderStatus', label: 'In process' }),
  ];
  const names = (entry: MailTemplateListItem) => ({ title: entry.name === 'sORDER' ? 'Order confirmation' : entry.label ?? entry.name, text: '' });

  it('keeps the order of the groups and leaves out empty ones', () => {
    expect(groupTemplates(items, '', names).map(({ group }) => group)).toEqual(['system', 'orderStatus', 'user']);
  });

  it('deletes only marked templates that are visible', () => {
    const own = [item({ id: 1, name: 'summer', deletable: true }), item({ id: 2, name: 'winter', deletable: true }), item({ id: 3, name: 'sORDER', group: 'system' })];
    const chosen = (search: string) => visibleSelection(groupTemplates(own, search, names), [1, 2, 3]).map(({ id }) => id);
    expect(chosen('')).toEqual([1, 2]);
    expect(chosen('winter')).toEqual([2]);
  });

  it('searches readable names, technical names and subjects', () => {
    const found = (search: string) => groupTemplates(items, search, names).flatMap((group) => group.items.map(({ id }) => id));
    expect(found('confirmation order')).toEqual([2]);
    expect(found('sorderstate')).toEqual([3]);
    expect(found('SUMMER')).toEqual([1]);
    expect(found('nothing')).toEqual([]);
  });
});

describe('variables of mail templates', () => {
  it('shows an example and names lists', () => {
    expect(codeVariables([
      { path: 'items', kind: 'list', example: '', insert: '{foreach}', group: 'items' },
      { path: 'items[].name', kind: 'value', example: 'Article', insert: '{$item.name}', group: 'items' },
    ], (group) => group.toUpperCase(), (path) => `list ${path}`)).toEqual([
      { value: '{foreach}', label: 'list items', group: 'ITEMS' },
      { value: '{$item.name}', label: 'items.name: Article', group: 'ITEMS' },
    ]);
  });

  it('explains every template in both languages', () => {
    for (const locale of ['de', 'en'] as const) {
      for (const [name, text] of Object.entries(texts[locale].mailTemplates.template)) {
        expect(text.text, `${locale} ${name}`).toMatch(/\.$/);
      }
    }
  });
});
