// SPDX-License-Identifier: MIT-0
import { ref } from 'vue';

/** Counts removals by an action: a tab that is already open stays as it is when the record is loaded again */
export const assignmentCleared = ref(0);
