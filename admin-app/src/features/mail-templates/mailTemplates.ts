// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Functions of the mail template pages, without Vue (tests/mail-templates.test.ts)
import type { Problem } from '../../api/client';
import type { FieldValue } from '../../api/types/common';
import type { MailTemplate, MailTemplateGroup, MailTemplateListItem, MailTemplateVariable } from '../../api/types/mail-templates';
import type { CodeVariable } from '../../code';

export const GROUPS: readonly MailTemplateGroup[] = ['system', 'orderStatus', 'paymentStatus', 'document', 'user'];

export const TEXT_FIELDS = ['fromMail', 'fromName', 'subject', 'content', 'contentHtml'] as const;

export const LIMITS = { short: 255, text: 1_000_000 } as const;

export interface MailTemplateEdit {
  name: string;
  fromMail: string;
  fromName: string;
  subject: string;
  content: string;
  contentHtml: string;
  isHtml: boolean;
  attributes: Record<string, FieldValue>;
}

export type MailTemplateBody = Partial<MailTemplateEdit> & { ignoreTemplateErrors?: boolean };

export function templateState(template: MailTemplate | null): MailTemplateEdit {
  return {
    name: template?.name ?? '',
    fromMail: template?.fromMail ?? '',
    fromName: template?.fromName ?? '',
    subject: template?.subject ?? '',
    content: template?.content ?? '',
    contentHtml: template?.contentHtml ?? '',
    isHtml: template?.isHtml ?? false,
    attributes: { ...template?.attributes },
  };
}

/** Only the changed fields, so that nobody else's change of another field is overwritten. */
export function templateBody(stored: MailTemplateEdit, edit: MailTemplateEdit): MailTemplateBody {
  const body: MailTemplateBody = {};
  if (edit.name !== stored.name) {
    body.name = edit.name;
  }
  if (edit.isHtml !== stored.isHtml) {
    body.isHtml = edit.isHtml;
  }
  for (const field of TEXT_FIELDS) {
    if (edit[field] !== stored[field]) {
      body[field] = edit[field];
    }
  }
  const attributes = Object.entries(edit.attributes)
    .filter(([name, value]) => !same(value, stored.attributes[name]));
  if (attributes.length > 0) {
    body.attributes = Object.fromEntries(attributes);
  }

  return body;
}

/** An empty input, a switch that is off and a missing value are the same. */
function same(value: FieldValue | undefined, stored: FieldValue | undefined): boolean {
  const empty = (item: FieldValue | undefined): boolean => item === undefined || item === null || item === '' || item === false || (Array.isArray(item) && item.length === 0);

  return (empty(value) && empty(stored)) || JSON.stringify(value) === JSON.stringify(stored);
}

/** What the preview needs of the changed fields: everything but the name and the free text fields. */
export function previewValues(body: MailTemplateBody): Record<string, string | boolean> {
  return Object.fromEntries(Object.entries(body).filter(([field]) => field === 'isHtml' || (TEXT_FIELDS as readonly string[]).includes(field))) as Record<string, string | boolean>;
}

export interface MailTemplateNames {
  title: string;
  /** When the mail is sent */
  text: string;
}

/** Groups with their templates; the search looks at everything the list shows. Empty groups are left out. */
export function groupTemplates(
  items: readonly MailTemplateListItem[],
  search: string,
  names: (item: MailTemplateListItem) => MailTemplateNames,
): Array<{ group: MailTemplateGroup; items: MailTemplateListItem[] }> {
  const words = search.toLocaleLowerCase().split(/\s+/).filter((word) => word !== '');
  const found = items.filter((item) => {
    const { title, text } = names(item);
    const content = `${title} ${text} ${item.name} ${item.subject}`.toLocaleLowerCase();

    return words.every((word) => content.includes(word));
  });

  return GROUPS.map((group) => ({ group, items: found.filter((item) => item.group === group) })).filter(({ items: list }) => list.length > 0);
}

/** Marked templates the list shows: the search may hide some, and nobody should delete what is not visible. */
export function visibleSelection(groups: ReadonlyArray<{ items: readonly MailTemplateListItem[] }>, selected: readonly number[]): MailTemplateListItem[] {
  return groups.flatMap(({ items }) => items.filter((item) => item.deletable && selected.includes(item.id)));
}

/** Fields of the form that keep the server from making a preview or a test mail. */
export function invalidValues(problem: Problem): string[] {
  const fields = (problem.errors ?? []).filter(({ field }) => field.startsWith('values.')).map(({ field }) => field.slice('values.'.length));

  return [...new Set(fields)].filter((field) => field === 'isHtml' || (TEXT_FIELDS as readonly string[]).includes(field));
}

/** Variables for CodeField: readable name with the example, below the name of the variable. */
export function codeVariables(variables: readonly MailTemplateVariable[], groupName: (group: string) => string, listName: (path: string) => string): CodeVariable[] {
  return variables.map((variable) => {
    const name = variable.kind === 'list' ? listName(variable.path) : variable.path.replace(/\[\]/g, '');

    return {
      value: variable.insert,
      label: variable.example === '' ? name : `${name}: ${variable.example}`,
      group: groupName(variable.group),
    };
  });
}

/** The field contains a variable, so what is sent differs from what is entered. */
export function hasVariables(text: string): boolean {
  return /\{[^\s{}]/.test(text);
}
