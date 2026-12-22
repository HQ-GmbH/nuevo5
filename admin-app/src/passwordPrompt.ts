// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Question for the own password before critical actions. The API client asks (AdminApiClient.setPasswordPrompt), the layout
// shows components/PasswordPrompt.vue while a question is open. Pages need nothing for this (docs/backend/users-roles.md).
import { shallowRef } from 'vue';

export interface PasswordQuestion {
  answer: (confirmed: boolean) => void;
}

export const passwordQuestion = shallowRef<PasswordQuestion | null>(null);
let pending: Promise<boolean> | null = null;

/** Requests that need the password at the same time share one question. */
export function askForPassword(): Promise<boolean> {
  pending ??= new Promise((resolve) => {
    passwordQuestion.value = {
      answer: (confirmed) => {
        passwordQuestion.value = null;
        pending = null;
        resolve(confirmed);
      },
    };
  });

  return pending;
}
