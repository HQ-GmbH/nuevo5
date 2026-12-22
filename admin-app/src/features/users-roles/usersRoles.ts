// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Users and roles: rules of the pages, without display. The API checks everything itself; the pages only spare the user
// errors that can be foreseen.
import type { FieldError, Problem } from '../../api/client';

/** Codes of the API with an own text (docs/admin-api/users-roles.md) */
const PROBLEMS: Record<string, string> = {
  own_account: 'access.problem.ownAccount',
  own_role: 'access.problem.ownRole',
  last_admin: 'access.problem.lastAdmin',
  role_exceeds: 'access.problem.roleExceeds',
  privilege_exceeds: 'access.problem.privilegeExceeds',
  administrators_only: 'access.problem.administratorsOnly',
  administrator_role: 'access.problem.administratorRole',
  protected_role: 'access.problem.protectedRole',
  in_use: 'access.problem.inUse',
  not_found: 'access.problem.notFound',
};

export function codeKey(code: string | undefined): string | null {
  return code !== undefined && Object.hasOwn(PROBLEMS, code) ? PROBLEMS[code]! : null;
}

export function accessProblemKey(problem: Problem): string | null {
  return codeKey(problem.code);
}

/** Errors with an own text; all others have a general one */
const FIELD_ERRORS: Record<string, string> = {
  'username.taken': 'access.error.usernameTaken',
  'email.invalid': 'access.error.email',
  'password.length': 'access.error.passwordLength',
  'newPassword.length': 'access.error.passwordLength',
  'newPassword.unchanged': 'access.error.passwordUnchanged',
  'currentPassword.wrong': 'access.error.passwordWrong',
  'name.taken': 'access.error.nameTaken',
  'roleId.disabled': 'access.error.roleDisabled',
};

export function fieldErrorKeys(errors: readonly FieldError[], field: string): string[] {
  return errors.filter((error) => error.field === field)
    .map(({ code }) => FIELD_ERRORS[`${field}.${code}`] ?? `form.error.${code}`);
}

export type Strength = 0 | 1 | 2 | 3;

/**
 * Rough strength of a password: 0 too short, 1 weak, 2 good, 3 strong. Length counts most; few different characters, the
 * user name or the shop software in it make it weak.
 */
export function passwordStrength(password: string, minLength: number, username = ''): Strength {
  if (password.length < minLength) {
    return 0;
  }
  const lower = password.toLowerCase();
  const kinds = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^a-zA-Z0-9]/].filter((kind) => kind.test(password)).length;
  const guessable = (username.length >= 3 && lower.includes(username.toLowerCase()))
    || /(passw|kennwort|admin|nuevo5|qwert|12345|abcde)/.test(lower) || new Set(password).size < 6;
  if (guessable) {
    return 1;
  }
  if (password.length >= 16 || (password.length >= 12 && kinds >= 3)) {
    return 3;
  }

  return password.length >= 12 || (password.length >= 10 && kinds >= 3) ? 2 : 1;
}

/** The repetition only counts for an entered password; its field is hidden without one */
export function passwordsDiffer(password: string, repeat: string): boolean {
  return password !== '' && password !== repeat;
}

/** Without characters that look alike (0/O, 1/l/I) */
const PASSWORD_CHARACTERS = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789-_+=!?';

export function randomPassword(length = 20): string {
  const limit = 256 - (256 % PASSWORD_CHARACTERS.length);
  let password = '';
  while (password.length < length) {
    for (const value of crypto.getRandomValues(new Uint8Array(length))) {
      // skipping the rest keeps all characters equally likely
      if (value < limit && password.length < length) {
        password += PASSWORD_CHARACTERS[value % PASSWORD_CHARACTERS.length];
      }
    }
  }

  return password;
}

/** Name of the language in the language of the page, e.g. "de_DE" => "Deutsch (Deutschland)" */
export function languageName(code: string | null, locale: string, fallback?: string): string {
  if (code === null) {
    return fallback ?? '–';
  }
  try {
    return new Intl.DisplayNames([locale], { type: 'language', languageDisplay: 'standard' }).of(code.replace('_', '-')) ?? fallback ?? code;
  } catch {
    return fallback ?? code;
  }
}

/** Fields of the form that differ from the stored user or role; only these are sent. */
export function changedInput<T extends object>(before: T, now: T): Partial<T> {
  const changes: Partial<T> = {};
  for (const key of Object.keys(now) as Array<keyof T>) {
    if (JSON.stringify(before[key]) !== JSON.stringify(now[key])) {
      changes[key] = now[key];
    }
  }

  return changes;
}

/** Path of the list of users, narrowed to a role */
export function roleFilter(roleId: number | null): Record<string, Record<string, string | number | null>> {
  return roleId === null ? {} : { roleId: { eq: roleId } };
}
