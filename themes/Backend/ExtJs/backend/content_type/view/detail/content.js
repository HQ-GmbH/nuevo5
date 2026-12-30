/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-30; see CHANGELOG.md and the Git history for details.
 */

// {block name="backend/content_type/view/detail/content"}
Ext.define('Shopware.apps.{$controllerName}.view.detail.Content', {
    extend: 'Shopware.model.Container',
    alias: 'widget.{$controllerName}-detail-container',
    layout: {
        type: 'anchor',
    },

    /**
     * configure the fields
     * @returns { Object }
     */
    configure: function() {
        return {
            controller: '{$controllerName}',
            fieldSets: {$detailFields|json_encode:$smarty.const.JSON_HEX_TAG},
            splitFields: false
        }
    },

    /**
     * Labels may be formatted, but contain no scripts.
     * @returns { Object }
     */
    createModelField: function () {
        var field = this.callParent(arguments);

        if (field) {
            field.fieldLabel = Ext.String.simpleHtml(field.fieldLabel);
        }

        return field;
    },

    /**
     * Fix datetime field issue
     * @returns { Object }
     */
    applyDateFieldConfig: function (field) {
        field = this.callParent(arguments);

        field.getSubmitData = function () {
            return this.getModelData();
        };

        return field;
    }
});
// {/block}
