// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
//
// Background processing of the runs (mass editing, import, export): the server works on a run handed to the
// background (cron job or console worker); the page only loads the run again and again to show the progress.

/** Fields every run of the background processing has. */
export interface BackgroundRunFields {
  /** The background worker continues the run */
  background: boolean;
  /** Why the worker stopped the run (e.g. "operations_invalid", "error", "stalled", "aborted") */
  backgroundError: string | null;
}

/** GET /background-runs/status */
export interface BackgroundWorkerStatus {
  lastStartedAt: string | null;
  lastFinishedAt: string | null;
  via: 'cron' | 'console' | null;
  pending: number;
  /** Runs wait and no worker has worked for staleSeconds */
  stale: boolean;
  staleSeconds: number;
}

/** Milliseconds between two loads of a run while it runs in the background. */
export const POLL_MS = 1500;

export function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

/**
 * Loads the run again and again (every POLL_MS) until it is done, leaves the background (paused, stopped by the
 * worker) or stopped() answers true (e.g. the dialog was closed; the run goes on on the server).
 */
export async function watchRun<T extends BackgroundRunFields>(
  first: T,
  load: (run: T) => Promise<T>,
  update: (run: T) => void,
  done: (run: T) => boolean,
  stopped: () => boolean,
  wait: (ms: number) => Promise<void> = sleep,
): Promise<T> {
  let run = first;
  while (run.background && !done(run) && !stopped()) {
    await wait(POLL_MS);
    if (stopped()) {
      break;
    }
    run = await load(run);
    update(run);
  }
  return run;
}

/** Key of the text for the reason why the worker stopped a run. */
export function backgroundErrorKey(code: string | null, known: (key: string) => boolean): string | null {
  if (code === null) {
    return null;
  }
  const key = `backgroundRuns.errors.${code}`;
  return known(key) ? key : 'backgroundRuns.errors.error';
}
