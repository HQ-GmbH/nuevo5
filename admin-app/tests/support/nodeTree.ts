// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Draws components into plain objects instead of a page. Handlers of elements run as in the browser, so Vue passes their
// errors on to the components around them.
import { callWithAsyncErrorHandling, createRenderer, markRaw } from 'vue';

export class TreeNode {
  props: Record<string, unknown> = {};
  children: TreeNode[] = [];
  /** Used by v-show */
  readonly style = { display: '' };
  parentNode: TreeNode | null = null;
  constructor(readonly tag: string, public own = '') {
    // elements of a page are never reactive either
    markRaw(this);
  }

  get text(): string {
    return [this.own, ...this.children.map((child) => child.text)].join(' ').replace(/\s+/g, ' ').trim();
  }

  all(tag: string): TreeNode[] {
    return this.children.flatMap((child) => [...(child.tag === tag ? [child] : []), ...child.all(tag)]);
  }

  get isConnected(): boolean {
    return this.tag === 'root' || this === page.body || this.parentNode?.isConnected === true;
  }

  /** Asked by RouterView */
  getRootNode(): null {
    return null;
  }

  contains(node: TreeNode | null): boolean {
    return node !== null && (node === this || this.contains(node.parentNode));
  }

  focus(): void {
    page.activeElement = this;
  }

  click(): void {
    (this.props.onClick as (() => void) | undefined)?.();
  }
}

export const page: { activeElement: TreeNode | null; body: TreeNode } = { activeElement: null, body: new TreeNode('body') };

function detach(node: TreeNode): void {
  if (node.parentNode !== null) {
    node.parentNode.children = node.parentNode.children.filter((child) => child !== node);
    node.parentNode = null;
  }
}

export const { createApp } = createRenderer<TreeNode, TreeNode>({
  createElement: (tag) => new TreeNode(tag),
  createText: (text) => new TreeNode('#text', text),
  createComment: () => new TreeNode('#comment'),
  setText: (node, text) => { node.own = text; },
  setElementText: (node, text) => { node.children.forEach((child) => { child.parentNode = null; }); node.children = []; node.own = text; },
  insert(node, parent, anchor) {
    detach(node);
    const index = anchor ? parent.children.indexOf(anchor) : parent.children.length;
    parent.children.splice(index, 0, node);
    node.parentNode = parent;
  },
  remove(node) {
    // as in the browser, the focus is lost with the element that had it
    if (node.contains(page.activeElement)) {
      page.activeElement = page.body;
    }
    detach(node);
  },
  parentNode: (node) => node.parentNode,
  nextSibling: (node) => node.parentNode?.children[node.parentNode.children.indexOf(node) + 1] ?? null,
  patchProp(node, name, _before, value, _namespace, instance) {
    node.props[name] = typeof value === 'function' && /^on[A-Z]/.test(name) ? (...args: unknown[]) => callWithAsyncErrorHandling(value, instance ?? null, 5, args) : value;
  },
});
