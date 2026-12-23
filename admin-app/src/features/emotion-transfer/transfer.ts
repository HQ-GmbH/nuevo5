// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Presets and files of shopping worlds: requests of several steps, texts for problems and warnings. Without Vue.
import type { AdminApiClient, Problem } from '../../api/client';
import type { EmotionImport, EmotionPresetDraft, PresetFiles, TransferPlugin, TransferWarning } from '../../api/types/emotion-transfer';
import type { SavedEmotion } from '../../api/types/emotions';
import { archiveProblem } from '../../archive';
import { problemKey } from '../../composables/useSave';

type Translate = (key: string, values?: Record<string, unknown>) => string;
type Api = Pick<AdminApiClient, 'get' | 'post'>;

/** More the problems of these endpoints say than Problem knows */
type TransferProblem = Problem & { media?: string[]; mediaCount?: number; components?: string[]; assets?: string[] };

const PROBLEMS: readonly string[] = ['protected', 'busy', 'closed', 'plugins_missing', 'assets_failed', 'assets_open', 'preset_invalid', 'user_locked', 'size'];
const FILE_PROBLEMS: readonly string[] = ['format', 'asset_invalid'];

/** Text for a refused request: key and values. */
export function transferProblem(problem: Problem): [key: string, values: Record<string, string>] {
  const archive = archiveProblem(problem);
  if (archive !== null) {
    // the general text sends the user to the vendor of a plugin
    return archive[0] === 'archive.unreadable' ? ['emotionTransfer.problem.unreadable', {}] : archive;
  }
  const { plugins = [], components = [], assets = [] } = problem as TransferProblem;
  if (problem.code === 'plugins_missing') {
    return ['emotionTransfer.problem.plugins_missing', { names: [...plugins.map(({ label }) => label), ...components].join(', ') }];
  }
  if (problem.code !== undefined && PROBLEMS.includes(problem.code)) {
    return [`emotionTransfer.problem.${problem.code}`, {}];
  }
  const file = problem.errors?.find(({ field, code }) => field === 'file' && FILE_PROBLEMS.includes(code));

  return file === undefined ? [problemKey(problem), {}] : [`emotionTransfer.problem.${file.code}`, { names: assets.join(', ') }];
}

/** The same for reading: "you may not save" would be wrong there. */
export function loadProblem(problem: Problem): [key: string, values: Record<string, string>] {
  return problem.status === 403 ? ['emotionTransfer.presets.forbidden', {}] : transferProblem(problem);
}

export function missingMedia(problem: Problem): { paths: string[]; count: number } | null {
  const { media = [], mediaCount = media.length } = problem as TransferProblem;

  return problem.code === 'media_missing' ? { paths: media, count: mediaCount } : null;
}

/** In this order; everything else comes with a general text */
const WARNINGS: readonly string[] = [
  'asset_missing', 'reference_missing', 'field_missing', 'field_unsupported', 'reference_removed', 'setting_replaced', 'autofill_sources_missing', 'autofill_sorting_missing', 'autofill_skipped', 'autofill_off',
  'value_invalid', 'characters_removed', 'outside_grid', 'value_missing',
];
/** Settings named by "characters_removed"; everything else there is the name of a shop */
const SETTINGS: readonly string[] = ['name', 'seoTitle', 'seoDescription', 'seoKeywords'];

export interface WarningGroup {
  code: string;
  /** Places or names, one per line */
  items: string[];
}

/** Warnings with the same meaning together, so that a long list stays readable. */
export function warningGroups(warnings: readonly TransferWarning[], t: Translate): WarningGroup[] {
  const groups = new Map<string, WarningGroup>();
  for (const { code, element, component, fields = [], names = [] } of warnings) {
    const known = WARNINGS.includes(code) ? code : 'other';
    const group = groups.get(known) ?? { code: known, items: [] };
    if (element !== undefined) {
      group.items.push(t('emotionTransfer.place', { element, component: component ?? '', fields: fields.join(', ') }).replace(/: $/, ''));
    } else if (known === 'characters_removed') {
      group.items.push(...names.map((name) => (SETTINGS.includes(name) ? t(`emotionTransfer.setting.${name}`) : name)));
    } else if (known.startsWith('autofill_')) {
      group.items.push(...names.filter((name) => name !== ''));
    }
    groups.set(known, group);
  }
  const order = (code: string): number => (WARNINGS.includes(code) ? WARNINGS.indexOf(code) : WARNINGS.length);

  return [...groups.values()].map((group) => ({ ...group, items: [...new Set(group.items)] })).sort((a, b) => order(a.code) - order(b.code));
}

