// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Schemas of docs/admin-api/openapi/users-roles.yaml
import type { AttributeFields, FieldValue } from './common';

export interface BackendLocale {
  id: number;
  locale: string;
  name: string;
}

/** Entry of GET /v1/users. */
export interface BackendUserListItem {
  id: number;
  username: string;
  name: string;
  email: string;
  active: boolean;
  roleId: number;
  role: string | null;
  locale: string | null;
  lastLogin: string | null;
  /** Locked for a while after failed sign-ins */
  locked: boolean;
  apiAccess: boolean;
  administrator: boolean;
  /** The caller has all rights of the role of the user */
  editable: boolean;
  self: boolean;
}

export interface BackendUser {
  id: number;
  changed: string;
  username: string;
  name: string;
  email: string;
  active: boolean;
  roleId: number;
  role: string | null;
  localeId: number;
  extendedEditor: boolean;
  disabledCache: boolean;
  attributes: Record<string, FieldValue>;
  administrator: boolean;
  editable: boolean;
  self: boolean;
  lastLogin: string | null;
  lockedUntil: string | null;
  failedLogins: number;
  apiAccess: boolean;
  activeTokens: number;
  /** Only after saving: the sessions of the user have ended */
  signedOut?: boolean;
}

/** Entry of "roles" in GET /v1/users/form-options. */
export interface RoleOption {
  id: number;
  name: string;
  description: string;
  enabled: boolean;
  administrator: boolean;
  assignable: boolean;
}

export interface BackendUserFormOptions {
  roles: RoleOption[];
  locales: BackendLocale[];
  minPasswordLength: number;
  attributes: AttributeFields;
}

/** Entry of GET /v1/roles. */
export interface BackendRoleDetail {
  id: number;
  name: string;
  description: string;
  enabled: boolean;
  /** All rights */
  admin: boolean;
  /** All rights, also by inheritance */
  administrator: boolean;
  source: string;
  parent: { id: number; name: string } | null;
  users: number;
  tokens: number;
  /** Role of the installation, always there */
  protected: boolean;
  editable: boolean;
  own: boolean;
  changed: string;
  signedOut?: boolean;
}

export interface RolePrivilege {
  id: number;
  name: string;
  /** Text of the plugin that brought it */
  label: string | null;
  /** Ids of the privileges this one needs */
  requires: number[];
  granted: boolean;
  inherited: boolean;
  /** The caller may give it */
  grantable: boolean;
}

export interface RoleResource {
  id: number;
  name: string;
  /** Name of the plugin that brought the area */
  plugin: string | null;
  /** Text of the plugin for the area */
  label: string | null;
  /** The whole area, with everything that is added later */
  granted: boolean;
  inherited: boolean;
  grantable: boolean;
  privileges: RolePrivilege[];
}

export interface RolePrivileges {
  roleId: number;
  administrator: boolean;
  editable: boolean;
  changed: string;
  /** Rules without area; they are kept */
  otherRules: number;
  resources: RoleResource[];
  /** Only after saving: privileges added because chosen ones need them */
  added?: number[];
}

export interface BackendProfile {
  id: number;
  username: string;
  name: string;
  email: string;
  role: string | null;
  roleDescription: string;
  localeId: number;
  locales: BackendLocale[];
  minPasswordLength: number;
}
