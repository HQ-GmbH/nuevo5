// SPDX-License-Identifier: MIT
// Copyright (c) 2026 HQ GmbH and contributors
// Made by admin-app/build/sdk-shims.ts from the lists in index.d.ts, do not edit.
const shared = globalThis[Symbol.for('nuevo5.admin-sdk.1')];
if (!shared) throw new Error('This module only runs inside the nuevo5 backend.');
const { vueI18n } = shared;
export const I18nD = vueI18n.I18nD;
export const I18nN = vueI18n.I18nN;
export const I18nT = vueI18n.I18nT;
export const useI18n = vueI18n.useI18n;