export function missingPlugins(plugins: readonly TransferPlugin[]): TransferPlugin[] {
  return plugins.filter(({ status }) => status !== 'ok');
}

/** Puts the files of a preset into the media manager, element by element, and reads its content. */
export async function presetDraft(api: Api, id: number, progress: (step: PresetFiles) => void = () => undefined): Promise<EmotionPresetDraft> {
  let step: PresetFiles;
  do {
    step = await api.post<PresetFiles>(`/emotion-presets/${id}/assets`);
    progress(step);
  } while (!step.finished);

  return api.get<EmotionPresetDraft>(`/emotion-presets/${id}/draft`);
}

export interface Target {
  name: string;
  landingPage: boolean;
  categoryIds: number[];
  shopIds: number[];
}

/** New inactive shopping world from a preset; without the elements if they have to be completed in the designer first. */
export function presetBody(draft: EmotionPresetDraft, target: Target, withElements = true): Record<string, unknown> {
  return {
    settings: { ...draft.settings, ...target, active: false },
    ...(draft.autofill === null ? {} : { autofill: draft.autofill }),
    elements: withElements ? draft.elements : [],
  };
}

export interface CreatedFromPreset {
  id: number;
  warnings: TransferWarning[];
  /** The server wants more than the preset has, e.g. a link: the designer inserts the elements, and the user completes them */
  open: boolean;
}

export async function createFromPreset(api: Api, draft: EmotionPresetDraft, target: Target): Promise<CreatedFromPreset> {
  let from = draft;
  let open = false;
  for (;;) {
    try {
      const { id, warnings = [] } = await api.post<SavedEmotion>('/emotions', presetBody(from, target, !open));
      return { id, warnings: [...from.warnings, ...(open ? [] : warnings.filter(({ code }) => code !== 'no_shop'))], open };
    } catch (error) {
      const errors = (error as { problem?: Problem }).problem?.errors ?? [];
      const refused = (part: string): boolean => errors.some(({ field }) => field.startsWith(part));
      const incomplete: boolean = refused('elements') && !open;
      const { autofill } = from;
      const unfit = refused('autofill') && autofill !== null;
      if (!errors.every(({ field }) => /^(?:elements|autofill)/.test(field)) || (!incomplete && !unfit)) {
        throw error;
      }
      open ||= incomplete;
      if (unfit) {
        // e.g. articles "of the category of the shopping world" for a landing page: switched off first, then left out
        from = autofill.active
          ? { ...from, autofill: { ...autofill, active: false }, warnings: [...from.warnings, { code: 'autofill_off' }] }
          : { ...from, autofill: null };
      }
    }
  }
}

/** Shop for each translation of a file: the suggested one, each shop only once. */
export function suggestedShops({ translations = [] }: Pick<EmotionImport, 'translations'>): Record<string, number | null> {
  const used = new Set<number>();
  return Object.fromEntries(translations.map(({ key, suggestedShopId }) => {
    const shopId = suggestedShopId !== null && !used.has(suggestedShopId) ? suggestedShopId : null;
    if (shopId !== null) {
      used.add(shopId);
    }
    return [key, shopId];
  }));
}

/** Keys of the translations whose shop is chosen for another one as well */
export function doubleShops(chosen: Readonly<Record<string, number | null>>): string[] {
  return Object.entries(chosen).filter(([key, shopId]) => shopId !== null && Object.entries(chosen).some(([other, id]) => other !== key && id === shopId)).map(([key]) => key);
}

/** Name of the downloaded file: without characters that a file system refuses */
export function exportFileName(name: string): string {
  const clean = [...name].map((sign) => ((sign.codePointAt(0) ?? 0) < 32 || '/\\:*?"<>|%'.includes(sign) ? '-' : sign)).join('').replace(/^[ .-]+|[ .-]+$/g, '').slice(0, 100);

  return `${clean === '' ? 'einkaufswelt' : clean}.zip`;
}

export function saveFile(content: Blob, name: string): void {
  const url = URL.createObjectURL(content);
  const link = document.createElement('a');
  link.href = url;
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  // the browser reads the address after the click
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}
