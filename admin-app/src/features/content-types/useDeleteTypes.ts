// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Deleting content types with all their entries: looks up the numbers and usages, asks for each type with its name, and
// deletes. Types that others link to are tried again after the others, as one of those may be going as well.
import { ref, type Ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError, type Problem } from '../../api/client';
import type { ContentTypeDeletePreview, ContentTypeNotices } from '../../api/types/content-types';
import { useConfirm } from '../../composables/confirm';
import { problemKey, type SaveMessage } from '../../composables/useSave';
import { formatNumber } from '../../format';
import { useSessionStore } from '../../stores/session';

export function useDeleteTypes(): {
  deleting: Ref<boolean>;
  message: Ref<SaveMessage | null>;
  remove: (names: readonly string[]) => Promise<string[]>;
} {
  const { t, te, locale } = useI18n();
  const session = useSessionStore();
  const ask = useConfirm();
  const deleting = ref(false);
  const message = ref<SaveMessage | null>(null);

  function problemText(problem: Problem): string {
    const key = `contentTypes.problem.${problem.code ?? ''}`;
    return te(key) ? t(key) : t(problemKey(problem));
  }

  async function removeOne(preview: ContentTypeDeletePreview): Promise<ContentTypeNotices | null> {
    const count = (value: number): string => formatNumber(value, undefined, locale.value);
    const texts = [t('contentTypes.delete.entries', { count: count(preview.entries) }, preview.entries)];
    if (preview.translations > 0) {
      texts.push(t('contentTypes.delete.translations', { count: count(preview.translations) }, preview.translations));
    }
    texts.push(t('contentTypes.delete.more'), t('contentTypes.change.final'), t('contentTypes.change.backup'));
    const confirmed = await ask({
      title: t('contentTypes.delete.title', { name: preview.label }),
      text: texts.join(' '),
      confirmLabel: t('contentTypes.delete.confirm'),
      danger: true,
      usages: preview.usages,
      requireText: preview.label.trim(),
    });

    return confirmed
      ? (await session.api().delete<{ notices: ContentTypeNotices }>(`/content-types/${encodeURIComponent(preview.name)}?confirm=${encodeURIComponent(preview.confirm)}`)).notices
      : null;
  }

  /** Names of the deleted types */
  async function remove(names: readonly string[]): Promise<string[]> {
    const deleted: string[] = [];
    let open = [...names];
    let warn = false;
    deleting.value = true;
    message.value = null;
    try {
      while (open.length > 0) {
        const later: ContentTypeDeletePreview[] = [];
        const before = deleted.length;
        for (const name of open) {
          const preview = await session.api().get<ContentTypeDeletePreview>(`/content-types/${encodeURIComponent(name)}/delete-preview`);
          if (!preview.forceable) {
            later.push(preview);
            continue;
          }
          const notices = await removeOne(preview);
          if (notices === null) {
            // "Cancel" stops everything that is left
            return deleted;
          }
          deleted.push(name);
          warn ||= !notices.cachesCleared || !notices.cleanedUp;
        }
        const [blocked] = later;
        if (blocked !== undefined && deleted.length === before) {
          await ask({ title: t('contentTypes.delete.blocked', { name: blocked.label }), text: t('contentTypes.delete.blockedText'), confirmLabel: '', usages: blocked.usages, blocked: true });
          return deleted;
        }
        open = later.map((preview) => preview.name);
      }
    } catch (error) {
      if (!(error instanceof ApiError)) {
        throw error;
      }
      message.value = { type: 'error', text: problemText(error.problem) };
    } finally {
      deleting.value = false;
      if (deleted.length > 0) {
        message.value ??= warn
          ? { type: 'warning', text: t('contentTypes.delete.doneWarning', deleted.length) }
          : { type: 'success', text: t('contentTypes.delete.done', deleted.length) };
        // The entries of the deleted types leave the menu
        void session.loadMenu().catch(() => undefined);
      }
    }
    return deleted;
  }

  return { deleting, message, remove };
}
