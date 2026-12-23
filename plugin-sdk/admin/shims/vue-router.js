// SPDX-License-Identifier: MIT
// Copyright (c) 2026 HQ GmbH and contributors
// Made by admin-app/build/sdk-shims.ts from the lists in index.d.ts, do not edit.
const shared = globalThis[Symbol.for('nuevo5.admin-sdk.1')];
if (!shared) throw new Error('This module only runs inside the nuevo5 backend.');
const { vueRouter } = shared;
export const NavigationFailureType = vueRouter.NavigationFailureType;
export const RouterLink = vueRouter.RouterLink;
export const RouterView = vueRouter.RouterView;
export const isNavigationFailure = vueRouter.isNavigationFailure;
export const onBeforeRouteLeave = vueRouter.onBeforeRouteLeave;
export const onBeforeRouteUpdate = vueRouter.onBeforeRouteUpdate;
export const routeLocationKey = vueRouter.routeLocationKey;
export const routerKey = vueRouter.routerKey;
export const useLink = vueRouter.useLink;
export const useRoute = vueRouter.useRoute;
export const useRouter = vueRouter.useRouter;
