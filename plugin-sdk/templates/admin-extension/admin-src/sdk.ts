// SPDX-License-Identifier: MIT-0
// The sdk object of this plugin for all components, without passing it on by hand.
import type { AdminSdk } from '@nuevo5/admin-sdk';

let current: AdminSdk | undefined;

export function provideSdk(sdk: AdminSdk): void {
  current = sdk;
}

export function useSdk(): AdminSdk {
  if (current === undefined) {
    throw new Error('provideSdk() was not called');
  }
  return current;
}
