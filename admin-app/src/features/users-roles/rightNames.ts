// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Names of areas and rights for the user (i18nPrivileges.ts)
import { useI18n } from 'vue-i18n';
import type { RolePrivilege, RoleResource } from '../../api/types/users-roles';
import { type Catalog, readable } from './privileges';

/** To be called in setup(). */
export function useRightNames(): {
  areaLabel: (resource: RoleResource) => string;
  areaText: (resource: RoleResource) => string;
  rightLabel: (resource: RoleResource, privilege: RolePrivilege) => string;
  fullName: (catalog: Catalog, id: number) => string;
} {
  const { t, te } = useI18n();

  /** Names come from the database, also from plugins: only simple ones can be keys */
  const text = (key: string): string | null => (/^[\w.-]+$/.test(key) && te(key) ? t(key) : null);
  const areaLabel = (resource: RoleResource): string => text(`rights.area.${resource.name.toLowerCase()}.label`) ?? resource.label ?? resource.plugin ?? readable(resource.name);
  const areaText = (resource: RoleResource): string => text(`rights.area.${resource.name.toLowerCase()}.text`) ?? '';
  const rightLabel = (resource: RoleResource, privilege: RolePrivilege): string => text(`rights.area.${resource.name.toLowerCase()}.privilege.${privilege.name}`)
    ?? privilege.label ?? text(`rights.privilege.${privilege.name}`) ?? readable(privilege.name);

  function fullName(catalog: Catalog, id: number): string {
    const resource = catalog.resourceOf.get(id);
    const privilege = catalog.privilegeById.get(id);

    return resource && privilege ? t('access.editor.right', { area: areaLabel(resource), right: rightLabel(resource, privilege) }) : String(id);
  }

  return { areaLabel, areaText, rightLabel, fullName };
}
