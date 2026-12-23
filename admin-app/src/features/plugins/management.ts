// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Actions on plugins: requests, what the user is asked before, and the text for every failure. A plugin runs its own code
// in these requests and can end them; then the emergency functions (/plugin-rescue) still work.
import { computed, type ComputedRef, ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { ApiError, type Problem } from '../../api/client';
import type { PluginActionResult, PluginDetails, PluginTrial, PluginUpload } from '../../api/types/plugins';
import { archiveProblem } from '../../archive';
import { askToClearCaches } from '../../clearCaches';
import { useConfirm } from '../../composables/confirm';
import { type ProblemText, problemKey } from '../../composables/useSave';
import { pageIsDirty } from '../../dirtyPages';
import { scriptsChanged } from '../../extensions/list';
import { reloadBackend, windowStorage } from '../../extensions/state';
import { useSessionStore } from '../../stores/session';

export type PluginAction = 'install' | 'uninstall' | 'activate' | 'deactivate' | 'update';

export interface PluginMessage {
  type: 'success' | 'warning' | 'error';
  text: string;
  /** Message of the plugin itself, plain text */
  detail?: string | null;
  /** Plugin that ended the request: the page offers to switch it off */
  rescue?: string;
  /** Switching off does not help, but the emergency page does */
  rescuePage?: boolean;
  /** Themes of the plugin: what the user should know about them, with a link to the theme manager */
  themes?: 'registered' | 'after_activation' | 'failed';
  /** The server could not try the plugin beforehand */
  untested?: boolean;
}

/** Codes with an own text, see managementTexts.ts */
const CODES = new Set([
  'already_installed', 'busy', 'cannot_keep_data', 'checks_failed', 'core_plugin', 'files_missing', 'installed', 'invalid_name', 'no_plugin',
  'no_update', 'not_installed', 'not_one_folder', 'not_supported', 'not_writable', 'not_zip', 'other_plugin', 'plugin_failed', 'plugin_load_failed', 'size', 'source_failed', 'upload_disabled', 'warnings',
]);

/** True if the shop could not finish the request at all. */
export function isAborted(problem: Problem): boolean {
  return problem.code === 'plugin_aborted' || (problem.status >= 500 && problem.code === undefined);
}

export function pluginProblemText(problem: Problem): ProblemText {
  const archive = archiveProblem(problem);
  if (archive !== null) {
    return archive;
  }
  if (problem.code === 'theme_in_use') {
    const { usedBy, childNames } = problem as Problem & { usedBy?: Array<{ shopName: string }>; childNames?: string[] };

    return ['pluginProblem.theme_in_use', { names: [...(usedBy ?? []).map((use) => use.shopName), ...(childNames ?? [])].join(', ') }];
  }
  if (problem.code !== undefined && CODES.has(problem.code)) {
    return `pluginProblem.${problem.code}`;
  }
  if (isAborted(problem)) {
    return 'pluginProblem.plugin_aborted';
  }

  return problem.status === 413 ? 'pluginProblem.size' : problemKey(problem);
}

/** Path of the request for an action, after which $name is a plugin of the shop. */
export function actionPath(name: string, action: PluginAction): string {
  return `/plugins/${encodeURIComponent(name)}/${action}`;
}

/** Whether uninstalling and installing again keeps the data of the plugin. */
export function reinstallSteps(plugin: Pick<PluginDetails, 'active' | 'can'>): Array<{ action: PluginAction; body?: Record<string, boolean> }> {
  return [
    // Other plugins only miss this one for a moment
    { action: 'uninstall', body: { keepData: plugin.can.keepData, force: true } },
    { action: 'install' },
    ...(plugin.active ? [{ action: 'activate' as const }] : []),
  ];
}

/** What to do with the files of an upload: a new plugin, an update of an installed one, or only other files. */
export function nextStep(upload: Pick<PluginUpload, 'installed' | 'installedVersion' | 'version'>, details: Pick<PluginDetails, 'can'>): 'install' | 'update' | null {
  if (!upload.installed) {
    return details.can.install ? 'install' : null;
  }

  return details.can.update ? 'update' : null;
}

/**
 * Whether the server can try a plugin before it is switched on or updated, to be called in setup(). $check asks the server
 * and returns the warning for the question beforehand; undefined: it can, or it did not answer.
 */
export function usePluginTrial(): { warning: ComputedRef<string | undefined>; check: () => Promise<string | undefined> } {
  const { t, te } = useI18n();
  const session = useSessionStore();
  const trial = ref<PluginTrial | null>(null);
  const warning = computed(() => {
    if (trial.value?.possible !== false) {
      return undefined;
    }
    const reason = `pluginTrial.reason.${trial.value.reason}`;

    return `${t('pluginTrial.warning', { reason: te(reason) ? t(reason) : t('pluginTrial.reason.other') })} ${t(session.can('systeminfo', 'read') ? 'pluginTrial.help' : 'pluginTrial.helpOther')}`;
  });

  async function check(): Promise<string | undefined> {
    trial.value = await session.api().get<PluginTrial>('/plugin-load-check').catch(() => null);

    return warning.value;
  }

  return { warning, check };
}

/** Ignores a second click while the first one still waits for the server, else the same question would open twice. */
export function oneAtATime(): (action: () => Promise<void>) => () => Promise<void> {
  let isRunning = false;

  return (action) => async () => {
    if (isRunning) {
      return;
    }
    isRunning = true;
    try {
      await action();
    } finally {
      isRunning = false;
    }
  };
}

/** The message has to survive if the page is loaded anew because of other scripts of plugins. */
const KEPT_MESSAGE = 'nuevo5.plugins.message';

/** Message of an action after which the page $path was loaded anew. Shown once. */
export function keptMessage(path: string): PluginMessage | null {
  const stored = windowStorage.get(KEPT_MESSAGE);
  windowStorage.remove(KEPT_MESSAGE);
  try {
    const value = JSON.parse(stored ?? 'null') as { path: string; message: PluginMessage } | null;
    return value !== null && value.path === path && typeof value.message?.text === 'string' ? value.message : null;
  } catch {
    return null;
  }
}

/** To be called in setup(). */
export function usePluginActions(): {
  busy: Ref<string | null>;
  message: Ref<PluginMessage | null>;
  run: <T>(name: string, action: () => Promise<T>, plugin?: string) => Promise<T | null>;
  fail: (error: unknown, plugin?: string, switchingOff?: boolean) => void;
  finish: (results: PluginActionResult[], text: string, reload?: boolean) => Promise<void>;
  /** Loads the page anew if the action changed the scripts of plugins; false: not necessary, or the user stays */
  reloadIfNeeded: () => Promise<boolean>;
  switchOff: (name: string) => Promise<void>;
} {
  const { t } = useI18n();
  const session = useSessionStore();
  /** Name of the running action */
  const busy = ref<string | null>(null);
  const route = useRoute();
  const ask = useConfirm();
  const message = ref<PluginMessage | null>(keptMessage(route.path));

  /** A plugin that refuses to be switched off can still be switched off without its code. */
  function fail(error: unknown, plugin?: string, switchingOff = false): void {
    const problem: Problem = error instanceof ApiError ? error.problem : { type: 'about:blank', title: 'Error', status: 500 };
    const key = pluginProblemText(problem);
    const name = problem.plugin ?? plugin;
    message.value = {
      type: 'error',
      text: typeof key === 'string' ? t(key) : t(...key),
      detail: problem.reason ?? null,
      ...((isAborted(problem) || (switchingOff && problem.code === 'plugin_failed')) && name ? { rescue: name } : {}),
    };
  }

  /** Null if it failed; the message then says why. */
  async function run<T>(name: string, action: () => Promise<T>, plugin?: string): Promise<T | null> {
    if (busy.value !== null) {
      return null;
    }
    busy.value = name;
    message.value = null;
    try {
      return await action();
    } catch (error) {
      fail(error, plugin, name === 'deactivate');
      return null;
    } finally {
      busy.value = null;
    }
  }

  /** Message of the plugin, new menu, question about the caches the plugin named. $reload: false if more follows. */
  async function finish(results: PluginActionResult[], text: string, reload = true): Promise<void> {
    // The last action counts: installing alone says "after the activation"
    const themes = results.at(-1)?.themes ?? undefined;
    const untested = results.some((result) => result.loadCheck === 'skipped');
    message.value = {
      type: themes === 'failed' || untested ? 'warning' : 'success',
      text,
      detail: results.map((result) => result.message).filter((part) => part !== null).join('\n\n') || null,
      ...(themes ? { themes } : {}),
      ...(untested ? { untested } : {}),
    };
    await session.loadMenu().catch(() => undefined);
    const caches = [...new Set(results.flatMap((result) => result.caches))];
    if (caches.length > 0) {
      await askToClearCaches(caches);
    }
    if (reload) {
      await reloadIfNeeded();
    }
  }

  async function reloadIfNeeded(): Promise<boolean> {
    if (!await scriptsChanged()) {
      return false;
    }
    if (pageIsDirty.value && !await ask({ title: t('extensions.reloadTitle'), text: t('extensions.reloadText'), confirmLabel: t('extensions.reloadPage'), danger: true })) {
      // the frame keeps saying that plugins have changed
      return false;
    }
    if (message.value !== null) {
      windowStorage.set(KEPT_MESSAGE, JSON.stringify({ path: route.path, message: message.value }));
    }
    reloadBackend();
    return true;
  }

  async function switchOff(name: string): Promise<void> {
    await run('rescue', async () => {
      await session.api().post(`/plugin-rescue/${encodeURIComponent(name)}/deactivate`);
      message.value = { type: 'success', text: t('pluginRescue.switchedOff', { name }) };
    });
  }

  return { busy, message, run, fail, finish, reloadIfNeeded, switchOff };
}
