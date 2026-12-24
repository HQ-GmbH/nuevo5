// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
/** Entry of GET /v1/webhooks (schema Webhook). */
export interface Webhook {
  id: number;
  name: string;
  /** Host of the address; the rest may contain a key and is only in the record */
  host: string;
  events: string[];
  ignoreTokenId: number | null;
  active: boolean;
  /** Why the shop has switched it off itself */
  disabledReason: 'failing' | 'gone' | null;
  /** Failed attempts in a row */
  failures: number;
  failingSince: string | null;
  pausedUntil: string | null;
  /** Waiting messages */
  open: number;
  createdAt: string;
  changedAt: string;
}

/** GET /v1/webhooks/{id} (schema WebhookDetail) */
export interface WebhookDetail extends Webhook {
  url: string;
  previousSecretUntil: string | null;
  changed: string;
}

/** Answer of POST /v1/webhooks: besides POST /v1/webhooks/{id}/secret the only one with the secret */
export interface CreatedWebhook {
  id: number;
  secret: string;
}

/** Answer of POST /v1/webhooks/{id}/secret */
export interface RenewedSecret {
  secret: string;
  previousSecretUntil: string | null;
}

export interface WebhookSettings {
  enabled: boolean;
  /** false if config.php forbids webhooks */
  allowed: boolean;
  changed: string;
}

export interface WebhookEventType {
  type: string;
  entity: string;
  label: string;
}

/** Answer of POST /v1/webhooks/{id}/test */
export interface WebhookTestResult {
  delivered: boolean;
  status: number | null;
  durationMs: number;
  error: string | null;
}

/** Entry of GET /v1/webhook-deliveries (schema WebhookDelivery). */
export interface WebhookDelivery {
  id: number;
  webhookId: number;
  webhook: string;
  type: string;
  recordIds: number[];
  fields: string[];
  messageId: string | null;
  status: 'open' | 'done' | 'failed';
  attempts: number;
  nextAttemptAt: string | null;
  responseStatus: number | null;
  durationMs: number | null;
  error: string | null;
  createdAt: string;
  finishedAt: string | null;
}
