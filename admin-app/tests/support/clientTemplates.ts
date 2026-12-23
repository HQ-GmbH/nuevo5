// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Environment for tests that draw components again after a change: Vite compiles the templates as for the browser. There
// is still no browser; tests draw into the tree of nodeTree.ts. Used with "@vitest-environment client-templates"
// (vite.config.ts).
import type { Environment } from 'vitest/runtime';

export default {
  name: 'client-templates',
  viteEnvironment: 'client',
  setup: () => ({ teardown: () => undefined }),
} satisfies Environment;
