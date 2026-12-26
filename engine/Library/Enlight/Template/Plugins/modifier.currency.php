<?php
/**
 * Enlight
 *
 * LICENSE
 *
 * This source file is subject to the new BSD license that is bundled
 * with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://enlight.de/license
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@shopware.de so we can send you a copy immediately.
 *
 * @category   Enlight
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */

// Modified by the nuevo5 project (HQ GmbH and contributors)
// since 2026-12-26; see CHANGELOG.md and the Git history for details.

/**
 * Formats a given decimal value to a local aware currency value
 *
 * @see http://framework.zend.com/manual/de/zend.currency.options.html
 *
 * @param float        $value    Value can have a coma as a decimal separator
 * @param array|string $config
 * @param string       $position where the currency symbol should be displayed
 *
 * @return string
 */
function smarty_modifier_currency($value, $config = null, $position = null)
{
    if (!empty($config) && \is_string($config)) {
        $config = strtoupper($config);
        if (\defined('Zend_Currency::' . $config)) {
            $config = ['display' => \constant('Zend_Currency::' . $config)];
        } else {
            $config = [];
        }
    } else {
        $config = [];
    }

    if (!empty($position) && \is_string($position)) {
        $position = strtoupper($position);
        if (\defined('Zend_Currency::' . $position)) {
            $config['position'] = \constant('Zend_Currency::' . $position);
        }
    }

    $currency = Shopware()->Container()->get('currency');
    $formattedValue = (float) str_replace(',', '.', $value);
    $formattedValue = $currency->toCurrency($formattedValue, $config);

    // Named entities where HTML has one, numbers for all other characters
    return mb_encode_numericentity(htmlentities($formattedValue, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8', false), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
}
