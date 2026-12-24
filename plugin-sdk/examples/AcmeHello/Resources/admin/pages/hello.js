// SPDX-License-Identifier: MIT-0
export default function (sdk) {
  const { defineComponent, h, ref, resolveComponent } = sdk.vue;

  return defineComponent({
    setup() {
      const number = ref(0);

      return () => h('div', [
        h(sdk.ui.PageHeader, { title: sdk.t('title') }),
        h('p', { class: 'mb-4' }, sdk.t('text')),
        h(resolveComponent('VBtn'), { color: 'primary', onClick: () => { number.value += 1; } }, () => sdk.t('count', { number: number.value })),
      ]);
    },
  });
}
