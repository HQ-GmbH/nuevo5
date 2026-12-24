// nuevo5 – new backend. Copyright (c) 2026 HQ GmbH and contributors
// SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
// While loading, Vuetify adds a row to the head of a table whose only cell is a header without text (axe
// "empty-table-header"). <v-data-table> and <v-data-table-server> draw the bar above the table instead. Registered in
// plugins/vuetify.ts.
import { type Component, defineComponent, h } from 'vue';
import { useI18n } from 'vue-i18n';
import { VDataTable, VDataTableServer, VProgressLinear } from 'vuetify/components';

function quiet(name: string, table: Component) {
  return defineComponent({
    name,
    inheritAttrs: false,
    setup(_props, { attrs, slots }) {
      const { t } = useI18n();

      return () => {
        // without a value, as in <v-data-table loading>, it is an empty string
        const loading = attrs.loading === '' || Boolean(attrs.loading);

        // "side" decides where Vuetify draws the row; with neither "start" nor "end" there is none
        return h(table, loading ? { ...attrs, loading: { side: 'none' } } : attrs, {
          ...slots,
          top: (scope: unknown) => [
            slots.top?.(scope),
            loading ? h('div', { class: 'table-progress' }, [h(VProgressLinear, { indeterminate: true, absolute: true, height: 2, 'aria-label': t('list.loading') })]) : null,
          ],
        });
      };
    },
  });
}

export const QuietDataTable = quiet('QuietDataTable', VDataTable);
export const QuietDataTableServer = quiet('QuietDataTableServer', VDataTableServer);
