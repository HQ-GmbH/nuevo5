// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// Content that Vue draws in a step of its own. Vue only passes errors of setup() and of render functions on; others, e.g.
// of data(), stop the running step halfway, and a tree drawn halfway cannot be updated or removed any more. Drawn on its
// own, such an error reaches ExtensionBoundary.vue, which still works and takes the rest away with discard().
import { type ComponentInternalInstance, createCommentVNode, defineComponent, getCurrentInstance, onMounted, ref, type Ref, type VNode } from 'vue';

/** $draw: the content; $revision: a change draws it again */
export function separateContent(draw: () => VNode | VNode[], revision: Ref<number>): { content: ReturnType<typeof defineComponent>; discard: () => void } {
  let instance: ComponentInternalInstance | null = null;
  const content = defineComponent({
    name: 'SeparateContent',
    setup() {
      // tests that render on the server know only one step
      const ready = ref(typeof document === 'undefined');
      instance = getCurrentInstance();
      onMounted(() => { ready.value = true; });
      return () => (ready.value && revision.value >= 0 ? draw() : null);
    },
  });

  return {
    content,
    discard() {
      if (instance !== null) {
        takeAway(instance.subTree);
        instance.subTree = createCommentVNode();
      }
    },
  };
}

/** Whether Vue stopped halfway. The built version reports the number instead of the text. */
export function isHalfDrawn(info: string): boolean {
  return info === 'component update' || /runtime-15$/.test(info);
}

/** Stops the effects and removes the elements, also those of open dialogs elsewhere on the page; parts may be missing. */
function takeAway(node: VNode | null | undefined): void {
  if (!node) {
    return;
  }
  if (node.component) {
    try {
      (node.component as ComponentInternalInstance & { scope: { stop: () => void } }).scope.stop();
    } catch (error) {
      console.error(error);
    }
    takeAway(node.component.subTree);
  }
  if (Array.isArray(node.children)) {
    node.children.forEach((child) => { takeAway(child as VNode | null); });
  }
  (node.el as { remove?: () => void } | null)?.remove?.();
}
