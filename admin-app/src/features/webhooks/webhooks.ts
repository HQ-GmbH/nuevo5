// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Webhooks (docs/backend/webhooks.md): state, form and names of the events.
import type { IntegrationToken } from '../../api/types/integration-tokens';
import type { Webhook, WebhookDetail, WebhookEventType } from '../../api/types/webhooks';

/** Entries one request may send again */
export const MAX_RESEND = 500;

export type WebhookState = 'on' | 'failing' | 'paused' | 'off' | 'disabled';

/** The worst comes first: a webhook the shop has switched off is not the same as one a user has switched off. */
export function webhookState(webhook: Pick<Webhook, 'active' | 'disabledReason' | 'pausedUntil' | 'failures'>, now: Date = new Date()): WebhookState {
  if (!webhook.active) {
    return webhook.disabledReason !== null ? 'disabled' : 'off';
  }
  if (webhook.pausedUntil !== null && new Date(webhook.pausedUntil).getTime() > now.getTime()) {
    return 'paused';
  }

  return webhook.failures > 0 ? 'failing' : 'on';
}

export interface WebhookEdit {
  name: string;
  url: string;
  events: string[];
  ignoreTokenId: number | null;
  active: boolean;
}

export function webhookEdit(webhook: WebhookDetail | null): WebhookEdit {
  return webhook === null
    ? { name: '', url: '', events: [], ignoreTokenId: null, active: true }
    : { name: webhook.name, url: webhook.url, events: [...webhook.events], ignoreTokenId: webhook.ignoreTokenId, active: webhook.active };
}

/** What is sent. Sorted events, so that ticking one off and on again is no change. */
export function webhookBody(edit: WebhookEdit): WebhookEdit {
  return { ...edit, name: edit.name.trim(), url: edit.url.trim(), events: [...edit.events].sort() };
}

/** Events by the kind of record, in the order of the API */
export function eventGroups(types: readonly WebhookEventType[]): Array<{ entity: string; types: WebhookEventType[] }> {
  const groups = new Map<string, WebhookEventType[]>();
  for (const type of types) {
    groups.set(type.entity, [...(groups.get(type.entity) ?? []), type]);
  }

  return [...groups].map(([entity, items]) => ({ entity, types: items }));
}

/** Tokens to choose from: those still valid, and the chosen one in any case. */
export function tokenChoices(tokens: readonly IntegrationToken[], chosen: number | null, now: Date = new Date()): IntegrationToken[] {
  return tokens.filter((token) => token.id === chosen || (token.revokedAt === null && (token.expiresAt === null || new Date(token.expiresAt).getTime() > now.getTime())));
}
