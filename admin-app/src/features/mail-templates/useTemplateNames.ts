// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Readable names of the templates in the language of the user, for list and detail page.
import { useI18n } from 'vue-i18n';
import type { MailTemplate, MailTemplateListItem } from '../../api/types/mail-templates';
import type { MailTemplateNames } from './mailTemplates';

export function useTemplateNames(): (item: Pick<MailTemplate | MailTemplateListItem, 'name' | 'label' | 'group'>) => MailTemplateNames {
  const { t, te } = useI18n();

  return ({ name, label, group }) => {
    const [, customerGroup, decision] = /^sCUSTOMERGROUP(.+)(ACCEPTED|REJECTED)$/.exec(name) ?? [];
    if (customerGroup !== undefined) {
      const key = decision === 'ACCEPTED' ? 'accepted' : 'rejected';

      return { title: t(`mailTemplates.customerGroup.${key}.title`, { key: customerGroup }), text: t(`mailTemplates.customerGroup.${key}.text`) };
    }
    const known = /^\w+$/.test(name) && te(`mailTemplates.template.${name}.text`);

    return {
      title: label ?? (known && te(`mailTemplates.template.${name}.title`) ? t(`mailTemplates.template.${name}.title`) : name),
      // Only templates with a purpose of their own; the others are explained by their group
      text: known ? t(`mailTemplates.template.${name}.text`) : ['system', 'user'].includes(group) ? '' : t(`mailTemplates.group.${group}.text`),
    };
  };
}
