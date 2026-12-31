// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Order of the steps and the way to the updater.
import type { AvailableUpdate, SoftwareUpdateState, UpdateCheck, UpdateCheckStatus, UpdateSearchResult } from '../../api/types/software-updates';

/** Results of a search that need an explanation; the others are the normal case. */
const PROBLEMS: readonly UpdateSearchResult[] = ['unreachable', 'signature', 'invalid', 'expired', 'rollback'];

export function searchProblem(result: UpdateSearchResult | null): UpdateSearchResult | null {
  return result !== null && PROBLEMS.includes(result) ? result : null;
}

export function worstStatus(checks: readonly UpdateCheck[]): UpdateCheckStatus {
  return (['error', 'warning', 'unknown'] as const).find((status) => checks.some((check) => check.status === status)) ?? 'ok';
}

export interface Preparation {
  update: AvailableUpdate | null;
  /** Null: not checked yet */
  checks: readonly UpdateCheck[] | null;
  backupDone: boolean;
  restoreKnown: boolean;
  acceptWarnings: boolean;
}

/** What is still missing before the update can be installed; the server checks all of it again. */
export function missingStep({ update, checks, backupDone, restoreKnown, acceptWarnings }: Preparation): 'download' | 'checks' | 'errors' | 'warnings' | 'backup' | null {
  if (update === null || !update.downloaded) {
    return 'download';
  }
  if (checks === null) {
    return 'checks';
  }
  const status = worstStatus(checks);
  if (status === 'error') {
    return 'errors';
  }
  if (status === 'warning' && !acceptWarnings) {
    return 'warnings';
  }

  return backupDone && restoreKnown ? null : 'backup';
}

/**
 * Every server the shop asks as it is set now, each one once.
 */
export function askedHosts({ sourceHost, preReleaseHost, usesPreReleases }: Pick<SoftwareUpdateState, 'sourceHost' | 'preReleaseHost' | 'usesPreReleases'>): string[] {
  return [...new Set([sourceHost, usesPreReleases ? preReleaseHost : null].filter((host) => host !== null))];
}

/**
 * Repeats a step of the server until it is complete. A step without progress ends the loop with an error, so that
 * nothing runs for ever.
 */
export async function runSteps<T extends { complete: boolean }>(step: () => Promise<T>, position: (answer: T) => number, show: (answer: T) => void, stopped: () => boolean): Promise<boolean> {
  let last = -1;
  while (!stopped()) {
    const answer = await step();
    show(answer);
    if (answer.complete) {
      return true;
    }
    if (position(answer) <= last) {
      throw new Error('No progress');
    }
    last = position(answer);
  }

  return false;
}

/**
 * Opens the updater. The code goes by POST, so that it is in no address, history or log of the web server.
 */
export function openUpdater(address: string, accessCode: string): void {
  const form = document.createElement('form');
  form.method = 'post';
  form.action = address;
  form.hidden = true;
  const field = document.createElement('input');
  field.type = 'hidden';
  field.name = 'accessCode';
  field.value = accessCode;
  form.append(field);
  document.body.append(form);
  form.submit();
}
