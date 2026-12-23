// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Questions of the designer (QuestionDialog.vue). Other than useConfirm() they can list elements and offer a second way.
import { ref, type Ref, shallowRef } from 'vue';

export interface Question {
  title: string;
  text?: string;
  /** Elements it is about */
  items?: string[];
  confirmLabel: string;
  cancelLabel?: string;
  /** Second way next to the confirmation */
  extraLabel?: string;
  danger?: boolean;
}

export type Answer = 'confirm' | 'extra' | 'cancel';
export type AskQuestion = (question: Question) => Promise<Answer>;

export function useQuestions(): { question: Ref<Question | null>; open: Ref<boolean>; ask: AskQuestion; answer: (value: Answer) => void } {
  const question = shallowRef<Question | null>(null);
  const open = ref(false);
  let resolve: ((value: Answer) => void) | null = null;

  function answer(value: Answer): void {
    open.value = false;
    const reply = resolve;
    resolve = null;
    reply?.(value);
  }

  function ask(next: Question): Promise<Answer> {
    answer('cancel');
    question.value = next;
    open.value = true;

    return new Promise((done) => {
      resolve = done;
    });
  }

  return { question, open, ask, answer };
}
